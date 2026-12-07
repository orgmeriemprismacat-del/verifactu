<?php

declare(strict_types=1);

/** Independent Secretariat grant for mandate; never the customer's financial choice. */
final class UC090SecretaryPayerAccess
{
    public static function enabled():void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_PAYER_ADMIN_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC090_PAYER_ADMIN_DISABLED',503);
        }
    }
    public static function actor(bool $verified):array
    {
        require_once __DIR__ . '/UC090SecretaryApprovalAccess.php';
        [$actor,$roles]=UC090SecretaryApprovalAccess::actor($verified);
        $allowed=array_values(array_filter(array_map('trim',
            explode(',',(string)(getenv('SIF_UC090_PAYER_ADMIN_SECRETARY_ROLES') ?: ''))
        )));
        if ($allowed === [] || in_array('EXTERNAL_CAMPUS',$roles,true)
            || array_intersect($roles,$allowed) === []) {
            throw new RuntimeException('UC090_PAYER_ADMIN_ROLE_DENIED',403);
        }
        return [$actor,$roles];
    }
    public static function csrf():string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_SESSION_REQUIRED',401);
        }
        $token=$_SESSION['csrf_uc090_payer_admin'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D',$token) !== 1) {
            $token=bin2hex(random_bytes(32));
            $_SESSION['csrf_uc090_payer_admin']=$token;
        }
        return $token;
    }
    public static function checkCsrf(mixed $token):void
    {
        $saved=$_SESSION['csrf_uc090_payer_admin'] ?? null;
        if (session_status() !== PHP_SESSION_ACTIVE || !is_string($saved)
            || !is_string($token)
            || preg_match('/^[a-f0-9]{64}$/D',$saved) !== 1
            || !hash_equals($saved,$token)) {
            throw new RuntimeException('UC090_CSRF_DENIED',403);
        }
    }
}
