<?php

namespace app\middleware;

use app\model\Club;
use app\service\UserService;
use app\tenant\TenantContext;
use DI\Attribute\Inject;
use Tinywan\Jwt\Exception\JwtTokenException;
use Tinywan\Jwt\Exception\JwtTokenExpiredException;
use Tinywan\Jwt\JwtToken;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;
use Throwable;

class ResolveClubTenantMiddleware implements MiddlewareInterface
{
    #[Inject]
    protected UserService $userService;

    public function process(Request $request, callable $handler): Response
    {
        $routeParam = (string)config('tenant.route_param', 'clubId');
        $clubId = (int)$request->route?->param($routeParam, 0);

        if ($clubId < 0) {
            return json([
                'message' => 'Invalid clubId route parameter.',
            ])->withStatus(400);
        } else if ($clubId > 0) {
            try {
                $uid = (int)JwtToken::getCurrentId();
                //访问具体俱乐部，检查当前用户是否有权限
                $user = $this->userService->userInfo($uid);
                if ($user['roles'] != 3) {
                    //非超级管理员
                    $club = Club::query()->where('id', $clubId)->first(['id', 'name', 'type', 'manageClubIds']);
                    if ($club->type == 9 && (!$user->isAdminAll && !in_array($clubId, $club->manageClubIds))) {
                        //连锁总店，没有否有分店的权限
                        return json([
                            'code' => 401,
                            'message' => '您没有权限访问该俱乐部',
                        ]);
                    } else if ($club->type != 9 && $clubId != $user['clubId']) {
                        return json([
                            'code' => 401,
                            'message' => '您没有权限访问该俱乐部',
                        ]);
                    }
                }
            } catch (JwtTokenExpiredException $e) {
                return json([
                    'code' => $e->getCode() ?: 401013,
                    'message' => $e->getMessage(),
                    'data' => ['token_expired' => true],
                ]);
            } catch (JwtTokenException $e) {
                return json([
                    'code' => $e->getCode() ?: 401,
                    'message' => $e->getMessage(),
                ]);
            } catch (Throwable $e) {
                return json(['code' => 401, 'message' => $e->getMessage()]);
            }
        }

        $request->{$routeParam} = $clubId;

        return TenantContext::runWithClub($clubId, static function () use ($request, $handler): Response {
            /** @var Response $response */
            $response = $handler($request);
            return $response;
        });
    }
}
