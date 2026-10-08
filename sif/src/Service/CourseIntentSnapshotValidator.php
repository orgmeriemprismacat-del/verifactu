<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class CourseIntentSnapshotValidator
{
    public function validate(array $snapshot, ?int $idpag, string $sourceId, string $expectedAmount): void
    {
        if ($idpag === null) {
            throw SifException::validation('Redsys course payment intent requires IDPAG');
        }

        $inscription = $snapshot['inscription'] ?? null;
        $course = $snapshot['course'] ?? null;
        $payment = $snapshot['payment'] ?? null;

        if (!is_array($inscription) || !is_array($course) || !is_array($payment)) {
            throw SifException::validation('Redsys course snapshot requires inscription, course and payment');
        }

        $inscriptionId = $this->positiveInt($inscription['ID'] ?? $inscription['id'] ?? null, 'inscription.ID');
        if ((string) $inscriptionId !== ltrim($sourceId, '0')) {
            throw SifException::conflict('Redsys course snapshot source does not match inscription ID');
        }

        $snapshotIdpag = $this->positiveInt(
            $inscription['IDPAG'] ?? $inscription['idpag'] ?? null,
            'inscription.IDPAG'
        );
        if ($snapshotIdpag !== $idpag) {
            throw SifException::conflict('Redsys course snapshot IDPAG does not match payment intent');
        }

        foreach (['ANY', 'MES', 'CURS', 'NOM', 'DNI'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '' || $inscription[$field] === null) {
                throw SifException::validation('Missing Redsys course inscription field ' . $field);
            }
        }

        $courseTitle = $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? null;
        if (!is_string($courseTitle) || trim($courseTitle) === '') {
            throw SifException::validation('Redsys course snapshot course title is required');
        }

        $paymentAmount = $payment['amount'] ?? $payment['IMPORT'] ?? $payment['import'] ?? null;
        if (!is_numeric($paymentAmount) || (float) $paymentAmount <= 0) {
            throw SifException::validation('Invalid Redsys course snapshot payment amount');
        }
        $paymentAmount = number_format((float) $paymentAmount, 2, '.', '');
        if ($paymentAmount !== $expectedAmount) {
            throw SifException::conflict('Redsys course snapshot payment amount does not match expected amount');
        }

        $coverageCapacity = $inscription['A_PAGAR'] ?? $inscription['a_pagar'] ?? null;
        $coverageCapacityCents = $this->moneyCents(
            $coverageCapacity,
            'inscription.A_PAGAR',
            true
        );
        $paymentAmountCents = $this->moneyCents(
            $paymentAmount,
            'payment.amount',
            true
        );
        if ($paymentAmountCents > $coverageCapacityCents) {
            throw SifException::conflict(
                'Redsys course payment amount exceeds inscription.A_PAGAR upper bound'
            );
        }

        $coverage = $snapshot['coverage'] ?? null;
        if (!is_array($coverage)) {
            throw SifException::validation(
                'Redsys course snapshot requires versioned coverage context'
            );
        }
        if (trim((string) ($coverage['version'] ?? '')) !== 'COURSE_ORIGIN_V1') {
            throw SifException::validation('Unsupported Redsys course coverage context version');
        }
        if (strtoupper(trim((string) ($coverage['source_type'] ?? ''))) !== 'INSCRIPCIO') {
            throw SifException::validation('Redsys course coverage source type must be INSCRIPCIO');
        }
        if ($this->positiveInt($coverage['source_id'] ?? null, 'coverage.source_id') !== $inscriptionId) {
            throw SifException::conflict(
                'Redsys course coverage source does not match inscription ID'
            );
        }

        $contractTotalCents = $this->moneyCents(
            $coverage['contract_total'] ?? null,
            'coverage.contract_total',
            true
        );
        $paidBeforeCents = $this->moneyCents(
            $coverage['paid_before'] ?? null,
            'coverage.paid_before'
        );
        $pendingBeforeCents = $this->moneyCents(
            $coverage['pending_before'] ?? null,
            'coverage.pending_before',
            true
        );
        $fractional = $this->boolean(
            $coverage['fractional'] ?? null,
            'coverage.fractional'
        );

        if ($contractTotalCents !== $coverageCapacityCents) {
            throw SifException::conflict(
                'Redsys course coverage contract total does not match inscription.A_PAGAR'
            );
        }
        if ($paidBeforeCents > $contractTotalCents
            || $pendingBeforeCents !== $contractTotalCents - $paidBeforeCents
        ) {
            throw SifException::conflict(
                'Redsys course coverage pending balance is inconsistent'
            );
        }
        if ($paymentAmountCents > $pendingBeforeCents) {
            throw SifException::conflict(
                'Redsys course payment amount exceeds frozen pending balance'
            );
        }

        foreach ([
            'contract_total' => $contractTotalCents,
            'paid_before' => $paidBeforeCents,
            'pending_before' => $pendingBeforeCents,
        ] as $field => $expectedCents) {
            $actualCents = $this->moneyCents(
                $payment[$field] ?? null,
                'payment.' . $field,
                $field !== 'paid_before'
            );
            if ($actualCents !== $expectedCents) {
                throw SifException::conflict(
                    'Redsys course payment and coverage context differ for ' . $field
                );
            }
        }

        $paymentFractional = $this->boolean(
            $payment['fractional'] ?? null,
            'payment.fractional'
        );
        if ($paymentFractional !== $fractional) {
            throw SifException::conflict(
                'Redsys course payment and coverage fractional flags differ'
            );
        }

        $expectedCoverageMode = ($fractional
            || $paidBeforeCents > 0
            || $paymentAmountCents < $contractTotalCents)
            ? 'ALLOCATED'
            : 'EXCLUSIVE';
        $coverageMode = strtoupper(trim((string) ($coverage['mode'] ?? '')));
        if ($coverageMode !== $expectedCoverageMode) {
            throw SifException::conflict(
                'Redsys course coverage mode does not match frozen payment context'
            );
        }

        $discount = $snapshot['discount'] ?? null;
        if ($discount === null) {
            return;
        }
        if (!is_array($discount)) {
            throw SifException::validation('Invalid Redsys course discount snapshot');
        }

        $origin = strtoupper(trim((string) ($discount['origin'] ?? $discount['DESC_ORIGEN'] ?? '')));
        $mode = strtoupper(trim((string) ($discount['mode'] ?? $discount['DESC_MODE'] ?? '')));
        if ($origin === '' || $mode === '') {
            throw SifException::validation('Redsys course discount snapshot requires origin and mode');
        }

        $base = $discount['base'] ?? $discount['IMPORT_BASE'] ?? $discount['import_base'] ?? null;
        $amount = $discount['amount'] ?? $discount['DESC_IMPORT'] ?? $discount['discount_amount'] ?? null;
        if (!is_numeric($base) || (float) $base <= 0 || !is_numeric($amount) || (float) $amount < 0) {
            throw SifException::validation('Invalid Redsys course discount amounts');
        }

        $base = number_format((float) $base, 2, '.', '');
        $amount = number_format((float) $amount, 2, '.', '');
        if (abs(((float) $base - (float) $amount) - (float) $paymentAmount) > 0.01) {
            throw SifException::conflict('Redsys course discount snapshot does not match payment amount');
        }
    }

    private function moneyCents(
        mixed $value,
        string $field,
        bool $positive = false
    ): int {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($positive && $cents <= 0) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }

        return $cents;
    }

    private function boolean(mixed $value, string $field): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 0 || $value === '0') {
            return false;
        }
        if ($value === 1 || $value === '1') {
            return true;
        }

        throw SifException::validation('Invalid Redsys course ' . $field);
    }

    private function positiveInt(mixed $value, string $field): int
    {
        $normalized = trim((string) $value);
        if ($normalized === '' || !ctype_digit($normalized) || (int) $normalized <= 0) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }

        return (int) $normalized;
    }
}
