# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 项目概览

基于 Webman（Workerman）的 HTTP 服务框架，PHP 8.1+。核心业务是 **MongoDB 多租户**：每个 `clubId` 会按规则分片到不同的连接 / 数据库 / 集合。详细规则见 `README.md`（这是多租户的权威文档，动 `app/model/`、`app/tenant/` 或任何走 Mongo 的代码之前先读它）。

## 常用命令

```bash
# 启动 / 停止 / 重载 HTTP 服务（入口：start.php → Workerman 事件循环，监听 0.0.0.0:8787）
php start.php start          # 前台运行
php start.php start -d       # 守护进程
php start.php stop
php start.php reload
php start.php status

# Webman CLI（自动注册 app/command/* 以及 plugin 命令）
php webman <command>
php webman tenant:resolve <clubId> [collection]   # 调试租户分片解析

# Composer
composer install
composer setup-webman        # 执行 support\Setup::run

# Docker（compose 构建 Dockerfile、挂载仓库、暴露 8787，附带一个 redis 容器）
docker compose up -d
docker compose logs -f webman
```

项目暂未配置正式测试套件。

## 架构

### 租户感知的 Mongo（核心抽象）

- `config/tenant.php` 定义分片范围：`clubId` → 连接名（`db_a`/`db_b`/`db_c`/`db_d`/`db_v1`/`service`）、数据库名（`fitoneClub{bucket}`，bucket = `ceil(clubId/1000)`）、集合名（`c{clubId}_{baseCollection}`）。
- `config/mongo.php` 通过 `.env` 里的 `MONGO_*_DSN` 声明每个连接的原始 DSN；`config/database.php` 再把它们以 `driver=mongodb` 的形式导出为 Laravel 风格的连接。**新增分片需要同时改这三处。**
- `app/tenant/TenantContext.php` 用 `Webman\Context` 持有当前请求的 `clubId`（协程安全）。`clubId == 0` 表示**系统 / 不分表**，`clubId > 0` 表示**租户 / 分表**。
- `app/tenant/SplitClubMongoResolver.php` 负责把 `clubId + 基础集合名` 解析成 `TenantMongoTarget(connection, database, collection)`。
- `app/middleware/ResolveClubTenantMiddleware.php` 从路由参数读取 `clubId`，并用 `TenantContext::runWithClub()` 包裹后续处理。

### 模型基类——选对父类

这是最重要的规则（`README.md` §3–§5、§15 有详细说明）：

- **`app/model/TenantMongoModel.php`** —— 分表集合。子类定义 `protected string $tenantCollection = 'mg_xxx';`（基础集合名）。`Model::query()` 要求当前 `TenantContext` 有正数 `clubId`，最终落到 `c{clubId}_{base}` 集合。跨租户查询用 `Model::forClub($id)`，不会污染当前上下文。
- **`app/model/SystemMongoModel.php`** —— 不分表集合。子类定义 `protected string $systemCollection = 'xxx';`。固定走 `service` 连接和 `tenant.system_database`（默认 `fitone`）。临时切库（集合名不变）用 `Model::forDatabase($name)`。
- 两个基类都基于 Laravel/Mongo 的 Eloquent Builder。根级 `id` 默认映射到 Mongo `_id`；如果集合还有历史业务主键字段，按其真实字段名查询，不要混用 `id`。
- 默认 `$timestamps = false`、`$guarded = []`，没有特别理由不要改。

### 路由与依赖注入

- 路由是**注解驱动**的，使用 `support\annotation\route\*`（`#[RouteGroup]`、`#[Get]`、`#[Post]`）。`config/route.php` 基本是空的或注释掉的；如果控制器已经用注解声明了路由，不要在这里重复声明。
- 控制器分布在 `app/controller/`（前台）和 `app/admin/controller/`（后台）。后缀为 `Controller`（`config/app.php → controller_suffix`）。`controller_reuse` 是 **false**，每个请求都会新建控制器实例。
- 依赖注入用 `php-di`，开启了自动装配 + 注解（`config/container.php`）。注入服务时在属性上加 `#[DI\Attribute\Inject]`。
- 鉴权用 `tinywan/jwt`（`config/plugin/tinywan/jwt/app.php`）。该文件里的 `user_model` 回调走 `User::query()`。`JwtToken::getCurrentId()` 返回当前 uid。`app/middleware/AuthorizationMiddleware.php` 已存在但**没有在 `config/middleware.php` 里注册**。

### 其他需要注意的点

- `config/server.php` + `config/process.php` 配置 Workerman HTTP worker（Swoole 事件循环、`cpu_count()*4` 个 worker、端口 8787）。生产重启会杀掉所有 worker——不要依赖进程内长期内存状态。
- Redis 配置在 `config/redis.php`，host 是 `redis`（对应 docker-compose 服务名）。`support\Redis` 在服务层直接使用（例如 `UserService::userInfo()` 把用户 JSON 缓存 7 天）。
- 参数校验：`webman/validation`，在控制器方法上使用 `#[Validate(validator: SomeValidator::class)]`；校验器放在 `app/validation/`。
- `app/process/Monitor.php` 在本地开发时监听 PHP/HTML/.env 改动并热重载（仅 Linux）。

## 项目约定

- **Git 提交信息**严格遵循 `.cursorrules`：`<Type>(<中文 scope>): <中文 subject>`，空一行，再用 `- ` 列出每个文件的主要变更（中文）。类型首字母大写：`Feat`/`Fix`/`Docs`/`Style`/`Refactor`/`Test`/`Chore`/`Perf`/`Ci`/`Revert`。主题和正文用中文，只有类型保持英文。不要写小写类型、不要省略项目符号。
- 项目是双语的——本仓库的注释和文档以中文为主；新增注释时跟随所在文件的语言风格。
- 业务代码里**绝不**硬编码连接名（`db_d`）、库名（`fitoneClub3`）、最终集合名（`c2422_mg_member`）。统一通过模型或 `SplitClubMongoResolver` 走，让租户配置保持唯一来源。
