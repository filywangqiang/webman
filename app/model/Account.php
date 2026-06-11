<?php
namespace app\model;

use app\model\SystemMongoModel;
use MongoDB\Laravel\Relations\BelongsTo;

/**
 * 账号集合模型（系统库）。
 *
 * 说明：
 * - 集合固定为 mg_account；
 * - 默认数据库名直接指定为 account，可按需通过 forDatabase()/useDatabase() 覆盖。
 */
class Account extends SystemMongoModel
{
    protected string $systemCollection = 'mg_account';

    protected ?string $runtimeDatabaseName = 'account';

    protected $fillable = ['id', 'nickname', 'phone', 'clubId'];

    protected $hidden = ['_fulltext'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'userId', 'id');
    }
}