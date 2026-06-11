<?php
namespace app\middleware;

use Webman\MiddlewareInterface;
use Webman\Http\Response;
use Webman\Http\Request;
use app\tenant\TenantContext;

class MobileMiddleware implements MiddlewareInterface
{
    public function process(Request $request, callable $handler) : Response
    {
        $routeParam = (string)config('tenant.route_param', 'clubId');
        $clubId = (int)$request->route?->param($routeParam, 0);

        if ($clubId < 0) {
            return json([
                'message' => 'Invalid clubId route parameter.',
            ])->withStatus(400);
        }

        $request->{$routeParam} = $clubId;

        return TenantContext::runWithClub($clubId, static function () use ($request, $handler): Response {
            /** @var Response $response */
            $response = $handler($request);
            return $response;
        });
    }
    
}
