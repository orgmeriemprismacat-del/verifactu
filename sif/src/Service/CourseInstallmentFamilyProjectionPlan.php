<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-023: pure, read-only reconciliation of one ordinary enrollment's full
 * fiscal invoice family and the immutable external funds attached to it.
 *
 * The caller must discover the COMPLETE family from locked SIF snapshots;
 * do not use a single invoice as a stand-in for an entire course contract.
 * No refund/transfer/rectification is silently netted by this limited path.
 */
final class CourseInstallmentFamilyProjectionPlan
{
    public function calculate(
        int $inscriptionId,
        int $idpag,
        string $contractTotal,
        array $invoices,
        array $allocations,
        array $funds
    ): array {
        if ($inscriptionId <= 0 || $idpag <= 0 || $invoices === [] || count($invoices) > 50) {
            throw SifException::conflict('UC023 projection requires one bounded ordinary enrollment family');
        }
        $contract = self::cents($contractTotal);
        if ($contract <= 0) {
            throw SifException::conflict('UC023 frozen course obligation must be positive');
        }
        $invoiceTotals = $anchors = $invoiceOrder = [];
        $fiscalTotal = 0;
        $recipient = null;
        foreach ($invoices as $invoice) {
            if (!is_array($invoice)) {
                throw SifException::conflict('UC023 invoice family contains invalid row');
            }
            $uuid = self::uuid($invoice['uuid_factura'] ?? null);
            $billing = trim((string) ($invoice['billing_nif'] ?? ''));
            if (isset($invoiceTotals[$uuid])
                || ($invoice['estat_factura'] ?? null) !== 'ISSUED'
                || ($invoice['tipus_serie'] ?? null) !== 'A'
                || ($invoice['tipus_factura'] ?? null) !== 'F1'
                || ($invoice['has_rectification'] ?? null) !== false
                || $billing === '' || strlen($billing) > 20
                || ($recipient !== null && $recipient !== $billing)
            ) {
                throw SifException::conflict('UC023 invoice family is duplicated, rectified or has another recipient');
            }
            $recipient = $billing;
            $relations = $invoice['relations'] ?? null;
            $direct = 0;
            if (!is_array($relations) || $relations === []) {
                throw SifException::conflict('UC023 invoice has no canonical enrollment relation');
            }
            foreach ($relations as $relation) {
                if (!is_array($relation)) {
                    throw SifException::conflict('UC023 invoice relation is invalid');
                }
                if (($relation['source_type'] ?? null) === 'INSCRIPCIO'
                    && self::id($relation['source_id'] ?? null) === $inscriptionId
                    && ($relation['relation_type'] ?? null) === 'ORIGIN') {
                    ++$direct;
                } elseif (!in_array($relation['source_type'] ?? null, ['CURS', 'COURSE'], true)
                    || ($relation['relation_type'] ?? null) === 'ORIGIN') {
                    throw SifException::conflict('UC023 invoice shares an unrelated or ambiguous enrollment');
                }
            }
            if ($direct !== 1) {
                throw SifException::conflict('UC023 invoice must have exactly one enrollment ORIGIN');
            }
            $lines = $invoice['lines'] ?? null;
            if (!is_array($lines) || $lines === [] || count($lines) > 21) {
                throw SifException::conflict('UC023 invoice has no bounded fiscal lines');
            }
            $seenLines = [];
            $product = 0;
            $lineNet = 0;
            foreach ($lines as $line) {
                if (!is_array($line)) {
                    throw SifException::conflict('UC023 fiscal line is invalid');
                }
                $lineId = self::id($line['id'] ?? null);
                if (isset($seenLines[$lineId])) {
                    throw SifException::conflict('UC023 invoice has duplicate fiscal line');
                }
                $seenLines[$lineId] = true;
                $signed = self::cents($line['total'] ?? null, true);
                if (($line['source_type'] ?? null) === 'INSCRIPCIO'
                    && self::id($line['source_id'] ?? null) === $inscriptionId
                    && $signed > 0) {
                    if (++$product !== 1 || self::cents($line['desc_import'] ?? '0.00') !== 0) {
                        throw SifException::conflict('UC023 product fiscal anchor is duplicated or discounted in place');
                    }
                    $anchors[$uuid] = $lineId;
                } elseif (in_array($line['source_type'] ?? null, [null, ''], true)
                    && in_array($line['source_id'] ?? null, [null, ''], true)
                    && $signed < 0 && self::cents($line['desc_import'] ?? null) === -$signed) {
                    // Negative discount line has no independent financial owner.
                } else {
                    throw SifException::conflict('UC023 invoice has foreign or unreconciled discount lines');
                }
                $lineNet = self::add($lineNet, $signed);
            }
            $total = self::cents($invoice['total'] ?? null);
            if ($product !== 1 || $total <= 0 || $lineNet !== $total) {
                throw SifException::conflict('UC023 invoice net does not match its fiscal lines');
            }
            $invoiceTotals[$uuid] = $total;
            $invoiceOrder[] = $uuid;
            $fiscalTotal = self::add($fiscalTotal, $total);
        }
        if ($fiscalTotal > $contract) {
            throw SifException::conflict('UC023 fiscal family exceeds the frozen WEB commercial obligation');
        }

        $allocatedByPayment = $allocatedByInvoice = $paymentTotals = $dates = [];
        $allocationKeys = [];
        foreach ($allocations as $row) {
            if (!is_array($row)) {
                throw SifException::conflict('UC023 payment allocation is invalid');
            }
            $paymentUuid = self::uuid($row['uuid_payment'] ?? null);
            $invoiceUuid = self::uuid($row['uuid_factura'] ?? null);
            $amount = self::cents($row['amount'] ?? null);
            if (!isset($invoiceTotals[$invoiceUuid]) || $amount <= 0
                || !in_array($row['allocation_type'] ?? null, ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'], true)
                || ($row['payment_status'] ?? null) !== 'CONFIRMED'
                || ($row['movement_type'] ?? null) !== 'CHARGE'
                || !in_array($row['source_channel'] ?? null, ['INTRANET', 'REDSYS', 'ECOMMERCE', 'WEB'], true)
                || !in_array($row['method'] ?? null, ['MANUAL', 'TRANSFERENCIA', 'REDSYS'], true)
            ) {
                throw SifException::conflict('UC023 payment has foreign, unconfirmed or unsupported movement');
            }
            $paymentIdpag = $row['idpag'] ?? null;
            if ($paymentIdpag !== null && self::id($paymentIdpag) !== $idpag) {
                throw SifException::conflict('UC023 payment belongs to another commercial IDPAG');
            }
            $key = $paymentUuid . '|' . $invoiceUuid;
            if (isset($allocationKeys[$key])) {
                throw SifException::conflict('UC023 payment has duplicate invoice allocation');
            }
            $allocationKeys[$key] = $amount;
            $paymentTotal = self::cents($row['payment_amount'] ?? null);
            $date = $row['movement_date'] ?? null;
            if ($paymentTotal <= 0 || !is_string($date)
                || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date) !== 1
                || !self::validDate($date)
                || (isset($paymentTotals[$paymentUuid]) &&
                    ($paymentTotals[$paymentUuid] !== $paymentTotal || $dates[$paymentUuid] !== $date))) {
                throw SifException::conflict('UC023 payment receipt identity or movement date is inconsistent');
            }
            $paymentTotals[$paymentUuid] = $paymentTotal;
            $dates[$paymentUuid] = $date;
            $allocatedByPayment[$paymentUuid] = self::add($allocatedByPayment[$paymentUuid] ?? 0, $amount);
            $allocatedByInvoice[$invoiceUuid] = self::add($allocatedByInvoice[$invoiceUuid] ?? 0, $amount);
        }
        if ($allocationKeys === []) {
            throw SifException::conflict('UC023 invoice family has no verified confirmed receipts');
        }
        $totalPaid = 0;
        foreach ($paymentTotals as $uuid => $amount) {
            if ($amount !== $allocatedByPayment[$uuid]) {
                throw SifException::conflict('UC023 payment is only partly attributed to this fiscal family');
            }
            $totalPaid = self::add($totalPaid, $amount);
        }
        if ($totalPaid > $contract || $totalPaid > $fiscalTotal) {
            throw SifException::conflict('UC023 payments exceed commercial or valid fiscal coverage');
        }
        foreach ($allocatedByInvoice as $uuid => $amount) {
            if ($amount > $invoiceTotals[$uuid]) {
                throw SifException::conflict('UC023 invoice is overpaid');
            }
        }

        $funded = [];
        foreach ($funds as $fund) {
            if (!is_array($fund)) {
                throw SifException::conflict('UC023 enrollment fund row is invalid');
            }
            $paymentUuid = self::uuid($fund['uuid_payment'] ?? null);
            $invoiceUuid = self::uuid($fund['uuid_factura'] ?? null);
            $key = $paymentUuid . '|' . $invoiceUuid;
            $amount = self::cents($fund['amount'] ?? null);
            if (!isset($allocationKeys[$key]) || isset($funded[$key])
                || ($fund['movement_type'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($fund['currency'] ?? null) !== 'EUR'
                || $amount <= 0 || $amount !== $allocationKeys[$key]
                || self::id($fund['id_insc_desti'] ?? null) !== $inscriptionId
                || self::id($fund['id_factura_linia'] ?? null) !== $anchors[$invoiceUuid]
                || !in_array($fund['id_insc_origen'] ?? null, [null, ''], true)) {
                throw SifException::conflict('UC023 immutable fund lot does not reconcile to the enrollment');
            }
            $funded[$key] = true;
        }
        if (count($funded) !== count($allocationKeys)) {
            throw SifException::conflict('UC023 confirmed CHARGE has missing enrollment fund provenance');
        }
        sort($invoiceOrder, SORT_STRING);
        return [
            'inscription_id' => $inscriptionId,
            'idpag' => $idpag,
            'projected_payment' => self::money($totalPaid),
            'commercial_total' => self::money($contract),
            'fiscal_coverage' => self::money($fiscalTotal),
            'status' => $totalPaid === $contract ? 'PAID' : 'PARTIALLY_PAID',
            'last_movement_date' => max($dates),
            'invoice_uuids' => $invoiceOrder,
            'payment_count' => count($paymentTotals),
        ];
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
            || (int) $value < 1 || (string) (int) $value !== (string) $value) {
            throw SifException::conflict('UC023 requires exact positive enrollment/line identity');
        }
        return (int) $value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value) !== 1) {
            throw SifException::conflict('UC023 requires a canonical fiscal/payment UUID');
        }
        return strtolower($value);
    }

    private static function cents(mixed $value, bool $signed = false): int
    {
        if (!is_string($value) || preg_match($signed
            ? '/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D'
            : '/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict('UC023 amount is not an exact decimal EUR string');
        }
        $negative = str_starts_with($value, '-');
        $raw = $negative ? substr($value, 1) : $value;
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $money = (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        return $negative ? -$money : $money;
    }

    private static function add(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw SifException::conflict('UC023 family money overflow');
        }
        return $a + $b;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function validDate(string $date): bool
    {
        $value = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, new \DateTimeZone('Europe/Madrid'));
        return $value instanceof \DateTimeImmutable && $value->format('Y-m-d H:i:s') === $date;
    }
}
