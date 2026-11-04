<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false,"status":"UNAVAILABLE"}';
    return;
}
try {
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/UC090SecretaryProofAccess.php';
    UC090SecretaryProofAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')).'/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryProofAccess::actor((bool)($configOk??false));
    UC090SecretaryProofAccess::assertCsrf($_POST['csrf']??null);

    $action=$_POST['action']??null;
    $request=$_POST['request_id']??null;
    if (!is_string($request) || preg_match(
        '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
        $request)!==1
        || !in_array($action,['upload','attach','preview','download','review'],true)) {
        throw new RuntimeException('UC090_PROOF_SCOPE_INVALID',422);
    }
    $request=strtolower($request);
    $payload=['action'=>$action,'request_id'=>$request];
    if ($action==='upload') {
        $upload=$_POST['upload_id']??null;
        if (!is_string($upload)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$upload)!==1
            || !isset($_FILES['proof']) || !is_array($_FILES['proof'])
            || ($_FILES['proof']['error']??null)!==UPLOAD_ERR_OK
            || !is_int($_FILES['proof']['size']??null)
            || $_FILES['proof']['size']<1 || $_FILES['proof']['size']>2097152
            || !is_string($_FILES['proof']['tmp_name']??null)
            || !is_uploaded_file($_FILES['proof']['tmp_name'])) {
            throw new RuntimeException('UC090_PRIVATE_UPLOAD_INVALID',422);
        }
        $bytes=file_get_contents($_FILES['proof']['tmp_name'],false,null,0,2097153);
        if (!is_string($bytes) || strlen($bytes)!==$_FILES['proof']['size']) {
            throw new RuntimeException('UC090_PRIVATE_UPLOAD_SIZE_CHANGED',422);
        }
        $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime,['application/pdf','image/png','image/jpeg'],true)) {
            throw new RuntimeException('UC090_PRIVATE_UPLOAD_MIME_INVALID',422);
        }
        $payload['upload_id']=strtolower($upload);
        $payload['content_base64']=base64_encode($bytes);
        unset($bytes);
    } elseif ($action==='review') {
        $hash=$_POST['content_hash']??null;
        $reason=$_POST['reason_code']??null;
        if (!is_string($hash) || !is_string($reason)
            || preg_match('/^[A-Z][A-Z0-9_.:-]{2,79}$/D',$reason)!==1
            || ($_POST['eligibility']??null)!=='1'
            || ($_POST['retroactivity']??null)!=='1'
            || ($_POST['subject']??null)!=='1') {
            throw new RuntimeException('UC090_MANUAL_REVIEW_DELIVERY_REQUIRED',409);
        }
        UC090SecretaryProofAccess::assertRecentlyDelivered($request,$hash);
        $payload += [
            'content_hash'=>$hash,'reason_code'=>$reason,
            'eligibility'=>true,'retroactivity'=>true,'subject'=>true,
        ];
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/SifInternalLateDiscountProofClient.php';
    $result=(new SifInternalLateDiscountProofClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    ))->call($actor,$roles,$payload);
    if (($result['request_id']??null)!==$request) {
        throw new RuntimeException('UC090_PROOF_ACK_SCOPE_CHANGED',503);
    }
    if ($action==='download') {
        $b64=$result['content_base64']??null;
        $encoded=is_string($b64)?base64_decode($b64,true):false;
        $hash=$result['content_hash']??null;
        $size=$result['size_bytes']??null;
        $mime=$encoded!==false?(new finfo(FILEINFO_MIME_TYPE))->buffer($encoded):false;
        if (($result['status']??null)!=='PRIVATE_PROOF_DELIVERED_FOR_HUMAN_REVIEW'
            || !is_string($encoded) || $encoded==='' || strlen($encoded)>2097152
            || !is_int($size) || $size!==strlen($encoded)
            || !is_string($hash)||preg_match('/^[a-f0-9]{64}$/D',$hash)!==1
            || !hash_equals($hash,hash('sha256',$encoded))
            || !in_array($mime,['application/pdf','image/png','image/jpeg'],true)
            || ($result['mime_type']??null)!==$mime) {
            throw new RuntimeException('UC090_PRIVATE_PROOF_DELIVERY_NOT_VERIFIED',503);
        }
        // A verified delivery authorizes a time-bounded human-review precondition.
        UC090SecretaryProofAccess::markVerifiedDelivery($request,$hash);
        $ext=match($mime){'application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg'};
        header('Content-Type: '.$mime);
        header('Content-Disposition: attachment; filename="justificant-uc090.'.$ext.'"');
        header('Content-Length: '.strlen($encoded));
        echo $encoded;
        return;
    }
    if (in_array($action,['attach','review'],true)
        && (!is_bool($result['reused']??null) || !is_string($result['status']??null))) {
        throw new RuntimeException('UC090_PRIVATE_PROOF_ACK_INVALID',503);
    }
    $expectedStatus=match($action){
        'upload'=>'PRIVATE_UPLOAD_READY_PENDING_ATTACHMENT',
        'attach'=>'PROOF_ATTACHED_PENDING_REVIEW',
        'preview'=>'PROOF_READY_FOR_HUMAN_REVIEW',
        'review'=>'PRIVATE_REVIEW_AUTHORIZED_PENDING_GRANT',
    };
    if (($result['status']??null)!==$expectedStatus
        || ($result['fiscal_effect_authorized']??null)!==false
        || ($result['financial_effect_authorized']??null)!==false) {
        throw new RuntimeException('UC090_PRIVATE_PROOF_ACK_INVALID',503);
    }
    $safe=['request_id'=>$request,'status'=>$expectedStatus];
    if (is_bool($result['reused']??null)) $safe['reused']=$result['reused'];
    if ($action==='preview') {
        if (!is_string($result['content_hash']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['content_hash'])!==1
            || !in_array($result['mime_type']??null,['application/pdf','image/png','image/jpeg'],true)
            || !is_int($result['size_bytes']??null)
            || $result['size_bytes']<1 || $result['size_bytes']>2097152) {
            throw new RuntimeException('UC090_PRIVATE_PROOF_PREVIEW_INVALID',503);
        }
        $safe += ['content_hash'=>$result['content_hash'],
            'mime_type'=>$result['mime_type'],'size_bytes'=>$result['size_bytes']];
    }
    if ($action==='review') UC090SecretaryProofAccess::clearVerifiedDelivery($request);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'result'=>$safe],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,409,422,503],true)?$status:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
