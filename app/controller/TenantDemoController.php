<?php

namespace app\controller;

use app\model\VipUser;
use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use support\Request;
use support\Response;

class TenantDemoController
{
    public function show(Request $request): Response
    {
        $clubId = TenantContext::clubId();
        $target = (new SplitClubMongoResolver())->resolve($clubId, 'vip_user');

        return json([
            'clubId' => $clubId,
            'routeClubId' => (int)$request->clubId,
            'resolved' => $target->toArray(),
            'modelCollection' => (new VipUser())->getTable(),
        ]);
    }
}
