<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedPaymentFiscalRecipientScopePolicy;

/**
 * UC-088: locked, read-only first-payment scope for per-enrollment recipients.
 *
 * Conservative v1: verifies the COMPLETE SIF commercial family and explicitly
 * requires no preceding payment, prior F1, or unresolved bank intent. This
 * avoids guessing historic balance/recipient ownership. Subsequent fractions
 * need a separate reviewed existing-invoice/funds reconciler.
 *
 * An authenticated checkout still has to freeze the selection in a signed SIF
 * intent before any CHARGE. This reader creates neither intents nor invoices.
 */
final class SharedPaymentFirstUnbilledScopeRepository
{
    public function planLocked(
        PDO $db,
        string $uuidOperation,
        int $idpag,
        string $recipientKey,
        string $amount,
        array $selectedInscriptionIds
    ): array {
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC-088 recipient selection requires an active SIF transaction');
        }
        if ($idpag <= 0 || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $uuidOperation) !== 1) {
            throw SifException::validation('UC-088 requires canonical operation identity and IDPAG');
        }
        $uuidOperation = strtolower($uuidOperation);
        $operation = $this->row($db,
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT, UUID_FACTURA, UUID_PAYMENT, UUID_INTENT,
                    CURRENCY, PRODUCT_TYPE, CLASSIFICATION, STATUS
             FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE', [$uuidOperation]);
        if ($operation === null) {
            throw SifException::conflict('UC-088 fiscal operation not found in SIF');
        }
        $type = $operation['SOURCE_TYPE'] ?? null;
        $source = $operation['SOURCE_ID'] ?? null;
        $matchesSource = is_string($source) && (
            ($type === 'PACK_PAYMENT'
                && preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D', $source) === 1)
            || ($type === 'GRUP_INVOICE' && $source === 'IDPAG:' . $idpag)
        );
        $expectedProduct = $type === 'PACK_PAYMENT' ? 'PACK' : 'GRUP';
        $expectedStatus = $type === 'PACK_PAYMENT' ? 'READY_FOR_PAYMENT' : 'READY_FOR_INVOICE';
        if (!$matchesSource
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || ($operation['PRODUCT_TYPE'] ?? null) !== $expectedProduct
            || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || ($operation['STATUS'] ?? null) !== $expectedStatus
            || trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== ''
            || !array_key_exists('UUID_INTENT', $operation)
            || trim((string) ($operation['UUID_INTENT'] ?? '')) !== '') {
            throw SifException::conflict('UC-088 operation already has fiscal/payment identity or mismatched IDPAG');
        }

        $rows = $this->rows($db,
            'SELECT l.UUID_LINE, l.ORDRE, l.LINE_TYPE, l.NET_AMOUNT,
                    l.SNAPSHOT_JSON, l.PARTICIPANT_PARTY_KEY,
                    p.PARTY_KEY, p.PARTY_ROLE, p.NIF_CIF
             FROM commercial_operation_line l
             LEFT JOIN commercial_operation_party p
               ON p.UUID_OPERATION = l.UUID_OPERATION
              AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
             WHERE l.UUID_OPERATION = ? ORDER BY l.ORDRE FOR UPDATE', [$uuidOperation]);
        if ($rows === [] || count($rows) > 500) {
            throw SifException::conflict('UC-088 needs complete bounded per-line SIF fiscal ownership');
        }

        $locked = [];
        $seenIds = [];
        $seenUuids = [];
        $totalCents = 0;
        foreach ($rows as $i => $line) {
            $snapshot = json_decode((string) ($line['SNAPSHOT_JSON'] ?? ''), true);
            $rawId = is_array($snapshot) ? ($snapshot['source_id'] ?? null) : null;
            $id = is_int($rawId) ? $rawId
                : (is_string($rawId) && preg_match('/^[1-9][0-9]*$/D', $rawId) === 1
                    && (string) (int) $rawId === $rawId ? (int) $rawId : 0);
            $uuid = $line['UUID_LINE'] ?? null;
            $key = $line['PARTY_KEY'] ?? null;
            $nif = $line['NIF_CIF'] ?? null;
            $net = $this->cents($line['NET_AMOUNT'] ?? null);
            if ($id <= 0 || (isset($seenIds[$id]) && $seenIds[$id] !== $nif)
                || !is_string($uuid) || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $uuid) !== 1
                || isset($seenUuids[strtolower($uuid)])
                || (int) ($line['ORDRE'] ?? 0) !== $i + 1
                || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT'
                || ($line['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || !is_string($key) || $key === ''
                || ($line['PARTICIPANT_PARTY_KEY'] ?? null) !== $key
                || !is_string($nif) || preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1
                || !is_array($snapshot) || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO'
                || $net <= 0) {
                throw SifException::conflict('UC-088 has unverified immutable per-enrollment fiscal ownership');
            }
            $seenIds[$id] = $nif;
            $seenUuids[strtolower($uuid)] = true;
            $totalCents += $net;
            $locked[] = [
                'id_insc' => $id,
                'uuid_line' => strtolower($uuid),
                'recipient_key' => 'NIF:' . $nif,
                'pending_amount' => $this->money($net),
            ];
        }
        if ($totalCents !== $this->cents($operation['NET_AMOUNT'] ?? null)) {
            throw SifException::conflict('UC-088 locked fiscal owner lines differ from commercial total');
        }

        // Detect ANY old F1, including direct or historic issuers that never
        // wrote a commercial line link. Do not treat missing links as no debt.
        if ($this->rows($db,
            'SELECT l.UUID_LINE FROM operation_line_invoice_link l
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             WHERE col.UUID_OPERATION = ? ORDER BY l.UUID_LINE FOR UPDATE', [$uuidOperation]) !== []) {
            throw SifException::conflict('UC-088 prior fiscal links require a reconciled installment reader');
        }
        foreach (array_keys($seenIds) as $inscriptionId) {
            foreach ([
                "SELECT UUID_FACTURA FROM factura_linia
                 WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? ORDER BY ID FOR UPDATE",
                "SELECT UUID_FACTURA FROM fact_rels
                 WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                 ORDER BY ID FOR UPDATE",
            ] as $sql) {
                if ($this->rows($db, $sql, [$inscriptionId]) !== []) {
                    throw SifException::conflict('UC-088 enrollment has prior fiscal coverage outside the new scope');
                }
            }
        }
        if ($type === 'PACK_PAYMENT'
            && $this->rows($db,
                "SELECT UUID_FACTURA FROM fact_rels
                 WHERE SOURCE_TYPE = 'PACK' AND IDPAG = ?
                 ORDER BY ID FOR UPDATE", [$idpag]) !== []) {
            throw SifException::conflict('UC-088 PACK contains prior fiscal origin');
        }
        if ($this->rows($db,
            'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG = ?
             ORDER BY UUID_PAYMENT FOR UPDATE', [$idpag]) !== []) {
            throw SifException::conflict('UC-088 earlier payment requires reconciled per-recipient coverage');
        }
        if ($this->rows($db,
            'SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG = ?
             ORDER BY UUID_INTENT FOR UPDATE', [$idpag]) !== []) {
            throw SifException::conflict('UC-088 existing bank intent must be retired or replayed');
        }

        $result = SharedPaymentFiscalRecipientScopePolicy::plan(
            $idpag, $recipientKey, $amount, $selectedInscriptionIds, $locked
        );
        $result['uuid_operation'] = $uuidOperation;
        $result['source_type'] = $type;
        $result['coverage_status'] = 'FIRST_UNBILLED_SIF_LOCKED';
        return $result;
    }

    private function row(PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('UC-088 SIF locked read unavailable');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function rows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('UC-088 SIF locked read unavailable');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('UC-088 SIF locked rows missing');
        }
        return $rows;
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('UC-088 requires exact fiscal amount in cents');
        }
        [$whole, $decimal] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function money(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
}
