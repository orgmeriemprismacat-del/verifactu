<?php
declare(strict_types=1);
// Original endpoint: read-only preview or independently gated private execution.
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once dirname(__DIR__,2).'/Cur010CommandDiagnostics.php';
$input=[];
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    $body=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($body) || strlen($body)>8192) throw new RuntimeException('BODY_TOO_LARGE',413);
    $app=dirname(__DIR__,2);
    require_once $app.'/IntranetCourseStateCommand.php';
    IntranetCourseStateCommand::checkRequest($_SERVER);
    $input=IntranetCourseStateCommand::parse($body);
    if ($input['action']==='preview_cancellation') {
        Cur010CommandDiagnostics::stage('PREVIEW');
        require_once $app.'/CourseStatusPreviewBridge.php';
        $result=CourseStatusPreviewBridge::run($_SERVER,$body);
    } else {
        Cur010CommandDiagnostics::stage('EXECUTION_BOOTSTRAP');
        require_once $app.'/CourseStatusExecutionBridge.php';
        $result=CourseStatusExecutionBridge::run($_SERVER,$body);
    }
    if (($result['http_status']??null)===409 || ($result['status']??null)==='STALE_EDITION') http_response_code(409);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    $code=(int)$e->getCode();
    $status=in_array($code,[401,403,405,409,413,415,422,503],true)?$code:503;
    http_response_code($status);
    // Never return SQL, credentials, personal data or raw exception messages.
    $specialistUnavailable=$status===409 && $e instanceof DomainException && $e->getMessage()==='CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE';
    $childUnavailable=$status===409 && $e instanceof DomainException && $e->getMessage()==='CUR010_CHILD_OWNER_UNAVAILABLE';
    $ownerReason=Cur010CommandDiagnostics::childOwnerReason($e);
    $reference=Cur010CommandDiagnostics::log($e,$input['request_id']??null,null,$status);
    echo json_encode(['status'=>$specialistUnavailable?'SPECIALIST_EXECUTOR_UNAVAILABLE':(($childUnavailable||$ownerReason!==null)?'CHILD_OWNER_UNAVAILABLE':match($status) {
        401=>'SESSION_REQUIRED',403=>'ACCESS_DENIED',409=>in_array(Cur010CommandDiagnostics::classify($e),['CUR010_ADMISSION_BUSY','CUR010_ORIGINAL_ROOT_MISSING','CUR010_EDITION_BUSY','CUR010_ORIGINAL_RECOVERY_REQUIRED','CUR010_EDITION_IDENTITY_UNVERIFIED','CUR010_ROOT_IDENTITY_UNVERIFIED','CUR010_ROOT_PREVIOUS_STATE_MISMATCH','CUR010_ECONOMIC_SCOPE','CUR010_ECONOMIC_API_UNAVAILABLE'],true)?Cur010CommandDiagnostics::classify($e):'STALE_OR_UNAVAILABLE_EDITION',
        405=>'METHOD_NOT_ALLOWED',413=>'BODY_TOO_LARGE',415=>'JSON_REQUIRED',
        422=>'INVALID_REQUEST',default=>Cur010CommandDiagnostics::classify($e),
    }),'execution_allowed'=>false,'reference'=>$reference,'owner_reason'=>$ownerReason,
        'not_started'=>($input['action']??null)==='confirm' && Cur010CommandDiagnostics::beforeEffects()]+Cur010CommandDiagnostics::developerDiagnostic($e,$reference),JSON_THROW_ON_ERROR);
}
