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
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/UC090SecretaryPriceAccess.php';
    UC090SecretaryPriceAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')) . '/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryPriceAccess::actor((bool)($configOk??false));
    UC090SecretaryPriceAccess::assertCsrf($_POST['csrf']??null);

    $action=$_POST['action']??null;
    $request=$_POST['intake_request_id']??null;
    if (!in_array($action,['preview','authorize'],true)
        || !is_string($request)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$request)!==1) {
        throw new RuntimeException('UC090_INVALID_PRICE_SCOPE',422);
    }
    $payload=['action'=>$action,'intake_request_id'=>strtolower($request)];
    if($action==='authorize'){
        $amount=$_POST['after_net_cents']??null;
        $hash=$_POST['original_quote_hash']??null;
        if(!is_string($amount) || preg_match('/^(0|[1-9][0-9]{0,11})$/D',$amount)!==1
            || (int)$amount > 999999999999
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1) {
            throw new RuntimeException('UC090_INVALID_PRICE_PROPOSAL',422);
        }
        $payload['after_net_cents']=(int)$amount;
        $payload['original_quote_hash']=$hash;
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/SifInternalLateDiscountPriceClient.php';
    $result=(new SifInternalLateDiscountPriceClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
        (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
    ))->call($actor,$roles,$payload);

    if(($result['request_id']??null)!==strtolower($request)
        || ($result['fiscal_effect_authorized']??null)!==false
        || ($result['financial_effect_authorized']??null)!==false) {
        throw new RuntimeException('UC090_PRICE_ACK_INVALID',503);
    }
    if ($action==='preview') {
        $before=$result['before_net_cents']??null;
        if (($result['status']??null)!=='PRICE_PREVIEW_REVIEW_ONLY'
            || ($result['price_authorized']??null)!==false
            || !is_int($before)||$before<1
            || !is_string($result['original_quote_hash']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['original_quote_hash'])!==1
            || !is_string($result['rule_ref']??null)
            || !is_string($result['rule_version']??null)) {
            throw new RuntimeException('UC090_INVALID_PRICE_PREVIEW',503);
        }
        $safe=['status'=>'PRICE_PREVIEW_REVIEW_ONLY',
            'before_net_cents'=>$before,
            'original_quote_hash'=>$result['original_quote_hash'],
            'rule_ref'=>$result['rule_ref'],'rule_version'=>$result['rule_version']];
    } else {
        if (($result['status']??null)!=='PRICE_AUTHORIZED_REVIEW_PENDING'
            || ($result['commercial_grant_recorded']??null)!==false
            || !is_int($result['after_net_cents']??null)
            || $result['after_net_cents']!==$payload['after_net_cents']
            || ($result['original_quote_hash']??null)!==$payload['original_quote_hash']
            || !is_bool($result['reused']??null)) {
            throw new RuntimeException('UC090_INVALID_PRICE_AUTHORIZATION_ACK',503);
        }
        $safe=['status'=>'PRICE_AUTHORIZED_REVIEW_PENDING',
            'after_net_cents'=>$result['after_net_cents'],
            'reused'=>$result['reused']];
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'result'=>$safe],JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,409,422,503],true)?$status:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
