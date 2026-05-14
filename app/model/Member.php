<?php

namespace app\model;

use MongoDB\Laravel\Relations\HasOne;
use MongoDB\Laravel\Relations\HasMany;

/**
 * 会员集合模型（租户库）。
 *
 * 实际落库位置由 TenantMongoModel 按 clubId 动态解析：
 * - 连接：租户目标连接
 * - 集合：由基础集合名 mg_member 派生
 */
class Member extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_member';

    protected $guarded = [];

    public function account(): HasOne
    {
        return $this->hasOne(Account::class, 'id', 'userId');
    }

    public function card(): HasMany
    {
        return $this->hasMany(Card::class, 'memberId', 'id');
    }
}
