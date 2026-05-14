<?php

namespace app\model;

use MongoDB\Laravel\Relations\BelongsTo;
use MongoDB\Laravel\Relations\HasMany;

class Card extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_card';

    protected $guarded = [];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'memberId', 'id');
    }

    public function record(): HasMany
    {
        return $this->hasMany(Record::class, 'cardId', 'id');
    }

    public function cardType(): BelongsTo
    {
        return $this->belongsTo(CType::class, 'cType', 'id');
    }
}
