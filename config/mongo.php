<?php

$env = static function (string $key, mixed $default = null): mixed {
    $value = getenv($key);

    return $value === false || $value === '' ? $default : $value;
};

$envInt = static function (string $key, int $default) use ($env): int {
    $value = $env($key);

    return is_numeric($value) ? (int) $value : $default;
};

$normalizeMongoDsn = static function (string $dsn): string {
    $dsn = trim($dsn);
    if ($dsn === '') {
        return '';
    }
    if (!preg_match('#^mongodb(\+srv)?://#i', $dsn)) {
        return 'mongodb://' . $dsn;
    }

    return $dsn;
};

$mongoClientOptions = [
    'maxPoolSize' => $envInt('MONGO_MAX_POOL_SIZE', 10),
    'minPoolSize' => $envInt('MONGO_MIN_POOL_SIZE', 0),
    'maxIdleTimeMS' => $envInt('MONGO_MAX_IDLE_TIME_MS', 60000),
    'serverSelectionTimeoutMS' => $envInt('MONGO_SERVER_SELECTION_TIMEOUT_MS', 3000),
    'connectTimeoutMS' => $envInt('MONGO_CONNECT_TIMEOUT_MS', 3000),
    'socketTimeoutMS' => $envInt('MONGO_SOCKET_TIMEOUT_MS', 10000),
];

$mongoConnection = static function (
    string $prefix,
    array $sharedOptions
) use ($env, $normalizeMongoDsn): array {
    return [
        'dsn' => $normalizeMongoDsn((string) $env($prefix . '_DSN', '')),
        'database' => (string) $env($prefix . '_DATABASE', 'fitone'),
        'options' => $sharedOptions,
    ];
};

return [
    'service' => $mongoConnection('MONGO_SERVICE', $mongoClientOptions),
    'default' => $mongoConnection('MONGO_DEFAULT', $mongoClientOptions),
    'db_a' => $mongoConnection('MONGO_DB_A', $mongoClientOptions),
    'db_b' => $mongoConnection('MONGO_DB_B', $mongoClientOptions),
    'db_c' => $mongoConnection('MONGO_DB_C', $mongoClientOptions),
    'db_d' => $mongoConnection('MONGO_DB_D', $mongoClientOptions),
    'db_v1' => $mongoConnection('MONGO_DB_V1', $mongoClientOptions),
];
