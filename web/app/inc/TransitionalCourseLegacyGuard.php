<?php
declare(strict_types=1);

/** WEB side of the existing #1986 FAC044 gate. The original CURS callback
 * has no SIF lease; while the common fence is enabled it must not be used.
 * Do not acknowledge undrained bank evidence or reroute it to a new order. */
final class TransitionalCourseLegacyGuard
{
    public static function required(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';
    }

    public static function permitsCheckout(bool $cutover,bool $drained): bool
    {
        return !self::required() || ($cutover && $drained);
    }

    /** null: retained legacy behavior; 503: pause/retry until proven drained;
     * 410: original callback is retired (existing cutover semantics). */
    public static function callbackStatus(bool $cutover,bool $drained): ?int
    {
        if ($cutover && $drained) return 410;
        if ((!$cutover && $drained) || self::required()) return 503;
        return null;
    }
}
