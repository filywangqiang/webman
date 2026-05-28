<?php

namespace app\model;

use support\MongoModel;

/**
 * Casbin 权限规则集合模型（MongoDB 版）。
 *
 * 为什么不用 MySQL：
 * 原版 casbin/webman-permission 的 LaravelRuleModel 继承 support\Model（SQL Eloquent），
 * 数据存在 MySQL 的 casbin_rule 表里。本项目以 MongoDB 为主存储，所以派生这个 Mongo 版模型。
 *
 * 继承关系：
 * CasbinRule → support\MongoModel → MongoDB\Laravel\Eloquent\Model → Illuminate\Database\Eloquent\Model
 * 直接走 MongoDB 连接，支持 Eloquent Builder 的全部查询方法（where / updateOrCreate / delete 等）。
 *
 * 配置来源：
 * 连接名和集合名由构造函数的 $driver 参数决定，最终读取 config/plugin/casbin/webman-permission/permission.php
 * 中对应驱动下的 database.connection 和 database.rules_table。
 *
 * Casbin 规则存储格式：
 * 每条规则对应一个文档，字段为 ptype + v0 ~ v5 共 7 个字段。
 * 例如 RBAC 模型中的 "p, admin, /api/user, GET" 会存为：
 * { ptype: "p", v0: "admin", v1: "/api/user", v2: "GET", v3: "", v4: "", v5: "" }
 */
class CasbinRule extends MongoModel
{
    /**
     * MongoDB 文档没有 created_at/updated_at 自动字段，关闭时间戳。
     */
    public $timestamps = false;

    /**
     * 允许批量赋值的字段。
     * Casbin 策略规则最多 ptype + 6 个参数位（v0~v5），
     * 不足 6 个参数时剩余字段存空字符串。
     */
    protected $fillable = ['ptype', 'v0', 'v1', 'v2', 'v3', 'v4', 'v5'];

    /**
     * 序列化时隐藏 MongoDB 的 _id（ObjectId），
     * 避免把无意义的内部主键暴露给调用方。
     */
    protected $hidden = ['_id'];

    /**
     * Casbin 驱动名称，对应 permission.php 中的配置键（如 'basic'、'restful'）。
     * 为 null 时回退到配置中的 default 驱动。
     */
    protected ?string $driver;

    /**
     * @param array  $data   初始属性（Eloquent Model 构造参数）
     * @param string|null $driver Casbin 驱动名，null 使用默认驱动
     */
    public function __construct(array $data = [], ?string $driver = null)
    {
        $this->driver = $driver;

        // 从 Casbin 配置中读取 MongoDB 连接名，如 'service'、'db_a' 等
        // 未配置时回退到 database.php 中的默认连接
        $connection = $this->config('database.connection') ?: config('database.default');
        $this->setConnection($connection);

        // 从 Casbin 配置中读取集合名，默认 'casbin_rule'
        $this->setTable($this->config('database.rules_table'));

        parent::__construct($data);
    }

    /**
     * 读取当前驱动下的 Casbin 配置项。
     *
     * 例如 $this->config('database.connection') 实际读取：
     * plugin.casbin.webman-permission.permission.{driver}.database.connection
     *
     * @param string|null $key     配置键（相对于驱动的路径）
     * @param mixed       $default 默认值
     */
    protected function config(?string $key = null, mixed $default = null)
    {
        // 未显式传入驱动名时，从 permission.php 的 default 键读取
        $driver = $this->driver ?? config('plugin.casbin.webman-permission.permission.default');
        return config('plugin.casbin.webman-permission.permission.' . $driver . '.' . $key, $default);
    }
}
