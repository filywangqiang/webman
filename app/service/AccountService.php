<?php
namespace app\service;

use app\model\Account;
use support\Log;
use support\Redis;
use Tinywan\Jwt\Exception\JwtRefreshTokenExpiredException;
use Tinywan\Jwt\JwtToken;

class AccountService
{
    /**
     * 登录，生成token
     * @param string $phone
     * @param string $password
     * @return array|bool
     */
    public function login(string $phone)
    {
        $account = Account::query()->where('phone', $phone)->first();
        if (!$account) {
            return false;
        }
        //生成token
        $token = JwtToken::generateToken($account->toArray());
        return $token;
    }

    /**
     * 获取账户信息
     * @param int|$uid
     * @return array|null
     */
    public function userInfo(int $uid = 0): ?array
    {
        if (!$uid) {
            return null;
        }
        try {
            $userKey    = 'account__' . $uid;
            $cachedUser = Redis::get($userKey);
            if (is_string($cachedUser) && $cachedUser !== '') {
                 return json_decode($cachedUser, true, 512, JSON_THROW_ON_ERROR);
            }
            // 缓存未命中，从数据库中获取账户数据
            $account = Account::query()->where('id', $uid)->first();
            if ($account) {
                Redis::setex($userKey, 604800, json_encode($account->toArray(), JSON_THROW_ON_ERROR));
                Log::info("缓存账户信息成功，账户ID: $uid");
                return $account->toArray();
            }
            return null;
        } catch (\Exception $e) {
            // 捕获并记录任何异常
            Log::error("缓存账户信息失败，账户ID: $uid: " . $e->getMessage());
            return null;
        }
    }

    /**
     * 刷新token
     * @return array{code: int, data: array, message: string|array{code: int, message: string}}
     */
    public function refreshToken(): array
    {
        try {
            $token = JwtToken::refreshToken();
            return [
                'code' => 200,
                'message' => 'success',
                'data' => $token,
            ];
        } catch (JwtRefreshTokenExpiredException $e) {
            return [
                'code' => $e->getCode(),
                'message' => $e->getMessage(),
            ];
        }
    }
}