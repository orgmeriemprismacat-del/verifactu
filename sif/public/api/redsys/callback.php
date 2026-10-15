<?php

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysSignatureValidator;
use Prisma\Sif\Service\RedsysOrderCriticalSection;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Exception\SifException;

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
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
    try {
    $journal = new RedsysSignedCallbackEvidenceRepository();
    // Separate committed transaction; if canonical processing later rolls
    // back or its HTTP response is lost, the signed receipt survives.
    // Retired-key trust restrictions belong to the FIRST durable commit.
    $evidence = $journal->archiveVerified($db, $payload, $verifiedUsingRetiredKey);
    $order = (string) $evidence['ds_order'];
    $hash = (string) $evidence['payload_hash'];

    $quarantineSigned = static function (string $reason) use (
        $db, $journal, $order, $hash, $evidence
    ): void {
        $db->beginTransaction();
        try {
            $journal->markReview($db, $order, $hash);
            (new IncidentRepository())->openDetailedWithJournal($db, [
                'source_type' => 'REDSYS',
                'source_id' => $order,
                'type' => 'REDSYS_SIGNED_REVIEW',
                'message' => json_encode([
                    'ds_order' => $order,
                    'reason_code' => $reason,
                    'evidence_hash' => $hash,
                    'action' => 'FINANCE_RECONCILIATION_NO_AUTO_SETTLEMENT',
                ], JSON_THROW_ON_ERROR),
                'severity' => 'HIGH',
                'correlation_id' => 'REDSYS_SIGNED_REVIEW:' . $order,
                'idempotency_key' => 'REDSYS_SIGNED_REVIEW|' . $order . '|' . substr($hash, 0, 32),
                'reason_code' => $reason,
            ]);
            $db->commit();
        } catch (\Throwable $failure) {
            if ($db->inTransaction()) $db->rollBack();
            throw $failure;
        }
        JsonResponse::send([
            'ok' => true,
            'duplicate' => (bool) $evidence['duplicate'],
            'ds_order' => $order, 'status' => 'REVIEW',
            'queue_status' => null,
        ]);
    };

    // Retry incident creation even when the first committed receipt already
    // requires review. Incident storage failure cannot undo the quarantine.
    if ($verifiedUsingRetiredKey) {
        $quarantineSigned('LEGACY_SIGNING_KEY');
        return;
    }
    if ($evidence['review_required']) {
        // No automatic reprocessing after a review decision, even if a
        // subsequent intent appears with the same legacy DS_ORDER.
        JsonResponse::send([
            'ok' => true, 'ds_order' => $order, 'duplicate' => true,
            'status' => 'REVIEW', 'queue_status' => null,
        ]);
        return;
    }

    try {
        $result = $service->receiveCallback($db, $payload, true);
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
    JsonResponse::send($result);
    } finally {
        RedsysOrderCriticalSection::release($db, $redsysOrderLock);
    }
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
