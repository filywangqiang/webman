<?php

namespace app\admin\controller;

use app\dto\ClubSearchDto;
use app\middleware\AuthorizationMiddleware;
use app\model\Club;
use app\service\ClubService;
use DI\Attribute\Inject;
use support\annotation\Middleware;
use support\annotation\route\Get;
use support\annotation\route\Post;
use support\annotation\route\RouteGroup;
use support\Request;
use support\Response;

#[RouteGroup("/admin/club")]
#[Middleware(AuthorizationMiddleware::class)]
class ClubController
{
    #[Inject]
    protected ClubService $clubService;

    #[Get("/getList")]
    public function getList(Request $request):Response
    {
        $searchDto = ClubSearchDto::fromRequest($request);
        $data = $this->clubService->getList($searchDto);

        return json([
            'code' => 200,
            'msg' => 'success',
            'data' => $data,
        ]);
    }
}
