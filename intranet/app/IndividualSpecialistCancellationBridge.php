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
            ||(getenv('SIF_ENV')==='development' && (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
                ||getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
                ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'))
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')return null;
        $pin=getenv('INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256');
        $base=dirname(__DIR__).'/private/config';
        $candidate=$base.(getenv('SIF_ENV')==='preproduction'
            ?'/individual-specialist-runtime-pre.php':'/individual-specialist-runtime.php');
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

    /** Only finite, known reasons are exposed; unclassified exceptions remain
     * behind the controller's redacted correlation boundary. */
    public static function failureReason(Throwable $failure):?array
    {
        $message=$failure->getMessage();
        if($message==='Falten dependències de dades del circuit de baixa especialitzada. No s’ha iniciat cap nou efecte acadèmic en aquesta petició.')
            return [503,'SPECIALIST_SCHEMA'];
        if($message==='Cal conciliar la baixa individual amb el propietari especialitzat.' && $failure->getCode()===409)
            return [409,'SPECIALIST_NATIVE_SCOPE'];
        if($message==='FAC044_WRITER_COVERAGE_UNVERIFIED')return [503,'SPECIALIST_WRITER_COVERAGE'];
        if(!class_exists(\Prisma\Sif\Service\IndividualSpecialistCancellationPreview::class))return null;
        [$status,$reason]=\Prisma\Sif\Service\IndividualSpecialistCancellationPreview::failure($failure);
        return in_array($reason,['SPECIALIST_SCHEMA','SPECIALIST_RECEIPT_OWNER','SPECIALIST_RECEIPT_SCOPE',
            'SPECIALIST_PENDING_PAY','SPECIALIST_BUSY','SPECIALIST_WRITER_COVERAGE'],true)?[$status,$reason]:null;
    }

    /** Separate the deployment prerequisites from the read-only PAY preview.
     * Never surface the actual path, pin, runtime secret or flag values. */
    public static function prerequisiteReason(?string $reason):string
    {
        return match($reason){
            'GATE'=>'SPECIALIST_GATE',
            'FACTORY_PIN'=>'SPECIALIST_FACTORY_PIN',
            'FACTORY_PATH'=>'SPECIALIST_FACTORY_PATH',
            'FACTORY_DIGEST'=>'SPECIALIST_FACTORY_DIGEST',
            default=>'SPECIALIST_FACTORY',
        };
    }

    private static function validation(int $status,string $reason,Throwable $failure):IntranetCancellationValidation
    {
        $message=match($reason){
            'SPECIALIST_FACTORY'=>'No es pot configurar el propietari de baixa especialitzada.',
            'SPECIALIST_GATE'=>'El propietari de baixa especialitzada no està habilitat amb els requisits transitoris actuals.',
            'SPECIALIST_FACTORY_PIN'=>'Falta la verificació de la versió autoritzada del propietari de baixa especialitzada.',
            'SPECIALIST_FACTORY_PATH'=>'El fitxer privat del propietari de baixa especialitzada no està disponible o no és segur.',
            'SPECIALIST_FACTORY_DIGEST'=>'La versió privada del propietari de baixa especialitzada no coincideix amb la versió autoritzada.',
            'SPECIALIST_SCHEMA'=>'Falta una dependència de dades del circuit de baixa especialitzada.',
            'SPECIALIST_WRITER_COVERAGE'=>'Els escriptors del circuit econòmic encara no estan acreditats.',
            'SPECIALIST_RECEIPT_OWNER'=>'Falta acreditar el titular real d’almenys un rebut d’aquesta inscripció.',
            'SPECIALIST_RECEIPT_SCOPE'=>'Cal conciliar els lots i documents fiscals d’aquesta inscripció.',
            'SPECIALIST_PENDING_PAY'=>'Hi ha un pagament pendent de conciliació de la família d’inscripcions.',
            'SPECIALIST_BUSY'=>'Hi ha una altra operació oberta en aquesta família d’inscripcions.',
            default=>'Cal conciliar la baixa individual amb el propietari especialitzat.',
        };
        $reference=bin2hex(random_bytes(8));
        error_log('INTRA_INDIVIDUAL_SPECIALIST_RUNTIME reason='.$reason.' status='.$status.' class='.get_class($failure).' reference='.$reference);
        return new IntranetCancellationValidation($message.' Recupera la preparació original abans de repetir. Referència: '.$reference.'.',
            $status,$failure,basename(__FILE__),$reason);
    }
    public static function run(Usuari $user,PDO $web,int $id,string $dni,string $action,array $payload,?string $finalTicket=null):?array
    {
        $reason=null;$path=self::path($reason);
        if($path===null){
            error_log('INTRA_INDIVIDUAL_SPECIALIST_RUNTIME reason='.$reason);
            // Ordinary prepare may still obtain a read-only PAY preview.
            // Resume/confirm and FINAL need the exact native owner; do not
            // flatten its absence into an unhelpful generic 409.
            if($action!=='prepare'||$finalTicket!==null)
                throw self::validation(503,self::prerequisiteReason($reason),new RuntimeException('Native specialist prerequisite unavailable',503));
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
            throw self::validation(503,'SPECIALIST_FACTORY',$failure);
        }
        try {return $executor->run($id,$dni,$action,$payload,$finalTicket);}
        catch (IntranetCancellationValidation $failure) {throw $failure;}
        catch (Throwable $failure) {
            $reason=self::failureReason($failure);
            if($reason!==null)throw self::validation($reason[0],$reason[1],$failure);
            throw $failure;
        }
    }
}
