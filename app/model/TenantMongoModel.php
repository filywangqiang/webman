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

abstract class TenantMongoModel extends MongoModel
{
    protected string $tenantCollection = '';

    protected ?string $runtimeTenantCollection = null;

    protected ?TenantMongoTarget $runtimeTenantTarget = null;

    public $timestamps = false;

    protected $guarded = [];

    public static function query(): MongoEloquentBuilder
    {
        return static::forClub(TenantContext::requireTenantClubId());
    }

    public static function forClub(int $clubId): MongoEloquentBuilder
    {
        return (new static())
            ->bindTenantClub($clubId)
            ->newQuery();
    }

    public function bindTenantClub(int $clubId): static
    {
        return $this->bindTenantTarget($this->resolveTenantTargetForClub($clubId));
    }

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

    public function getConnection(): MongoConnection
    {
        return (new TenantMongoConnectionFactory())->make($this->currentTenantTarget());
    }

    public function getConnectionName(): string
    {
        return $this->currentTenantTarget()->connectionName;
    }

    public function getTable(): string
    {
        return $this->currentTenantTarget()->collectionName;
    }

    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->runtimeTenantCollection = $this->runtimeTenantCollection;
        $model->runtimeTenantTarget = $this->runtimeTenantTarget;

        return $model;
    }

    protected function currentTenantTarget(): TenantMongoTarget
    {
        return $this->runtimeTenantTarget
            ?? $this->resolveTenantTargetForClub(TenantContext::requireTenantClubId());
    }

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

    protected function resolveTenantTargetForClub(int $clubId): TenantMongoTarget
    {
        return (new SplitClubMongoResolver())->resolve($clubId, $this->resolveBaseCollection());
    }
}