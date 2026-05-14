<?php

namespace app\model;

use app\tenant\MongoConnectionDatabaseSwitcher;
use MongoDB\Laravel\Connection as MongoConnection;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;
use RuntimeException;
use support\Db;
use support\MongoModel;

/**
 * 系统级 Mongo 模型基类（非租户分表场景）。
 *
 * 设计目标：
 * 1) 固定连接名（默认 service）；
 * 2) 允许按运行时切换 database；
 * 3) 集合名由子类通过 $systemCollection 明确声明。
 */
abstract class SystemMongoModel extends MongoModel
{
    /**
     * 系统集合名（子类必须定义）。
     */
    protected string $systemCollection = '';

    /**
     * 运行时覆盖数据库名（可选）。
     * 未设置时回退到 tenant.system_database 配置。
     */
    protected ?string $runtimeDatabaseName = null;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * 保持默认查询入口，使用当前实例配置。
     */
    public static function query(): MongoEloquentBuilder
    {
        return (new static())->newQuery();
    }

    /**
     * 显式指定数据库后发起查询。
     */
    public static function forDatabase(string $databaseName): MongoEloquentBuilder
    {
        return (new static())
            ->useDatabase($databaseName)
            ->newQuery();
    }

    /**
     * 绑定运行时数据库名，并做基础校验。
     */
    public function useDatabase(string $databaseName): static
    {
        $databaseName = trim($databaseName);
        if ($databaseName === '') {
            throw new RuntimeException(sprintf(
                'Model %s requires a non-empty runtime database name.',
                static::class
            ));
        }

        $this->runtimeDatabaseName = $databaseName;

        return $this;
    }

    /**
     * 获取连接时克隆基础连接，再切换到目标 database。
     * 这样可避免直接污染全局连接对象的 database 状态。
     */
    public function getConnection(): MongoConnection
    {
        $baseConnection = Db::connection($this->getConnectionName());

        if (! $baseConnection instanceof MongoConnection) {
            throw new RuntimeException(sprintf(
                'Connection "%s" is not a MongoDB connection.',
                $this->getConnectionName()
            ));
        }

        $databaseName = $this->resolveDatabaseName();

        /** @var MongoConnection $connection */
        $connection = clone $baseConnection;
        MongoConnectionDatabaseSwitcher::applyDatabase($connection, $databaseName);

        return $connection;
    }

    /**
     * 系统模型默认走 service 连接。
     * 子类如有需要可覆盖。
     */
    public function getConnectionName(): string
    {
        return 'service';
    }

    /**
     * 返回系统集合名，并强制保证已配置。
     */
    public function getTable(): string
    {
        $collection = trim($this->systemCollection);
        if ($collection === '') {
            throw new RuntimeException(sprintf(
                'Model %s must define a non-empty $systemCollection.',
                static::class
            ));
        }

        return $collection;
    }

    /**
     * 复制实例时保留运行时数据库名，确保查询链路一致。
     */
    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->runtimeDatabaseName = $this->runtimeDatabaseName;

        return $model;
    }

    /**
     * 解析最终数据库名：运行时优先，其次读取配置默认值。
     */
    protected function resolveDatabaseName(): string
    {
        $resolved = trim((string) ($this->runtimeDatabaseName ?? config('tenant.system_database', 'fitone')));
        if ($resolved === '') {
            throw new RuntimeException(sprintf(
                'Model %s requires a non-empty system database name.',
                static::class
            ));
        }

        return $resolved;
    }
}