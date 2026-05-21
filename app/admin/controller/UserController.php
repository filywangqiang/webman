<?php

namespace app\admin\controller;

use app\middleware\AuthorizationMiddleware;
use support\annotation\Middleware;
use support\annotation\route\Get;
use support\annotation\route\Post;
use support\annotation\route\RouteGroup;
use support\Request;
use support\Response;
use app\model\User;
use support\validation\annotation\Validate;
use app\validation\UserValidator;
use app\service\UserService;
use DI\Attribute\Inject;
use Tinywan\Jwt\Exception\JwtRefreshTokenExpiredException;
use Tinywan\Jwt\Exception\JwtTokenException;
use Tinywan\Jwt\JwtToken;

#[RouteGroup("/admin/user")]
class UserController
{
    #[Inject]
    protected UserService $userService;

    /**
     * 登录
     * @param Request $request
     * @return Response
     */
    #[Post("/login")]
    #[Validate(validator: UserValidator::class)]
    public function login(Request $request): Response
    {
        $user = $this->userService->login($request->post('username'), $request->post('password'));
        if (!$user) {
            return json([
                'code' => 400,
                'message' => '用户名或者密码错误',
            ]);
        }
        return json([
            'code' => 200,
            'message' => 'success',
            'data' => $user,
        ]);
    }

    /**
     * 刷新token
     * @return Response
     */
    #[Post('/refresh')]
    public function refresh(): Response
    {
        try {
            $tokens = JwtToken::refreshToken();
            return json([
                'code' => 200,
                'message' => 'success',
                'data' => $tokens,
            ]);
        } catch (JwtRefreshTokenExpiredException $e) {
            return json([
                'code' => $e->getCode() ?: 401023,
                'message' => $e->getMessage(),
            ]);
        } catch (JwtTokenException $e) {
            return json([
                'code' => $e->getCode() ?: 401,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 获取登录用户
     * @return Response
     */
    #[Get("/getUser")]
    #[Middleware(AuthorizationMiddleware::class)]
    public function getUser(): Response
    {
        $user = $this->userService->userInfo(JwtToken::getCurrentId());
        return json([
            'code' => 200,
            'message' => 'success',
            'data' => $user,
        ]);
    }
}
