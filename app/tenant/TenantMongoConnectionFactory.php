<?php

namespace app\tenant;

use MongoDB\Laravel\Connection as MongoConnection;
use RuntimeException;
use support\Db;
use Webman\Context;

/**
 * 解析（必要时克隆）出指向特定 database 的 Mongo Connection。
 *
 * 同一请求生命周期内，相同的 (connectionName, databaseName) 只会克隆一次，
 * 后续命中 Context 缓存。请求结束时 Webman\Context 自动清理。
 */
class TenantMongoConnectionFactory
{
    private const CACHE_KEY_PREFIX = 'tenant.mongo.connection:';

    public function make(TenantMongoTarget $target): MongoConnection
    {
        return $this->resolve($target->connectionName, $target->databaseName);
    }

    public function resolve(string $connectionName, string $databaseName): MongoConnection
    {
        $cacheKey = self::CACHE_KEY_PREFIX . $connectionName . '|' . $databaseName;

        $cached = Context::get($cacheKey);
        if ($cached instanceof MongoConnection) {
            return $cached;
        }

        $baseConnection = Db::connection($connectionName);

        if (!$baseConnection instanceof MongoConnection) {
            throw new RuntimeException(sprintf(
                'Connection "%s" is not a MongoDB connection.',
                $connectionName
            ));
        }

        /** @var MongoConnection $connection */
        $connection = clone $baseConnection;
        MongoConnectionDatabaseSwitcher::applyDatabase($connection, $databaseName);

        Context::set($cacheKey, $connection);

        return $connection;
    }
}
