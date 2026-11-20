<?php

declare(strict_types=1);

require dirname(__DIR__, 3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPostpaymentApprovalJournal;
use Prisma\Sif\Service\LateDiscountPostpaymentApprovalSourceFactory;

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
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_APPROVAL_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 commercial approval is disabled.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw SifException::validation('UC090 approved request body is too large.');
    }
    $config = require dirname(__DIR__,3).'/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id'] ?? ''),(string)($internal['secret'] ?? ''),
        (int)($internal['max_clock_skew_seconds'] ?? 300)))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/approve.php');
    try { $p = json_decode($raw,true,8,JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw SifException::validation('UC090 approved JSON malformed.'); }
    if (!is_array($p) || array_is_list($p)) {
        throw SifException::validation('UC090 approval requires a JSON object.');
    }
    $keys = array_keys($p);sort($keys,SORT_STRING);
    if ($keys !== ['action','approval_id','approval_request_id','intake_request_id']
        || !in_array($p['action'] ?? null, ['readiness','preview','approve','reviewed-preview','prepare-and-approve','economic-review'], true)) {
        throw SifException::validation('UC090 action must be an exact approval command.');
    }
    $request = $p['intake_request_id'] ?? null;
    $approvalId = $p['approval_id'] ?? null;
    $approvalRequestId = $p['approval_request_id'] ?? null;
    if (!is_string($request) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$request)!==1
        || !is_string($approvalId) || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$approvalId)!==1
        || !is_string($approvalRequestId) || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$approvalRequestId)!==1) {
        throw SifException::validation('UC090 approval identifiers invalid.');
    }
    $roles = array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_APPROVAL_ROLES') ?: ''))))));
    if ($roles === []) throw SifException::unavailable('UC090 approver role policy missing.');
    $secretPolicy = require dirname(__DIR__,3).'/config/discount-evidence.php';
    $storage = new DiscountEvidencePrivateStorage(
        (string)($secretPolicy['private_root'] ?? ''),
        (string)($secretPolicy['document_root'] ?? ''),
        (int)($secretPolicy['max_bytes'] ?? 0),
        (array)($secretPolicy['mime_types'] ?? [])
    );
    // Pre-read only to locate the canonical enrollment flow lock. The full
    // intake + CHARGE binding is checked again under SIF transaction locks.
    $q = $db->prepare('SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT FROM uc090_postpayment_request '
        . 'WHERE REQUEST_ID=? LIMIT 2');
    if (!$q instanceof PDOStatement || !$q->execute([$request])) {
        throw SifException::unavailable('UC090 approval case lookup unavailable.');
    }
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($rows) || count($rows)!==1
        || ($rows[0]['REQUEST_ID'] ?? null)!==$request
        || preg_match('/^[1-9][0-9]{0,11}$/D',(string)($rows[0]['ID_INSC'] ?? ''))!==1
        || !is_string($rows[0]['UUID_PAYMENT'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$rows[0]['UUID_PAYMENT'])!==1) {
        throw SifException::conflict('UC090 case scope is missing or ambiguous.');
    }
    $enrollment = (int)$rows[0]['ID_INSC'];
    $payment = strtolower($rows[0]['UUID_PAYMENT']);
    $source = LateDiscountPostpaymentApprovalSourceFactory::withApprovedPriceAndPrivateReview(
        $request,$actor,$roles,$storage
    );
    $documentaryActions=['reviewed-preview','prepare-and-approve'];
    if (in_array($p['action'], $documentaryActions, true)) {
        $priceRoles=array_values(array_unique(array_filter(array_map('trim',
            explode(',',(string)(getenv('SIF_UC090_PRICE_ALLOWED_ROLES')?:''))))));
        $attachRoles=array_values(array_unique(array_filter(array_map('trim',
            explode(',',(string)(getenv('SIF_UC090_PROOF_ATTACH_ROLES')?:''))))));
        $reviewRoles=array_values(array_unique(array_filter(array_map('trim',
            explode(',',(string)(getenv('SIF_UC090_PROOF_REVIEW_ROLES')?:''))))));
        if ($priceRoles===[]||$attachRoles===[]||$reviewRoles===[]) {
            throw SifException::unavailable('UC090 documentary approval roles are missing.');
        }
        if ($p['action']==='prepare-and-approve') {
            // A single owned transaction seals price + human review + grant,
            // frozen payment coverage and intake link. Actor and amounts come
            // exclusively from previously authorized SIF rows.
            $prepared=\Prisma\Sif\Service\LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview(
                $actor,$roles,$priceRoles,$attachRoles,$reviewRoles,$storage
            );
            $ack=(new \Prisma\Sif\Service\LateDiscountPostpaymentCommercialGrantApplication(
                $prepared,new LateDiscountPostpaymentApprovalJournal(Closure::fromCallable($source))
            ))->execute($db,$request,$approvalId,$approvalRequestId,$enrollment,$payment);
            JsonResponse::send(['ok'=>true,'result'=>[
                'approval_id'=>$ack['approval_id'],
                'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
                'candidate_reduction_cents'=>$ack['candidate_reduction_cents'],
                'reused'=>$ack['reused'],
                'intake_status'=>'BOUND_PENDING_FISCAL',
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ]]);
            return;
        }
    }
    if ($db->inTransaction()) throw SifException::conflict('UC090 approval transaction unavailable.');
    $db->beginTransaction();
    try {
        if ($p['action'] === 'economic-review') {
            // Never interpret the commercial reduction as money owed. The
            // immutable SIF graph and every original CHARGE are re-read.
            // The declared payer is NOT a verified bank or fund owner.
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
                ->lockInscription($db, $enrollment);
            $intake = (new \Prisma\Sif\Service\LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($db, $request, $enrollment, $payment);
            (new \Prisma\Sif\Service\LateDiscountPostpaymentCaseAccess($roles))
                ->allowed($db, $actor['actor_id'], $actor['roles'], $intake);
            $review = \Prisma\Sif\Service\LateDiscountPostpaymentEconomicReviewService
                ::withCanonicalDeclaredPayerSource()
                ->inspect($db, $request, $approvalId, $enrollment, $payment);
            $db->rollBack();
            JsonResponse::send(['ok'=>true,'result'=>[
                'approval_id'=>$approvalId,
                'request_id'=>$request,
                'status'=>'PAYER_AND_FISCAL_REVIEW_REQUIRED',
                'approved_reduction_cents'=>$review['approved_reduction_cents'],
                'remaining_debt_cents'=>$review['remaining_debt_cents'],
                'candidate_surplus_cents'=>$review['candidate_surplus_cents'],
                'shared_line_surplus_cents'=>$review['shared_line_surplus_cents'],
                'candidate_status'=>$review['candidate_status'],
                'reconciliation_complete'=>false,
                'bank_payer_verified'=>false,
                'customer_choice_authorized'=>false,
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ]]);
            return;
        }
        if ($p['action'] === 'readiness') {
            // Case-specific live grants are checked before exposing even the
            // generic missing-source state. No price, file ref or PII returned.
            $ready = (new \Prisma\Sif\Service\LateDiscountPostpaymentApprovalReadinessService(
                $roles, $storage
            ))->inspect($db, $actor, $request, $enrollment, $payment);
            $db->rollBack();
            JsonResponse::send(['ok'=>true,'result'=>[
                'approval_id'=>$approvalId,
                'request_id'=>$request,
                'status'=>$ready['status'],
                'commercial_grant_recorded'=>false,
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ]]);
            return;
        }
        if ($p['action'] === 'reviewed-preview') {
            // Pure, locked diagnostic of the independently stored human price
            // and reviewed proof. No commercial, fiscal or financial writes.
            $quote=(new \Prisma\Sif\Service\LateDiscountPostpaymentDocumentaryGrantPreflight(
                $storage,$roles,$priceRoles,$attachRoles,$reviewRoles
            ))->inspect($db,$actor,$request,$enrollment,$payment);
            $db->rollBack();
            JsonResponse::send(['ok'=>true,'result'=>['approval_id'=>$approvalId]+$quote]);
            return;
        }
        if ($p['action'] === 'preview') {
            // Lock in the same order as approval; do not mutate any commercial,
            // fiscal or money ledger. A later approve always rechecks all data.
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
                ->lockInscription($db, $enrollment);
            $intake = (new \Prisma\Sif\Service\LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($db, $request, $enrollment, $payment);
            $decision = $source($db, $approvalId, $approvalRequestId,
                $intake['source_ref'], $enrollment, $payment);
            $db->rollBack();
            JsonResponse::send(['ok'=>true,'result'=>[
                'status'=>'COMMERCIAL_PREVIEW_REVIEW_ONLY',
                'approval_id'=>$approvalId,
                'request_id'=>$request,
                'before_net_cents'=>$decision['before_net_cents'],
                'after_net_cents'=>$decision['after_net_cents'],
                'candidate_reduction_cents'=>$decision['before_net_cents'] - $decision['after_net_cents'],
                'rule_ref'=>$decision['rule_ref'],
                'rule_version'=>$decision['rule_version'],
                'private_review_verified'=>true,
                'commercial_approval_granted'=>false,
                'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false,
            ]]);
            return;
        }
        $result = (new LateDiscountPostpaymentApprovalJournal(Closure::fromCallable($source)))
            ->recordFromIntakeWithCoverage($db,$request,$approvalId,$approvalRequestId,
                $enrollment,$payment);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    JsonResponse::send(['ok'=>true,'result'=>[
        'approval_id'=>$result['approval_id'],
        'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
        'candidate_reduction_cents'=>$result['candidate_reduction_cents'],
        'reused'=>$result['reused'],
        'intake_status'=>$result['intake_binding']['status'],
        'fiscal_effect_authorized'=>false,
        'financial_effect_authorized'=>false,
    ]]);
} catch (Throwable $e) {
    $status=$e instanceof SifException ? (int)$e->getCode()
        : ($e instanceof InvalidArgumentException ? 422
            : ($e instanceof DomainException ? 409 : 503));
    http_response_code(in_array($status,[401,403,409,422,503],true)?$status:503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"status":"REVIEW_REQUIRED"}';
}
