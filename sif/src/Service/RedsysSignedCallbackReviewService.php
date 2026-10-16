<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

/** Caller holds RedsysOrderCriticalSection throughout both durable phases. */
final class RedsysSignedCallbackReviewService
{
    public function __construct(
        private RedsysSignedCallbackEvidenceRepository $journal,
        private IncidentRepository $incidents
    ) {}

    public function quarantine(\PDO $db, string $order, string $hash, string $reason): void
    {
        if ($db->inTransaction()) {
            throw new \RuntimeException('REDSYS_REVIEW_REQUIRES_OWN_TRANSACTION');
        }
        // Never couple the safety barrier to availability of incident storage.
        // A retry sees REVIEW_REQUIRED even if phase two fails or we crash.
        $db->beginTransaction();
        try {
            $this->journal->markReview($db, $order, $hash);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }

        $key = 'REDSYS_SIGNED_REVIEW|' . $order . '|' . substr($hash, 0, 32);
        $query = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, TIPUS_INCIDENCIA, DETAILS
             FROM errors_verifactu WHERE IDEMPOTENCY_KEY = ? LIMIT 1'
        );
        $query->execute([$key]);
        $existing = $query->fetch(\PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            $details = json_decode((string) ($existing['DETAILS'] ?? ''), true);
            // A replay may no longer know the original reason. Preserve that
            // incident verbatim; do not replace its payload or reopen it.
            if (($existing['SOURCE_TYPE'] ?? null) !== 'REDSYS'
                || ($existing['SOURCE_ID'] ?? null) !== $order
                || ($existing['TIPUS_INCIDENCIA'] ?? null) !== 'REDSYS_SIGNED_REVIEW'
                || !is_array($details)
                || ($details['ds_order'] ?? null) !== $order
                || ($details['evidence_hash'] ?? null) !== $hash
                || ($details['action'] ?? null) !== 'FINANCE_RECONCILIATION_NO_AUTO_SETTLEMENT'
            ) {
                throw new \RuntimeException('REDSYS_REVIEW_INCIDENT_IDENTITY_CONFLICT');
            }
            return;
        }

        $this->incidents->openDetailedWithJournal($db, [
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
            'idempotency_key' => $key,
            'reason_code' => $reason,
        ]);
    }
}
