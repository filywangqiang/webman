<?php
namespace app\controller\mobile;

use app\middleware\AuthorizationMiddleware;
use support\Request;
use support\Response;
use app\service\AccountService;
use DI\Attribute\Inject;
use support\annotation\Middleware;
use support\annotation\route\RouteGroup;
use support\annotation\route\Post;
use support\annotation\route\Get;
use Tinywan\Jwt\JwtToken;

#[RouteGroup('/mobile/account')]
class AccountController 
{
    #[Inject]
    protected AccountService $accountService;

    #[Post('/login')]
    public function login(Request $request): Response
    {
        $phone = $request->post('phone');
        $account = $this->accountService->login($phone);
        if (!$account) {
            return json([
                'code' => 400,
                'message' => '登录失败' . $phone,
            ]);
        }

        //返回token
        return json([
            'code' => 200,
            'message' => 'success',
            'data' => $account,
        ]);
    }

    #[Middleware(AuthorizationMiddleware::class)]
    #[Get('/getUser')]
    public function getUser(Request $request): Response
    {
        $user = $this->accountService->userInfo(JwtToken::getCurrentId());
        return json([
            'code' => 200,
            'message' => 'success',
            'data' => $user,
        ]);
    }

    #[Post('/refreshToken')]
    public function refresh(Request $request): Response
    {
        $result = $this->accountService->refreshToken();
        return json($result);
    }
}