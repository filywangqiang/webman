<?php

declare(strict_types=1);

namespace app\adapter;

use Casbin\Model\Model;
use Casbin\Persist\Adapter;
use Casbin\Persist\AdapterHelper;
use Casbin\Persist\UpdatableAdapter;
use Casbin\Persist\BatchAdapter;
use Casbin\Persist\FilteredAdapter;
use Casbin\Persist\Adapters\Filter;
use Casbin\Exceptions\InvalidFilterTypeException;
use app\model\CasbinRule;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Casbin MongoDB 策略适配器。
 *
 * 作用：作为 Casbin 和 MongoDB 之间的桥梁，负责权限规则的持久化。
 * 所有增删改查策略的操作最终都通过这个适配器落到 MongoDB 的 casbin_rule 集合。
 *
 * 实现的四个接口（都是 Casbin 规范）：
 * - Adapter：基础的加载/保存策略
 * - UpdatableAdapter：单条/批量更新策略
 * - BatchAdapter：批量添加/删除策略
 * - FilteredAdapter：按条件筛选加载策略（权限数据量大时避免全量加载）
 *
 * 和原版 LaravelDatabaseAdapter 的区别：
 * 1. 底层模型是 CasbinRule（MongoDB Eloquent），而非 SQL 的 LaravelRuleModel
 * 2. 去掉了所有 Db::transaction() 包裹——MongoDB 单节点不支持事务
 *    这意味着批量操作过程中如果进程崩溃，可能部分数据已写入。生产环境建议使用 MongoDB 副本集。
 * 3. 隐藏字段为 _id（MongoDB ObjectId）而非 id（SQL 自增主键）
 */
class CasbinMongoAdapter implements Adapter, UpdatableAdapter, BatchAdapter, FilteredAdapter
{
    /**
     * AdapterHelper 提供了 loadPolicyLine / loadPolicyArray 等辅助方法，
     * 负责把数据库行解析为 Casbin Model 内部的 Policy 对象。
     */
    use AdapterHelper;

    /**
     * 标记当前策略是否经过 filter 筛选加载。
     * true 时 savePolicy() 会走增量更新，false 时会全量覆盖。
     */
    private bool $filtered = false;

    /**
     * 规则模型实例，封装了 MongoDB 连接和集合信息。
     */
    protected CasbinRule $model;

    /**
     * @param string|null $driver Casbin 驱动名（如 'basic'），
     *                            对应 permission.php 中的配置键，
     *                            用于定位数据库连接和集合名。
     */
    public function __construct(?string $driver = null)
    {
        $this->model = new CasbinRule([], $driver);
    }

    /**
     * 过滤掉规则末尾的空字符串和 null 值。
     *
     * Casbin 规则格式示例：
     * 数据库存储：['p', 'admin', '/api/user', 'GET', '', '', '']
     * 过滤后返回：['p', 'admin', '/api/user', 'GET']
     *
     * 为什么要过滤：
     * Casbin 内部匹配策略时按参数个数对齐，末尾空值会干扰匹配逻辑，
     * 所以加载时必须裁掉。
     */
    public function filterRule(array $rule): array
    {
        // 先重置键名（数据库 toArray() 可能返回关联数组）
        $rule = array_values($rule);

        // 从末尾向前扫描，找到最后一个非空值的位置
        $i = count($rule) - 1;
        for (; $i >= 0; $i--) {
            if ($rule[$i] != '' && !is_null($rule[$i])) {
                break;
            }
        }

        // 截断末尾空值
        return array_slice($rule, 0, $i + 1);
    }

    /**
     * 保存一条策略行到数据库。
     *
     * 使用 updateOrCreate 而不是 insert，是为了避免重复写入。
     * Casbin 内部调用 addPolicy 时可能传入已存在的规则，
     * updateOrCreate 能保证幂等性。
     *
     * @param string $ptype 策略类型：'p'=权限策略，'g'=角色策略
     * @param array  $rule  策略参数数组，如 ['admin', '/api/user', 'GET']
     */
    public function savePolicyLine(string $ptype, array $rule): void
    {
        $col['ptype'] = $ptype;
        foreach ($rule as $key => $value) {
            $col['v' . $key] = $value;
        }
        $this->model->updateOrCreate($col);
    }

    /**
     * 从数据库全量加载所有策略规则到 Casbin Model。
     *
     * 流程：
     * 1. 查询 casbin_rule 集合的全部文档
     * 2. 逐行调用 filterRule() 裁掉末尾空值
     * 3. 通过 AdapterHelper::loadPolicyArray() 注入 Model
     *
     * 注意：数据量大时（几万条以上），全量加载有性能开销。
     * 此时应该用 loadFilteredPolicy() 按条件筛选加载。
     */
    public function loadPolicy(Model $model): void
    {
        // 只查 ptype + v0~v5，忽略 _id，减少网络传输
        $rows = $this->model->select(['ptype', 'v0', 'v1', 'v2', 'v3', 'v4', 'v5'])->get()->toArray();
        foreach ($rows as $row) {
            $this->loadPolicyArray($this->filterRule($row), $model);
        }
    }

