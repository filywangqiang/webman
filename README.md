# Webman Mongo 多租户开发手册

## 安装步骤
```shell
docker login --username=lf_winter@aliyun.com registry.cn-hangzhou.aliyuncs.com
#密码 huawenit.com.520

docker-compose up -d 

cp .env.example .env
```
## 1. 文档目标

这份文档是给刚接手当前 `webman` 项目的同学看的。

看完后，你应该能快速掌握下面这些事：

1. 什么叫“分表”，什么叫“不分表”
2. 新建 Mongo 模型时，应该继承哪个基类
3. 当前租户下如何做增删改查
4. 跨租户时如何查询和写入
5. 为什么现在分表和不分表都会把 `id` 当成业务字段 `id`
6. 什么时候该用 `TenantContext::runWithClub()`

---

## 2. 术语约定

后续项目里统一用这两个词：

### 2.1 分表

`分表` 表示 `clubId > 0`。

它的含义是：

1. 这是一份租户数据
2. Mongo 会按 `clubId` 自动切连接
3. Mongo 会按 `clubId` 自动切数据库
4. Mongo 会按 `clubId` 自动切最终集合名

例如：

- `clubId = 2422`
- 基础集合名是 `mg_member`
- 最终会落到类似 `db_d / fitoneClub3 / c2422_mg_member`

### 2.2 不分表

`不分表` 表示 `clubId = 0`。

它的含义是：

1. 这是一份系统级数据
2. 固定走 `service` 连接
3. 固定走 `fitone` 数据库
4. 集合名就是原始集合名，不会再拼 `c{clubId}_...`

例如：

- `club`
- `third_auth_info`
- `account`

这些都应该理解成“不分表”集合。

---

## 3. 一句话记住模型继承规则

这是最重要的规则，先记住：

1. `不分表` 模型，继承 [`SystemMongoModel.php`](/E:/code/webman/app/model/SystemMongoModel.php)
2. `分表` 模型，继承 [`TenantMongoModel.php`](/E:/code/webman/app/model/TenantMongoModel.php)

也可以直接记成：

- 系统集合，用 `SystemMongoModel`
- 租户集合，用 `TenantMongoModel`

---

## 4. 两种模型的区别

## 4.1 `TenantMongoModel`

文件：[`TenantMongoModel.php`](/E:/code/webman/app/model/TenantMongoModel.php)

它用于“分表”集合。

特点：

1. 依赖当前请求上下文里的 `clubId`
2. 只接受正数 `clubId`
3. 自动按 `clubId` 切连接、切库、切集合
4. 返回的是 `laravel/mongodb` 的 Eloquent Builder
5. 根级 `id` 是普通业务字段，`_id` 才是 Mongo 主键，两者没有别名关系
6. `get()` 返回 Eloquent Collection，`first()` 返回 Model 或 `null`
7. 可以继续使用 `save()` / `create()` / `update()` 等默认 Eloquent 持久化方法

你需要在子类里定义：

```php
protected string $tenantCollection = 'mg_member';
```

示例：

```php
<?php

namespace app\model;

class Member extends TenantMongoModel
{
    protected string $tenantCollection = 'mg_member';

    protected $guarded = [];
}
```

## 4.2 `SystemMongoModel`

文件：[`SystemMongoModel.php`](/E:/code/webman/app/model/SystemMongoModel.php)

它用于“不分表”集合。

特点：

1. 不依赖 `TenantContext`
2. 固定走 `service + fitone`
3. 集合名就是你定义的原始集合名
4. 返回的是 `laravel/mongodb` 的 Eloquent Builder
5. 根级 `id` 是普通业务字段，`_id` 才是 Mongo 主键，两者没有别名关系

你需要在子类里定义：

```php
protected string $systemCollection = 'club';
```

示例：

```php
<?php

namespace app\model;

class Club extends SystemMongoModel
{
    protected string $systemCollection = 'club';
}
```

再例如：

```php
<?php

namespace app\model;

class ThirdAuthInfo extends SystemMongoModel
{
    protected string $systemCollection = 'third_auth_info';
}
```

---

## 5. 为什么统一使用 `laravel/mongodb` 的 Eloquent Builder

当前项目已经把 Mongo 访问统一收口到 `laravel/mongodb`（4.9）的 Eloquent Builder。

