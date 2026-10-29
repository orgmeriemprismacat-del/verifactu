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
        private IncidentRepository $incidents,
        private ?\Prisma\Sif\Repository\PaymentActionEventWriter $paymentEvents = null,
        private string $environment = 'local'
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

        if ($this->paymentEvents === null) {
            $this->ensureIncident($db, $order, $hash, $reason);
            return;
        }
        // Audit incident repair AFTER the independently durable safety barrier.
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => $this->environment],
            ['request_id' => (new \Prisma\Sif\Domain\UuidGenerator())->generate(),
             'actor_id' => 'redsys-signed-review', 'roles' => ['SYSTEM']],
            ['correlation_id' => $order], 'REDSYS_CALLBACK', 'REDSYS_CALLBACK', 'UC086_SIGNED_REVIEW'
        );
        $context['changeset'] = ['scope' => 'SIGNED_REVIEW_INCIDENT', 'evidence_hash' => $hash];
        (new PaymentActionGateway($db, new \Prisma\Sif\Database\TransactionRunner($db), $this->paymentEvents))
            ->run($context, function () use ($db, $order, $hash, $reason): array {
                return ['payment_audit_result' => $this->ensureIncident($db, $order, $hash, $reason)
                    ? 'REUSED' : 'PARTIAL'];
            });
    }

    private function ensureIncident(\PDO $db, string $order, string $hash, string $reason): bool
    {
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
            return true;
        }

        // A canonical first late authorization already creates a durable
        // REDSYS_CALLBACK_LATE_AUTHORIZED incident together with the REVIEW
        // notification. Its signed replay must NOT create a second incident
        // with a different idempotency key merely because the evidence journal
        // now says REVIEW_REQUIRED. This check is restricted to the exact
        // signed hash and the REVIEW notification of this DS_ORDER.
        if ($reason === 'SIGNED_EVIDENCE_REVIEW_REQUIRED'
            && $this->hasCanonicalLateAuthorization($db, $order, $hash)
        ) {
            return true;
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
        return false;
    }

    private function hasCanonicalLateAuthorization(\PDO $db, string $order, string $hash): bool
    {
        // Evidence in REVIEW_REQUIRED is not itself proof that the original
        // canonical handler accepted this receipt. Require an exact matching
        // validated bank notification before reusing its existing incident.
        $receiptQuery = $db->prepare(
            'SELECT DS_ORDER, STATUS, RESPONSE_CODE, SIGNATURE_VALID, PAYLOAD_HASH
             FROM redsys_notifications
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 1'
        );
        $receiptQuery->execute([$order, $order]);
        $receipt = $receiptQuery->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($receipt)
            || ($receipt['DS_ORDER'] ?? null) !== $order
            || ($receipt['STATUS'] ?? null) !== 'REVIEW'
            || !is_string($receipt['RESPONSE_CODE'] ?? null)
            || !ctype_digit($receipt['RESPONSE_CODE'])
            || (int) $receipt['RESPONSE_CODE'] > 99
            || (int) ($receipt['SIGNATURE_VALID'] ?? 0) !== 1
            || !is_string($receipt['PAYLOAD_HASH'] ?? null)
            || !hash_equals($hash, $receipt['PAYLOAD_HASH'])
        ) {
            return false;
        }

        $incidentQuery = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, TIPUS_INCIDENCIA, DETAILS
             FROM errors_verifactu WHERE IDEMPOTENCY_KEY = ? LIMIT 1'
        );
        $incidentQuery->execute(['INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:' . $order]);
        $canonical = $incidentQuery->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($canonical)) {
            // A missing incident is still a real review obligation. Preserve
            // quarantine and allow the generic incident-repair path below.
            return false;
        }

        $details = json_decode((string) ($canonical['DETAILS'] ?? ''), true);
        if (($canonical['TIPUS_INCIDENCIA'] ?? null) !== 'REDSYS_CALLBACK_LATE_AUTHORIZED'
            || !is_string($canonical['SOURCE_TYPE'] ?? null)
            || ($canonical['SOURCE_TYPE'] ?? '') === ''
            || !is_string($canonical['SOURCE_ID'] ?? null)
            || ($canonical['SOURCE_ID'] ?? '') === ''
            || !is_array($details)
            || ($details['ds_order'] ?? null) !== $order
            || ($details['source_type'] ?? null) !== $canonical['SOURCE_TYPE']
            || ($details['source_id'] ?? null) !== $canonical['SOURCE_ID']
            || !is_string($details['uuid_intent'] ?? null)
            || $details['uuid_intent'] === ''
        ) {
            throw new \RuntimeException('REDSYS_CANONICAL_REVIEW_INCIDENT_IDENTITY_CONFLICT');
        }

        // Idempotency: preserve the existing incident's reason, ownership,
        // action journal and lifecycle, including already-resolved incidents.
        return true;
    }
}
