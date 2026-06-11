<?php

namespace app\controller\mobile;

use app\model\Member;
use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use support\annotation\route\Get;
use support\annotation\route\Post;
use support\annotation\route\RouteGroup;
use support\Request;
use support\Response;
use app\model\Card;
use support\annotation\Middleware;
use app\middleware\MobileMiddleware;


#[Middleware(MobileMiddleware::class)]
#[RouteGroup('/mobile/{clubId}')]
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

    private function resolveLimit(Request $request): int
    {
        $limit = (int) $request->input('limit', 20);
        if ($limit < 1) {
            return 20;
        }

        return min($limit, 100);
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
        $pageIndex = $request->input('pageIndex', 1);
        $pageSize = $request->input('pageSize', 20);
        $member = Member::query()
            ->where('category', '!=', 4)
            ->with(['card:id,memberId,title,days,category,count,money,insertTime,cType'])
            ->limit($pageSize)
            ->offset(($pageIndex - 1) * $pageSize)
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
            'data' => $member->toArray()
        ]);
    }

    #[Get('/getCardList')]
    public function getCardList(Request $request): Response
    {
        $pageIndex = $request->input('pageIndex', 1);
        $pageSize = $request->input('pageSize', 20);
        $card = Card::forClub(2423)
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
