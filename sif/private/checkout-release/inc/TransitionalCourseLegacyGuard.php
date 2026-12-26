<?php
declare(strict_types=1);

/** WEB side of the existing #1986 FAC044 gate. The original CURS callback
 * has no SIF lease; while the common fence is enabled it must not be used.
 * Do not acknowledge undrained bank evidence or reroute it to a new order. */
final class TransitionalCourseLegacyGuard
{
    public static function required(): bool
    {
        $env=getenv('SIF_ENV');
        if($env==='development')return getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';
        $suffix=match($env){'preproduction'=>'PRE','production'=>'PROD',default=>null};
        // A request OR a qualification bit closes the old gateway. A
        // partially installed release must never silently reopen V1.
        return $suffix!==null&&(getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1');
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
