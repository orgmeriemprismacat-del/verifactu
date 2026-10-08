<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class CourseFiscalOriginCoverageContextResolver
{
    public function resolve(string $dsOrder, array $snapshot): array
    {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '') {
            throw SifException::validation('Course coverage context requires DS_ORDER');
        }

        $inscription = $snapshot['inscription'] ?? null;
        if (!is_array($inscription)) {
            throw SifException::validation('Course coverage context requires inscription snapshot');
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation('Course coverage context requires payment snapshot');
        }

        $sourceId = $this->positiveInt(
            $inscription['ID'] ?? $inscription['id'] ?? null,
            'course coverage inscription ID'
        );
        $idpag = $this->positiveInt(
            $payment['idpag'] ?? $payment['IDPAG'] ?? $inscription['IDPAG'] ?? null,
            'course coverage IDPAG'
        );

        $paymentAmount = $this->money(
            $payment['amount']
                ?? $payment['IMPORT']
                ?? $payment['import']
                ?? $payment['current_amount']
                ?? null,
            'course coverage payment amount'
        );

        $legacyCapacity = $this->money(
            $inscription['A_PAGAR'] ?? $inscription['a_pagar'] ?? null,
            'course coverage legacy A_PAGAR'
        );

        $paymentCents = $this->cents($paymentAmount);
        $capacityCents = $this->cents($legacyCapacity);
        if ($paymentCents > $capacityCents) {
            throw SifException::conflict(
                'Course coverage payment amount exceeds legacy A_PAGAR upper bound'
            );
        }

        $fractionFlag = $this->truthy(
            $inscription['FRACCIONAT'] ?? $inscription['fraccionat'] ?? null
        );
        $fractionHistory = trim((string) (
            $inscription['FRACCIO'] ?? $inscription['fraccio'] ?? ''
        )) !== '';

        $discount = $snapshot['discount'] ?? null;
        $hasDiscountSnapshot = is_array($discount) && $discount !== [];

        $mode = 'EXCLUSIVE';
        $reason = 'PAYMENT_MATCHES_LEGACY_A_PAGAR';
        $capacityStatus = 'EXACT_CANDIDATE';

        if ($fractionFlag || $fractionHistory) {
            $mode = 'ALLOCATED';
            $reason = 'LEGACY_FRACTION_SIGNAL';
            $capacityStatus = 'UPPER_BOUND_ONLY';
        } elseif ($paymentCents < $capacityCents) {
            $mode = 'REVIEW_REQUIRED';
            $reason = $hasDiscountSnapshot
                ? 'PAYMENT_BELOW_A_PAGAR_WITH_DISCOUNT_CONTEXT'
                : 'PAYMENT_BELOW_A_PAGAR_AMBIGUOUS_FRACTION_OR_DISCOUNT';
            $capacityStatus = 'UPPER_BOUND_ONLY';
        }

        return [
            'version' => 'COURSE_ORIGIN_COVERAGE_V1',
            'enforcement' => 'OBSERVABILITY_ONLY',
            'source_type' => 'INSCRIPCIO',
            'source_id' => $sourceId,
            'relation_type' => 'ORIGIN',
            'source_channel' => 'REDSYS',
            'idpag' => $idpag,
            'ds_order' => $dsOrder,
            'mode' => $mode,
            'reason_code' => $reason,
            'requested_covered_amount' => $paymentAmount,
            'legacy_a_pagar_upper_bound' => $legacyCapacity,
            'capacity_status' => $capacityStatus,
            'legacy_fractional_flag' => $fractionFlag,
            'legacy_fraction_history_present' => $fractionHistory,
            'discount_snapshot_present' => $hasDiscountSnapshot,
            'safe_for_shared_claim' => in_array($mode, ['EXCLUSIVE', 'ALLOCATED'], true)
                && $mode !== 'ALLOCATED',
        ];
    }

    private function positiveInt(mixed $value, string $label): int
    {
        if (is_string($value) && ctype_digit(trim($value))) {
            $value = (int) trim($value);
        }

        if (!is_int($value) && !(is_numeric($value) && (int) $value == $value)) {
            throw SifException::validation("Invalid {$label}");
        }

        $value = (int) $value;
        if ($value <= 0) {
            throw SifException::validation("Invalid {$label}");
        }

        return $value;
    }

    private function money(mixed $value, string $label): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros
            . '.'
            . str_pad($decimal, 2, '0');
    }

    private function cents(string $value): int
    {
        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function truthy(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (float) $value !== 0.0;
        }

        return in_array(
            strtolower(trim((string) $value)),
            ['true', 'yes', 'si', 'sí', 's', 'fraccionat', 'fractional'],
            true
        );
    }
}
