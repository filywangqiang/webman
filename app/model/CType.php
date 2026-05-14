<?php

namespace app\model;

use MongoDB\Laravel\Relations\HasMany;

class CType extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_cType';

    protected $guarded = [];

    public function card(): HasMany
    {
        return $this->hasMany(Card::class, 'cType', 'id');
    }
}
