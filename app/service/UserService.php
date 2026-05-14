<?php
namespace app\service;

use app\model\User;
use Tinywan\Jwt\JwtToken;

class UserService
{
    public function login(string $username, string $password)
    {
        $user = User::query()->where('username', $username)->first();
        if (!$user) {
            return false;
        }
        $salt = $user->salt;
        $md5 = md5(md5($password).$salt);
        if ($md5 == $user->password) {
            //生成token
            $token = JwtToken::generateToken($user->toArray());
            return $token;
        }
        return false;
    }
}