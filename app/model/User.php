<?php

namespace app\model;

/**
 * 系统用户集合模型（系统库）。
 *
 * 说明：
 * - 集合固定为 user；
 * - 默认数据库名为 fitonePanel，可在运行时覆盖。
 */
class User extends SystemMongoModel
{
    protected string $systemCollection = 'user';

    protected ?string $runtimeDatabaseName = 'fitonePanel';

    protected $fillable = ['id', 'username', 'password', 'salt'];

    protected $hidden = ['password', 'salt'];
}