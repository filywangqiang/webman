<?php

namespace app\controller;

use app\middleware\ResolveClubTenantMiddleware;
use app\model\Member;
use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use app\tenant\TenantMongo;
use support\annotation\Middleware;
use support\annotation\route\Get;
use support\annotation\route\RouteGroup;
use support\Request;
use support\Response;

#[Middleware(ResolveClubTenantMiddleware::class)]
#[RouteGroup('/clubs/{clubId}')]
class MemberController
{
    #[Get('/members')]
    public function index(Request $request): Response
    {
        $limit = $this->resolveLimit($request);
        $clubId = TenantContext::clubId();
        $target = (new SplitClubMongoResolver())->resolve($clubId, 'mg_member');

        // Response 层统一返回普通数组，避免直接把模型对象交给 JSON 序列化。
        $rows = Member::forClub(2423)
            ->limit($limit)
            ->orderBy('id', 'desc')
            ->get(['id', 'realname', 'category', 'realavatar', 'phone', 'gender'])
            ->toArray();

        return json([
            'clubId' => $clubId,
            'limit' => $limit,
            'resolved' => $target->toArray(),
            'rows' => $rows,
        ]);
    }

    #[Get('/cross-tenant')]
    public function crossTenant(Request $request): Response
    {
        $limit = $this->resolveLimit($request);
        $targetClubId = $request->input('targetClubId');
        $targetMembers = TenantMongo::magicModel('member', $targetClubId);

        $currentRows = Member::query()
            ->limit($limit)
            ->get()
            ->map(static fn ($row) => self::onlyRawAttributes($row->getAttributes(), ['id', 'realname', 'phone', 'gender']))
            ->all();
        $targetRows = $targetMembers->query()
            ->limit($limit)
            ->get()
            ->map(static fn ($row) => self::onlyRawAttributes($row->getAttributes(), ['id', 'realname', 'phone', 'gender']))
            ->all();

        return json([
            'currentRows' => $currentRows,
            'targetRows' => $targetRows,
        ]);
    }

    private function resolveLimit(Request $request): int
    {
        $limit = (int) $request->input('limit', 20);
        if ($limit < 1) {
            return 20;
        }

        return min($limit, 100);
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
