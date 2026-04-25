<?php

namespace app\tenant;

use MongoDB\Client;
use MongoDB\Laravel\Connection as MongoConnection;
use RuntimeException;

final class MongoConnectionDatabaseSwitcher
{
    public static function applyDatabase(MongoConnection $connection, string $databaseName): MongoConnection
    {
        $client = self::resolveClient($connection);

        $connection->setDatabase($client->getDatabase($databaseName));
        $connection->setDatabaseName($databaseName);

        return $connection;
    }

    private static function resolveClient(MongoConnection $connection): Client
    {
        if (method_exists($connection, 'getMongoClient')) {
            $client = $connection->getMongoClient();
            if ($client instanceof Client) {
                return $client;
            }
        }

        throw new RuntimeException(sprintf(
            'Connection %s does not expose a MongoDB client.',
            $connection::class
        ));
    }
}
