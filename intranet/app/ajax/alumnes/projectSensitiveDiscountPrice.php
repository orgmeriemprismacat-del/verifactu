<?php

declare(strict_types=1);

// UC-020b Secretary authenticated WEB-INTRANET -> signed PAY projection.
// Distinct from UC-116 private evidence and its UC116_DOC price worker.
// No public price, evidence, invoice, payment or SMTP capability is granted.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 3).'/app/UC020bSecretaryEvidenceGate.php';
require_once dirname(__DIR__, 3).'/app/UC020bSecretaryProjectionGate.php';

$uc020bProjectionPhase = 'FEATURE_GATE';
$uc020bProjectionAction = null;
try {
    UC020bSecretaryEvidenceGate::assertEnabled();
    if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED')==='1')
        && !TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION')) {
        throw new RuntimeException('UC020b secretary price projection not enabled.',503);
    }
    $uc020bProjectionPhase = 'HTTP_METHOD';
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('UC020b price projection requires POST.',405);
    }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>8192 || !empty($_FILES)) {
        throw new RuntimeException('UC020b private projection request too large.',422);
    }

    // A session with documentary DECIDE privileges is an additional gate,
    // NEVER a substitute for UC020B_* action-specific SIF case grants.
    $uc020bProjectionPhase = 'SESSION_RECHECK';
    require dirname(__DIR__, 3).'/app/inc/comprovarSessio.php';
    $uc020bProjectionPhase = 'SECTION_ACL';
    [$actor,$roles]=UC020bSecretaryEvidenceGate::actor(
        (bool)($configOk??false),'resolve'
    );
    $uc020bProjectionPhase = 'CSRF';
    UC020bSecretaryEvidenceGate::csrf(
        $_SESSION['csrf_uc020b_evidence']??null,$_POST['csrfToken']??null
    );
    $uc020bProjectionPhase = 'PAYLOAD';
    $payload=UC020bSecretaryProjectionGate::payload($_POST);
    $uc020bProjectionAction = $payload['action'];
    $uc020bProjectionPhase = 'CLIENT_CONFIG';
    require_once dirname(__DIR__, 3).'/app/SifInternalUC020bProjectionClient.php';
    $client=new SifInternalUC020bProjectionClient(
        (string)(getenv('SIF_UC020B_PROJECTION_URL')?:''),
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    );
    $uc020bProjectionPhase = 'PAY_REQUEST';
    $reply=$client->call(
        $actor,$roles,$payload['action'],$payload['uuid_validation'],
        $payload['request_id'],$payload['proof']??null
    );
    $uc020bProjectionPhase = 'PAY_REPLY';
    $safe=UC020bSecretaryProjectionGate::publicResult(
        $payload['action'],$reply,$payload['uuid_validation'],
        $payload['request_id']
    );
    http_response_code(200);
    echo json_encode($safe,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // Response uncertainty: retry only the SAME business request ID through
    // the recovery action. Never reveal actor, proof, doc type, amount, grant,
    // SIF operation UUID, receipt, request headers or backend SQL details.
    $code=(int)$e->getCode();
    $status=in_array($code,[401,403,405,409,422,503],true)?$code:503;
    http_response_code($status);
    require_once dirname(__DIR__, 3).'/app/IntranetSensitiveDiscountProjectionDiagnostic.php';
    IntranetSensitiveDiscountProjectionDiagnostic::report(
        $uc020bProjectionPhase, $uc020bProjectionAction, $e, $status
    );
    echo json_encode([
        'ok'=>false,
        'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE',
        'payment_enabled'=>false,
    ],JSON_THROW_ON_ERROR);
}