这样做的好处是：

1. 可以直接使用标准的 Model / Builder / Collection 能力
2. 不再需要单独维护一套自定义查询器心智
3. 动态租户和系统库都能用同一套查询与持久化方式

所以当前项目的处理方式是：

1. `分表` 数据走 `TenantMongoModel + Eloquent Builder`
2. `不分表` 数据走 `SystemMongoModel + Eloquent Builder`

其中：

1. `分表` 仍然保留了租户切连接、切库、切集合的能力
2. `不分表` 仍然固定走 `service + fitone`

### 关于 `id` 字段

`laravel/mongodb` 4.9 的 `primaryKey` 默认是 `_id`，**不会**把根级 `id` 自动别名到 `_id`。所以：

1. `where('id', 123)` 查的就是文档里普通的 `id` 字段，**不是** `_id`
2. `where('_id', $objectId)` 才是查 Mongo 主键
3. 业务侧的整数主键直接用 `id` 字段查询即可，不需要绕开

示例：

```php
// 当前租户：按业务主键 id 查
Member::query()->where('id', 123)->first();

// 指定租户：按业务主键 id 查
Member::forClub(2422)->where('id', 123)->first();

// 系统库集合：按业务主键 id 查
Club::query()->where('id', 2422)->first();

// 多个业务 id
Member::forClub(2422)->whereIn('id', [123, 456])->get();
```

这也是为什么现在 [`Club.php`](/E:/code/webman/app/model/Club.php) 和 [`ThirdAuthInfo.php`](/E:/code/webman/app/model/ThirdAuthInfo.php) 都是 `SystemMongoModel`，而 [`Member.php`](/E:/code/webman/app/model/Member.php) 和 [`VipUser.php`](/E:/code/webman/app/model/VipUser.php) 则是 `TenantMongoModel`。

---

## 6. 分表的自动切库规则

文件：[`tenant.php`](/E:/code/webman/config/tenant.php)

当前核心配置：

```php
return [
    'route_param' => 'clubId',
    'magic_model_prefix' => 'mg_',
    'bucket_size' => 1000,
    'database_prefix' => 'fitoneClub',
    'collection_pattern' => 'c{clubId}_{collection}',
    'system_database' => 'fitone',
    'split_club_db' => [
        '0-0' => 'service',
        '1-1500' => 'db_a',
        '1501-1700' => 'db_b',
        '1701-2200' => 'db_c',
        '2201-4000' => 'db_d',
        '1001001-1001200' => 'db_v1',
        '5001001-5900000' => 'independent',
    ],
];
```

翻译成业务语言就是：

1. 路由参数名固定叫 `clubId`
2. `clubId` 会先决定走哪个连接名
3. 数据库名固定是 `fitoneClub` + `ceil(clubId / 1000)`
4. 最终集合名固定是 `c{clubId}_{基础集合名}`

例如：

| clubId | 连接名 | 数据库名 | 基础集合名 | 最终集合名 |
| --- | --- | --- | --- | --- |
| `1` | `db_a` | `fitoneClub1` | `mg_member` | `c1_mg_member` |
| `1501` | `db_b` | `fitoneClub2` | `mg_member` | `c1501_mg_member` |
| `1734` | `db_c` | `fitoneClub2` | `mg_member` | `c1734_mg_member` |
| `2422` | `db_d` | `fitoneClub3` | `mg_member` | `c2422_mg_member` |

---

## 7. 请求上下文和 `clubId`

文件：[`TenantContext.php`](/E:/code/webman/app/tenant/TenantContext.php)

这里统一管理“当前请求的租户上下文”。

关键规则：

1. `clubId = 0` 表示不分表系统上下文
2. `clubId > 0` 表示分表租户上下文
3. `TenantContext::clubId()` 返回当前上下文值，默认缺省时也会返回 `0`
4. `TenantContext::requireTenantClubId()` 只允许返回正数；如果当前是 `0`，会抛异常

所以：

- 不分表代码可以接受上下文是 `0`
- 分表模型必须要求 `clubId > 0`

这也是为什么 `TenantMongoModel` 里走的是 `requireTenantClubId()`。

---

## 8. 分表模型怎么写

假设你现在要新增一个分表模型 `Coach`。

示例：

