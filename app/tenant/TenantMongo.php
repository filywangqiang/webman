<?php

namespace app\tenant;

use InvalidArgumentException;

class TenantMongo
{
    public static function magicModel(string $modelName, int $clubId): TenantMongoCollection
    {
        $modelName = trim($modelName);
        if ($modelName === '') {
            throw new InvalidArgumentException('modelName cannot be empty.');
        }

        $prefix = (string) config('tenant.magic_model_prefix', 'mg_');

        return static::collection($prefix . $modelName, $clubId);
    }

    public static function collection(string $baseCollection, int $clubId): TenantMongoCollection
    {
        $target = (new SplitClubMongoResolver())->resolve($clubId, $baseCollection);
        $connection = (new TenantMongoConnectionFactory())->make($target);

        return new TenantMongoCollection($baseCollection, $target, $connection);
    }
}