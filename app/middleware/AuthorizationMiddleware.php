<?php
namespace app\middleware;

use Throwable;
use Tinywan\Jwt\Exception\JwtTokenException;
use Tinywan\Jwt\Exception\JwtTokenExpiredException;
use Tinywan\Jwt\JwtToken;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class AuthorizationMiddleware implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        try {
            $uid = (int) JwtToken::getCurrentId();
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
        } catch (Throwable) {
            return json(['code' => 401, 'message' => 'Unauthorized']);
        }

        if ($uid <= 0) {
            return json(['code' => 401, 'message' => 'Unauthorized']);
        }

        $request->uid = $uid;
        return $handler($request);
    }
}
