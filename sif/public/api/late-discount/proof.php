<?php

declare(strict_types=1);

require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPostpaymentProofCaseJournal;
use Prisma\Sif\Service\LateDiscountPostpaymentProofHttpPolicy;
use Prisma\Sif\Service\LateDiscountPostpaymentProofUploadService;
use Prisma\Sif\Service\LateDiscountPostpaymentPriceAuthorizationJournal;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
$stage = null;
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_PROOF_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 proof processing is disabled.');
    }
    $raw = file_get_contents('php://input',false,null,0,
        LateDiscountPostpaymentProofHttpPolicy::MAX_BODY_BYTES+1);
    if (!is_string($raw)) throw SifException::validation('UC090 proof body unavailable.');
    $config = require dirname(__DIR__,3) . '/config/sif.php';
    $policy = require dirname(__DIR__,3) . '/config/discount-evidence.php';
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($auth['key_id']??''),(string)($auth['secret']??''),
        (int)($auth['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/proof.php');
    $input = LateDiscountPostpaymentProofHttpPolicy::parse($raw);
    unset($raw);
    $attachRoles = array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_PROOF_ATTACH_ROLES')?:''))))));
    $reviewRoles = array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_PROOF_REVIEW_ROLES')?:''))))));
    $priceRoles = array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_PRICE_ALLOWED_ROLES')?:''))))));
    if ($attachRoles===[] || $reviewRoles===[] || $priceRoles===[]) {
        throw SifException::unavailable('UC090 proof permission policy incomplete.');
    }
    $storage = new DiscountEvidencePrivateStorage(
        (string)($policy['private_root']??''),
        (string)($policy['document_root']??''),
        (int)($policy['max_bytes']??0),
        (array)($policy['mime_types']??[])
    );
    $journal = new LateDiscountPostpaymentProofCaseJournal($storage,$attachRoles,$reviewRoles,
        new LateDiscountPostpaymentPriceAuthorizationJournal($priceRoles));
    $request = $input['request_id'];

    // Read-only lock hint. Under every action's writer transaction the intake
    // reader verifies ID_INSC, UUID_PAYMENT, and frozen source again.
    $lookup = $db->prepare('SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT '
        . 'FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2');
    if (!$lookup instanceof PDOStatement || !$lookup->execute([$request])) {
        throw SifException::unavailable('UC090 proof intake lookup unavailable.');
    }
    $found=$lookup->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($found) || count($found)!==1
        || ($found[0]['REQUEST_ID']??null)!==$request
        || preg_match('/^[1-9][0-9]{0,11}$/D',(string)($found[0]['ID_INSC']??''))!==1
        || !is_string($found[0]['UUID_PAYMENT']??null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $found[0]['UUID_PAYMENT'])!==1) {
        throw SifException::conflict('UC090 private review intake missing or ambiguous.');
    }
    $enrollment=(int)$found[0]['ID_INSC'];
    $payment=strtolower($found[0]['UUID_PAYMENT']);
    $action=$input['action'];
    if ($action==='upload') {
        // HMAC authenticates the bounded JSON+binary; never accept a local
        // pathname or original user filename as a source from HTTP.
        $bytes=LateDiscountPostpaymentProofHttpPolicy::evidenceBytes($input);
        unset($input['content_base64']);
        $root=realpath((string)($policy['private_root']??''));
        if ($root===false || !is_dir($root) || !is_writable($root)
            || (fileperms($root)&0077)!==0) {
            throw SifException::unavailable('UC090 private upload staging unavailable.');
        }
        $stage=tempnam($root,'uc090-stage-');
        if (!is_string($stage) || !chmod($stage,0600)
            || file_put_contents($stage,$bytes,LOCK_EX)!==strlen($bytes)) {
            throw SifException::unavailable('UC090 private upload could not be staged.');
        }
        unset($bytes);
        $result=(new LateDiscountPostpaymentProofUploadService($storage,$attachRoles))
            ->upload($db,$actor,$request,$enrollment,$payment,$input['upload_id'],$stage);
        JsonResponse::send(['ok'=>true,'result'=>$result]);
        return;
    }
    if ($db->inTransaction() || !$db->beginTransaction()) {
        throw SifException::unavailable('UC090 proof transaction unavailable.');
    }
    try {
        if ($action==='attach') {
            $result=$journal->attachUploaded($db,$actor,$request,$enrollment,$payment);
        } elseif ($action==='preview') {
            $result=$journal->preview($db,$actor,$request,$enrollment,$payment);
        } elseif ($action==='download') {
            $read=$journal->readForDelivery($db,$actor,$request,$enrollment,$payment);
            $result=['request_id'=>$request,'status'=>'PRIVATE_PROOF_DELIVERED_FOR_HUMAN_REVIEW',
                'content_hash'=>$read['content_hash'],'mime_type'=>$read['mime_type'],
                'size_bytes'=>$read['size_bytes'],
                'content_base64'=>base64_encode($read['bytes'])];
            unset($read);
        } elseif ($action==='review') {
            $result=$journal->approveReview($db,$actor,$request,$enrollment,$payment,
                $input['content_hash'],$input['reason_code'],
                new DateTimeImmutable('now',new DateTimeZone('UTC')),[
                    'eligibility'=>$input['eligibility'],
                    'retroactivity'=>$input['retroactivity'],
                    'subject'=>$input['subject'],
                ]);
        } else {
            throw SifException::validation('UC090 unknown documentary action.');
        }
        if (!$db->commit()) throw new RuntimeException('UC090 proof commit unconfirmed.');
    } catch (Throwable $failure) {
        if ($db->inTransaction()) {
            try { $db->rollBack(); }
            catch (Throwable $error) {
                throw new RuntimeException('UC090 private proof rollback unconfirmed.',0,$failure);
            }
        }
        throw $failure;
    }
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (Throwable $error) {
    $status=$error instanceof SifException?(int)$error->getCode()
        :($error instanceof InvalidArgumentException?422
            :($error instanceof DomainException?409:503));
    JsonResponse::send(['ok'=>false,'status'=>'REVIEW_REQUIRED'],
        in_array($status,[401,403,409,422,503],true)?$status:503);
} finally {
    if (is_string($stage) && is_file($stage) && !is_link($stage)) @unlink($stage);
}
