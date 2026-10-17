<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-053/082 pure read-model contract for a complete PACK/GRUP obligation.
 * Input MUST come from a trusted, bounded SIF+WEB read-only capture; the
 * caller must prove the source's completeness and environment separately.
 * Never produces a fiscal or WEB write instruction.
 */
final class LegacySharedEnrollmentEconomicVerifier
{
    public function __construct(
        private ?SharedReceiptLegacyLedgerPolicy $ledger = null,
        private ?GroupPaymentAllocationPlanner $ordered = null
    ) {}

    public function inspect(array $capture): array
    {
        if (($capture['scope_complete'] ?? null) !== true) {
            return self::review('UC082_SHARED_SCOPE_INCOMPLETE');
        }
        $type = $capture['source_type'] ?? null;
        $idpag = $capture['idpag'] ?? null;
        if (!in_array($type, ['GRUP', 'PACK'], true) || !self::positiveId($idpag)
            || ($capture['currency'] ?? null) !== 'EUR') {
            return self::review('UC082_SHARED_SCOPE_INVALID');
        }
        foreach (['web_inscriptions', 'commercial_lines', 'allocations', 'fund_lots'] as $field) {
            if (!is_array($capture[$field] ?? null) || !array_is_list($capture[$field])
                || $capture[$field] === [] || count($capture[$field]) > 5000) {
                return self::review('UC082_SHARED_SOURCE_MISSING_OR_UNBOUNDED');
            }
        }
        if (count($capture['web_inscriptions']) > 500 || count($capture['commercial_lines']) > 500
            || count($capture['web_inscriptions']) !== count($capture['commercial_lines'])) {
            return self::review('UC082_SHARED_ENROLLMENTS_INCOMPLETE');
        }

        $caps = $web = [];
        $expectedType = $type === 'GRUP' ? 'G' : 'P';
        try {
            foreach ($capture['commercial_lines'] as $row) {
                if (!is_array($row) || !self::positiveId($row['id_insc'] ?? null)) {
                    return self::review('UC082_SHARED_COMMERCIAL_SCOPE_INVALID');
                }
                $id = (int)$row['id_insc'];
                if (isset($caps[$id])) return self::review('UC082_SHARED_DUPLICATE_ENROLLMENT');
                $cents = self::cents($row['net_amount'] ?? null);
                if ($cents <= 0) return self::review('UC082_SHARED_COMMERCIAL_SCOPE_INVALID');
                $caps[$id] = $cents;
            }
            foreach ($capture['web_inscriptions'] as $row) {
                if (!is_array($row) || !self::positiveId($row['id'] ?? null)
                    || !self::positiveId($row['idpag'] ?? null)
                    || (int)$row['idpag'] !== (int)$idpag || ($row['tipus_insc'] ?? null) !== $expectedType) {
                    return self::review('UC082_SHARED_WEB_SCOPE_CONFLICT');
                }
                $id = (int)$row['id'];
                if (isset($web[$id]) || !isset($caps[$id])) {
                    return self::review('UC082_SHARED_WEB_SCOPE_CONFLICT');
                }
                $due = self::cents($row['a_pagar'] ?? null);
                $paid = self::cents($row['pagament'] ?? '0.00');
                if ($due !== $caps[$id] || $paid < 0 || $paid > $due) {
                    return self::review('UC082_SHARED_COMMERCIAL_AMOUNT_CONFLICT');
                }
                $web[$id] = $paid;
            }
        } catch (\InvalidArgumentException $error) {
            return self::review('UC082_SHARED_INVALID_EXACT_AMOUNT');
        }
        if (count($web) !== count($caps)) return self::review('UC082_SHARED_WEB_SCOPE_CONFLICT');
        ksort($caps, SORT_NUMERIC);
        ksort($web, SORT_NUMERIC);

        $enrollments = [];
        $invoiceLines = [];
        foreach ($caps as $id => $cap) {
            $enrollments[$id] = ['cap' => $cap, 'paid' => 0];
            $invoiceLines[] = ['id_insc' => $id, 'amount' => self::money($cap)];
        }
        try {
            // Reuse the canonical proof of COMPLETE, confirmed invoice and
            // payment allocations with immutable original owner/fiscal lots.
            $verified = ($this->ledger ?? new SharedReceiptLegacyLedgerPolicy())->verify(
                (string)($capture['uuid_operation'] ?? ''),
                (string)($capture['required_uuid_payment'] ?? ''),
                $type, $capture['allocations'], $capture['fund_lots'], $enrollments
            );
        } catch (SifException | \InvalidArgumentException $error) {
            return self::review('UC082_SHARED_SIF_LEDGER_REVIEW_REQUIRED');
        }

        $paidTotal = 0;
        foreach ($verified['paid_by_enrollment'] as $sum) {
            if (!is_int($sum) || $sum < 0 || $paidTotal > PHP_INT_MAX - $sum) {
                return self::review('UC082_SHARED_SIF_TOTAL_INVALID');
            }
            $paidTotal += $sum;
        }
        try {
            // Reuse, do not recreate, the already canonical ascending-ID
            // cumulative attribution policy for GRUP; its pure arithmetic
            // also applies to the PACK enrollment obligations in this scope.
            $plan = ($this->ordered ?? new GroupPaymentAllocationPlanner())->plan(
                $invoiceLines, '0.00', self::money($paidTotal)
            );
        } catch (SifException | \InvalidArgumentException $error) {
            return self::review('UC082_SHARED_RECEIPT_EXCEEDS_COMMERCIAL_SCOPE');
        }
        $expected = array_fill_keys(array_keys($caps), 0);
        foreach ($plan['allocations'] as $part) {
            $expected[$part['id_insc']] = self::cents($part['amount']);
        }
        $actual = $verified['paid_by_enrollment'];
        foreach ($caps as $id => $cap) {
            if (($actual[$id] ?? null) !== $expected[$id]) {
                return self::review('UC082_SHARED_SIF_ORDERED_ATTRIBUTION_CONFLICT');
            }
            if ($web[$id] !== $actual[$id]) {
                return self::review('UC082_SHARED_WEB_PAYMENT_PROJECTION_CONFLICT');
            }
        }
        $summary = [];
        foreach ($caps as $id => $cap) {
            $summary[] = ['id_insc' => $id, 'a_pagar' => self::money($cap),
                'sif_paid' => self::money($actual[$id]), 'web_paid' => self::money($web[$id]),
                'pending' => self::money($cap - $actual[$id])];
        }
        return [
            'status' => 'EVIDENCE_CONSISTENT', 'code' => 'UC082_SHARED_EXACT_ORDERED_MATCH',
            'source_type' => $type, 'idpag' => (int)$idpag,
            'paid_total' => self::money($paidTotal),
            'reconciled_payments' => $verified['payment_count'],
            'enrollments' => $summary,
        ] + self::safety();
    }

    private static function review(string $code): array
    {
        return ['status' => 'REVIEW_REQUIRED', 'code' => $code] + self::safety();
    }

    private static function safety(): array
    {
        return ['diagnostic_only' => true, 'writes_any_database' => false,
            'live_source_completeness_verified' => false,
            'financially_verified_globally' => false, 'uc082_complete' => false];
    }

    private static function positiveId(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) === 1
            && (int)$value <= 2147483647;
    }

    private static function cents(mixed $raw): int
    {
        if (!is_string($raw) || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw new \InvalidArgumentException('UC082 exact positive monetary representation required');
        }
        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return (int)$euros * 100 + (int)str_pad($decimal, 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
