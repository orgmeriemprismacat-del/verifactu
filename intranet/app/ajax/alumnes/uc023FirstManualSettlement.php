<?php
declare(strict_types=1);

// UC-023 first-manual fiscal/CHARGE command - NEVER a legacy money GET.
// Release is deliberately HARD 503 before session, DB, HMAC or any dispatch.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok'=>false,'status'=>'UNAVAILABLE',
    'invoice_issued'=>false,'payment_registered'=>false,
    'retry_payment'=>false,
],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
return;

$root=dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2);
require_once $root.'/Uc002PaymentAccess.php';
require_once $root.'/IntranetMutationCsrf.php';
require_once $root.'/LegacyInvoiceMutationAuthorization.php';
require_once $root.'/Uc023FirstManualSettlementSessionJournal.php';
require_once $root.'/SifInternalApiClient.php';

$attempted=false;
try {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') {
        throw new RuntimeException('Només POST és admès',405);
    }
    [$actorId,$roles]=Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,$_SERVER);
    $payload=Uc002PaymentAccess::readJson(
        (string)file_get_contents('php://input',false,null,0,2049),
        (string)($_SERVER['CONTENT_TYPE']??'')
    );
    if (array_keys($payload)!==['action','uuid_review']
        || ($payload['action']??null)!=='ISSUE_FIRST_MANUAL_F1'
        || !is_string($payload['uuid_review']??null)) {
        throw new InvalidArgumentException('Només és vàlida la revisió SIF original',422);
    }
    $review=strtolower($payload['uuid_review']);
    if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$review)!==1
        || !is_string($actorId) || trim($actorId)===''
        || !is_array($roles) || !array_is_list($roles) || $roles===[]) {
        throw new InvalidArgumentException('Revisió o operador invàlids',422);
    }
    Uc023FirstManualSettlementSessionJournal::reserve(
        $_SESSION,$actorId,$review
    );
    // Without durable original local reservation, do not emit an HMAC command.
    // A lost SIF COMMIT acknowledgement can conceal an ISSUED F1 and CHARGE.
    if (session_status()===PHP_SESSION_ACTIVE && !session_write_close()) {
        throw new RuntimeException('No s’ha pogut custodiar la comanda fiscal',503);
    }
    $attempted=true;
    $result=(new SifInternalApiClient())->settleUc023FirstManual(
        $actorId,$roles,$review
    );
    if (($result['_http_status']??null)!==200
        || ($result['ok']??null)!==true
        || ($result['status']??null)!=='SIF_ATOMIC_FIRST_MANUAL_SETTLEMENT_COMMITTED'
        || ($result['fiscal_postcondition_verified']??null)!==true
        || ($result['idempotency_reused']??null)!==false
        || ($result['safe_to_repeat_settlement']??null)!==false
        || ($result['retry_payment']??null)!==false
        || !in_array($result['web_projection_status']??null,
            ['PROJECTED','PENDING_OR_REVIEW'],true)
        || !in_array($result['web_summary_status']??null,
            ['VERIFIED','PENDING_OR_REVIEW'],true)
        || !in_array($result['notification_status']??null,
            ['QUEUED_OR_REUSED','PENDING'],true)
        || !is_string($result['uuid_factura']??null)
        || !is_string($result['uuid_payment']??null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $result['uuid_factura'])!==1
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $result['uuid_payment'])!==1) {
        throw new RuntimeException('Resultat fiscal/pagament incert, cal conciliació SIF',409);
    }
    http_response_code(200);
    echo json_encode([
        'ok'=>true,'status'=>'SIF_F1_CHARGE_COMMITTED',
        'uuid_factura'=>$result['uuid_factura'],
        'uuid_payment'=>$result['uuid_payment'],
        'web_projection_status'=>$result['web_projection_status'],
        'web_summary_status'=>$result['web_summary_status'],
        'notification_status'=>$result['notification_status'],
        'payment_registered'=>true,'invoice_issued'=>true,
        'retry_payment'=>false,'safe_to_repeat_settlement'=>false,
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    if ($code<400 || $code>599) $code=503;
    http_response_code($code);
    echo json_encode([
        'ok'=>false,
        'status'=>$attempted?'COMMIT_OUTCOME_UNCERTAIN':'SETTLEMENT_NOT_DISPATCHED',
        // A timed-out HMAC call may have persisted the entire F1+CHARGE.
        // Never claim "not charged" after a dispatch attempt.
        'payment_registered'=>$attempted?null:false,
        'invoice_issued'=>$attempted?null:false,
        'reconciliation_required'=>$attempted,
        'retry_payment'=>false,
        'error'=>$code>=500?'Comprova la factura original al SIF; no tornis a cobrar':$error->getMessage()
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
