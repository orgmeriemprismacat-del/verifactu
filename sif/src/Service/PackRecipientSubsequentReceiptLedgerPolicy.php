<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: PURE reconciliation for a subsequent PACK receipt, not an issuer.
 *
 * Every input must be the COMPLETE SIF-locked commercial, fiscal and bank
 * family for one IDPAG. The caller must prove origin/locks and bank HMAC;
 * this class never creates DS_ORDER, UUID_PAYMENT, F1 or fund movements.
 * A missing/ambiguous historic row is REVIEW (fail-closed), not zero debt.
 */
final class PackRecipientSubsequentReceiptLedgerPolicy
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';
    private const NIF = '/^NIF:[A-Z0-9]{9}$/D';
    private const MONEY = '/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D';

    /**
     * @param list<array<string,mixed>> $lines Complete locked commercial lines
     * @param list<array<string,mixed>> $invoices Valid, nonrectified F1 coverage
     * @param list<array<string,mixed>> $charges Final verified physical CHARGEs
     * @param list<array<string,mixed>> $allocations Final invoice allocations
     * @param list<array<string,mixed>> $unsettledIntents Unreconciled bank intents
     * @param list<int> $selectedIds Selected enrollments for next CHARGE
     */
    public static function planNext(
        int $idpag,
        array $lines,
        array $invoices,
        array $charges,
        array $allocations,
        array $unsettledIntents,
        string $recipientKey,
        array $selectedIds,
        string $amount
    ): array {
        if ($idpag <= 0 || preg_match(self::NIF, $recipientKey) !== 1
            || !self::bounded($lines, 2, 500)
            || !self::bounded($invoices, 0, 2000)
            || !self::bounded($charges, 1, 2000)
            || !self::bounded($allocations, 1, 4000)
            || !self::bounded($unsettledIntents, 0, 2000)
            || !self::bounded($selectedIds, 1, 500)) {
            throw SifException::validation('Invalid UC088 subsequent receipt ledger scope');
        }
        if ($unsettledIntents !== []) {
            throw SifException::conflict('PACK has outstanding bank intent; reconcile before another CHARGE');
        }
        $requested = self::cents($amount);
        if ($requested <= 0) {
            throw SifException::validation('PACK subsequent receipt must be positive');
        }
        $linesByUuid = [];
        $ids = [];
        foreach ($lines as $line) {
            $uuid = $line['uuid_line'] ?? null;
            $id = $line['id_insc'] ?? null;
            $key = $line['recipient_key'] ?? null;
            if (!is_array($line) || ($line['idpag'] ?? null) !== $idpag
                || ($line['coverage_status'] ?? null) !== 'LOCKED_RECONCILED'
                || !self::uuid($uuid) || !is_int($id) || $id <= 0
                || isset($ids[$id]) || isset($linesByUuid[$uuid])
                || ($key !== null && (!is_string($key) || preg_match(self::NIF, $key) !== 1))) {
                throw SifException::conflict('PACK subsequent commercial family is incomplete or duplicated');
            }
            $net = self::cents($line['commercial_net_amount'] ?? null);
            if ($net <= 0) {
                throw SifException::conflict('PACK commercial net cannot be empty');
            }
            $linesByUuid[$uuid] = [
                'id_insc' => $id, 'recipient_key' => $key,
                'net' => $net, 'paid' => 0, 'covered' => 0,
            ];
            $ids[$id] = $uuid;
        }
        $invoiceRows = [];
        $invoiceRecipients = [];
        foreach ($invoices as $invoice) {
            $invoiceUuid = $invoice['uuid_factura'] ?? null;
            $lineUuid = $invoice['uuid_line'] ?? null;
            $key = $invoice['recipient_key'] ?? null;
            if (!is_array($invoice) || !self::uuid($invoiceUuid)
                || !self::uuid($lineUuid) || !isset($linesByUuid[$lineUuid])
                || !is_string($key) || preg_match(self::NIF, $key) !== 1
                || ($invoice['status'] ?? null) !== 'ISSUED_VALID'
                || $linesByUuid[$lineUuid]['recipient_key'] !== $key) {
                throw SifException::conflict('PACK invoice coverage is not a valid frozen recipient document');
            }
            if (isset($invoiceRecipients[$invoiceUuid])
                && $invoiceRecipients[$invoiceUuid] !== $key) {
                throw SifException::conflict('One F1 cannot cover different fiscal recipients');
            }
            $invoiceRecipients[$invoiceUuid] = $key;
            $rowKey = $invoiceUuid . '|' . $lineUuid;
            if (isset($invoiceRows[$rowKey])) {
                throw SifException::conflict('Duplicate PACK invoice-to-line coverage');
            }
            $covered = self::cents($invoice['covered_amount'] ?? null);
            if ($covered <= 0) {
                throw SifException::conflict('Zero fiscal invoice coverage');
            }
            $invoiceRows[$rowKey] = ['covered' => $covered, 'assigned' => 0];
            $linesByUuid[$lineUuid]['covered'] += $covered;
            if ($linesByUuid[$lineUuid]['covered'] > $linesByUuid[$lineUuid]['net']) {
                throw SifException::conflict('Issued F1s cover more than original commercial line');
            }
        }
        $chargeRows = [];
        $orders = [];
        foreach ($charges as $charge) {
            $uuid = $charge['uuid_payment'] ?? null;
            $order = $charge['ds_order'] ?? null;
            $key = $charge['recipient_key'] ?? null;
            if (!is_array($charge) || ($charge['idpag'] ?? null) !== $idpag
                || !self::uuid($uuid) || isset($chargeRows[$uuid])
                || !is_string($order) || preg_match('/^[A-Za-z0-9]{4,40}$/D', $order) !== 1
                || isset($orders[$order])
                || !is_string($key) || preg_match(self::NIF, $key) !== 1
                || ($charge['status'] ?? null) !== 'PROCESSED') {
                throw SifException::conflict('Unverified, repeated or ambiguous historical PACK CHARGE');
            }
            $total = self::cents($charge['amount'] ?? null);
            if ($total <= 0) {
                throw SifException::conflict('Historical PACK CHARGE has no positive funds');
            }
            $orders[$order] = true;
            $chargeRows[$uuid] = ['recipient_key' => $key, 'amount' => $total, 'assigned' => 0];
        }

        $allocationPairs = [];
        foreach ($allocations as $allocation) {
            $payment = $allocation['uuid_payment'] ?? null;
            $invoice = $allocation['uuid_factura'] ?? null;
            $line = $allocation['uuid_line'] ?? null;
            if (!is_array($allocation) || !self::uuid($payment)
                || !self::uuid($invoice) || !self::uuid($line)
                || !isset($chargeRows[$payment]) || !isset($linesByUuid[$line])) {
                throw SifException::conflict('PACK history has unknown payment, invoice or commercial line');
            }
            $pair = $invoice . '|' . $line;
            $unique = $payment . '|' . $pair;
            if (isset($allocationPairs[$unique]) || !isset($invoiceRows[$pair])) {
                throw SifException::conflict('PACK payment has duplicate/unissued invoice allocation');
            }
            $allocationPairs[$unique] = true;
            $key = $chargeRows[$payment]['recipient_key'];
            if ($linesByUuid[$line]['recipient_key'] !== $key
                || $invoiceRecipients[$invoice] !== $key) {
                throw SifException::conflict('One UUID_PAYMENT cannot cover another fiscal recipient');
            }
            $cents = self::cents($allocation['amount'] ?? null);
            if ($cents <= 0) {
                throw SifException::conflict('PACK historical payment allocation is not positive');
            }
            $invoiceRows[$pair]['assigned'] += $cents;
            $chargeRows[$payment]['assigned'] += $cents;
            $linesByUuid[$line]['paid'] += $cents;
            if ($invoiceRows[$pair]['assigned'] > $invoiceRows[$pair]['covered']
                || $linesByUuid[$line]['paid'] > $linesByUuid[$line]['net']) {
                throw SifException::conflict('PACK historical amount double spends invoice or line coverage');
            }
        }
        $paidBefore = 0;
        foreach ($chargeRows as $row) {
            if ($row['amount'] !== $row['assigned']) {
                throw SifException::conflict('PACK historic CHARGE has incomplete invoice allocation');
            }
            $paidBefore += $row['amount'];
        }

        $selected = [];
        foreach ($selectedIds as $id) {
            if (!is_int($id) || $id <= 0 || isset($selected[$id]) || !isset($ids[$id])) {
                throw SifException::validation('Invalid selected PACK enrollment');
            }
            $selected[$id] = true;
        }
        $candidates = [];
        $recipientAvailable = 0;
        foreach ($linesByUuid as $uuid => $line) {
            $remain = $line['net'] - $line['paid'];
            if ($line['recipient_key'] === $recipientKey) {
                $recipientAvailable += $remain;
            }
            if (isset($selected[$line['id_insc']])) {
                if ($line['recipient_key'] !== $recipientKey || $remain <= 0) {
                    throw SifException::conflict('Selected PACK enrollment lacks this fiscal recipient or funds');
                }
                $candidates[] = [
                    'uuid_line' => $uuid, 'id_insc' => $line['id_insc'], 'pending' => $remain
                ];
            }
        }
        $available = array_sum(array_column($candidates, 'pending'));
        if (count($candidates) !== count($selected) || $requested > $available) {
            throw SifException::conflict('PACK receipt exceeds only the selected recipient pending share');
        }
        usort($candidates, static fn(array $a,array $b): int =>
            ($a['id_insc'] <=> $b['id_insc']) ?: strcmp($a['uuid_line'], $b['uuid_line']));
        $allocationsNext = [];
        $unassigned = $requested;
        foreach ($candidates as $candidate) {
            if ($unassigned <= 0) break;
            $apply = min($candidate['pending'], $unassigned);
            $allocationsNext[] = [
                'id_insc' => $candidate['id_insc'], 'uuid_line' => $candidate['uuid_line'],
                'amount' => self::money($apply)
            ];
            $unassigned -= $apply;
        }
        if ($unassigned !== 0 || count($allocationsNext) !== count($selected)) {
            throw SifException::conflict('Each selected PACK enrollment must receive positive cents');
        }
        $canonicalSelectedIds = array_keys($selected);
        sort($canonicalSelectedIds, SORT_NUMERIC);
        return [
            'idpag' => $idpag, 'recipient_key' => $recipientKey,
            'receipt_amount' => self::money($requested),
            'paid_before' => self::money($paidBefore),
            'selected_available_before' => self::money($available),
            'selected_remaining_after' => self::money($available - $requested),
            'recipient_remaining_after' => self::money($recipientAvailable - $requested),
            'previous_charge_count' => count($chargeRows),
            'selected_inscription_ids' => $canonicalSelectedIds,
            'allocations' => $allocationsNext,
        ];
    }

    /**
     * Narrow, lossless bridge from the real SIF invoice-level allocation shape
     * to the existing subsequent-receipt ledger contract. SIF has no UUID_LINE
     * in payment_allocation; only single-line invoices can be projected.
     *
     * The caller MUST supply COMPLETE, SIF-locked, bank/fiscally verified
     * families. This method neither proves those sources nor writes money.
     *
     * @param list<array<string,mixed>> $invoiceLinks verified complete fiscal links
     * @param list<array<string,mixed>> $invoiceLevelAllocations verified CHARGE allocations
     */
    public static function planNextFromInvoiceAllocations(
        int $idpag,
        array $lines,
        array $invoices,
        array $charges,
        array $invoiceLinks,
        array $invoiceLevelAllocations,
        array $unsettledIntents,
        string $recipientKey,
        array $selectedIds,
        string $amount
    ): array {
        if (!self::bounded($invoiceLinks, 1, 2000)
            || !self::bounded($invoices, 1, 2000)
            || count($invoiceLinks) !== count($invoices)) {
            throw SifException::conflict(
                'UC088 invoice-to-line fiscal family is missing or incomplete'
            );
        }
        $fiscalMap = [];
        foreach ($invoices as $invoice) {
            $uuidFactura = is_array($invoice) ? ($invoice['uuid_factura'] ?? null) : null;
            $uuidLine = is_array($invoice) ? ($invoice['uuid_line'] ?? null) : null;
            $coveredAmount = is_array($invoice) ? ($invoice['covered_amount'] ?? null) : null;
            if (!self::uuid($uuidFactura) || !self::uuid($uuidLine)
                || !is_string($coveredAmount)
                || preg_match(self::MONEY, $coveredAmount) !== 1
                || $coveredAmount === '0.00') {
                throw SifException::conflict('UC088 canonical invoice coverage missing');
            }
            $pair = $uuidFactura . '|' . $uuidLine;
            if (isset($fiscalMap[$pair])) {
                throw SifException::conflict('UC088 duplicate invoice coverage');
            }
            $fiscalMap[$pair] = $coveredAmount;
        }
        foreach ($invoiceLinks as $link) {
            $uuidFactura = is_array($link) ? ($link['uuid_factura'] ?? null) : null;
            $uuidLine = is_array($link) ? ($link['uuid_line'] ?? null) : null;
            $coveredAmount = is_array($link) ? ($link['linked_amount'] ?? null) : null;
            $pair = is_string($uuidFactura) && is_string($uuidLine)
                ? $uuidFactura . '|' . $uuidLine : '';
            if ($pair === '' || !isset($fiscalMap[$pair])
                || $fiscalMap[$pair] !== $coveredAmount) {
                throw SifException::conflict(
                    'UC088 immutable invoice coverage does not match commercial fiscal links'
                );
            }
            unset($fiscalMap[$pair]);
        }
        if ($fiscalMap !== []) {
            throw SifException::conflict('UC088 missing invoice-to-line links');
        }
        $projectedAllocations = PackRecipientHistoricalAllocationProjection::expand(
            $invoiceLinks, $invoiceLevelAllocations
        );
        return self::planNext(
            $idpag, $lines, $invoices, $charges, $projectedAllocations,
            $unsettledIntents, $recipientKey, $selectedIds, $amount
        );
    }

    private static function bounded(mixed $rows, int $min, int $max): bool
    {
        return is_array($rows) && array_is_list($rows)
            && count($rows) >= $min && count($rows) <= $max;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match(self::MONEY, $value) !== 1) {
            throw SifException::validation('UC088 requires canonical exact EUR cents');
        }
        [$whole, $fraction] = explode('.', $value, 2);
        return (int)$whole * 100 + (int)$fraction;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
