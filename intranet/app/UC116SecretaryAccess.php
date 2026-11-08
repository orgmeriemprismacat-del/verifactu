<?php
declare(strict_types=1);
/** Independent sensitive-document access boundary. UC-019 roles are not inherited. */
final class UC116SecretaryAccess
{
    public static function assertEnabled():void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_UC116_SECRETARY_DEV_ENABLED')!=='1'){
            throw new RuntimeException('UC116_SECRETARY_DISABLED',503);
        }
    }
    public static function actor(bool $sessionVerified):array
    {
        if(!$sessionVerified||session_status()!==PHP_SESSION_ACTIVE
            ||!is_string($_SESSION['usuari']??null)||strlen($_SESSION['usuari'])>65536){
            throw new RuntimeException('UC116_SECRETARY_SESSION_UNVERIFIED',401);
        }
        require_once __DIR__ . '/Text.php';require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user=@unserialize($_SESSION['usuari'],['allowed_classes'=>[Usuari::class,Text::class],'max_depth'=>64]);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $permitted=array_values(array_filter(array_map('trim',explode(',',(string)(getenv('SIF_UC116_SECRETARY_ROLES')?:'')))));
        if($permitted===[]||array_intersect($roles,$permitted)===[]){
            throw new RuntimeException('UC116_SECRETARY_ROLE_NOT_GRANTED',403);
        }
        return [$actor,$roles];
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
