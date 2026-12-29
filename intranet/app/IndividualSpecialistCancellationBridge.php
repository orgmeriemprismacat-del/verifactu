<?php
declare(strict_types=1);
/** Private factory boundary identical to CUR010: never load a file selected
 * by an HTTP request, and never fall back to a general-purpose SIF account. */
final class IndividualSpecialistCancellationBridge
{
    private static function path(?string &$reason=null):?string
    {
        $reason='GATE';
        if(!EnrollmentCancellationRuntime::transitionalEnabled()
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            ||getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')return null;
        $pin=getenv('INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256');
        $base=dirname(__DIR__).'/private/config';$candidate=$base.'/individual-specialist-runtime.php';
        $doc=realpath($_SERVER['DOCUMENT_ROOT']??'');
        clearstatcache(true);
        $reason='FACTORY_PIN';
        if(!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin))return null;
        $reason='FACTORY_PATH';
        if(realpath($base)!==$base||realpath($candidate)!==$candidate||$doc===false||$doc===''
            ||str_starts_with($candidate,rtrim($doc,'/').'/')
            ||!is_file($candidate)||is_link($candidate)||!is_readable($candidate))return null;
        $reason='FACTORY_DIGEST';
        if(!hash_equals($pin,(string)hash_file('sha256',$candidate)))return null;
        $reason='READY';
        return $candidate;
    }
    public static function configured():bool{return self::path()!==null;}
    public static function run(Usuari $user,PDO $web,int $id,string $dni,string $action,array $payload,?string $finalTicket=null):?array
    {
        $reason=null;$path=self::path($reason);
        if($path===null){
            error_log('INTRA_INDIVIDUAL_SPECIALIST_RUNTIME reason='.$reason);
            return null;
        }
        require_once __DIR__.'/IndividualSpecialistCancellationExecutor.php';
        try {
            $factory=require $path;
            if(!$factory instanceof Closure)throw new RuntimeException('Invalid native specialist factory',503);
            $executor=$factory($user,$web);
            if(!$executor instanceof IndividualSpecialistCancellationExecutor)throw new RuntimeException('Invalid native specialist executor',503);
        } catch (Throwable $failure) {
            error_log('INTRA_INDIVIDUAL_SPECIALIST_RUNTIME reason=FACTORY_COMPOSITION class='.get_class($failure));
            throw new RuntimeException('No es pot configurar el propietari de baixa especialitzada.',503,$failure);
        }
        try {return $executor->run($id,$dni,$action,$payload,$finalTicket);}
        catch (DomainException $failure) {
            if ($failure->getMessage()==='FAC044_WRITER_COVERAGE_UNVERIFIED')
                throw new RuntimeException('La cobertura dels escriptors econòmics no està acreditada. Recupera la preparació original abans de repetir una confirmació.',503,$failure);
            throw $failure;
        }
    }
}
