<?php
namespace app\service;

use app\model\User;
use support\Log;
use support\Redis;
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

    /**
     * 获取用户信息
     * @param int|$uid
     * @return array|null
     */
    public function userInfo(int $uid = 0): ?array
    {
        if (!$uid) {
            return null;
        }
        try {
            $userKey    = 'user__' . $uid;
            $cachedUser = Redis::get($userKey);
            if (is_string($cachedUser) && $cachedUser !== '') {
                 return json_decode($cachedUser, true, 512, JSON_THROW_ON_ERROR);
            }
            // 缓存未命中，从数据库中获取用户数据
            $user = User::query()->where('id', $uid)->first();
            if ($user) {
                Redis::setex($userKey, 604800, json_encode($user->toArray(), JSON_THROW_ON_ERROR));
                Log::info("Cache miss for user ID: $uid, cached successfully");
                return $user->toArray();
            }
            return null;
        } catch (\Exception $e) {
            // 捕获并记录任何异常
            Log::error("Failed to fetch or cache user info for ID $uid: " . $e->getMessage());
            return null;
        }
    }
}