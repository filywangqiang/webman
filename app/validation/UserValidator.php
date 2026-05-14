<?php
namespace app\validation;

use support\validation\Validator;

class UserValidator extends Validator
{
    protected array $rules = [
        'username' => 'required|string|min:2|max:20',
        'password' => 'required|string|min:6|max:20',
    ];

    protected array $messages = [
        'username.required' => '用户名必填',
        'password.required' => '密码必填',
        'password.min' => '密码长度不能小于6位',
        'password.max' => '密码长度不能大于20位',
    ];

    protected array $attributes = [
        'username' => '用户名',
        'password' => '密码',
    ];
}