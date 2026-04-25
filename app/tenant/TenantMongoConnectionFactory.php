<?php

namespace app\tenant;

use MongoDB\Laravel\Connection as MongoConnection;
use RuntimeException;
use support\Db;

class TenantMongoConnectionFactory
{
    public function make(TenantMongoTarget $target): MongoConnection
    {
        $baseConnection = Db::connection($target->connectionName);

        if (!$baseConnection instanceof MongoConnection) {
            throw new RuntimeException(sprintf(
                'Connection "%s" is not a MongoDB connection.',
                $target->connectionName
            ));
        }

        /** @var MongoConnection $connection */
        $connection = clone $baseConnection;
        MongoConnectionDatabaseSwitcher::applyDatabase($connection, $target->databaseName);

        return $connection;
    }
}
