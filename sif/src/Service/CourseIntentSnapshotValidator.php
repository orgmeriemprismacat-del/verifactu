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
        foreach (['ID', 'id'] as $field) {
            if (!array_key_exists($field, $inscription)) {
                continue;
            }
            $aliasId = $this->positiveInt($inscription[$field], 'inscription.' . $field);
            if ($aliasId !== $inscriptionId) {
                throw SifException::conflict('Redsys course inscription has conflicting source ID aliases');
            }
        }

        $snapshotIdpag = $this->positiveInt(
            $inscription['IDPAG'] ?? $inscription['idpag'] ?? null,
            'inscription.IDPAG'
        );
        if ($snapshotIdpag !== $idpag) {
            throw SifException::conflict('Redsys course snapshot IDPAG does not match payment intent');
        }

        // Both legacy and normalized aliases can coexist in a frozen JSON.
        // An ignored contradictory alias must not survive as a second payer.
        foreach (['IDPAG', 'idpag'] as $field) {
            if (!array_key_exists($field, $inscription)) {
                continue;
            }
            $frozenIdpag = $this->positiveInt($inscription[$field], 'inscription.' . $field);
            if ($frozenIdpag !== $snapshotIdpag) {
                throw SifException::conflict('Redsys course inscription has conflicting IDPAG aliases');
            }
        }

        // Some historic snapshots omit payment IDPAG; preserve that form.
        // If one or both spellings are frozen, each must match the same
        // payer: do not allow an ignored alias to point to another IDPAG.
        foreach (['idpag', 'IDPAG'] as $field) {
            if (!array_key_exists($field, $payment)) {
                continue;
            }
            $paymentIdpag = $this->positiveInt($payment[$field], 'payment.' . $field);
            if ($paymentIdpag !== $snapshotIdpag) {
                throw SifException::conflict('Redsys course payment IDPAG differs from inscription');
            }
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
        $receiptCents = $this->moneyToCents($paymentAmount);
        if ($receiptCents <= 0) {
            throw SifException::validation('Invalid Redsys course snapshot payment amount');
        }
        if ($receiptCents !== $this->moneyToCents($expectedAmount)) {
            throw SifException::conflict('Redsys course snapshot payment amount does not match expected amount');
        }
        // A frozen JSON can contain older payment amount aliases. Reject
        // diverging values before any consumer chooses a different spelling.
        foreach (['amount', 'IMPORT', 'import'] as $field) {
            if (!array_key_exists($field, $payment)) {
                continue;
            }
            $aliasCents = $this->moneyToCents($payment[$field]);
            if ($aliasCents !== $receiptCents) {
                throw SifException::conflict('Redsys course snapshot has conflicting payment amount aliases');
            }
        }
        $paymentAmount = $this->formatCents($receiptCents);

        // The standard CURS producer freezes a contractual total, the
        // inscription's payable price and the *pre-payment* balance. They
        // must describe the same offer before an immutable Redsys intent is
        // accepted. Older snapshots may omit these optional fields.
        $this->assertFrozenCourseBalance($inscription, $payment, $receiptCents);

        $discount = $snapshot['discount'] ?? null;
        if ($discount === null) {
            // Ordinary, non-discounted installments also inherit a frozen
            // commercial total. Never validate an individual receipt while
            // ignoring a present contract_total / paid_before snapshot.
            // Legacy full-payment snapshots without contract_total remain
            // compatible; this does not invent a new price or reservation.
            if (array_key_exists('contract_total', $payment)) {
                $contractCents = $this->moneyToCents($payment['contract_total']);
                if ($contractCents <= 0 || $receiptCents > $contractCents) {
                    throw SifException::conflict('Redsys course receipt exceeds the frozen contract');
                }
                if (array_key_exists('paid_before', $payment)) {
                    $paidBeforeCents = $this->moneyToCents($payment['paid_before']);
                    if ($paidBeforeCents + $receiptCents > $contractCents) {
                        throw SifException::conflict('Redsys course installment exceeds the frozen contract');
                    }
                }
            }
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
        if ($this->moneyToCents($base) <= 0) {
            throw SifException::validation('Invalid Redsys course discount base');
        }
        $this->moneyToCents($amount);

        // For installments, the discount is frozen for the entire
        // commercial obligation, not re-applied to each Redsys receipt.
        // If contract_total is absent, preserve the preexisting full-payment
        // contract. Reject a forged receipt larger than the contract.
        $contractAmount = $payment['contract_total'] ?? $paymentAmount;
        $baseCents = $this->moneyToCents($base);
        $discountCents = $this->moneyToCents($amount);
        $contractCents = $this->moneyToCents($contractAmount);
        $receiptCents = $this->moneyToCents($paymentAmount);
        if ($baseCents - $discountCents !== $contractCents
            || $receiptCents > $contractCents
        ) {
            throw SifException::conflict('Redsys course discount does not match the frozen contract or receipt');
        }
        if (isset($payment['contract_total'])) {
            $paidBeforeCents = $this->moneyToCents($payment['paid_before'] ?? '');
            if ($paidBeforeCents + $receiptCents > $contractCents) {
                throw SifException::conflict('Redsys course installment exceeds the approved discounted price');
            }
        }
    }

    private function assertFrozenCourseBalance(
        array $inscription,
        array $payment,
        int $receiptCents
    ): void {
        $hasTotal = array_key_exists('contract_total', $payment);
        $hasPrior = array_key_exists('paid_before', $payment);
        $hasPending = array_key_exists('pending_before', $payment);

        $contractCents = $hasTotal
            ? $this->moneyToCents($payment['contract_total'])
            : null;
        $paidCents = $hasPrior
            ? $this->moneyToCents($payment['paid_before'])
            : null;
        $pendingCents = $hasPending
            ? $this->moneyToCents($payment['pending_before'])
            : null;

        if ($contractCents !== null && array_key_exists('A_PAGAR', $inscription)) {
            // The legacy CURS entrypoint accepts ',' or '.' as the decimal
            // separator. Normalize only the trusted enrollment price, never
            // a browser-supplied or frozen contractual amount.
            $legacyPrice = $inscription['A_PAGAR'];
            if (!is_string($legacyPrice) && !is_int($legacyPrice)) {
                throw SifException::validation('Invalid frozen course enrollment price type');
            }
            $enrollmentTotal = $this->moneyToCents(
                str_replace(',', '.', trim((string) $legacyPrice))
            );
            if ($enrollmentTotal !== $contractCents) {
                throw SifException::conflict('Redsys course enrollment price differs from frozen contract');
            }
        }
        if ($pendingCents !== null) {
            if ($receiptCents > $pendingCents) {
                throw SifException::conflict('Redsys course receipt exceeds the frozen pending balance');
            }
            if ($contractCents !== null && $paidCents !== null
                && ($paidCents > $contractCents
                    || $pendingCents !== $contractCents - $paidCents)) {
                throw SifException::conflict('Redsys course pending balance differs from frozen contract');
            }
        }
    }

    private function moneyToCents(mixed $value): int
    {
        // Casting a float or boolean to string loses the original monetary
        // representation (and any sub-cent precision) before validation.
        // The trusted CURS writers freeze exact strings / integers.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid frozen course monetary type');
        }
        $value = trim((string) $value);
        if (preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid course discount EUR amount');
        }
        [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function formatCents(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function positiveInt(mixed $value, string $field): int
    {
        // PHP silently saturates out-of-range decimal strings to PHP_INT_MAX.
        // Two different source IDs could then compare equal and authorize an
        // unrelated frozen payment. Normalize exact decimal digits *before*
        // the integer conversion; preserve historical leading-zero strings.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }
        $normalized = trim((string) $value);
        if ($normalized === '' || !ctype_digit($normalized)) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }
        $digits = ltrim($normalized, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === ''
            || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::validation('Invalid Redsys course ' . $field);
        }

        return (int) $digits;
    }
}