```php
<?php

namespace app\model;

class Coach extends TenantMongoModel
{
    // 这里写的是基础集合名，不是最终集合名
    // 最终会被解析成 c{clubId}_mg_coach
    protected string $tenantCollection = 'mg_coach';

    protected $guarded = [];
}
```

这里要特别注意：

1. `tenantCollection` 写的是基础集合名
2. 不要自己写 `c2422_mg_coach`
3. 不要自己写 `fitoneClub3`
4. 不要自己写 `db_d`

这些都应该由系统自动解析。

---

## 9. 不分表模型怎么写

假设你现在要新增一个不分表系统集合模型 `Account`。

示例：

```php
<?php

namespace app\model;

class Account extends SystemMongoModel
{
    protected string $systemCollection = 'account';
}
```

这里和分表模型的区别是：

1. 不定义 `tenantCollection`
2. 改定义 `systemCollection`
3. 不依赖当前路由里有没有 `clubId`
4. 永远查的是 `service + fitone + account`

---

## 10. 分表的常用 CRUD

下面所有示例都默认你已经在 `/clubs/{clubId}` 路由组下，并且经过了租户中间件。

也就是说，当前请求已经带了一个正数 `clubId`。

请注意：`分表` 现在已经回到标准 Eloquent 风格。

也就是说：

1. `get()` 返回的是 Eloquent Collection
2. `first()` 返回的是单个 Model 或 `null`
3. 既可以使用 `save()` / `create()`，也可以继续使用查询构建器的 `insert()` / `update()` / `delete()`

## 10.1 当前租户查询

```php
use app\model\Member;

$rows = Member::query()
    ->where('status', 1)
    ->orderBy('id', 'desc')
    ->limit(20)
    ->get();
```

## 10.2 当前租户查单条

```php
use app\model\Member;

$member = Member::query()
    ->where('id', 10001)
    ->first();
```

## 10.3 当前租户统计

```php
use app\model\Member;

$count = Member::query()
    ->where('status', 1)
    ->count();
```

## 10.4 当前租户新增

```php
use app\model\Member;

Member::query()->insert([
    'id' => 10001,
    'realname' => '张三',
    'phone' => '13800138000',
    'status' => 1,
    'createdAt' => time(),
    'updatedAt' => time(),
]);
```

## 10.5 当前租户更新

```php
use app\model\Member;

Member::query()
    ->where('id', 10001)
    ->update([
        'realname' => '张三（已更新）',
        'updatedAt' => time(),
    ]);
```

## 10.6 当前租户批量更新

```php
use app\model\Member;

Member::query()
    ->where('status', 0)
    ->update([
        'status' => 1,
        'updatedAt' => time(),
    ]);
```

## 10.7 当前租户删除

```php
use app\model\Member;

Member::query()
    ->where('id', 10001)
    ->delete();
```

---

## 11. 不分表的常用 CRUD

不分表现在走的是 `laravel/mongodb` 的 Eloquent Builder。

请注意：**它现在是标准 Eloquent Model / Builder 风格。**

也就是说：

1. `get()` 返回的是 Eloquent Collection
2. `first()` 返回的是单个 Model 或 `null`
3. 可以直接使用 `save()`
4. 更新和删除可以使用 `update()` / `delete()`，也可以用模型实例持久化

## 11.1 不分表查询列表

```php
use app\model\Club;

$rows = Club::query()
    ->where('type', 1)
    ->orderBy('insertTime', 'desc')
    ->limit(20)
    ->get(['id', 'name', 'authCode', 'type']);
```

## 11.2 不分表查询单条

```php
use app\model\Club;

$club = Club::query()
    ->where('id', 2422)
    ->first(['id', 'name', 'authCode']);
```

## 11.3 不分表按数组条件查询

```php
use app\model\Club;

$rows = Club::query()
    ->whereRaw('amount', ['$lt' => 0])
    ->whereRaw('expireTime', ['$gte' => time()])
    ->get(['id', 'name', 'amount', 'expireTime']);
```

## 11.4 不分表正则查询

```php
use app\model\Club;

$rows = Club::query()
    ->whereRegex('name', '上海')
    ->limit(20)
    ->get(['id', 'name']);
```

## 11.5 不分表 pluck

