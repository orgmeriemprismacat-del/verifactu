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
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/UC090SecretaryRequestAccess.php';
    UC090SecretaryRequestAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')) . '/inc/comprovarSessio.php';
    [$actor, $roles] = UC090SecretaryRequestAccess::actor((bool)($configOk ?? false));
    UC090SecretaryRequestAccess::assertCsrf($_POST['csrf'] ?? null);
    $action = $_POST['action'] ?? null;
    $request = $_POST['request_id'] ?? null;
    if (!in_array($action,['open','status'],true)
        || !is_string($request)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$request)!==1) {
        throw new RuntimeException('UC090_INVALID_REQUEST',422);
    }
    $payload = ['action'=>$action,'request_id'=>strtolower($request)];
    if ($action === 'open') {
        $enrollment = $_POST['id_insc'] ?? null;
        $payment = $_POST['uuid_payment'] ?? null;
        $type = $_POST['requested_discount_type'] ?? null;
        if (!is_string($enrollment) || preg_match('/^[1-9][0-9]{0,11}$/D',$enrollment)!==1
            || !is_string($payment)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$payment)!==1
            || !is_string($type) || preg_match('/^[1-9][0-9]?$/D',$type)!==1) {
            throw new RuntimeException('UC090_INVALID_PAYMENT_SCOPE',422);
        }
        $payload['id_insc']=(int)$enrollment;
        $payload['uuid_payment']=strtolower($payment);
        $payload['requested_discount_type']=(int)$type;
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/SifInternalLateDiscountRequestClient.php';
    $result=(new SifInternalLateDiscountRequestClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID') ?: ''),
        (string)(getenv('SIF_INTERNAL_API_SECRET') ?: '')
    ))->call($actor,$roles,$payload);
    if (($result['request_id']??null)!==$payload['request_id']
        || ($result['status']??null)!=='PENDING_COMMERCIAL_REVIEW'
        || ($result['commercial_approval_granted']??null)!==false
        || ($result['financial_effect_authorized']??null)!==false
        || ($result['fiscal_effect_authorized']??null)!==false
        || !is_string($result['source_ref']??null)
        || preg_match('/^UC090\.REQUEST\.[a-f0-9]{64}$/D',$result['source_ref'])!==1) {
        throw new RuntimeException('UC090_SIF_RESPONSE_NOT_CONFIRMED',503);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'result'=>[
        'request_id'=>$result['request_id'],
        'status'=>$result['status'],
        'reused'=>$result['reused']??false,
        'source_ref'=>$result['source_ref'],
    ]],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,409,422,503],true)?$code:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
