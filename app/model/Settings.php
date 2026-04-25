<?php

namespace app\model;

/**
 * 系统级 settings 集合模型。
 *
 * 用途：
 * - 处理 clubId = 0 的公共配置读取/写入
 * - 与租户库里的 mg_settings 做职责区分
 *
 * 说明：
 * - SystemMongoModel 会自动走 service 连接
 * - 默认库名来自 tenant.system_database 配置
 */
class Settings extends SystemMongoModel
{
    protected string $systemCollection = 'settings';
}
