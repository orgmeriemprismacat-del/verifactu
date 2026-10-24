<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientPaymentSlicePlanner;

/**
 * DEC-UC088: conservative, read-only SIF adapter for the FIRST split payment.
 *
 * Does not accept browser billing/participants, create DS_ORDER, or authorize
 * a charge. Caller owns one active transaction; all queries use FOR UPDATE.
 * Any existing invoice, bank movement, legacy origin or in-flight operation
 * fails closed. Subsequent splits require a separate ledger-aware adapter.
 */
final class PackRecipientLockedUnbilledScopeRepository
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';

    public function lockFirstPaymentScope(PDO $db, string $uuidOperation, int $idpag): PackRecipientPaymentSlicePlanner
    {
        // Original strict mode: every commercial line already has its fiscal
        // recipient. Preserve it for previously reconciled complete scopes.
        return $this->lockCompleteScope($db, $uuidOperation, $idpag, null, null);
    }

    /**
     * First receipt with a single selected fiscal recipient, while OTHER
     * commercial enrollments retain PAYER/unconfirmed fiscal ownership.
     * Caller must hold a SIF transaction, verify PAY consent and entitlement.
     * No bank intent, charge, invoice or commercial write is made.
     *
     * @param list<int> $selectedInscriptionIds
     */
    public function lockSelectedFirstPaymentScope(
        PDO $db, string $uuidOperation, int $idpag,
        string $recipientKey, array $selectedInscriptionIds
    ): PackRecipientPaymentSlicePlanner {
        if (preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipientKey) !== 1
            || !array_is_list($selectedInscriptionIds)
            || $selectedInscriptionIds === [] || count($selectedInscriptionIds) > 500) {
            throw SifException::validation('Invalid first PACK recipient selection');
        }
        $selected = [];
        foreach ($selectedInscriptionIds as $id) {
            if (!is_int($id) || $id <= 0 || isset($selected[$id])) {
                throw SifException::validation('Invalid selected PACK enrollment identity');
            }
            $selected[$id] = true;
        }
        return $this->lockCompleteScope($db, $uuidOperation, $idpag,
            $recipientKey, array_keys($selected));
    }

    /** @param ?list<int> $selectedIds */
    private function lockCompleteScope(
        PDO $db, string $uuidOperation, int $idpag,
        ?string $selectedRecipient, ?array $selectedIds
    ): PackRecipientPaymentSlicePlanner {

        if (!$db->inTransaction() || $idpag <= 0
            || preg_match(self::UUID, $uuidOperation) !== 1) {
            throw SifException::conflict('PACK split scope requires a locked canonical SIF operation');
        }

        $operation = $this->one($db,
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT, CURRENCY,
                    CLASSIFICATION, STATUS, UUID_FACTURA, UUID_PAYMENT, UUID_INTENT
               FROM commercial_operation
              WHERE UUID_OPERATION = ? FOR UPDATE', [$uuidOperation]);
        if ($operation === null
            || ($operation['UUID_OPERATION'] ?? null) !== $uuidOperation
            || ($operation['SOURCE_TYPE'] ?? null) !== 'PACK_PAYMENT'
            || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || ($operation['STATUS'] ?? null) !== 'READY_FOR_PAYMENT'
            || !is_string($operation['SOURCE_ID'] ?? null)
            || preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D',
                $operation['SOURCE_ID']) !== 1
            || self::hasIdentifier($operation['UUID_FACTURA'] ?? null)
            || self::hasIdentifier($operation['UUID_INTENT'] ?? null)
            || self::hasIdentifier($operation['UUID_PAYMENT'] ?? null)) {
            throw SifException::conflict('PACK split must not override issued, reserved or unknown operation');
        }
        $total = self::cents($operation['NET_AMOUNT'] ?? null, false);

        // Reconcile the entire physical payment family, not merely the
        // operation UUID's current pointer. A prior PENDING intent or signed
        // callback can represent money already being processed even before
        // payment_transaction exists. Retrying in that window risks a second
        // bank charge. The first-split adapter is intentionally fail-closed.
        if ($this->one($db,
            "SELECT UUID_INTENT FROM redsys_payment_intent
              WHERE IDPAG = ? AND SOURCE_TYPE = 'PACK'
              ORDER BY UUID_INTENT LIMIT 1 FOR UPDATE", [$idpag]) !== null) {
            throw SifException::conflict('PACK prior bank intent requires payment reconciliation');
        }
        if ($this->one($db,
            'SELECT DS_ORDER FROM redsys_notifications
              WHERE IDPAG = ? ORDER BY DS_ORDER LIMIT 1 FOR UPDATE', [$idpag]) !== null) {
            throw SifException::conflict('PACK prior bank callback requires payment reconciliation');
        }

        // Never infer that the first split is unpaid from the absence of a
        // pointer on the operation. A previous charge by the same IDPAG
        // requires a fully ledger-aware second-installment implementation.
        if ($this->one($db,
            'SELECT UUID_PAYMENT FROM payment_transaction
              WHERE IDPAG = ? ORDER BY UUID_PAYMENT LIMIT 1 FOR UPDATE', [$idpag]) !== null) {
            throw SifException::conflict('Existing PACK IDPAG receipt requires fiscal reconciliation');
        }
        if ($this->one($db,
            'SELECT l.UUID_LINE FROM operation_line_invoice_link l
                 JOIN commercial_operation_line c ON c.UUID_LINE = l.UUID_LINE
                WHERE c.UUID_OPERATION = ? ORDER BY l.UUID_LINE LIMIT 1 FOR UPDATE',
            [$uuidOperation]) !== null) {
            throw SifException::conflict('PACK fiscal links require previous-invoice reconciliation');
        }
        if ($this->one($db,
            "SELECT UUID_FACTURA FROM fact_rels
              WHERE SOURCE_TYPE = 'PACK' AND IDPAG = ?
                AND RELATION_TYPE = 'ORIGIN'
              ORDER BY UUID_FACTURA LIMIT 1 FOR UPDATE", [$idpag]) !== null) {
            throw SifException::conflict('PACK legacy fiscal origin requires reconciliation');
        }

        $lines = $this->all($db,
            'SELECT l.UUID_LINE, l.ORDRE, l.LINE_TYPE, l.NET_AMOUNT,
                    l.GROSS_AMOUNT, l.DISCOUNT_AMOUNT, l.SNAPSHOT_JSON,
                    l.TAX_REGIME, l.EXEMPTION_OR_NON_SUBJECT_REASON,
                    l.PARTICIPANT_PARTY_KEY,
                    p.PARTY_KEY, p.PARTY_ROLE, p.NIF_CIF
               FROM commercial_operation_line l
               LEFT JOIN commercial_operation_party p
                 ON p.UUID_OPERATION = l.UUID_OPERATION
                AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
              WHERE l.UUID_OPERATION = ? ORDER BY l.ORDRE FOR UPDATE',
            [$uuidOperation]);
        if (count($lines) < 2 || count($lines) > 500) {
            throw SifException::conflict('PACK split requires a complete bounded commercial family');
        }
        $result = [];
        $sum = 0;
        $seenIds = [];
        $seenLines = [];
        foreach ($lines as $index => $line) {
            $lineUuid = $line['UUID_LINE'] ?? null;
            $lineNif = $line['NIF_CIF'] ?? null;
            if (!is_string($lineUuid) || preg_match(self::UUID, $lineUuid) !== 1
                || isset($seenLines[$lineUuid])
                || (!is_int($line['ORDRE'] ?? null)
                    && (!is_string($line['ORDRE'] ?? null)
                        || preg_match('/^[1-9][0-9]*$/D', $line['ORDRE']) !== 1))
                || (string) $line['ORDRE'] !== (string) ($index + 1)
                || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT'
                || ($line['TAX_REGIME'] ?? null) !== 'EXEMPT'
                || ($line['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                || !is_string($line['PARTICIPANT_PARTY_KEY'] ?? null)
                || $line['PARTICIPANT_PARTY_KEY'] !== ($line['PARTY_KEY'] ?? null)
                || !in_array(($line['PARTY_ROLE'] ?? null),
                    $selectedIds === null ? ['BILLING_RECIPIENT'] : ['BILLING_RECIPIENT', 'PAYER'], true)
                || (($line['PARTY_ROLE'] ?? null) === 'BILLING_RECIPIENT'
                    && (!is_string($lineNif)
                        || preg_match('/^[A-Z0-9]{9}$/D', $lineNif) !== 1))) {
                throw SifException::conflict('PACK split cannot infer a recipient from payer or learner');
            }
            $seenLines[$lineUuid] = true;
            $raw = $line['SNAPSHOT_JSON'] ?? null;
            if (!is_string($raw)) {
                throw SifException::conflict('PACK split lacks immutable enrollment source');
            }
            try {
                $source = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('PACK split has malformed enrollment source');
            }
            $id = is_array($source) ? ($source['source_id'] ?? null) : null;
            if (!is_int($id) || $id <= 0
                || ($source['source_type'] ?? null) !== 'INSCRIPCIO'
                || isset($seenIds[$id])) {
                throw SifException::conflict('PACK split has ambiguous enrollment membership');
            }
            $seenIds[$id] = true;
            $gross = self::cents($line['GROSS_AMOUNT'] ?? null, false);
            $discount = self::cents($line['DISCOUNT_AMOUNT'] ?? null, true);
            $net = self::cents($line['NET_AMOUNT'] ?? null, false);
            if ($gross - $discount !== $net) {
                throw SifException::conflict('PACK locked commercial cents do not balance');
            }
            $sum += $net;

            // Every enrollment must be free of prior issued documents, even
            // when a legacy invoice has no modern operation-line pointer.
            foreach ([
                "SELECT UUID_FACTURA FROM factura_linia
                  WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                  ORDER BY UUID_FACTURA LIMIT 1 FOR UPDATE",
                "SELECT UUID_FACTURA FROM fact_rels
                  WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                    AND RELATION_TYPE = 'ORIGIN'
                  ORDER BY UUID_FACTURA LIMIT 1 FOR UPDATE",
            ] as $sql) {
                if ($this->one($db, $sql, [$id]) !== null) {
                    throw SifException::conflict('PACK split has prior fiscal invoice outside verified scope');
                }
            }
            $fiscalKey = ($line['PARTY_ROLE'] ?? null) === 'BILLING_RECIPIENT'
                ? 'NIF:' . $lineNif : null;
            if ($selectedIds !== null && in_array($id, $selectedIds, true)
                && $fiscalKey !== $selectedRecipient) {
                // A payer-only commercial line is NOT a confirmed invoice
                // receiver even when its NIF matches the checkout person.
                throw SifException::conflict(
                    'Selected PACK enrollment does not have verified fiscal recipient party'
                );
            }
            $result[] = [
                'idpag' => $idpag,
                'id_insc' => $id,
                'uuid_line' => $lineUuid,
                'recipient_key' => $fiscalKey,
                'pending_amount' => self::money($net),
                'invoice_uuid' => null,
                'coverage_status' => 'LOCKED_RECONCILED',
            ];
        }
        if ($sum !== $total) {
            throw SifException::conflict('PACK split contract differs from locked line totals');
        }
        // This plans separate receipts only. It is not a bank reservation,
        // and the caller MUST NOT trust it to authorize a Redsys intent.
        return $selectedIds === null
            ? PackRecipientPaymentSlicePlanner::fromReconciledScope($idpag, $result)
            : PackRecipientPaymentSlicePlanner::fromSelectedUnbilledScope(
                $idpag, $result, $selectedRecipient, $selectedIds
            );
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) {
            throw SifException::conflict('PACK locked fiscal read failed');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) return null;
        if (!is_array($row)) throw SifException::conflict('PACK locked fiscal row malformed');
        return $row;
    }

    /** @return list<array<string,mixed>> */
    private function all(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) {
            throw SifException::conflict('PACK locked line read failed');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw SifException::conflict('PACK locked line family malformed');
        foreach ($rows as $row) {
            if (!is_array($row)) throw SifException::conflict('PACK locked line item malformed');
        }
        return $rows;
    }

    private static function cents(mixed $value, bool $allowZero): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('PACK split money must be exact EUR cents');
        }
        [$whole, $fraction] = explode('.', $value, 2);
        $cents = ((int) $whole * 100) + (int) $fraction;
        if (!$allowZero && $cents <= 0) {
            throw SifException::conflict('PACK split cannot contain zero payable commercial line');
        }
        return $cents;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function hasIdentifier(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
