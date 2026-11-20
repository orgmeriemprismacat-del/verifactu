<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess;
use Prisma\Sif\Service\LateDiscountOriginalQuoteAuthority;
use Prisma\Sif\Service\LateDiscountPostpaymentPriceAuthorizationJournal;
use Prisma\Sif\Service\LateDiscountPostpaymentRequestEvidenceReader;
use Prisma\Sif\Service\LateDiscountPostpaymentRuleRegistryReader;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
try {
    // Never expose the monetary proposal route in PRE or PROD.
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_PRICE_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 price authorization disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw)||strlen($raw)>4096) {
        throw SifException::validation('UC090 price request too large.');
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $internal=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/price.php');

    try{$payload=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
    catch(JsonException){throw SifException::validation('UC090 price body invalid JSON.');}
    if(!is_array($payload)||array_is_list($payload)) {
        throw SifException::validation('UC090 price body must be an object.');
    }
    $action=$payload['action']??null;
    $keys=array_keys($payload);sort($keys,SORT_STRING);
    if (($action==='preview'&&$keys!==['action','intake_request_id'])
        || ($action==='authorize'&&$keys!==[
            'action','after_net_cents','intake_request_id','original_quote_hash'
        ]) || !in_array($action,['preview','authorize'],true)) {
        throw SifException::validation('UC090 price action requires exact fields.');
    }
    $request=$payload['intake_request_id']??null;
    if(!is_string($request)||preg_match(
        '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
        $request
    )!==1)throw SifException::validation('UC090 invalid business request UUID.');
    $request=strtolower($request);
    if($action==='authorize') {
        if(!is_int($payload['after_net_cents']??null)
            || $payload['after_net_cents']<0 || $payload['after_net_cents']>999999999999
            || !is_string($payload['original_quote_hash']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$payload['original_quote_hash'])!==1) {
            throw SifException::validation('UC090 price proposal must use integer cents and F1 hash.');
        }
    }
    $allowed=array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_PRICE_ALLOWED_ROLES')?:''))))));
    if($allowed===[])throw SifException::unavailable('UC090 price actor roles not configured.');

    // Pre-read provides a lock hint, never an entitlement. Every source is
    // revalidated under the enrollment lock inside the transaction.
    $stmt=$db->prepare('SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT '
        .'FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2');
    if(!$stmt instanceof PDOStatement || !$stmt->execute([$request])) {
        throw SifException::unavailable('UC090 intake lookup unavailable.');
    }
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    if(!is_array($rows)||count($rows)!==1||($rows[0]['REQUEST_ID']??null)!==$request
        ||preg_match('/^[1-9][0-9]{0,11}$/D',(string)($rows[0]['ID_INSC']??''))!==1
        ||!is_string($rows[0]['UUID_PAYMENT']??null)
        ||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$rows[0]['UUID_PAYMENT'])!==1) {
        throw SifException::conflict('UC090 request scope is missing or ambiguous.');
    }
    $idInsc=(int)$rows[0]['ID_INSC'];
    $payment=strtolower($rows[0]['UUID_PAYMENT']);
    if($db->inTransaction())throw SifException::conflict('UC090 price cannot inherit transaction.');
    if(!$db->beginTransaction())throw SifException::unavailable('UC090 price transaction unavailable.');
    try {
        $price=new LateDiscountPostpaymentPriceAuthorizationJournal($allowed);
        if($action==='preview') {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$idInsc);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($db,$request,$idInsc,$payment);
            (new LateDiscountPostpaymentCaseAccess($allowed,'UC090_AUTHORIZE_PRICE'))
                ->allowed($db,$actor['actor_id'],$actor['roles'],$intake);
            $rule=(new LateDiscountPostpaymentRuleRegistryReader())->inspect($db,$intake);
            // An F1 with one line is not proof of no prior discounts.
            // The manual price writer applies the same fail-closed rule.
            if (($rule['allows_stacking'] ?? null) !== true) {
                throw new DomainException(
                    'UC090 original discount provenance required for nonstackable price.'
                );
            }
            $original=(new LateDiscountOriginalQuoteAuthority())
                ->inspect($db,$intake);
            $result=[
                'status'=>'PRICE_PREVIEW_REVIEW_ONLY',
                'request_id'=>$request,
                'before_net_cents'=>$original['before_net_cents'],
                'original_quote_hash'=>$original['original_quote_hash'],
                'rule_ref'=>$rule['rule_ref'],
                'rule_version'=>$rule['rule_version'],
                'price_authorized'=>false,
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ];
            $db->rollBack();
        } else {
            $result=$price->authorize($db,$actor,$request,$idInsc,$payment,
                $payload['after_net_cents'],$payload['original_quote_hash'],
                new DateTimeImmutable('now',new DateTimeZone('UTC')));
            if(($result['status']??null)!=='PRICE_AUTHORIZED_REVIEW_PENDING'
                ||($result['fiscal_effect_authorized']??null)!==false
                ||($result['financial_effect_authorized']??null)!==false) {
                throw new DomainException('UC090 price was not authorized.');
            }
            if(!$db->commit())throw new RuntimeException('UC090 price commit unconfirmed.');
        }
    } catch(Throwable $error) {
        if($db->inTransaction())$db->rollBack();
        throw $error;
    }
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch(Throwable $error) {
    $status=$error instanceof SifException?(int)$error->getCode()
        :($error instanceof InvalidArgumentException?422
            :($error instanceof DomainException?409:503));
    http_response_code(in_array($status,[401,403,409,422,503],true)?$status:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