```php
use app\model\ThirdAuthInfo;

$clubIds = ThirdAuthInfo::query()
    ->where('type', 'mini')
    ->pluck('clubId');
```

## 11.6 不分表新增

```php
use app\model\Club;

$club = Club::query()->create([
    'id' => 900001,
    'name' => '测试门店',
    'authCode' => 'test900001',
    'type' => 1,
    'insertTime' => time(),
]);
```

说明：

1. 如果你自己传了业务字段 `id`，返回优先就是这个 `id`
2. 如果你没传业务字段 `id`，才会退回 Mongo 插入结果

## 11.7 不分表更新

```php
use app\model\Club;

$affected = Club::query()
    ->where('id', 900001)
    ->update([
        'name' => '测试门店（已更新）',
        'updateTime' => time(),
    ]);
```

## 11.8 不分表删除

```php
use app\model\Club;

$deleted = Club::query()
    ->where('id', 900001)
    ->delete();
```

## 11.9 不分表时指定数据库

默认情况下，不分表模型会走 `service + fitone`。

如果你要临时查别的数据库，但集合名不变，可以用新加的 `forDatabase()`：

```php
use app\model\Club;

$rows = Club::forDatabase('fitone_archive')
    ->where('id', 2422)
    ->get(['id', 'name', 'authCode']);
```

再例如：

```php
use app\model\ThirdAuthInfo;

$clubIds = ThirdAuthInfo::forDatabase('fitone_backup')
    ->where('type', 'mini')
    ->pluck('clubId');
```

这里要注意两点：

1. `forDatabase()` 只影响数据库名，不影响集合名
2. 它只适用于不分表模型，也就是 `SystemMongoModel`

---

## 12. 跨租户怎么查分表数据

## 12.1 推荐写法一：`Model::forClub($clubId)`

如果你已经有明确模型类，优先这样写：

```php
use app\model\Member;

$rows = Member::forClub(1734)
    ->query()
    ->where('status', 1)
    ->limit(20)
    ->get();
```

特点：

1. 明确指定目标租户
2. 不污染当前请求上下文
3. 更适合正常业务代码

## 12.2 推荐写法二：`TenantMongo::magicModel($modelName, $clubId)`

如果你想保留更接近 `fitone` 的调用心智，可以这样：

```php
use app\tenant\TenantMongo;

$rows = TenantMongo::magicModel('member', 1734)
    ->query()
    ->where('status', 1)
    ->limit(20)
    ->get();
```

这里的 `member` 会自动补成 `mg_member`。

## 12.3 跨租户新增

```php
use app\model\Member;

Member::forClub(1734)
    ->query()
    ->insert([
        'id' => 20001,
        'realname' => '跨租户新增示例',
        'phone' => '13700137000',
        'status' => 1,
        'createdAt' => time(),
        'updatedAt' => time(),
    ]);
```

## 12.4 跨租户更新

```php
use app\model\Member;

Member::forClub(1734)
    ->query()
    ->where('id', 20001)
    ->update([
        'realname' => '跨租户更新后的名字',
        'updatedAt' => time(),
    ]);
```

## 12.5 跨租户删除

```php
use app\model\Member;

Member::forClub(1734)
    ->query()
    ->where('id', 20001)
    ->delete();
```

---

## 13. `runWithClub()` 什么时候用

很多人一开始会误以为：只要跨租户，就一定要写闭包。

其实不是。

## 13.1 不需要闭包的场景

如果你只是想显式查另一个租户，下面两种都不需要闭包：

```php
Member::forClub(1734)->query()->get();

TenantMongo::magicModel('member', 1734)->query()->get();
```

因为这两种写法本质上都是：

1. 明确指定目标 `clubId`
2. 构造一个绑定到目标租户的查询对象
3. 不改动当前上下文

## 13.2 需要闭包的场景

只有在你要复用一整段“默认依赖当前上下文租户”的旧代码时，才推荐 `runWithClub()`。

例如：

```php
use app\model\Member;
use app\tenant\TenantContext;

$rows = TenantContext::runWithClub(1734, function () {
    return Member::query()
        ->where('status', 1)
        ->limit(20)
        ->get();
});
```

它适合：

1. 复用旧 service
2. 复用旧 model 查询逻辑
3. 复用内部大量写死 `Model::query()` 的代码

