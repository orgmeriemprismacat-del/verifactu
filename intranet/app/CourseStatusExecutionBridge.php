<?php
declare(strict_types=1);

require_once __DIR__.'/Cur010IntranetEconomicPort.php';
require_once __DIR__.'/Cur010CommandDiagnostics.php';
require_once __DIR__.'/SifInternalApiClient.php';

/** INTRA owns the CUR010 command and all academic effects. PAY owns only
 * its economic operations and linked durable evidence via HMAC. */
final class CourseStatusExecutionBridge
{
    private static ?string $renderIssue=null;
    private static bool $renderCancellationReady=false;
    private static bool $renderEditAuthorized=false;
    private static bool $renderRecoveryAuthorized=false;
    private static ?string $renderCancellationDiagnostic=null;
    private const REQUIRED = [
        'SIF_ENV'=>'development',
        'INTRA_COURSE_STATUS_EXECUTION_DEV'=>'1',
        'SIF_AEAT_ENABLED'=>'0',
        'SIF_FISCAL_QR_ENABLED'=>'0',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
        'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
        'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    ];
    public static function missingRequirements():array
    {
        $missing=[];
        foreach (self::REQUIRED as $key=>$expected)
            if (getenv($key)!==$expected) $missing[]=$key.'='.$expected;
        return $missing;
    }
    public static function configured():bool
    {
        return self::missingRequirements()===[] && trim((string)getenv('SIF_INTERNAL_API_KEY_ID'))!==''
            && trim((string)getenv('SIF_INTERNAL_API_SECRET'))!=='';
    }
    public static function renderIssue():?string {return self::$renderIssue;}
    public static function renderCancellationReady():bool {return self::$renderCancellationReady;}
    public static function renderEditAuthorized():bool {return self::$renderEditAuthorized;}
    public static function renderRecoveryAuthorized():bool {return self::$renderRecoveryAuthorized;}
    public static function renderCancellationDiagnostic():?string {return self::$renderCancellationDiagnostic;}
    public static function canRender(Usuari $user):bool
    {
        self::$renderIssue=null;self::$renderCancellationReady=false;self::$renderEditAuthorized=false;self::$renderRecoveryAuthorized=false;self::$renderCancellationDiagnostic=null;
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        try {IntranetCourseStateCommand::assertCanEdit($user);self::$renderEditAuthorized=true;}
        catch (Throwable $e) {
            self::$renderIssue=$e->getCode()===403?'El teu usuari no té permís d’edició d’Estat dels cursos.':'No es pot verificar el permís d’edició d’Estat dels cursos.';
            return false;
        }
        if (($missing=self::missingRequirements())!==[]) {
            self::$renderIssue='Configuració del circuit transitori DEV pendent: '.implode(', ',$missing).'.';
            return false;
        }
        if (!self::configured()) {
            self::$renderIssue='La connexió interna HMAC amb PAY DEV no està configurada.';
            return false;
        }
        try {
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            self::$renderRecoveryAuthorized=IntranetCourseStateCommand::isRecoveryActor($actor);
            $web=IntranetDevOwnerConnection::open('WEB');
            $client=SifInternalApiClient::forCourseStatus();
            if (Cur010IntranetEconomicPort::readiness($web,$client,$actor,$roles)) {
                $status=Cur010IntranetEconomicPort::cancellationStatus($web,$client,$actor,$roles);
                self::$renderCancellationReady=$status['ready'];
                if (self::$renderRecoveryAuthorized) self::$renderCancellationDiagnostic=$status['diagnostic']??null;
                return true; // cancellation admission never blocks ordinary transitions
            }
            self::$renderIssue='No es pot acreditar el bloqueig compartit entre WEB DEV i SIF DEV (mateix servidor MySQL).';
        } catch (Throwable $e) {
            self::$renderIssue=match($e->getMessage()) {
                'CUR010_PAY_GATE'=>'PAY DEV no té els requisits transitoris de CUR-010.',
                'CUR010_PAY_ACL'=>'PAY DEV no ha acreditat el permís CUR-010 o la signatura HMAC.',
                'CUR010_PAY_CONNECTION'=>'PAY DEV no ha acreditat les connexions centralitzades.',
                'INTRA_DEV_OWNER_CONNECTION_INVALID'=>'La connexió centralitzada WEB DEV no està disponible.',
                default=>'No es pot contactar amb l’API interna CUR010 de PAY DEV.',
            };
        }
        return false;
    }
    public static function run(array $server,string $body):array
    {
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        Cur010CommandDiagnostics::stage('AUTHORIZATION');
        $actor=IntranetCourseStateCommand::authorize($server);
        Cur010CommandDiagnostics::actor($actor);
        $p=IntranetCourseStateCommand::parse($body);
        if ($p['action']==='resume_cancellation') IntranetCourseStateCommand::assertRecoveryActor($actor);
        if ($p['action']==='preview_cancellation') throw new RuntimeException('COURSE_STATUS_PREVIEW_ONLY_ROUTE',422);
        if (!self::configured()) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        [$actual,$roles]=SifAuthenticatedActor::fromUser($user);
        if ($actual!==$actor) throw new DomainException('CUR010 actor differs',403);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        Cur010CommandDiagnostics::stage('RUNTIME_COMPOSITION');
        $web=IntranetDevOwnerConnection::open('WEB');$client=SifInternalApiClient::forCourseStatus();
        $p['edition']=IntranetCourseStateManager::canonicalEdition($web,$p['edition']);
        // The legacy Intranet object is a communication dependency, not an
        // academic writer. Neither transition loads it until a notice needs it.
        $intranet=static function()use($user):object {
            static $instance=null;
            require_once __DIR__.'/Intranet.php';
            return $instance??=new Intranet(serialize($user));
        };
        $scope=['edition_id'=>implode(':',$p['edition']),'request_id'=>$p['request_id'],'actor'=>$actor];
        Cur010CommandDiagnostics::stage('LEASE');
        $pay=new Cur010IntranetEconomicPort($web,$client,$actor,$roles,$scope);
        return $pay->run(static function()use($web,$client,$user,$intranet,$scope,$pay,$actor,$p):array {
            $cancellation=null;
            if ($p['to']==='ANUL·LAT') {
                Cur010CommandDiagnostics::stage('WEB_SCHEMA');
                $pay->assertCancellationAdmission();
                Cur010CommandDiagnostics::stage('CANCELLATION_COMPOSITION');
                require_once __DIR__.'/Cur010IntranetBatchOwner.php';
                $owner=new Cur010IntranetBatchOwner($web,$pay,$intranet,$user,$client,$p['action']==='resume_cancellation');
                $cancellation=CourseCancellationBatchExecutor::withCanonicalChildren($owner,$user,$owner->readOrdinaryChild(...),$owner->childFence(...),$owner->readOrdinaryPaymentMethods(...),$owner->ordinaryCommandContext(...),$owner->reconcileOrdinaryChild(...));
            } else {
                // Refuse a new ordinary transition while the canonical SIF
                // cancellation root remains unresolved. Same original lock.
                Cur010CommandDiagnostics::stage('ORDINARY_ADMISSION');
                if (!$pay->ordinaryAvailable($p['from'],$p['to'])) throw new DomainException('CUR010_ADMISSION_BUSY',409);
            }
            $ready=static fn(PDO $db,array $command):bool=>$db===$web&&$pay->held()
                &&($command['request_id']??null)===$scope['request_id']&&($command['actor']??null)===$scope['actor']
                &&implode(':',$command['edition'])===$scope['edition_id'];
            $manager=IntranetCourseStateManager::withSignedPaymentClient($web,$intranet,$user,$client,$ready,$cancellation);
            Cur010CommandDiagnostics::stage($p['to']==='ANUL·LAT'?'CANCELLATION_EXECUTION':'ORDINARY_ACADEMIC');
            return $manager->confirm($actor,$p['edition'],$p['from'],$p['to'],$p['reason'],$p['request_id'],$p['fingerprint']);
        });
    }
}
