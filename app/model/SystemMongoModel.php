<?php

namespace app\model;

use app\tenant\MongoConnectionDatabaseSwitcher;
use MongoDB\Laravel\Connection as MongoConnection;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;
use RuntimeException;
use support\Db;
use support\MongoModel;

abstract class SystemMongoModel extends MongoModel
{
    protected string $systemCollection = '';

    protected ?string $runtimeDatabaseName = null;

    public $timestamps = false;

    protected $guarded = [];

    public static function query(): MongoEloquentBuilder
    {
        return (new static())->newQuery();
    }

    public static function forDatabase(string $databaseName): MongoEloquentBuilder
    {
        return (new static())
            ->useDatabase($databaseName)
            ->newQuery();
    }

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

    public function getConnectionName(): string
    {
        return 'service';
    }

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

    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->runtimeDatabaseName = $this->runtimeDatabaseName;

        return $model;
    }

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