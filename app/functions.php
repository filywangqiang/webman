<?php
/**
 * 全局公共函数入口。
 *
 * 这里的函数会通过 config/autoload.php 自动加载，
 * 所以在控制器、服务、命令、脚本等位置都可以直接调用。
 *
 * 当前主要暴露 MagicModel settings 的全局方法：
 * - getMagicModelSettings()
 * - setMagicModelSettings()
 */

use app\service\MagicModelSettingsService;

if (!function_exists('getMagicModelSettings')) {
    /**
     * 兼容 fitone-web-v2 旧调用方式的全局读取函数。
     *
     * 迁移旧代码时可以直接复用，减少改动面。
     */
    function getMagicModelSettings(
        string $modelName,
        int $clubId = 0,
        string|int|null $field = null,
        mixed $default = null
    ): mixed {
        return MagicModelSettingsService::getMagicModelSettings($modelName, $clubId, $field, $default);
    }
}

if (!function_exists('setMagicModelSettings')) {
    /**
     * 兼容 fitone-web-v2 旧调用方式的全局写入函数。
     */
    function setMagicModelSettings(string $modelName, array $data, int $clubId = 0): void
    {
        MagicModelSettingsService::setMagicModelSettings($modelName, $data, $clubId);
    }
}

if (!function_exists('getMagicModelMgr')) {
    /**
     * 获取mongo对象
     * @param string $modelName 模型名称
     * @param int $clubId 俱乐部Id，为0表示不分表
     * @return \app\tenant\TenantMongoCollection
     */
    function getMagicModelMgr(string $modelName, int $clubId = 0):\app\tenant\TenantMongoCollection
    {
        return \app\tenant\TenantMongo::magicModel($modelName, $clubId);
    }
}
