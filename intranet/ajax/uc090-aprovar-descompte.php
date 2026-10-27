<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');http_response_code(405);
    echo '{"ok":false,"status":"UNAVAILABLE"}';return;
}
try {
    require_once dirname(__DIR__).'/UC090SecretaryApprovalAccess.php';
    UC090SecretaryApprovalAccess::assertEnabled();
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk ?? false));
    UC090SecretaryApprovalAccess::assertCsrf($_POST['csrf'] ?? null);
    $action=$_POST['action'] ?? null;
    $request=$_POST['intake_request_id'] ?? null;
    $approval=$_POST['approval_id'] ?? null;
    $ack=$_POST['approval_request_id'] ?? null;
    if (!in_array($action,['readiness','preview','approve','reviewed-preview','prepare-and-approve'],true)
        || !is_string($request)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$request)!==1
        || !is_string($approval)||preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$approval)!==1
        || !is_string($ack)||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$ack)!==1) {
        throw new RuntimeException('UC090_APPROVAL_INPUT_INVALID',422);
    }
    require_once dirname(__DIR__).'/SifInternalLateDiscountApprovalClient.php';
    $result=(new SifInternalLateDiscountApprovalClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID') ?: ''),
        (string)(getenv('SIF_INTERNAL_API_SECRET') ?: '')
    ))->call($actor,$roles,[
        'action'=>$action,'intake_request_id'=>strtolower($request),
        'approval_id'=>$approval,'approval_request_id'=>$ack,
    ]);
    if ($action === 'readiness') {
        $statuses = [
            'RULE_REVIEW_REQUIRED',
            'FISCAL_SOURCE_REVIEW_REQUIRED',
            'PRICE_REVIEW_REQUIRED',
            'PRIVATE_EVIDENCE_REVIEW_REQUIRED',
            'SOURCES_VERIFIED_NOT_GRANTED',
        ];
        if (($result['approval_id'] ?? null) !== $approval
            || ($result['request_id'] ?? null) !== strtolower($request)
            || !in_array($result['status'] ?? null, $statuses, true)
            || ($result['commercial_grant_recorded'] ?? null) !== false
            || ($result['fiscal_effect_authorized'] ?? null) !== false
            || ($result['financial_effect_authorized'] ?? null) !== false) {
            throw new RuntimeException('UC090_READINESS_ACK_INVALID',503);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'result'=>[
            'status'=>$result['status'],
            'commercial_grant_recorded'=>false,
        ]],JSON_THROW_ON_ERROR);
        return;
    }
    $cents=$result['candidate_reduction_cents'] ?? null;
    if (($result['approval_id']??null)!==$approval
        || !is_int($cents)||$cents<1
        || ($result['fiscal_effect_authorized']??null)!==false
        || ($result['financial_effect_authorized']??null)!==false) {
        throw new RuntimeException('UC090_APPROVAL_ACK_INVALID',503);
    }
    if (in_array($action,['preview','reviewed-preview'],true)) {
        $before=$result['before_net_cents']??null;
        $after=$result['after_net_cents']??null;
        if (($result['status']??null)!=='COMMERCIAL_PREVIEW_REVIEW_ONLY'
            || ($result['commercial_approval_granted']??null)!==false
            || ($result['request_id']??null)!==strtolower($request)
            || !is_int($before)||$before<1
            || !is_int($after)||$after<0||$before-$after!==$cents
            || ($result['private_review_verified']??null)!==true
            || !is_string($result['rule_ref']??null)
            || !is_string($result['rule_version']??null)) {
            throw new RuntimeException('UC090_PREVIEW_ACK_INVALID',503);
        }
        $safe=['status'=>'COMMERCIAL_PREVIEW_REVIEW_ONLY',
            'before_net_cents'=>$before,'after_net_cents'=>$after,
            'candidate_reduction_cents'=>$cents,
            'rule_ref'=>$result['rule_ref'],'rule_version'=>$result['rule_version']];
    } else {
        if (($result['status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($result['intake_status']??null)!=='BOUND_PENDING_FISCAL'
            || !is_bool($result['reused']??null)) {
            throw new RuntimeException('UC090_APPROVAL_ACK_INVALID',503);
        }
        $safe=['status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
            'candidate_reduction_cents'=>$cents,'reused'=>$result['reused']];
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'result'=>$safe],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,409,422,503],true)?$code:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
