<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    header('Allow: POST'); http_response_code(405);
    echo '{"ok":false,"status":"UNAVAILABLE"}'; return;
}
try {
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/UC090SecretaryCreditAccess.php';
    UC090SecretaryCreditAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')).'/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryCreditAccess::actor((bool)($configOk??false));
    UC090SecretaryCreditAccess::assertCsrf($_POST['csrf']??null);
    $action=$_POST['action']??null;
    $case=$_POST['case_id']??null;
    $holder=$_POST['holder_name']??null;
    $fields=match($action) {
        'preview'=>['action','case_id','holder_name','csrf'],
        'status'=>['action','case_id','holder_name','csrf','request_id'],
        'confirm'=>['action','case_id','holder_name','csrf','request_id','confirmed'],
        default=>[],
    };
    $keys=array_keys($_POST);sort($fields,SORT_STRING);sort($keys,SORT_STRING);
    if (!in_array($action,['preview','confirm','status'],true)
        || $keys!==$fields
        || !is_string($case) || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$case)!==1
        || !is_string($holder) || strlen($holder)>180
        || trim($holder)!==$holder || preg_match('//u',$holder)!==1
        || preg_match('/[\x00-\x1f\x7f]/',$holder)!==0
        || preg_match_all('/./us',$holder)<3) {
        throw new RuntimeException('UC090_CREDIT_INVALID_INPUT',422);
    }
    $sourceHash=hash('sha256',json_encode([$actor,$case,$holder],
        JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $p=['action'=>$action,'case_id'=>$case,'holder_name'=>$holder];
    if ($action==='confirm') {
        $saved=$_SESSION['uc090_credit_displayed_preview']??null;
        $request=$_POST['request_id']??null;
        if (($_POST['confirmed']??null)!=='1'
            || !is_array($saved)
            || ($saved['source_hash']??null)!==$sourceHash
            || !is_int($saved['at']??null)
            || $saved['at']>time() || time()-$saved['at']>1800
            || !is_string($saved['fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$saved['fingerprint'])!==1
            || !is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)!==1) {
            throw new RuntimeException('UC090_CREDIT_PREVIEW_REQUIRED',409);
        }
        $p['request_id']=$request;
        $p['expected_fingerprint']=$saved['fingerprint'];
    }
    if ($action==='status') {
        $request=$_POST['request_id']??null;
        if (!is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)!==1) {
            throw new RuntimeException('UC090_CREDIT_STATUS_REQUEST_INVALID',422);
        }
        $p['request_id']=$request;
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')).'/SifInternalLateDiscountCreditClient.php';
    $result=(new SifInternalLateDiscountCreditClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    ))->call($actor,$roles,$p);
    if (($result['case_id']??null)!==$case
        || ($result['financial_effect_authorized']??null)!==false) {
        throw new RuntimeException('UC090_CREDIT_ACK_INVALID',503);
    }
    if ($action==='preview') {
        if (($result['status']??null)!=='CREDIT_READY_PREVIEW'
            || ($result['credit_recorded']??null)!==false
            || !is_int($result['amount_cents']??null)
            || $result['amount_cents']<1
            || !is_string($result['preview_fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['preview_fingerprint'])!==1) {
            throw new RuntimeException('UC090_CREDIT_PREVIEW_ACK_INVALID',503);
        }
        $_SESSION['uc090_credit_displayed_preview']=[
            'source_hash'=>$sourceHash, 'fingerprint'=>$result['preview_fingerprint'],'at'=>time()];
        $safe=['status'=>'CREDIT_READY_PREVIEW','amount_cents'=>$result['amount_cents'],
            'holder_name'=>$holder,'currency'=>'EUR','credit_recorded'=>false];
    } elseif ($action==='status'
        && ($result['status']??null)==='CHOICE_RECORDED_PENDING_SETTLEMENT') {
        if (($result['choice']??null)!=='CREDIT_BALANCE'
            || ($result['credit_recorded']??null)!==false) {
            throw new RuntimeException('UC090_CREDIT_PENDING_STATUS_INVALID',503);
        }
        $safe=['status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
            'credit_recorded'=>false];
    } else {
        if (($result['status']??null)!=='CANONICAL_EFFECTS_RECORDED'
            || ($result['choice']??null)!=='CREDIT_BALANCE'
            || !is_int($result['amount_cents']??null) || $result['amount_cents']<1
            || !is_array($result['result_uuids']??null)
            || !array_is_list($result['result_uuids'])
            || count($result['result_uuids'])!==1
            || !is_string($result['result_uuids'][0]??null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $result['result_uuids'][0])!==1) {
            throw new RuntimeException('UC090_CREDIT_TERMINAL_ACK_INVALID',503);
        }
        unset($_SESSION['uc090_credit_displayed_preview']);
        $safe=['status'=>'CANONICAL_EFFECTS_RECORDED','choice'=>'CREDIT_BALANCE',
            'amount_cents'=>$result['amount_cents'],
            'credit_uuid'=>$result['result_uuids'][0],
            'idempotency_reused'=>(bool)($result['idempotency_reused']??false)];
    }
    echo json_encode(['ok'=>true,'result'=>$safe],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,409,422,503],true)?$code:503);
    echo '{"ok":false,"status":"CREDIT_REVIEW_OR_RECOVERY_REQUIRED"}';
}
