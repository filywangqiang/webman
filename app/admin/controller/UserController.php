<?php

namespace app\admin\controller;

use support\annotation\route\Post;
use support\annotation\route\RouteGroup;
use support\Request;
use support\Response;
use app\model\User;
use support\validation\annotation\Validate;
use app\validation\UserValidator;
use app\service\UserService;
use DI\Attribute\Inject;

#[RouteGroup("/admin/user")]
class UserController
{
    #[Inject]
    protected UserService $userService;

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

}
