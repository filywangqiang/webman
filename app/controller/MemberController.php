<?php

namespace app\controller;

use app\middleware\ResolveClubTenantMiddleware;
use app\model\Account;
use app\model\Member;
use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use app\tenant\TenantMongo;
use support\annotation\Middleware;
use support\annotation\route\Get;
use support\annotation\route\Post;
use support\annotation\route\RouteGroup;
use support\Log;
use support\Request;
use support\Response;
use app\model\Card;
use support\Redis;
use Jisheng100\Snowflake\Snowflake;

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
        $rows = Member::query()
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
            ->map(static fn($row) => self::onlyRawAttributes($row->getAttributes(), ['id', 'realname', 'phone', 'gender']))
            ->all();
        $targetRows = $targetMembers->query()
            ->limit($limit)
            ->get()
            ->map(static fn($row) => self::onlyRawAttributes($row->getAttributes(), ['id', 'realname', 'phone', 'gender']))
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


    #[Post('/getOne')]
    public function getOne(Request $request): Response
    {
        $member = Member::query()
            ->where('id', (int)$request->post('id'))
            ->first(['id', 'userId', 'realname', 'category', 'realavatar', 'phone', 'gender']);
        if (!$member) {
            return json([
                'code' => 1,
                'msg' => 'member not founderee' . $request->post('id'),
                'data' => [],
            ]);
        }
        return json([
            'code' => 0,
            'msg' => 'success',
            'data' => [
                'member' => $member->toArray(),
                'account' => $member->account ? $member->account->nickname : null,
            ]
        ]);
    }

    #[Get('/getList')]
    public function getList(Request $request): Response
    {
        $id = Snowflake::instance()->generateId();
        Log::info("hello world");
        $member = Member::query()
            ->with(['card:id,memberId,title,days,category,count,money,insertTime,cType'])
            ->limit(20)
            ->orderBy('id', 'desc')
            ->get(['id', 'userId', 'realname', 'category', 'realavatar', 'phone', 'gender']);
        if (!$member) {
            return json([
                'code' => 1,
                'msg' => 'member not founderee' . $request->post('id'),
                'data' => [],
            ]);
        }
        return json([
            'code' => 0,
            'msg' => 'success',
            'data' => $member->toArray(),
            'id' => $id
        ]);
    }

    #[Get('/getCardList')]
    public function getCardList(Request $request): Response
    {
        $pageIndex = $request->input('pageIndex', 1);
        $pageSize = $request->input('pageSize', 20);
        $card = Card::query()
            ->with(['cardType:id,title'])
            ->with(['record:insertTime,sType,amount,cardId'])
            ->limit($pageSize)
            ->offset(($pageIndex - 1) * $pageSize)
            ->orderBy('id', 'desc')
            ->get(['id', 'memberId', 'title', 'days', 'category', 'count', 'money', 'insertTime', 'cType']);
        return json([
            'code' => 0,
            'msg' => 'success',
            'data' => $card->toArray()
        ]);
    }
}
