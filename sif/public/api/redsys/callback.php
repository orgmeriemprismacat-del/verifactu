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
    // MAC verified before ANY persistent evidence or economic action.
    $payload = $validator->decodeAndVerify($_POST);
    $journal = new RedsysSignedCallbackEvidenceRepository();
    // Separate committed transaction; if canonical processing later rolls
    // back or its HTTP response is lost, the signed receipt survives.
    $evidence = $journal->archiveVerified($db, $payload);
    $order = (string) $evidence['ds_order'];
    $hash = (string) $evidence['payload_hash'];

    if ($evidence['review_required']) {
        // An unknown/contradictory/expired payment already quarantined may not
        // later be converted into automatic settlement by a replay or new intent.
        JsonResponse::send([
            'ok' => true, 'ds_order' => $order, 'duplicate' => true,
            'status' => 'REVIEW', 'queue_status' => null,
        ]);
        return;
    }

    try {
        $result = $service->receiveCallback($db, $payload, true);
    } catch (SifException $exception) {
        $message = $exception->getMessage();
        // Signed but not attributable to an existing immutable SIF intent, or
        // contradictory to existing evidence. Never invent an IDPAG/invoice.
        $quarantine = [
            'Unknown Redsys payment intent' => 'UNKNOWN_SIF_INTENT',
            'Redsys callback does not match payment intent' => 'SIGNED_INTENT_MISMATCH',
            'Contradictory Redsys callback for existing DS_ORDER' => 'SIGNED_OUTCOME_CONFLICT',
        ];
        if (!isset($quarantine[$message])) {
            throw $exception;
        }
        $reason = $quarantine[$message];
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
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // The signed evidence remains committed; do not claim 200 if the
            // review state and incident cannot be durably committed.
            throw $failure;
        }

        JsonResponse::send([
            'ok' => true,
            'duplicate' => (bool) $evidence['duplicate'],
            'ds_order' => $order,
            'status' => 'REVIEW',
            'queue_status' => null,
        ]);
        return;
    }
    if (($result['status'] ?? null) === 'REVIEW') {
        $journal->markReview($db, $order, $hash);
    }
    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
