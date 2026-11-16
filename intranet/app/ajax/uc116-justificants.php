<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');http_response_code(405);echo '{"ok":false,"status":"UNAVAILABLE"}';return;
}
$diagnosticPhase = 'FEATURE_GATE';
$diagnosticAction = null;
try {
    require_once dirname(__DIR__, 2).'/app/UC116SecretaryAccess.php';
    UC116SecretaryAccess::assertEnabled();
    $diagnosticPhase = 'SESSION_RECHECK';
    require dirname(__DIR__, 2).'/app/inc/comprovarSessio.php';
    $diagnosticPhase = 'ACTION';
    $action=$_POST['action']??null;
    $diagnosticAction = $action;
    if(!in_array($action,['list','lookup','preview','download','resolve'],true))
        throw new RuntimeException('UC116_SECRETARY_ACTION_UNAVAILABLE',422);
    $diagnosticPhase = 'SECTION_ACL';
    [$actor,$roles]=UC116SecretaryAccess::actor(
        (bool)($configOk??false),$action==='resolve'?'WRITE':'READ'
    );
    $diagnosticPhase = 'CSRF';
    UC116SecretaryAccess::assertCsrf($_POST['csrf']??null);
    $diagnosticPhase = 'PAYLOAD';
    $env=(string)getenv('SIF_ENV');
    $key=(string)(getenv('SIF_INTERNAL_API_KEY_ID')?:'');
    $secret=(string)(getenv('SIF_INTERNAL_API_SECRET')?:'');
    if($action==='lookup') {
        $keys=array_keys($_POST);sort($keys);
        $id=$_POST['idInsc']??null;
        if($keys!==['action','csrf','idInsc']||!is_string($id)
            ||preg_match('/^[1-9][0-9]{0,9}$/D',$id)!==1||(float)$id>2147483647)
            throw new RuntimeException('UC116_LOOKUP_ID_INVALID',422);
        $id=(int)$id;
        require_once dirname(__DIR__, 2).'/app/SifInternalDiscountEvidenceQueueClient.php';
        $diagnosticPhase = 'CLIENT_CONFIG';
        $client = new SifInternalDiscountEvidenceQueueClient($env,$key,$secret);
        $diagnosticPhase = 'PAY_REQUEST';
        $lookup=$client->lookup($actor,$roles,$id);
        $diagnosticPhase = 'PAY_REPLY';
        // The browser may only receive the exact requested enrollment binding.
        // Never forward operation/subject metadata or an unverified response.
        if(($lookup['id_insc']??null)!==$id||!is_string($lookup['uuid_validation']??null)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$lookup['uuid_validation'])!==1)
            throw new RuntimeException('UC116_LOOKUP_RESPONSE_INVALID',503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'lookup'=>[
            'id_insc'=>$id,'uuid_validation'=>$lookup['uuid_validation'],
        ]],JSON_THROW_ON_ERROR);
        return;
    }
    if($action==='list') {
        require_once dirname(__DIR__, 2).'/app/SifInternalDiscountEvidenceQueueClient.php';
        $after=$_POST['after']??null;
        $diagnosticPhase = 'CLIENT_CONFIG';
        $client = new SifInternalDiscountEvidenceQueueClient($env,$key,$secret);
        $diagnosticPhase = 'PAY_REQUEST';
        $queue=$client->call($actor,$roles,
            $after===null||$after===''?null:UC116SecretaryAccess::validation($after));
        $diagnosticPhase = 'PAY_REPLY';
        if(!is_array($queue['entries']??null)||count($queue['entries'])>30
            ||!is_bool($queue['has_more']??null)
            ||!(is_string($queue['next_after']??null)||($queue['next_after']??null)===null))
            throw new RuntimeException('UC116_QUEUE_RESPONSE_UNAVAILABLE',503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'queue'=>$queue],JSON_THROW_ON_ERROR);
        return;
    }
    $uuid=UC116SecretaryAccess::validation($_POST['uuid_validation']??null);
    require_once dirname(__DIR__, 2).'/app/SifInternalDiscountEvidenceClient.php';
    $url='https://pay-dev.prisma.cat/api/discount-evidence/manage.php';
    $diagnosticPhase = 'CLIENT_CONFIG';
    $client=new SifInternalDiscountEvidenceClient($url,$key,$secret,$env);
    $diagnosticPhase = 'PAY_REQUEST';
    if($action==='preview') {
        $data=$client->call($actor,$roles,['action'=>'preview','uuid_validation'=>$uuid]);
        $diagnosticPhase = 'PAY_REPLY';
        if(($data['uuid_validation']??null)!==$uuid
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($data['content_hash']??''))
            ||!in_array($data['mime_type']??null,['image/jpeg','image/png','application/pdf'],true)
            ||(int)($data['size_bytes']??0)<1 ||(int)$data['size_bytes']>2097152)
            throw new RuntimeException('UC116_PRIVATE_PREVIEW_NOT_CONFIRMED',503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'preview'=>[
            'uuid_validation'=>$uuid,'content_hash'=>$data['content_hash'],
            'mime_type'=>$data['mime_type'],'size_bytes'=>(int)$data['size_bytes']
        ]],JSON_THROW_ON_ERROR);
        return;
    }
    if($action==='download') {
        $data=$client->call($actor,$roles,['action'=>'download','uuid_validation'=>$uuid]);
        $diagnosticPhase = 'DOCUMENT_VERIFICATION';
        $encoded=$data['content_base64']??null;
        $bytes=is_string($encoded)?base64_decode($encoded,true):false;
        $mime=$bytes===false?false:(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!is_string($bytes)||$bytes===''||strlen($bytes)>2097152
            ||!in_array($mime,['image/jpeg','image/png','application/pdf'],true)
            ||$mime!==($data['mime_type']??null)
            ||(int)($data['size_bytes']??0)!==strlen($bytes)
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($data['content_hash']??''))
            ||!hash_equals($data['content_hash'],hash('sha256',$bytes)))
            throw new RuntimeException('UC116_DOCUMENT_DELIVERY_INTEGRITY_FAILED',503);
        $extension=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'};
        if(!isset($_SESSION['uc116_reviewed_hash'])||!is_array($_SESSION['uc116_reviewed_hash']))$_SESSION['uc116_reviewed_hash']=[];
        $_SESSION['uc116_reviewed_hash'][$uuid]=hash('sha256',$bytes);
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="justificant-privat.'.$extension.'"');
        header('Content-Length: '.strlen($bytes));
        echo $bytes;
        return;
    }
    $request=$_POST['request_id']??null;
    $decision=$_POST['decision']??null;
    $hash=$_POST['content_hash']??null;
    if(!is_string($request)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)
        ||!in_array($decision,['APPROVED','REJECTED'],true)
        ||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))
        throw new RuntimeException('UC116_SECRETARY_DECISION_INVALID',422);
    if(($_SESSION['uc116_reviewed_hash'][$uuid]??null)!==$hash)
        throw new RuntimeException('UC116_MANUAL_REVIEW_DOWNLOAD_REQUIRED',409);
    $diagnosticPhase = 'PAY_REQUEST';
    $result=$client->call($actor,$roles,[
        'action'=>'resolve','uuid_validation'=>$uuid,'request_id'=>$request,
        'decision'=>$decision,'content_hash'=>$hash,
    ]);
    $diagnosticPhase = 'PAY_REPLY';
    require_once dirname(__DIR__, 2).'/app/UC116SecretaryResolutionResult.php';
    $confirmed=UC116SecretaryResolutionResult::confirmed($result,$uuid,$decision);
    // Keep the reviewed hash for the exact same SIF idempotent request if the
    // HTTP acknowledgment is lost. SIF rechecks grants and the frozen payload.
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'result'=>$confirmed],JSON_THROW_ON_ERROR);
} catch(Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    header('Content-Type: application/json; charset=utf-8');
    require_once dirname(__DIR__, 2).'/app/IntranetDiscountDocumentFailureDiagnostic.php';
    IntranetDiscountDocumentFailureDiagnostic::report('LOOKUP', $diagnosticPhase, $diagnosticAction, $error, http_response_code());
    $failure=['ok'=>false,'status'=>'REVIEW_REQUIRED'];
    if(http_response_code()===409) $failure['code']=IntranetDiscountDocumentFailureDiagnostic::publicCode($error);
    echo json_encode($failure,JSON_THROW_ON_ERROR);
}

