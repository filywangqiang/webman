<?php

namespace app\model;

use app\tenant\TenantMongoTarget;

/**
 * 运行时动态租户模型。
 *
 * 作用：
 * - 服务层有时只知道基础集合名，不一定提前定义了显式模型类
 * - TenantMongo::magicModel() 就通过这个模型把“基础集合名 + 目标租户”临时绑定成 Eloquent Builder
 */
class DynamicTenantMongoModel extends TenantMongoModel
{
    public function useDynamicCollection(string $baseCollection, TenantMongoTarget $target): static
    {
        return $this->bindTenantTarget($target, $baseCollection);
    }
}
