<?php

namespace app\tenant;

use InvalidArgumentException;
use Webman\Context;

class TenantContext
{
    private const CLUB_ID_KEY = 'tenant.club_id';

    public static function setClubId(int $clubId): void
    {
        if ($clubId < 0) {
            throw new InvalidArgumentException('clubId must be a non-negative integer.');
        }

        Context::set(self::CLUB_ID_KEY, $clubId);
    }

    public static function clubId(): int
    {
        $clubId = Context::get(self::CLUB_ID_KEY);
        return is_int($clubId) && $clubId >= 0 ? $clubId : 0;
    }

    public static function hasClubId(): bool
    {
        $clubId = Context::get(self::CLUB_ID_KEY);
        return is_int($clubId) && $clubId >= 0;
    }

    public static function requireTenantClubId(): int
    {
        $clubId = self::clubId();
        if ($clubId <= 0) {
            throw new exception\MissingClubTenantException(
                'A positive tenant clubId is required in the current context.'
            );
        }

        return $clubId;
    }

    public static function runWithClub(int $clubId, callable $callback): mixed
    {
        $hadPreviousClubId = self::hasClubId();
        $previousClubId = $hadPreviousClubId ? self::clubId() : null;

        self::setClubId($clubId);

        try {
            return $callback();
        } finally {
            if ($hadPreviousClubId) {
                Context::set(self::CLUB_ID_KEY, $previousClubId);
            } else {
                Context::set(self::CLUB_ID_KEY, null);
            }
        }
    }
}