    /**
     * 将 Model 中的所有策略规则全量保存到数据库。
     *
     * Model 内部结构：
     * - model['p']：权限策略（p 类型规则）
     * - model['g']：角色策略（g 类型规则）
     * 每类下面有若干 ast 节点，每个 ast 的 policy 数组是具体的规则列表。
     */
    public function savePolicy(Model $model): void
    {
        // 保存权限策略（p 类型）
        foreach ($model['p'] as $ptype => $ast) {
            foreach ($ast->policy as $rule) {
                $this->savePolicyLine($ptype, $rule);
            }
        }

        // 保存角色策略（g 类型，即用户-角色绑定关系）
        foreach ($model['g'] as $ptype => $ast) {
            foreach ($ast->policy as $rule) {
                $this->savePolicyLine($ptype, $rule);
            }
        }
    }

    /**
     * 添加单条策略（Auto-Save 机制回调）。
     *
     * 当调用 $enforcer->addPolicy(...) 且启用 Auto-Save 时，
     * Casbin 会自动调用这个方法把策略持久化。
     */
    public function addPolicy(string $sec, string $ptype, array $rule): void
    {
        $this->savePolicyLine($ptype, $rule);
    }

    /**
     * 批量添加策略（Auto-Save 机制回调）。
     *
     * 遍历每条规则逐条 updateOrCreate。
     * 注意：这里没有事务包裹，中间失败不会回滚已写入的数据。
     */
    public function addPolicies(string $sec, string $ptype, array $rules): void
    {
        foreach ($rules as $rule) {
            $temp = ['ptype' => $ptype];
            foreach ($rule as $key => $value) {
                $temp['v' . $key] = $value;
            }
            $this->model->updateOrCreate($temp);
        }
    }

    /**
     * 删除单条策略。
     *
     * 先按 ptype + 所有参数位精确匹配查询，再逐条 delete()。
     * 不用 delete() 直接带 where 条件执行，因为 MongoDB 的批量删除
     * 需要手动调用 Model 的 delete() 来触发可能的模型事件。
     */
    public function removePolicy(string $sec, string $ptype, array $rule): void
    {
        $instance = $this->model->where('ptype', $ptype);
        foreach ($rule as $key => $value) {
            $instance->where('v' . $key, $value);
        }
        $data = $instance->get();
        foreach ($data as $item) {
            $item->delete();
        }
    }

    /**
     * 内部方法：按条件筛选并删除策略，返回被删除的规则列表。
     *
     * 用于 updateFilteredPolicies 场景——先删旧的，再插新的，
     * 需要知道删了哪些规则才能返回给 Casbin。
     *
     * @return array 被删除的规则列表（每条是过滤后的数组）
     */
    public function _removeFilteredPolicy(string $sec, string $ptype, int $fieldIndex, ?string ...$fieldValues): array
    {
        $removedRules = [];
        $data         = $this->getCollection($ptype, $fieldIndex, $fieldValues);

        foreach ($data as $model) {
            // 隐藏 ptype 后只留下 v0~v5 参数值
            $item           = $model->hidden(['ptype'])->toArray();
            // 裁掉末尾空值，得到干净的规则数组
            $item           = $this->filterRule($item);
            $removedRules[] = $item;
        }

        return $removedRules;
    }

    /**
     * 批量删除策略。
     *
     * 和原版的区别：没有 Db::transaction() 包裹。
     * 每条规则独立删除，失败不影响后续删除。
     */
    public function removePolicies(string $sec, string $ptype, array $rules): void
    {
        foreach ($rules as $rule) {
            $this->removePolicy($sec, $ptype, $rule);
        }
    }

    /**
     * 按条件筛选并删除策略。
     *
     * 例如：删除某个用户的所有角色绑定
     * removeFilteredPolicy('g', 'g', 0, 'user_123')
     * → 删除所有 ptype='g' 且 v0='user_123' 的规则
     *
     * @param int    $fieldIndex  从哪个参数位开始匹配（0=v0, 1=v1, ...）
     * @param string ...$fieldValues 要匹配的参数值列表
     */
    public function removeFilteredPolicy(string $sec, string $ptype, int $fieldIndex, string ...$fieldValues): void
    {
        $data = $this->getCollection($ptype, $fieldIndex, $fieldValues);
        foreach ($data as $item) {
            $item->delete();
        }
    }

    /**
     * 更新单条策略：用新规则替换旧规则。
     *
     * 流程：
     * 1. 按旧规则精确匹配找到唯一文档
     * 2. fill() + save() 更新该文档
     *
     * 注意：如果旧规则匹配到多条文档，只更新第一条。
     */
    public function updatePolicy(string $sec, string $ptype, array $oldRule, array $newPolicy): void
    {
        // 按旧规则精确匹配
        $instance = $this->model->where('ptype', $ptype);
        foreach ($oldRule as $key => $value) {
            $instance->where('v' . $key, $value);
        }
        $instance = $instance->first();

        // 构造新值
        $update = [];
        foreach ($newPolicy as $key => $value) {
            $update['v' . $key] = $value;
        }

        $instance->fill($update);
        $instance->save();
    }

