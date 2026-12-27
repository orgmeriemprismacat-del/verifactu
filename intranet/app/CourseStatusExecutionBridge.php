<?php
declare(strict_types=1);

require_once __DIR__.'/Cur010RemoteProtocol.php';
require_once __DIR__.'/SifInternalApiClient.php';

/** Browser owner: the real CUR010 coordinator and edition lease live at PAY.
 * No PAY source, private INI or SIF PDO is opened from this vhost. */
final class CourseStatusExecutionBridge
{
    private static ?string $renderIssue=null;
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
    public static function canRender(Usuari $user):bool
    {
        self::$renderIssue=null;
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        try {IntranetCourseStateCommand::assertCanEdit($user);}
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
            $reply=(new SifInternalApiClient())->courseStatusRemote($actor,$roles,['action'=>'readiness']);
            if (($reply['_http_status']??null)===200 && ($reply['ok']??null)===true && ($reply['ready']??null)===true)
                return true;
            self::$renderIssue='PAY DEV no autoritza el circuit transitori ('.self::diagnostic($reply).').';
        } catch (Throwable) {self::$renderIssue='No es pot contactar amb l’API interna CUR010 de PAY DEV.';}
        return false;
    }
    private static function diagnostic(array $reply):string
    {
        $code=$reply['code']??null;
        $safe=['CUR010_PAY_GATE','CUR010_PAY_ACL','CUR010_PAY_CONNECTION','CUR010_PAY_RELEASE','CUR010_PAY_REQUEST','CUR010_PAY_UNAVAILABLE'];
        return in_array($code,$safe,true)?$code:'HTTP '.(int)($reply['_http_status']??0);
    }
    public static function run(array $server,string $body):array
    {
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        $actor=IntranetCourseStateCommand::authorize($server);
        $p=IntranetCourseStateCommand::parse($body);
        if ($p['action']==='preview_cancellation') throw new RuntimeException('COURSE_STATUS_PREVIEW_ONLY_ROUTE',422);
        if (!self::configured()) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        [$actual,$roles]=SifAuthenticatedActor::fromUser($user);
        if ($actual!==$actor) throw new DomainException('CUR010 actor differs',403);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        // One call, never retry an uncertain transition. Original request_id
        // is preserved for the existing explicit recovery path.
        $reply=(new SifInternalApiClient(timeout:120))->courseStatusRemote($actor,$roles,['action'=>'execute','command'=>$p]);
        $status=$reply['_http_status']??0;
        if (in_array($status,[200,409],true) && ($reply['ok']??false)===true && is_array($reply['result']??null))
            return $reply['result'];
        if ($status===409 && in_array($reply['code']??null,['CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_OWNER_UNAVAILABLE'],true))
            throw new DomainException($reply['code'],409);
        throw new RuntimeException('CUR010_REMOTE_COMMAND_UNAVAILABLE',in_array($status,[401,403,409,413,422,503],true)?$status:503);
    }
}
