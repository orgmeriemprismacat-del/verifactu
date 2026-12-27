<?php
declare(strict_types=1);
/** Private factory boundary identical to CUR010: never load a file selected
 * by an HTTP request, and never fall back to a general-purpose SIF account. */
final class IndividualSpecialistCancellationBridge
{
    private static function path():?string
    {
        if(!EnrollmentCancellationRuntime::transitionalEnabled()
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            ||getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')return null;
        $pin=getenv('INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256');
        $base=dirname(__DIR__).'/private/config';$candidate=$base.'/individual-specialist-runtime.php';
        $doc=realpath($_SERVER['DOCUMENT_ROOT']??'');
        clearstatcache(true);
        if(!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||realpath($base)!==$base
            ||realpath($candidate)!==$candidate||$doc===false||$doc===''||str_starts_with($candidate,rtrim($doc,'/').'/')
            ||!is_file($candidate)||is_link($candidate)||!is_readable($candidate))return null;
        return hash_equals($pin,(string)hash_file('sha256',$candidate))?$candidate:null;
    }
    public static function configured():bool{return self::path()!==null;}
    public static function run(Usuari $user,PDO $web,int $id,string $dni,string $action,array $payload,?string $finalTicket=null):?array
    {
        $path=self::path();if($path===null)return null;
        require_once __DIR__.'/IndividualSpecialistCancellationExecutor.php';
        $factory=require $path;
        if(!$factory instanceof Closure)throw new RuntimeException('Propietari de baixa no disponible',503);
        $executor=$factory($user,$web);
        if(!$executor instanceof IndividualSpecialistCancellationExecutor)throw new RuntimeException('Propietari de baixa no disponible',503);
        return $executor->run($id,$dni,$action,$payload,$finalTicket);
    }
}