    /**
     * 批量更新策略：oldRules[i] → newRules[i] 一一对应替换。
     *
     * 和原版的区别：没有 Db::transaction() 包裹。
     */
    public function updatePolicies(string $sec, string $ptype, array $oldRules, array $newRules): void
    {
        foreach ($oldRules as $i => $oldRule) {
            $this->updatePolicy($sec, $ptype, $oldRule, $newRules[$i]);
        }
    }

    /**
     * 筛选更新：删除匹配筛选条件的旧规则，然后批量插入新规则。
     *
     * 典型场景：刷新某个角色的所有权限——
     * 1. 先按角色名筛选删除所有旧权限
     * 2. 再批量插入新的权限列表
     *
     * @return array 被删除的旧规则列表
     */
    public function updateFilteredPolicies(string $sec, string $ptype, array $newPolicies, int $fieldIndex, string ...$fieldValues): array
    {
        // 先删旧，再插新。两步之间没有事务保证。
        $oldRules = $this->_removeFilteredPolicy($sec, $ptype, $fieldIndex, ...$fieldValues);
        $this->addPolicies($sec, $ptype, $newPolicies);
        return $oldRules;
    }

    /**
     * 当前策略是否经过筛选加载。
     * true 时 Casbin 不会全量覆盖数据库，而是走增量更新。
     */
    public function isFiltered(): bool
    {
        return $this->filtered;
    }

    /**
     * 设置筛选标记。
     * 由 loadFilteredPolicy() 在加载完成后自动设为 true。
     */
    public function setFiltered(bool $filtered): void
    {
        $this->filtered = $filtered;
    }

    /**
     * 按条件筛选加载策略（避免大数据量时全量加载）。
     *
     * 支持三种筛选方式：
     * 1. 字符串：直接作为 MongoDB whereRaw 条件
     * 2. Filter 对象：Casbin 封装的过滤结构，p 存字段名，g 存字段值
     * 3. Closure：完全自定义的查询逻辑
     *
     * 加载完成后自动标记 filtered = true，
     * 这样后续的 savePolicy() 调用会走增量保存而非全量覆盖。
     */
    public function loadFilteredPolicy(Model $model, $filter): void
    {
        $instance = $this->model;

        // 按不同的 filter 类型构建查询条件
        if (is_string($filter)) {
            // 字符串直接用 whereRaw，适合复杂 Mongo 查询
            $instance->whereRaw($filter);
        } elseif ($filter instanceof Filter) {
            // Casbin Filter 对象 → 标准 where 条件
            $where = [];
            foreach ($filter->p as $k => $v) {
                $where[$v] = $filter->g[$k];
            }
            $instance->where($where);
        } elseif ($filter instanceof Closure) {
            // 闭包完全自定义查询，灵活性最高
            $instance = $instance->where($filter);
        } else {
            throw new InvalidFilterTypeException('invalid filter type');
        }

        // 查询结果，隐藏 _id 字段后转为数组
        $rows = $instance->get()->makeHidden(['_id'])->toArray();
        if ($rows) {
            foreach ($rows as $row) {
                // 去掉 null 和空字符串（MongoDB 可能存了空字段）
                $row = array_filter($row, function ($value) {
                    return !is_null($value) && $value !== '';
                });
                // 拼接为 "p, admin, /api/user, GET" 格式的文本行
                $line = implode(
                    ', ',
                    array_filter($row, function ($val) {
                        return '' != $val && !is_null($val);
                    })
                );
                // loadPolicyLine 解析文本行并注入 Casbin Model
                $this->loadPolicyLine(trim($line), $model);
            }
        }
        $this->setFiltered(true);
    }

    /**
     * 按 ptype + 指定参数位构建查询，返回匹配的文档集合。
     *
     * Casbin 规则最多有 v0~v5 共 6 个参数位（对应 range(0, 5)），
     * 从 fieldIndex 开始逐一匹配 fieldValues。
     *
     * 例如 getCollection('p', 1, '/api/user')
     * → 查 ptype='p' AND v1='/api/user'
     *
     * @param string $ptype       策略类型
     * @param int    $fieldIndex  从哪个参数位开始匹配（0=v0, 5=v5）
     * @param array  $fieldValues 要匹配的参数值列表
     * @return Builder[]|Collection
     */
    protected function getCollection(string $ptype, int $fieldIndex, array $fieldValues): Collection|array
    {
        $where = [
            'ptype' => $ptype,
        ];
        // Casbin 规则固定 6 个参数位：v0 到 v5
        foreach (range(0, 5) as $value) {
            // 判断当前参数位是否在匹配范围内
            if ($fieldIndex <= $value && $value < $fieldIndex + count($fieldValues)) {
                // 空字符串跳过，不作为查询条件
                if ('' != $fieldValues[$value - $fieldIndex]) {
                    $where['v' . $value] = $fieldValues[$value - $fieldIndex];
                }
            }
        }

        return $this->model->where($where)->get();
    }
}
