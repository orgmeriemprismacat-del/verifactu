<?php

declare(strict_types=1);

/** Independent, case-specific monetary REFUND authority; credit ACL is not inherited. */
final class UC090SecretaryRefundAccess
{
    public static function assertEnabled():void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_REFUND_SETTLEMENT_DEV_ENABLED')!=='1') {
            throw new RuntimeException('UC090_REFUND_SETTLEMENT_DISABLED',503);
        }
    }
    public static function actor(bool $verifiedSession):array
    {
        require_once __DIR__ . '/UC090SecretaryApprovalAccess.php';
        [$actor,$roles]=UC090SecretaryApprovalAccess::actor($verifiedSession);
        $allow=array_values(array_filter(array_map('trim',explode(',',
            (string)(getenv('SIF_UC090_REFUND_SETTLEMENT_SECRETARY_ROLES')?:'')))));
        if ($allow===[] || array_intersect($roles,$allow)===[]) {
            throw new RuntimeException('UC090_REFUND_ROLE_DENIED',403);
        }
        return [$actor,$roles];
    }
    public static function csrf():string
    {
        if (session_status()!==PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_SESSION_REQUIRED',401);
        }
        $token=$_SESSION['csrf_uc090_refund']??null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D',$token)!==1) {
            $token=bin2hex(random_bytes(32));
            $_SESSION['csrf_uc090_refund']=$token;
        }
        return $token;
    }
    public static function assertCsrf(mixed $input):void
    {
        $token=$_SESSION['csrf_uc090_refund']??null;
        if (session_status()!==PHP_SESSION_ACTIVE
            || !is_string($token) || !is_string($input)
            || preg_match('/^[a-f0-9]{64}$/D',$token)!==1
            || !hash_equals($token,$input)) {
            throw new RuntimeException('UC090_REFUND_CSRF_DENIED',403);
        }
    }
}
