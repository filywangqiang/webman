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
     * 閸掓銆冩い鐢告付鐟曚浇绻戦崶鐐垫畱鐎涙顔岄梿鍡楁値閵?     */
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
     * 閼惧嘲褰囬崚鍡涖€夐崚妤勩€冮弫鐗堝祦閵?     */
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
     * 閼惧嘲褰囩粵娑⑩偓澶婃倵閻ㄥ嫭鈧粯鏆熼妴?     */
    public function getTotal(ClubSearchDto $searchDto, array $customMiniClubIds = []): int
    {
        return $this->buildQuery($searchDto, $customMiniClubIds)->count();
    }

    /**
     * 閼惧嘲褰囧鑼病缂佹垵鐣剧亸蹇曗柤鎼村繒娈戞穱鍙樼闁?ID 閸掓銆冮妴?     *
     * 鏉╂瑤閲滈弫鐗堝祦娴兼艾鎮撻弮鍓佹暏娴?whereIn 閸?whereNotIn閿?     * 閹碘偓娴犮儱婀?service 娑擃厼褰ч弻銉ょ濞嗏槄绱濋崘宥咁槻閻劎绮伴崚妤勩€冮崪灞锯偓缁樻殶閺屻儴顕楅妴?     */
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
     * 閺嬪嫬缂撴穱鍙樼闁劌鍨悰銊︾叀鐠囶潿鈧?     *
     * Repository 鐠愮喕鐭楅幍鈧張澶嬪瘮娑斿懎鐪伴惄绋垮彠缂佸棜濡敍?     * - 閸忚渹缍嬮弻銉ユ憿娑?Model
     * - Mongo 閺夆€叉閹簼绠為幏?     * - 濮濓絽鍨妴浣藉瘱閸ユ番鈧巩n/not in 缁涘鐓＄拠銏ｎ嚔濞?     */
    protected function buildQuery(ClubSearchDto $searchDto, array $customMiniClubIds = []): MongoEloquentBuilder
    {
        $query = Club::query();

        if ($searchDto->hasTitle()) {
            $query->where('name', 'regex', new Regex(preg_quote($searchDto->title, '/'), 'i'));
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
