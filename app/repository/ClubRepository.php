<?php

namespace app\repository;

use app\dto\ClubSearchDto;
use app\model\Club;
use app\model\ThirdAuthInfo;
use MongoDB\BSON\Regex;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;

class ClubRepository
{
    /**
     * 列表接口返回时从俱乐部模型中选取的字段（白名单）。
     */
    private const LIST_COLUMNS = [
        'id',
        'name',
        'logo',
        'address',
        'clubAddress',
        'version',
        'type',
        'authCode',
        'insertTime',
        'expireTime',
        'amount',
    ];

    /**
     * 分页查询俱乐部列表。
     */
    public function getList(ClubSearchDto $searchDto, array $customMiniClubIds = []): array
    {
        return $this->buildQuery($searchDto, $customMiniClubIds)
            ->skip($searchDto->offset())
            ->limit($searchDto->pageSize)
            ->orderByDesc('insertTime')
            ->get()
            ->map(static fn($club) => self::onlyRawAttributes($club->getAttributes(), self::LIST_COLUMNS))
            ->all();
    }

    /**
     * 统计满足筛选条件的俱乐部总数。
     */
    public function getTotal(ClubSearchDto $searchDto, array $customMiniClubIds = []): int
    {
        return $this->buildQuery($searchDto, $customMiniClubIds)->count();
    }

    /**
     * 读取已绑定小程序（ThirdAuthInfo.type = mini）的俱乐部 ID，供列表筛选使用 whereIn / whereNotIn。
     *
     * Service 层结合 DTO 决定是否过滤；此处仅做 clubId 的规范化与去重。
     */
    public function getCustomMiniClubIds(): array
    {
        $clubIds = ThirdAuthInfo::query()
            ->where('type', 'mini')
            ->pluck('clubId')
            ->all();

        $normalized = [];
        foreach ($clubIds as $clubId) {
            if (!is_int($clubId) && !is_string($clubId)) {
                continue;
            }

            if (is_string($clubId)) {
                $clubId = trim($clubId);
                if ($clubId === '') {
                    continue;
                }
            }

            $normalized[get_debug_type($clubId) . ':' . (string)$clubId] = $clubId;
        }

        return array_values($normalized);
    }

    /**
     * 按 ClubSearchDto 拼装俱乐部查询。
     *
     * 约定：Repository 只负责查询条件与 Mongo 能力封装，不对外暴露 Model 细节。
     * - 条件集中在本方法，便于维护与复用
     * - 使用 Mongo 支持的运算符（如正则匹配）
     * - 「自定义小程序」通过俱乐部 ID 的 in / not in 子查询表达
     */
    protected function buildQuery(ClubSearchDto $searchDto, array $customMiniClubIds = []): MongoEloquentBuilder
    {
        $query = Club::query();

        if ($searchDto->hasName()) {
            $query->where('name', 'regex', new Regex(preg_quote($searchDto->name, '/'), 'i'));
        }
        if ($searchDto->hasAuthCode()) {
            $query->where('authCode', $searchDto->authCode);
        }
        if ($searchDto->hasId()) {
            $query->where('id', $searchDto->id);
        }
        if ($searchDto->hasVersion()) {
            $query->where('version', $searchDto->version);
        }
        if ($searchDto->hasClubType()) {
            $query->where('type', $searchDto->clubType);
        }
        if ($searchDto->isOwe === 1) {
            $query->where('amount', '<', 0);
        } elseif ($searchDto->isOwe === 2) {
            $query->where('amount', '>=', 0);
        }
        if ($searchDto->hasExpireFilter()) {
            if ($searchDto->isExpire === 1) {
                $query
                    ->where('expireTime', '<=', strtotime('-1 year'))
                    ->where('expireTime', '>', 0);
            } elseif ($searchDto->isExpire === 2) {
                $query->where('expireTime', '>=', time());
            }
        }
        if ($searchDto->hasVersionMgV3Filter()) {
            $query->where('versionMgV3', $searchDto->isVersionMgV3);
        }
        if ($searchDto->hasVersionMg()) {
            $query->where('versionMg', $searchDto->versionMg);
        }
        if ($searchDto->shouldFilterCustomMini()) {
            if ($searchDto->isCustomMini === 1) {
                $query->whereIn('id', $customMiniClubIds);
            } else {
                $query->whereNot(static function (MongoEloquentBuilder $builder) use ($customMiniClubIds): void {
                    $builder->whereIn('id', $customMiniClubIds);
                });
            }
        }

        return $query;
    }

    private static function onlyRawAttributes(array $attributes, array $columns): array
    {
        $picked = [];
        foreach ($columns as $column) {
            if (array_key_exists($column, $attributes)) {
                $picked[$column] = $attributes[$column];
            }
        }

        return $picked;
    }
}
