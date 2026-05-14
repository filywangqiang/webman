<?php

namespace app\model;

use MongoDB\Laravel\Relations\BelongsTo;

class Record extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_record';

    protected $guarded = [];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'memberId', 'id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class, 'cardId', 'id');
    }
}
