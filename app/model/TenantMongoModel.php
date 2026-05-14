<?php

namespace app\model;

use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use app\tenant\TenantMongoConnectionFactory;
use app\tenant\TenantMongoTarget;
use MongoDB\Laravel\Connection as MongoConnection;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;
use RuntimeException;
use support\MongoModel;

/**
 * 多租户业务模型基类。
 *
 * 设计目标：
 * 1) 让业务模型只关心基础集合名（$tenantCollection）；
 * 2) 按 clubId 动态解析真实连接与真实集合；
 * 3) 保证 query/newInstance 场景下租户上下文能被持续传递。
 */
abstract class TenantMongoModel extends MongoModel
{
    protected $hidden = ['_id'];
    /**
     * 业务上的基础集合名（例如 mg_member）。
     * 真实集合会在 resolveTenantTargetForClub() 中按租户规则派生。
     */
    protected string $tenantCollection = '';

    /**
     * 运行时覆盖的基础集合名（可选）。
     * 用于同一模型在特殊场景切换到不同业务集合。
     */
    protected ?string $runtimeTenantCollection = null;

    /**
     * 当前模型实例绑定的租户目标（连接名 + 真实集合名）。
     * 如果未显式绑定，则会从 TenantContext 自动解析。
     */
    protected ?TenantMongoTarget $runtimeTenantTarget = null;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * 重写 query()：默认强制使用当前请求上下文中的 clubId。
     * 这样调用 Member::query() 时不会误落到错误租户。
     */
    public static function query(): MongoEloquentBuilder
    {
        return static::forClub(TenantContext::requireTenantClubId());
    }

    /**
     * 显式指定 clubId 发起查询入口。
     */
    public static function forClub(int $clubId): MongoEloquentBuilder
    {
        return (new static())
            ->bindTenantClub($clubId)
            ->newQuery();
    }

    /**
     * 通过 clubId 绑定租户目标（连接 + 集合）。
     */
    public function bindTenantClub(int $clubId): static
    {
        return $this->bindTenantTarget($this->resolveTenantTargetForClub($clubId));
    }

    /**
     * 直接绑定已解析好的租户目标。
     * 可选传入 $baseCollection 临时覆盖基础集合名。
     */
    public function bindTenantTarget(TenantMongoTarget $target, ?string $baseCollection = null): static
    {
        $this->runtimeTenantTarget = $target;

        if ($baseCollection !== null) {
            $baseCollection = trim($baseCollection);
            if ($baseCollection === '') {
                throw new RuntimeException(sprintf(
                    'Model %s requires a non-empty runtime tenant collection.',
                    static::class
                ));
            }

            $this->runtimeTenantCollection = $baseCollection;
        }

        return $this;
    }

    /**
     * 每次取连接都按当前租户目标创建/获取 Mongo 连接。
     */
    public function getConnection(): MongoConnection
    {
        return (new TenantMongoConnectionFactory())->make($this->currentTenantTarget());
    }

    /**
     * 连接名由当前租户目标决定（便于框架日志/调试识别）。
     */
    public function getConnectionName(): string
    {
        return $this->currentTenantTarget()->connectionName;
    }

    /**
     * 集合名由当前租户目标决定，实现同模型按租户落不同集合。
     */
    public function getTable(): string
    {
        return $this->currentTenantTarget()->collectionName;
    }

    /**
     * Eloquent 在构建新模型实例时会调用该方法。
     * 这里显式复制运行时租户状态，避免链式查询中租户信息丢失。
     */
    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->runtimeTenantCollection = $this->runtimeTenantCollection;
        $model->runtimeTenantTarget = $this->runtimeTenantTarget;

        return $model;
    }

    /**
     * 获取当前租户目标：
     * - 优先使用显式绑定结果；
     * - 否则回退到 TenantContext 的 clubId 自动解析。
     */
    protected function currentTenantTarget(): TenantMongoTarget
    {
        return $this->runtimeTenantTarget
            ?? $this->resolveTenantTargetForClub(TenantContext::requireTenantClubId());
    }

    /**
     * 解析基础集合名，统一做非空校验。
     */
    protected function resolveBaseCollection(): string
    {
        $baseCollection = trim((string) ($this->runtimeTenantCollection ?? $this->tenantCollection));
        if ($baseCollection === '') {
            throw new RuntimeException(sprintf(
                'Model %s must define a non-empty tenant collection.',
                static::class
            ));
        }

        return $baseCollection;
    }

    /**
     * 按 clubId + 基础集合名，计算最终目标（连接名/真实集合名）。
     */
    protected function resolveTenantTargetForClub(int $clubId): TenantMongoTarget
    {
        return (new SplitClubMongoResolver())->resolve($clubId, $this->resolveBaseCollection());
    }
}