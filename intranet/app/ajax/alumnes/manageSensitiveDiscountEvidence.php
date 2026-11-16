<?php

declare(strict_types=1);

/** Restricted DEV-only secretary adapter: auth/CSRF → signed UC-116 SIF API. */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 3).'/app/UC020bSecretaryEvidenceGate.php';
$diagnosticPhase = 'FEATURE_GATE';
$diagnosticAction = null;
try {
    UC020bSecretaryEvidenceGate::assertEnabled();
    $diagnosticPhase = 'HTTP_METHOD';
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('Only POST is supported.',405);
    }
    if((int)($_SERVER['CONTENT_LENGTH']??0)>3000000) {
        throw new RuntimeException('Document request too large.',422);
    }
    $diagnosticPhase = 'SESSION_RECHECK';
    require dirname(__DIR__, 3).'/app/inc/comprovarSessio.php';
    $diagnosticPhase = 'ACTION';
    $action=UC020bSecretaryEvidenceGate::action($_POST['action']??null);
    $diagnosticAction = $action;
    if($action==='request-case')throw new RuntimeException('UC020b intake must use its own signed endpoint.',422);
    $diagnosticPhase = 'SECTION_ACL';
    [$actor,$roles]=UC020bSecretaryEvidenceGate::actor((bool)($configOk??false),$action);
    $diagnosticPhase = 'CSRF';
    UC020bSecretaryEvidenceGate::csrf($_SESSION['csrf_uc020b_evidence']??null,$_POST['csrfToken']??null);
    $diagnosticPhase = 'PAYLOAD';
    $payload=UC020bSecretaryEvidenceGate::payload($_POST);
    $diagnosticPhase = 'CLIENT_DEPENDENCY';
    $file=dirname(__DIR__, 3).'/app/SifInternalDiscountEvidenceClient.php';
    if(!is_file($file))throw new RuntimeException('UC116 private client is not integrated.',503);
    require_once $file;
    $diagnosticPhase = 'CLIENT_CONFIG';
    $client=new SifInternalDiscountEvidenceClient(
        (string)(getenv('SIF_UC116_INTERNAL_URL')?:''),
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:''),
        (string)getenv('SIF_ENV')
    );
    // UC-116's current download reply has no explicit UUID case binding.
    // Independently request an authenticated preview for this exact case.
    // The same actor, role, HMAC and per-case SIF grants are checked twice.
    // A concurrent document replacement will mismatch and return 409.
    $diagnosticPhase = 'PAY_REQUEST';
    $approvedPreview=null;
    if($action==='download') {
        $previewReply=$client->call($actor,$roles,[
            'action'=>'preview','uuid_validation'=>$payload['uuid_validation']
        ]);
        $approvedPreview=UC020bSecretaryEvidenceGate::publicResult(
            'preview',$previewReply,$payload['uuid_validation']
        );
    }
    $reply=$client->call($actor,$roles,$payload);
    $diagnosticPhase = 'PAY_REPLY';
    if($action==='download') {
        UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview(
            $reply,$approvedPreview,$payload['uuid_validation']
        );
        $diagnosticPhase = 'DOCUMENT_VERIFICATION';
        $encoded=$reply['content_base64']??null;
        $mime=$reply['mime_type']??null;
        $hash=$reply['content_hash']??null;
        $bytes=is_string($encoded)?base64_decode($encoded,true):false;
        $types=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
        if(!is_string($bytes) || strlen($bytes)<1 || strlen($bytes)>2097152
            || !is_string($mime) || !isset($types[$mime])
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1
            || !is_int($reply['size_bytes']??null) || strlen($bytes)!==$reply['size_bytes']
            || !hash_equals($hash,hash('sha256',$bytes))) {
            throw new RuntimeException('UC020b private evidence bytes cannot be verified.',409);
        }
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="justificant-uc020b.'.$types[$mime].'"');
        header('Content-Length: '.strlen($bytes));
        header('X-UC020B-Content-SHA256: '.$hash);
        http_response_code(200);
        echo $bytes;
        unset($bytes);
        return;
    }
    if(in_array($action,['prepare-enrollment','payment-access'],true)) {
        $result=UC020bSecretaryEvidenceGate::enrollmentResult($action,$reply,$payload['id_insc']);
        if($action==='prepare-enrollment') {
            $result['can_manage_case_access']=false;
            try {
                require_once dirname(__DIR__, 3).'/app/UC020bGrantOwnerAccess.php';
                UC020bGrantOwnerAccess::actor((bool)($configOk??false));
                $result['can_manage_case_access']=true;
            }catch(RuntimeException $ownerError) {
                if(!in_array($ownerError->getCode(),[403,503],true))throw $ownerError;
            }
        }
    }else{
        $result=UC020bSecretaryEvidenceGate::publicResult(
            $action,$reply,$payload['uuid_validation'],
            in_array($action,['resolve','resolve-without-evidence'],true) ? $payload['decision'] : null
        );
    }
    http_response_code(200);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(Throwable $e) {
    $status=(int)$e->getCode();
    $status=in_array($status,[401,403,405,409,422,503],true)?$status:503;
    http_response_code($status);
    require_once dirname(__DIR__, 3).'/app/IntranetDiscountDocumentFailureDiagnostic.php';
    IntranetDiscountDocumentFailureDiagnostic::report('EVIDENCE', $diagnosticPhase, $diagnosticAction, $e, $status);
    $failure=['ok'=>false,'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE'];
    if($status===409) $failure['code']=IntranetDiscountDocumentFailureDiagnostic::publicCode($e);
    echo json_encode($failure,JSON_THROW_ON_ERROR);
}
