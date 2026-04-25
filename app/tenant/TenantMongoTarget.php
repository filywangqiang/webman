<?php

namespace app\tenant;

final class TenantMongoTarget
{
    public function __construct(
        public readonly int $clubId,
        public readonly string $connectionName,
        public readonly string $databaseName,
        public readonly string $collectionName,
    ) {
    }

    public function toArray(): array
    {
        return [
            'clubId' => $this->clubId,
            'connectionName' => $this->connectionName,
            'databaseName' => $this->databaseName,
            'collectionName' => $this->collectionName,
        ];
    }
}
