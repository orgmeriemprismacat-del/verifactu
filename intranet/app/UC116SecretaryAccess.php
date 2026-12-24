<?php
declare(strict_types=1);
/** Independent sensitive-document access boundary. UC-019 roles are not inherited. */
final class UC116SecretaryAccess
{
    public static function assertEnabled():void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        require_once __DIR__.'/TransitionalBusinessRuntime.php';
        if(!(getenv('SIF_ENV')==='development' && getenv('SIF_UC116_SECRETARY_DEV_ENABLED')==='1')
            && !TransitionalBusinessRuntime::enabled('DISCOUNT')){
            throw new RuntimeException('UC116_SECRETARY_DISABLED',503);
        }
    }
    /** The only staff role policy is the matching apartats column. */
    public static function actor(bool $sessionVerified,string $permission='READ'):array
    {
        require_once __DIR__ . '/IntranetDiscountSectionAccess.php';
        return IntranetDiscountSectionAccess::actor($sessionVerified,$permission);
    }

    public static function csrf():string
    {
        if(session_status()!==PHP_SESSION_ACTIVE)throw new RuntimeException('UC116_SESSION_REQUIRED',401);
        $key=$_SESSION['csrf_uc116_sensitive']??null;
        if(!is_string($key)||preg_match('/^[a-f0-9]{64}$/D',$key)!==1){
            $key=bin2hex(random_bytes(32));$_SESSION['csrf_uc116_sensitive']=$key;
        }
        return $key;
    }
    public static function assertCsrf(mixed $supplied):void
    {
        $expected=$_SESSION['csrf_uc116_sensitive']??null;
        if(!is_string($supplied)||!is_string($expected)||strlen($supplied)!==64
            ||preg_match('/^[a-f0-9]{64}$/D',$expected)!==1||!hash_equals($expected,$supplied)) {
            throw new RuntimeException('UC116_CSRF_UNVERIFIED',403);
        }
    }
    public static function validation(mixed $raw):string
    {
        if(!is_string($raw)||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$raw)!==1)
            throw new RuntimeException('UC116_INVALID_VALIDATION',422);
        return $raw;
    }
}

