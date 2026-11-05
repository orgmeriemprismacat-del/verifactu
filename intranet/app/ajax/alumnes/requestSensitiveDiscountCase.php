<?php

declare(strict_types=1);

// UC-020b SECRETARIA / INTRANET: open PENDING SIF case for an EXISTING operation.
// Disabled by default, DEV only. Never changes WEB, price, invoice or payment.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Content-Type: application/json; charset=utf-8');
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2).'/UC020bSecretaryEvidenceGate.php';

try {
    UC020bSecretaryEvidenceGate::assertEnabled();
    if (getenv('SIF_ENV')!=='development'
        || getenv('SIF_UC020B_INTAKE_DEV_ENABLED')!=='1') {
        throw new \RuntimeException('UC020b case intake unavailable.',503);
    }
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new \RuntimeException('UC020b case intake requires POST.',405);
    }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>2048) {
        throw new \RuntimeException('UC020b case intake body too large.',422);
    }
    require dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2).'/inc/comprovarSessio.php';
    [$actor,$roles]=UC020bSecretaryEvidenceGate::actor((bool)($configOk??false),'request-case');
    UC020bSecretaryEvidenceGate::csrf(
        $_SESSION['csrf_uc020b_evidence']??null,$_POST['csrfToken']??null
    );
    $keys=array_keys($_POST);sort($keys);
    if ($keys!==['csrfToken','discount_type','request_id','subject_party_key','uuid_operation']) {
        throw new \RuntimeException('UC020b intake shape is not allowlisted.',422);
    }
    $operation=$_POST['uuid_operation'];
    $subject=$_POST['subject_party_key'];
    $type=$_POST['discount_type'];
    $businessRequestId=$_POST['request_id'];
    if (!is_string($operation)
        || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D',$operation)!==1
        || !is_string($subject) || preg_match('/^[A-Za-z0-9_.:-]{1,100}$/D',$subject)!==1
        || !is_string($type) || !in_array($type,['5','6','7','8'],true)
        || !is_string($businessRequestId)
        || preg_match('/^[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-4[a-fA-F0-9]{3}-[89abAB][a-fA-F0-9]{3}-[a-fA-F0-9]{12}$/D',$businessRequestId)!==1) {
        throw new \RuntimeException('UC020b pending case identity is malformed.',422);
    }
    require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2).'/SifInternalSensitiveDiscountIntakeClient.php';
    $client=new SifInternalSensitiveDiscountIntakeClient(
        (string)(getenv('SIF_UC020B_INTAKE_URL')?:''),
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    );
    $result=$client->register($actor,$roles,[
        'action'=>'request',
        'uuid_operation'=>strtolower($operation),
        'subject_party_key'=>$subject,
        'discount_type'=>$type,
        'request_id'=>strtolower($businessRequestId),
    ]);
    http_response_code(200);
    echo json_encode(['ok'=>true,'result'=>[
        'uuid_validation'=>$result['uuid_validation'],
        'status'=>'PENDING',
        'idempotency_reused'=>$result['idempotency_reused'],
        'payment_enabled'=>false,'commercial_applied'=>false,
    ]],JSON_THROW_ON_ERROR);
} catch(\Throwable $e) {
    $status=(int)$e->getCode();
    $status=in_array($status,[401,403,405,409,422,503],true)?$status:503;
    http_response_code($status);
    echo json_encode([
        'ok'=>false,'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE',
        'payment_enabled'=>false,
    ],JSON_THROW_ON_ERROR);
}
