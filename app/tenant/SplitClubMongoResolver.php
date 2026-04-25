<?php

namespace app\tenant;

use InvalidArgumentException;
use RuntimeException;
use app\tenant\exception\UnsupportedTenantShardException;

class SplitClubMongoResolver
{
    public function resolve(int $clubId, string $baseCollection): TenantMongoTarget
    {
        if ($clubId <= 0) {
            throw new InvalidArgumentException('clubId must be a positive integer.');
        }

        $baseCollection = trim($baseCollection);
        if ($baseCollection === '') {
            throw new InvalidArgumentException('Base collection name cannot be empty.');
        }

        $connectionName = $this->resolveConnectionName($clubId);
        if ($connectionName === 'independent') {
            throw new UnsupportedTenantShardException(sprintf(
                'Tenant shard "independent" is not supported in phase 1 for clubId %d.',
                $clubId
            ));
        }

        return new TenantMongoTarget(
            $clubId,
            $connectionName,
            $this->resolveDatabaseName($clubId),
            $this->resolveCollectionName($clubId, $baseCollection),
        );
    }

    private function resolveConnectionName(int $clubId): string
    {
        $ranges = config('tenant.split_club_db', []);
        if (!$ranges) {
            throw new RuntimeException('tenant.split_club_db is not configured.');
        }

        foreach ($ranges as $range => $connectionName) {
            [$start, $end] = $this->parseRange($range);
            if ($clubId >= $start && $clubId <= $end) {
                return (string)$connectionName;
            }
        }

        throw new RuntimeException(sprintf('No tenant shard mapping matched clubId %d.', $clubId));
    }

    private function resolveDatabaseName(int $clubId): string
    {
        $bucketSize = (int)config('tenant.bucket_size', 1000);
        if ($bucketSize <= 0) {
            throw new RuntimeException('tenant.bucket_size must be greater than 0.');
        }

        $databasePrefix = (string)config('tenant.database_prefix', 'fitoneClub');
        $bucket = intdiv($clubId - 1, $bucketSize) + 1;

        return $databasePrefix . $bucket;
    }

    private function resolveCollectionName(int $clubId, string $baseCollection): string
    {
        $pattern = (string)config('tenant.collection_pattern', 'c{clubId}_{collection}');

        return strtr($pattern, [
            '{clubId}' => (string)$clubId,
            '{collection}' => $baseCollection,
        ]);
    }

    private function parseRange(string $range): array
    {
        $parts = array_map('trim', explode('-', $range, 2));
        if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            throw new RuntimeException(sprintf('Invalid tenant shard range "%s".', $range));
        }

        return [(int)$parts[0], (int)$parts[1]];
    }
}
