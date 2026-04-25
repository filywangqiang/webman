<?php

namespace app\tenant;

use app\model\DynamicTenantMongoModel;
use MongoDB\Laravel\Connection as MongoConnection;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;

class TenantMongoCollection
{
    public function __construct(
        private readonly string $baseCollection,
        private readonly TenantMongoTarget $target,
        private readonly MongoConnection $connection,
    ) {
    }

    public function model(): DynamicTenantMongoModel
    {
        return (new DynamicTenantMongoModel())
            ->useDynamicCollection($this->baseCollection, $this->target);
    }

    public function query(): MongoEloquentBuilder
    {
        return $this->model()->newQuery();
    }

    public function builder(): MongoEloquentBuilder
    {
        return $this->query();
    }

    public function target(): TenantMongoTarget
    {
        return $this->target;
    }

    public function baseCollection(): string
    {
        return $this->baseCollection;
    }

    public function clubId(): int
    {
        return $this->target->clubId;
    }

    public function connectionName(): string
    {
        return $this->target->connectionName;
    }

    public function databaseName(): string
    {
        return $this->target->databaseName;
    }

    public function collectionName(): string
    {
        return $this->target->collectionName;
    }

    public function __call(string $method, array $arguments): mixed
    {
        return $this->query()->{$method}(...$arguments);
    }
}