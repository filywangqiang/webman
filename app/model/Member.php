<?php

namespace app\model;

class Member extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_member';

    protected $guarded = [];

    public function test2()
    {

    }
}
