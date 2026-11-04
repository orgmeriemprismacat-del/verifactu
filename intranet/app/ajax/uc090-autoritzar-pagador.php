<?php

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/UC090SecretaryPayerAccess.php';
    UC090SecretaryPayerAccess::enabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')) . '/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryPayerAccess::actor((bool)($configOk ?? false));
    UC090SecretaryPayerAccess::checkCsrf($_POST['csrf'] ?? null);
    $action=$_POST['action'] ?? null;
    $case=$_POST['case_id'] ?? null;
    $id=$_POST['mandate_id'] ?? null;
    if (!in_array($action,['authorize','revoke','status'],true)
        || !is_string($case)
        || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$case) !== 1
        || !is_string($id)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$id) !== 1) {
        throw new RuntimeException('UC090_INVALID_MANDATE_INPUT',422);
    }
    $payload=['action'=>$action,'case_id'=>$case,'mandate_id'=>$id];
    if ($action === 'authorize') {
        $binding=$_POST['identity_binding_id'] ?? null;
        $email=$_POST['verified_contact_email'] ?? null;
        $statement=$_POST['review_statement'] ?? null;
        $ttl=$_POST['ttl_seconds'] ?? null;
        if (($_POST['confirmed'] ?? null) !== '1'
            || !is_string($binding) || strlen($binding) > 120
            || !is_string($email) || filter_var($email,FILTER_VALIDATE_EMAIL) === false
            || !is_string($statement) || strlen(trim($statement)) < 30
            || strlen($statement) > 2000
            || !is_string($ttl)
            || preg_match('/^[1-9][0-9]{1,6}$/D',$ttl) !== 1
            || (int)$ttl < 60 || (int)$ttl > 604800) {
            throw new RuntimeException('UC090_EXPLICIT_MANDATE_REVIEW_REQUIRED',422);
        }
        $file=$_FILES['evidence'] ?? null;
        if (!is_array($file)
            || ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_int($file['size'] ?? null)
            || $file['size'] < 1 || $file['size'] > 2097152
            || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('UC090_PRIVATE_MANDATE_EVIDENCE_REQUIRED',422);
        }
        $bytes=file_get_contents($file['tmp_name']);
        if (!is_string($bytes) || strlen($bytes) !== $file['size']) {
            throw new RuntimeException('UC090_PRIVATE_EVIDENCE_READ_FAILED',503);
        }
        $payload += [
            'identity_binding_id'=>$binding,
            'verified_contact_email'=>$email,
            'review_statement'=>trim($statement),
            'ttl_seconds'=>(int)$ttl,
            'evidence_base64'=>base64_encode($bytes),
        ];
    } elseif ($action === 'revoke'
        && ($_POST['confirmed'] ?? null) !== '1') {
        throw new RuntimeException('UC090_EXPLICIT_REVOCATION_REQUIRED',422);
    }

    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/SifInternalLateDiscountPayerAdminClient.php';
    $result=(new SifInternalLateDiscountPayerAdminClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID') ?: ''),
        (string)(getenv('SIF_INTERNAL_API_SECRET') ?: '')
    ))->call($actor,$roles,$payload);
    if (($result['case_id'] ?? null) !== $case
        || ($result['mandate_id'] ?? null) !== $id
        || ($result['financial_effect_authorized'] ?? null) !== false
        || !in_array($result['status'] ?? null,[
            'PAYER_MANDATE_ACTIVE','PAYER_MANDATE_REVOKED',
            'NOT_RECORDED','PREPARED','ACTIVE','REVOKED',
        ],true)) {
        throw new RuntimeException('UC090_MANDATE_ACK_INVALID',503);
    }
    echo json_encode(['ok'=>true,'result'=>[
        'case_id'=>$case,'mandate_id'=>$id,'status'=>$result['status'],
        'expires_at'=>$result['expires_at'] ?? null,
        'reused'=>($result['reused'] ?? false) === true,
        'financial_effect_authorized'=>false,
    ]],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    echo '{"ok":false,"status":"MANDATE_REVIEW_OR_ACK_REQUIRED"}';
}
