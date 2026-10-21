<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Signed internal, SELECT-only receipt status for a particular PACK attempt. */
final class RedsysPackPaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {}

    public function status(\PDO $db, string $dsOrder, int $idpag, string $uuidIntent): array
    {
        if ($idpag < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuidIntent) !== 1) {
            throw SifException::validation('Invalid PACK receipt status selector');
        }
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if (!is_array($intent) || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'PACK'
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || strtolower((string) ($intent['UUID_INTENT'] ?? '')) !== strtolower($uuidIntent)) {
            throw SifException::notFound('PACK receipt status unavailable');
        }
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        // Signed callback custody may survive a failed notification transaction,
        // or quarantine a previously processed order. A visible status must not
        // override an inconsistent signed bank receipt.
        if ($this->signedEvidenceRequiresReview($db, $dsOrder, $notification)) {
            return [
                'ds_order' => $dsOrder, 'idpag' => $idpag,
                'uuid_intent' => strtolower($uuidIntent), 'source_type' => 'PACK',
                'status' => 'REVIEW', 'uuid_payment' => null,
                'invoice_count' => 0, 'document_status' => 'NOT_CHECKED',
            ];
        }
        $job = is_array($notification)
            ? $this->queue->findByNotificationId($db, (int) ($notification['ID'] ?? 0))
            : null;
        // Inspect the physical ledger even for ERROR, cancellation, absent
        // callback or a nonterminal worker. Otherwise a contradictory CHARGE
        // could be displayed as a bank rejection or a fresh PENDING attempt.
        $statement = $db->prepare(
            "SELECT UUID_PAYMENT, DS_ORDER, IDPAG, IMPORT, METODE, SOURCE_CHANNEL, PROVIDER_REF, TIPUS_MOVIMENT, ESTAT
               FROM payment_transaction
              WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
              ORDER BY UUID_PAYMENT LIMIT 2"
        );
        $statement->execute([$dsOrder, $dsOrder]);
        $charges = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $allocations = [];
        $funds = [];
        if (is_array($job) && strtoupper((string) ($job['STATUS'] ?? '')) === 'PROCESSED') {
            // A PROCESSED job is necessary but not sufficient. A charge without
            // complete fiscal allocation must never be shown as CONFIRMED.
            if (count($charges) === 1) {
                $statement = $db->prepare(
                    'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
                           f.ESTAT_FACTURA, f.NUM_VISIBLE AS FISCAL_NUM_VISIBLE,
                           f.BILLING_NIF_CIF AS FISCAL_RECIPIENT_NIF
                       FROM payment_allocation pa
                  LEFT JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
                      WHERE pa.UUID_PAYMENT = ? ORDER BY pa.ID LIMIT 10001'
                );
                $statement->execute([(string) $charges[0]['UUID_PAYMENT']]);
                $allocations = $statement->fetchAll(\PDO::FETCH_ASSOC);
                if (count($allocations) > 10000) $allocations = [];
                $statement = $db->prepare(
                    "SELECT fm.UUID_FACTURA, fm.IMPORT, fm.ID_INSC_DESTI,
                            fm.ID_FACTURA_LINIA, fm.UUID_MOVEMENT,
                            fm.UUID_OPERATION, fm.CORRELATION_ID,
                            fm.CURRENCY, fl.SOURCE_TYPE, fl.SOURCE_ID,
                            o.UUID_MOVEMENT AS OWNER_MOVEMENT,
                            o.UUID_PAYMENT AS OWNER_PAYMENT,
                            o.SOURCE_TYPE AS FUND_OWNER_SOURCE_TYPE,
                            o.PAYER_TYPE AS OWNER_PAYER_TYPE,
                            o.PAYER_REF AS OWNER_PAYER_REF,
                            o.FUND_OWNER_TYPE AS OWNER_FUND_TYPE,
                            o.FUND_OWNER_REF AS OWNER_FUND_REF,
                            o.OWNERSHIP_BASIS AS OWNER_BASIS,
                            o.EVIDENCE_REF AS OWNER_EVIDENCE_REF
                       FROM enrollment_fund_movement fm
                  LEFT JOIN factura_linia fl ON fl.ID = fm.ID_FACTURA_LINIA
                       AND fl.UUID_FACTURA = fm.UUID_FACTURA
                  LEFT JOIN shared_receipt_fund_ownership o
                         ON o.UUID_MOVEMENT = fm.UUID_MOVEMENT
                        AND o.UUID_PAYMENT = fm.UUID_PAYMENT
                      WHERE fm.UUID_PAYMENT = ? AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                   ORDER BY fm.ID LIMIT 20001"
                );
                $statement->execute([(string) $charges[0]['UUID_PAYMENT']]);
                $funds = $statement->fetchAll(\PDO::FETCH_ASSOC);
                if (count($funds) > 20000) $funds = [];
            }
        }
        $result = PackReturnReceiptStatusPolicy::classify(
            $intent, $notification, $job, $charges, $allocations, $funds
        );
        // Only the authenticated PAY service sees these correlation identifiers;
        // the browser adapter exposes the enumerated state, never fiscal IDs.
        return [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'uuid_intent' => strtolower($uuidIntent),
            'source_type' => 'PACK',
            'status' => $result['status'],
            'uuid_payment' => $result['uuid_payment'],
            'invoice_count' => $result['invoice_count'],
            'document_status' => 'NOT_CHECKED',
        ];
    }

    /**
     * Respect the shared signed Redsys callback custody, without modifying it.
     * Legacy receipts with no journal row remain readable. Contradictory,
     * duplicated or quarantined signed evidence is always REVIEW.
     */
    private function signedEvidenceRequiresReview(\PDO $db, string $order, ?array $notification): bool
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 3'
        );
        $stmt->execute([$order, $order]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) return false;
        if (count($rows) !== 1 || ($rows[0]['STATUS'] ?? null) !== 'CAPTURED') return true;
        $signed = $rows[0];
        $hash = $signed['PAYLOAD_HASH'] ?? null;
        $amount = $signed['IMPORT'] ?? null;
        $response = $signed['RESPONSE_CODE'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
            || !is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || $notification === null || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || !is_string($notification['PAYLOAD_HASH'] ?? null)
            || !hash_equals($hash, $notification['PAYLOAD_HASH'])
            || ($notification['IMPORT'] ?? null) !== $amount
            || ($notification['RESPONSE_CODE'] ?? null) !== $response) return true;
        return ($notification['STATUS'] ?? null) !== ((int) $response <= 99 ? 'VALIDATED' : 'ERROR');
    }
}
