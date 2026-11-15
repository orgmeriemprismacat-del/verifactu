<?php

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysSignedCallbackReviewService;
use Prisma\Sif\Service\RedsysSignatureValidator;
use Prisma\Sif\Service\RedsysOrderCriticalSection;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Exception\SifException;

try {
    $bootstrap = dirname(__DIR__, 3) . '/src/autoload.php';
    $configPath = dirname(__DIR__, 3) . '/config/sif.php';
    if (!is_file($bootstrap) || !is_file($configPath)) {
        throw new \RuntimeException('REDSYS_CALLBACK_DEPENDENCY_UNAVAILABLE');
    }
    require $bootstrap;
    // PHP form fields may be arrays (e.g. Ds_Signature[]=...), which the
    // shared signature decoder would cast to "Array" and emit a warning.
    // Reject malformed bank envelopes before config/DB, without a warning
    // before the single JSON response or any trusted-evidence write.
    foreach ($_POST as $field => $value) {
        if (in_array(strtolower((string) $field), [
            'ds_signatureversion', 'ds_merchantparameters', 'ds_signature',
        ], true) && !is_string($value)) {
            throw SifException::validation('Invalid Redsys signature envelope');
        }
        // Reject oversized unauthenticated fields before opening a database
        // connection. The signed-evidence journal has the same 16 KiB cap.
        $name = strtolower((string) $field);
        if ($name === 'ds_merchantparameters'
            && is_string($value) && strlen($value) > 16384) {
            throw SifException::validation('Invalid Redsys merchant parameters');
        }
        if ($name === 'ds_signature'
            && is_string($value) && strlen($value) > 256) {
            throw SifException::validation('Invalid Redsys signature');
        }
    }
    $config = require $configPath;
    $db = ConnectionFactory::make($config);
    $merchantCode = trim((string) ($config['redsys']['merchant_code'] ?? ''));
    if ($merchantCode === '') {
        throw new \RuntimeException('SIF_REDSYS_MERCHANT_CODE_NOT_CONFIGURED');
    }
    $validator = new RedsysSignatureValidator(
        (string) ($config['redsys']['merchant_key'] ?? ''),
        $merchantCode
    );
    $service = new RedsysCallbackService(
        new RedsysPaymentIntentRepository(),
        new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(new UuidGenerator()),
        new IncidentRepository()
    );
    // The retired V1 key is only for OLD signed receipts: never let a
    // callback authenticated by it enter the modern fiscal worker.
    $verifiedUsingRetiredKey = false;
    try {
        $payload = $validator->decodeAndVerify($_POST);
    } catch (SifException $signatureFailure) {
        $legacyKey = trim((string) (getenv('SIF_REDSYS_LEGACY_MERCHANT_KEY')
            ?: getenv('REDSYS_LEGACY_MERCHANT_KEY') ?: ''));
        $legacyMerchantCode = trim((string) (
            getenv('SIF_REDSYS_LEGACY_MERCHANT_CODE') ?: $merchantCode
        ));
        if ($signatureFailure->getMessage() !== 'Invalid Redsys signature'
            || ($_POST['Ds_SignatureVersion'] ?? null) !== 'HMAC_SHA256_V1'
            || $legacyKey === '' || $legacyMerchantCode === ''
        ) {
            throw $signatureFailure;
        }
        // This verifies the MAC and the historical merchant identity anew
        // using only the explicitly configured retired V1 credentials.
        $payload = (new RedsysSignatureValidator($legacyKey, $legacyMerchantCode))
            ->decodeAndVerify($_POST);
        $verifiedUsingRetiredKey = true;
    }
    // One DS_ORDER advisory lock serializes authenticated ingress with the
    // fiscal worker, including independent journal commits.
    $redsysOrderLock = RedsysOrderCriticalSection::acquire($db, (string) $payload['ds_order']);
    $response = null;
    try {
    $journal = new RedsysSignedCallbackEvidenceRepository();
    // Separate committed transaction; if canonical processing later rolls
    // back or its HTTP response is lost, the signed receipt survives.
    // Retired-key trust restrictions belong to the FIRST durable commit.
    $evidence = $journal->archiveVerified($db, $payload, $verifiedUsingRetiredKey);
    $order = (string) $evidence['ds_order'];
    $hash = (string) $evidence['payload_hash'];

    $quarantineSigned = static function (string $reason) use (
        $db, $journal, $order, $hash, $evidence, $config, &$response
    ): void {
        (new RedsysSignedCallbackReviewService($journal, new IncidentRepository(),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator()),
            (string) ($config['env'] ?? 'local')))
            ->quarantine($db, $order, $hash, $reason);
        $response = [
            'ok' => true,
            'duplicate' => (bool) $evidence['duplicate'],
            'ds_order' => $order, 'status' => 'REVIEW',
            'queue_status' => null,
        ];
    };

    // Retry incident creation even when the first committed receipt already
    // requires review. Incident storage failure cannot undo the quarantine.
    if ($verifiedUsingRetiredKey) {
        $quarantineSigned('LEGACY_SIGNING_KEY');
        return;
    }
    if ($evidence['review_required']) {
        // Repair a missing incident after a crash/storage failure, without
        // passing the quarantined receipt back into canonical processing.
        $quarantineSigned('SIGNED_EVIDENCE_REVIEW_REQUIRED');
        return;
    }

    try {
        // Authentication and durable signed evidence precede payment auditing.
        // Never copy the signed envelope or decoded bank payload into changesets.
        $auditContext = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->build(
            $config,
            ['request_id' => (new UuidGenerator())->generate(),
             'actor_id' => 'redsys-callback', 'roles' => ['SYSTEM']],
            ['correlation_id' => $order], 'REDSYS_CALLBACK', 'REDSYS_CALLBACK', 'UC086_REDSYS_CALLBACK'
        );
        $result = (new \Prisma\Sif\Service\PaymentActionGateway(
            $db, new \Prisma\Sif\Database\TransactionRunner($db),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator())
        ))->run($auditContext, static function (\PDO $db) use ($service, $payload): array {
            $result = $service->receiveAuthorizedCallbackInTransaction($db, $payload);
            $result['payment_audit_result'] = $result['duplicate'] ? 'REUSED'
                : ($result['status'] === 'REVIEW' ? 'PARTIAL'
                    : ($result['queue_status'] !== null ? 'QUEUED' : 'NO_CHANGE'));
            return $result;
        });
        unset($result['payment_audit_result']);
    } catch (SifException $exception) {
        $quarantine = [
            'Unknown Redsys payment intent' => 'UNKNOWN_SIF_INTENT',
            'Redsys callback does not match payment intent' => 'SIGNED_INTENT_MISMATCH',
            'Contradictory Redsys callback for existing DS_ORDER' => 'SIGNED_OUTCOME_CONFLICT',
        ];
        $message = $exception->getMessage();
        if (!isset($quarantine[$message])) {
            throw $exception;
        }
        $quarantineSigned($quarantine[$message]);
        return;
    }
    if (($result['status'] ?? null) === 'REVIEW') {
        $journal->markReview($db, $order, $hash);
    }
    $response = $result;
    } finally {
        RedsysOrderCriticalSection::release($db, $redsysOrderLock);
        // Publish one response only after cleanup succeeds. A release failure
        // must not append a second JSON document after an already-sent success.
        if ($response !== null) {
            // Only a NEW, committed canonical Redsys ERROR may schedule the
            // immediate CURS mail. REVIEW/duplicate/success/unauthenticated
            // callbacks never send a denial message. The service rechecks
            // terminal bank codes, signed identity and the absence of CHARGE.
            $tryImmediateDenied =
                ($response['status'] ?? null) === 'ERROR'
                && ($response['duplicate'] ?? true) === false
                && ($config['env'] ?? null) === 'development'
                && getenv('SIF_ENV') === 'development'
                && getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') === '1';
            JsonResponse::send($response);
            // Ack Redsys BEFORE trying either the outbox or SMTP. On runtimes
            // without PHP-FPM this fast path is skipped; Comvive's durable
            // planner/worker is the only safe delivery route.
            if ($tryImmediateDenied && function_exists('fastcgi_finish_request')
                && fastcgi_finish_request()) {
                try {
                    $mail = (new \Prisma\Sif\Service\RedsysDeniedImmediateNotice())
                        ->afterBankAcknowledgement($db, $config, (string) $response['ds_order']);
                    if (in_array($mail['status'] ?? null, [
                        'CUTOFF_REQUIRED', 'SMTP_QA_BLOCKED', 'REVIEW_REQUIRED'
                    ], true)) {
                        error_log('REDSYS_DENIED_NOTICE_POSTACK_REVIEW');
                    }
                } catch (\Throwable) {
                    // Already ACKed: never emit a second JSON response, and
                    // never retry the bank charge from a mailer exception.
                    error_log('REDSYS_DENIED_NOTICE_POSTACK_FAILED');
                }
            }
        }
    }
} catch (\Throwable $exception) {
    // Native response also works when autoload/JsonResponse itself failed.
    // Only deliberate client errors retain their public validation message.
    $clientError = $exception instanceof SifException
        && $exception->getCode() >= 400 && $exception->getCode() < 500;
    http_response_code($clientError ? $exception->getCode() : 500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $clientError ? $exception->getMessage() : 'REDSYS_CALLBACK_FAILED',
    ], JSON_INVALID_UTF8_SUBSTITUTE);
}
