<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false,"status":"UNAVAILABLE"}';
    return;
}
try {
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/UC090SecretaryRefundAccess.php';
    UC090SecretaryRefundAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')).'/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryRefundAccess::actor((bool)($configOk??false));
    UC090SecretaryRefundAccess::assertCsrf($_POST['csrf']??null);
    $action=$_POST['action']??null;
    $case=$_POST['case_id']??null;
    $expected=match($action){
        'preview'=>['action','case_id','csrf'],
        'status'=>['action','case_id','csrf','request_id'],
        'confirm'=>['action','case_id','csrf','request_id','confirmed'],
        default=>[],
    };
    $actual=array_keys($_POST);
    sort($expected,SORT_STRING);sort($actual,SORT_STRING);
    if (!in_array($action,['preview','confirm','status'],true)
        || $actual!==$expected
        || !is_string($case)
        || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$case)!==1) {
        throw new RuntimeException('UC090_REFUND_UNEXPECTED_FIELDS',422);
    }
    $payload=['action'=>$action,'case_id'=>$case];
    $contextHash=hash('sha256',json_encode([$actor,$case],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    if ($action==='confirm' || $action==='status') {
        $request=$_POST['request_id']??null;
        if (!is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)!==1) {
            throw new RuntimeException('UC090_REFUND_EXTERNAL_REQUEST_REQUIRED',422);
        }
        $payload['request_id']=$request;
    }
    if ($action==='confirm') {
        $prior=$_SESSION['uc090_refund_displayed_preview']??null;
        if (($_POST['confirmed']??null)!=='1'
            || !is_array($prior)
            || ($prior['context_hash']??null)!==$contextHash
            || ($prior['request_id']??null)!==$payload['request_id']
            || !is_int($prior['at']??null) || $prior['at']>time()
            || time()-$prior['at']>1800
            || !is_string($prior['fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$prior['fingerprint'])!==1) {
            throw new RuntimeException('UC090_REFUND_FRESH_PREVIEW_REQUIRED',409);
        }
        $payload['expected_fingerprint']=$prior['fingerprint'];
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/SifInternalLateDiscountRefundClient.php';
    $ack=(new SifInternalLateDiscountRefundClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    ))->call($actor,$roles,$payload);
    if (($ack['case_id']??null)!==$case
        || ($ack['financial_effect_authorized']??null)!==false
        && array_key_exists('financial_effect_authorized',$ack)) {
        throw new RuntimeException('UC090_REFUND_CANONICAL_ACK_MISMATCH',503);
    }
    if ($action==='preview') {
        $request=$ack['settlement_request_id']??null;
        if (($ack['status']??null)!=='REFUND_CONFIRMED_READY_FOR_SIF'
            || ($ack['refund_registered']??null)!==false
            || ($ack['bank_refund_executed_by_this_service']??null)!==false
            || !is_int($ack['amount_cents']??null) || $ack['amount_cents']<1
            || !is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)!==1
            || !is_string($ack['preview_fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$ack['preview_fingerprint'])!==1) {
            throw new RuntimeException('UC090_REFUND_PREVIEW_NOT_CERTIFIED',503);
        }
        $_SESSION['uc090_refund_displayed_preview']=[
            'context_hash'=>$contextHash,'request_id'=>$request,
            'fingerprint'=>$ack['preview_fingerprint'],'at'=>time()];
        $safe=['status'=>'REFUND_CONFIRMED_READY_FOR_SIF',
            'amount_cents'=>$ack['amount_cents'],'request_id'=>$request,
            'refund_registered'=>false];
    } elseif ($action==='status'
        && ($ack['status']??null)==='REFUND_AWAITING_CANONICAL_LEDGER') {
        $safe=['status'=>'REFUND_AWAITING_CANONICAL_LEDGER',
            'refund_registered'=>false];
    } else {
        if (($ack['status']??null)!=='CANONICAL_EFFECTS_RECORDED'
            || ($ack['choice']??null)!=='REFUND'
            || !is_int($ack['amount_cents']??null) || $ack['amount_cents']<1
            || !is_array($ack['result_uuids']??null)
            || count($ack['result_uuids'])!==1
            || !is_string($ack['result_uuids'][0]??null)) {
            throw new RuntimeException('UC090_REFUND_TERMINAL_ACK_NOT_VERIFIED',503);
        }
        unset($_SESSION['uc090_refund_displayed_preview']);
        $safe=['status'=>'CANONICAL_EFFECTS_RECORDED',
            'choice'=>'REFUND','amount_cents'=>$ack['amount_cents'],
            'refund_uuid_payment'=>$ack['result_uuids'][0],
            'bank_refund_executed_by_this_service'=>false,
            'idempotency_reused'=>(bool)($ack['idempotency_reused']??false)];
    }
    echo json_encode(['ok'=>true,'result'=>$safe],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
} catch (\Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,409,422,503],true)?$status:503);
    echo '{"ok":false,"status":"REFUND_REVIEW_OR_RECOVERY_REQUIRED"}';
}