---

## 14. 当前项目里的现成示例

### 14.1 分表示例接口

文件：[`route.php`](/E:/code/webman/config/route.php)

当前已有：

```text
GET /clubs/{clubId}/tenant-demo
GET /clubs/{clubId}/member
GET /clubs/{clubId}/member/cross/{targetClubId}
```

适合学习：

1. 当前租户查询
2. 跨租户查询
3. 分片解析结果

### 14.2 不分表示例接口

文件：[`ClubController.php`](/E:/code/webman/app/admin/controller/ClubController.php)

当前 `/admin/club/getList` 已经改成不分表写法，适合参考：

1. `Club::query()` 的系统集合查询
2. `ThirdAuthInfo::query()->pluck('clubId')`
3. 不分表下 `id` 继续按业务字段语义工作

---

## 15. 新人最容易踩的坑

## 15.1 把不分表模型写成了 `TenantMongoModel`

这是最常见的错误。

后果：

1. 会依赖正数 `clubId`
2. 没有 `clubId` 时会报错
3. 还可能错误落到 `c{clubId}_...` 集合

像 `club`、`third_auth_info`、`account` 这类系统集合，都应该是 `SystemMongoModel`。

## 15.2 把分表模型写成了 `SystemMongoModel`

这样会导致：

1. 永远只查 `service + fitone`
2. 根本不会切租户
3. 查询结果看起来能出来，但数据全错

## 15.3 在业务代码里手写连接名、库名、集合名

不要这样写：

```php
'db_d'
'fitoneClub3'
'c2422_mg_member'
```

这些都不应该散落在业务层。

分表请交给 resolver 和模型自动处理。

## 15.4 `SystemMongoModel` 现在支持 `save()`

当前支持。

`SystemMongoModel` 现在直接返回 `laravel/mongodb` 的 Eloquent Builder，也会产出正常的 Model 实体。

所以不分表既可以这样写：

```php
$club = new Club();
$club->name = '测试门店';
$club->save();
```

也可以这样写：

```php
Club::query()->where('id', 1)->update([
    'name' => '测试门店（已更新）',
]);
```

## 15.5 分表和不分表的 `id` 语义

当前项目里要这样理解：

1. `laravel/mongodb` 4.9 的 `primaryKey` 是 `_id`，**不会**把 `id` 自动别名到 `_id`
2. `where('id', 123)` 查的就是文档里普通的 `id` 字段
3. `where('_id', $objectId)` 才是查 Mongo 主键
4. 不分表走的是 `SystemMongoModel + Eloquent Builder`
5. 分表走的是 `TenantMongoModel + Eloquent Builder`

所以后续项目里可以统一记住一句话：

`id` 就是业务字段 `id`，和 Mongo 的 `_id` 没有别名关系。

## 15.6 分表模型现在也可以使用 `save()` / `create()`

分表模型现在同样走 `laravel/mongodb` 默认的 Eloquent 持久化语义。

这意味着下面这些写法都可以继续使用：

```php
$member = new Member();
$member->realname = '张三';
$member->save();

Member::create([...]);
Member::firstOrCreate([...]);
Member::updateOrCreate([...]);
```

当然，查询构建器风格也仍然可用：

```php
Member::query()->where('id', '...')->update([
    'realname' => '张三（已更新）',
]);

Member::query()->where('id', '...')->delete();
```

如果你要跨租户，也一样：

```php
Member::forClub(1734)
    ->query()
    ->where('id', 10001)
    ->first();
```

---

## 16. 建议的开发顺序

如果你是刚接手这个项目，建议按这个顺序上手：

1. 先理解“分表 / 不分表”两个术语
2. 先分清应该继承 `SystemMongoModel` 还是 `TenantMongoModel`
3. 先学会当前租户下的分表 CRUD
4. 再学跨租户查询
5. 再学不分表系统集合查询
6. 最后再去理解 `runWithClub()`

---

## 17. 最后用三句话记住这套方案

1. `分表` 就是 `clubId > 0`，模型继承 `TenantMongoModel`
2. `不分表` 就是 `clubId = 0`，模型继承 `SystemMongoModel`
3. 分表和不分表现在都优先使用标准 Eloquent 风格的 `Model::query()` / `Model::forClub()`
