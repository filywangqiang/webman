<?php

$mongoDefinitions = require __DIR__ . '/mongo.php';

if (!$mongoDefinitions) {
    throw new RuntimeException('Mongo connections are not configured.');
}

$mongoPool = [
    'max_connections' => 5,
    'min_connections' => 1,
    'wait_timeout' => 3,
    'idle_timeout' => 60,
    'heartbeat_interval' => 50,
];

$mongoConnection = static function (string $name) use ($mongoDefinitions, $mongoPool): array {
    $definition = $mongoDefinitions[$name] ?? null;
    if (!$definition || empty($definition['dsn'])) {
        throw new RuntimeException(sprintf(
            'Mongo connection "%s" is not configured.',
            $name
        ));
    }

    return [
        'driver' => 'mongodb',
        'dsn' => $definition['dsn'],
        'database' => $definition['database'] ?? 'fitone',
        'prefix' => '',
        'options' => $definition['options'] ?? [],
        'pool' => $mongoPool,
    ];
};

return [
    'default' => 'mysql',
    'connections' => [
        'mysql' => [
            'driver'      => 'mysql',
            'host'        => '127.0.0.1',
            'port'        => '3306',
            'database'    => 'your_database',
            'username'    => 'your_username',
            'password'    => 'your_password',
            'charset'     => 'utf8mb4',
            'collation'   => 'utf8mb4_general_ci',
            'prefix'      => '',
            'strict'      => true,
            'engine'      => null,
            'options'   => [
                PDO::ATTR_EMULATE_PREPARES => false, // Must be false for Swoole and Swow drivers.
            ],
            'pool' => [
                'max_connections' => 5,
                'min_connections' => 1,
                'wait_timeout' => 3,
                'idle_timeout' => 60,
                'heartbeat_interval' => 50,
            ],
        ],
        'service' => $mongoConnection('service'),
        'default' => $mongoConnection('default'),
        'db_a' => $mongoConnection('db_a'),
        'db_b' => $mongoConnection('db_b'),
        'db_c' => $mongoConnection('db_c'),
        'db_d' => $mongoConnection('db_d'),
        'db_v1' => $mongoConnection('db_v1'),
    ],
];
