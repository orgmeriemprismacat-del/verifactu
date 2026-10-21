<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only evidence reconciliation for ONE dedicated UC-023 manual CHARGE.
 * Its result is diagnostic, not an authorization to register a payment or F1.
 * A historical payment lacking a fund lot requires review, never backfill.
 */
final class Uc023InstallmentEvidenceInspector
{
    public function inspect(array $payment, array $allocations, array $funds, string $invoiceSeries = 'A'): array
    {
        $amount = self::cents($payment['IMPORT'] ?? null);
        $allocation = count($allocations) === 1 && is_array($allocations[0])
            ? $allocations[0] : null;
        $fund = count($funds) === 1 && is_array($funds[0])
            ? $funds[0] : null;
        $allocated = self::cents($allocation['IMPORT_ASSIGNAT'] ?? null);
        $funded = self::cents($fund['IMPORT'] ?? null);
        $lineTotal = self::cents($fund['LINE_TOTAL'] ?? null);
        $invoice = trim((string) ($allocation['UUID_FACTURA'] ?? ''));
        $paymentUuid = trim((string) ($payment['UUID_PAYMENT'] ?? ''));
        $insc = self::positiveId($fund['ID_INSC_DESTI'] ?? null);
        $line = self::positiveId($fund['ID_FACTURA_LINIA'] ?? null);
        $lineInsc = self::positiveId($fund['LINE_SOURCE_ID'] ?? null);
        $hasLineRelation = (string) ($fund['HAS_LINE_ENROLLMENT_LINK'] ?? '0') === '1';
        $directLine = ($fund['LINE_SOURCE_TYPE'] ?? null) === 'INSCRIPCIO'
            && $lineInsc !== null && $lineInsc === $insc;
        $checks = [
            'confirmed_charge' => ($payment['TIPUS_MOVIMENT'] ?? null) === 'CHARGE'
                && ($payment['ESTAT'] ?? null) === 'CONFIRMED',
            'positive_exact_payment_eur' => $amount !== null && $amount > 0,
            'manual_intranet_origin' => in_array($payment['METODE'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
                && ($payment['SOURCE_CHANNEL'] ?? null) === 'INTRANET',
            'single_installment_invoice_allocation' => $allocation !== null
                && ($allocation['TIPUS_ASSIGNACIO'] ?? null) === 'INSTALLMENT_PAYMENT'
                && $invoice !== '',
            'issued_nonrectified_invoice' => $allocation !== null
                && ($allocation['ESTAT_FACTURA'] ?? null) === 'ISSUED'
                && (string) ($allocation['RECTIFICATION_LINK_COUNT'] ?? '-1') === '0',
            'ordinary_f1_invoice_family' => $allocation !== null
                && ($allocation['TIPUS_FACTURA'] ?? null) === 'F1'
                && $invoiceSeries !== ''
                && ($allocation['TIPUS_SERIE'] ?? null) === $invoiceSeries,
            'allocation_equals_charge' => $amount !== null && $allocated !== null
                && $amount > 0 && $allocated === $amount,
            'single_external_fund_lot' => $fund !== null
                && ($fund['MOVEMENT_TYPE'] ?? null) === 'EXTERNAL_ALLOCATION',
            'fund_payment_invoice_identity' => $fund !== null
                && $paymentUuid !== '' && $invoice !== ''
                && (string) ($fund['UUID_PAYMENT'] ?? '') === (string) ($payment['UUID_PAYMENT'] ?? '')
                && (string) ($fund['UUID_FACTURA'] ?? '') === $invoice
                && (string) ($fund['LINE_UUID_FACTURA'] ?? '') === $invoice,
            'fund_owned_by_enrollment_line' => $fund !== null && $line !== null
                && $insc !== null && ($directLine || $hasLineRelation),
            'fund_currency_eur' => $fund !== null && ($fund['CURRENCY'] ?? null) === 'EUR',
            'fund_not_reversed' => $fund !== null && (string) ($fund['REVERSAL_COUNT'] ?? '-1') === '0',
            'fund_within_invoice_line' => $funded !== null && $lineTotal !== null
                && $funded > 0 && $funded <= $lineTotal,
            'fund_amount_equals_allocation' => $funded !== null && $allocated !== null
                && $funded > 0 && $funded === $allocated,
        ];
        $failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
        return [
            'ok' => $failed === [],
            'status' => $failed === [] ? 'CONSISTENT' : 'REVIEW_REQUIRED',
            'checks' => $checks,
            'failed' => $failed,
            'inscription_id' => $insc,
            'invoice_uuid' => $invoice !== '' ? $invoice : null,
            'lot_count' => count($funds),
            'allocated_amount' => self::money($allocated),
            'fund_amount' => self::money($funded),
        ];
    }

    /**
     * The terminal audit event must belong to the same confirmed payment.
     * REQUESTED can precede UUID assignment; terminal success cannot.
     */
    public function hasMatchingTerminalEvent(array $payment, array $events): bool
    {
        $uuid = $payment['UUID_PAYMENT'] ?? null;
        if (!is_string($uuid) || $uuid === '') {
            return false;
        }
        foreach ($events as $event) {
            if (is_array($event)
                && ($event['UUID_PAYMENT'] ?? null) === $uuid
                && (int) ($event['IS_TERMINAL'] ?? 0) === 1
                && in_array($event['RESULT'] ?? null, ['SUCCEEDED', 'REUSED'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Correlation alone does not prove the operational event belongs to this
     * payment, its invoice and its concrete enrollment.
     */
    public function hasMatchingOperationalEvent(array $payment, array $integrity, array $events): bool
    {
        $uuid = $payment['UUID_PAYMENT'] ?? null;
        $invoice = $integrity['invoice_uuid'] ?? null;
        $inscription = $integrity['inscription_id'] ?? null;
        if (!is_string($uuid) || $uuid === '' || !is_string($invoice)
            || $invoice === '' || !is_int($inscription) || $inscription <= 0) {
            return false;
        }
        // Replays may append more than one RECORDED/REUSED event. Every
        // REGISTER_INSTALLMENT_PAYMENT event of the same UUID must still
        // prove the *same* invoice and enrollment. A correct row cannot
        // conceal a conflicting row in the same correlation.
        $found = false;
        foreach ($events as $event) {
            if (!is_array($event)
                || ($event['OPERATION_TYPE'] ?? null) !== 'REGISTER_INSTALLMENT_PAYMENT'
                || ($event['UUID_PAYMENT'] ?? null) !== $uuid) {
                continue;
            }
            if (($event['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || (string) ($event['SOURCE_ID'] ?? '') !== (string) $inscription
                || ($event['UUID_FACTURA'] ?? null) !== $invoice
                || ($event['FISCAL_IMPACT'] ?? null) !== 'NONE'
                || !(($event['STATUS'] ?? null) === 'RECORDED'
                    && ($event['ECONOMIC_IMPACT'] ?? null) === 'PAYMENT')
                    && !(($event['STATUS'] ?? null) === 'REUSED'
                    && ($event['ECONOMIC_IMPACT'] ?? null) === 'NONE')) {
                return false;
            }
            $found = true;
        }
        return $found;
    }

    /** An audit event on the same correlation but another payment is invalid. */
    public function hasMatchingSifAuditEvent(array $payment, array $events): bool
    {
        $uuid = $payment['UUID_PAYMENT'] ?? null;
        if (!is_string($uuid) || $uuid === '') {
            return false;
        }
        foreach ($events as $event) {
            if (!is_array($event) || ($event['RESOURCE_TYPE'] ?? null) !== 'PAYMENT'
                || ($event['RESOURCE_ID'] ?? null) !== $uuid) {
                continue;
            }
            if ((($event['ACTION'] ?? null) === 'CREATE' && ($event['RESULT'] ?? null) === 'SUCCEEDED')
                || (($event['ACTION'] ?? null) === 'IDEMPOTENCY_REUSE' && ($event['RESULT'] ?? null) === 'REUSED')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Read-only correlation requires the same REQUEST_ID and CORRELATION_ID
     * across both action and SIF audit tables. A matching correlation alone
     * is insufficient: a second request could refer to another receipt.
     *
     * All four expected events have unique identities for this request:
     * action REQUESTED, action terminal, SIF REQUESTED and SIF terminal.
     * Any duplicate terminal with a different payment is ambiguous.
     */
    public function hasMatchingPairedAuditTrail(array $payment, array $paymentEvents, array $auditEvents): bool
    {
        $uuid = $payment['UUID_PAYMENT'] ?? null;
        if (!is_string($uuid) || $uuid === '') {
            return false;
        }

        $actionRequests = [];
        $actionTerminals = [];
        $selectedActionKeys = [];
        foreach ($paymentEvents as $event) {
            if (!is_array($event)) {
                continue;
            }
            $key = self::auditRequestKey($event);
            if ((int) ($event['IS_TERMINAL'] ?? 0) === 1
                && ($event['UUID_PAYMENT'] ?? null) === $uuid) {
                if ($key === null) {
                    return false;
                }
                $selectedActionKeys[$key] = true;
            }
            if ($key === null) {
                continue;
            }
            if (($event['ACTION'] ?? null) === 'CREATE_REQUEST'
                && ($event['RESULT'] ?? null) === 'REQUESTED'
                && (int) ($event['IS_TERMINAL'] ?? 1) === 0) {
                // Count foreign/duplicate REQUESTED records too; ignoring them
                // would falsely certify an ambiguous request identity.
                $actionRequests[$key][] = $event['UUID_PAYMENT'] ?? null;
            }
            if ((int) ($event['IS_TERMINAL'] ?? 0) === 1) {
                // An unexpected FAILED/REJECTED terminal is not invisible:
                // a second terminal for this request makes the trace ambiguous.
                $actionTerminals[$key][] = [
                    'type' => self::terminalAuditType($event),
                    'uuid' => $event['UUID_PAYMENT'] ?? null,
                ];
            }
        }

        $sifRequests = [];
        $sifTerminals = [];
        $selectedSifKeys = [];
        foreach ($auditEvents as $event) {
            if (!is_array($event) || ($event['RESOURCE_TYPE'] ?? null) !== 'PAYMENT') {
                continue;
            }
            $key = self::auditRequestKey($event);
            if (($event['RESOURCE_ID'] ?? null) === $uuid
                && ($event['ACTION'] ?? null) !== 'CREATE_REQUEST') {
                if ($key === null) {
                    return false;
                }
                $selectedSifKeys[$key] = true;
            }
            if ($key === null) {
                continue;
            }
            if (($event['ACTION'] ?? null) === 'CREATE_REQUEST'
                && ($event['RESULT'] ?? null) === 'REQUESTED') {
                $sifRequests[$key][] = $event['RESOURCE_ID'] ?? null;
            } else {
                // SIF audit has no IS_TERMINAL column: every non-requested
                // PAYMENT event for this request must be accounted for.
                $sifTerminals[$key][] = [
                    'type' => self::terminalAuditType($event),
                    'uuid' => $event['RESOURCE_ID'] ?? null,
                ];
            }
        }

        // Do not certify one good request while leaving another terminal
        // for the same UUID unmatched or contradictory in this correlation.
        $selectedKeys = array_unique(array_merge(
            array_keys($selectedActionKeys), array_keys($selectedSifKeys)
        ));
        if ($selectedKeys === []) {
            return false;
        }
        foreach ($selectedKeys as $key) {
            $terminal = $actionTerminals[$key] ?? [];
            $sifTerminal = $sifTerminals[$key] ?? [];
            if (count($actionRequests[$key] ?? []) !== 1 || count($terminal) !== 1
                || count($sifRequests[$key] ?? []) !== 1 || count($sifTerminal) !== 1) {
                return false;
            }
            if (!in_array($actionRequests[$key][0], [null, $uuid], true)
                || !in_array($sifRequests[$key][0], [null, $uuid], true)
                || $terminal[0]['type'] === null || $sifTerminal[0]['type'] === null
                || $terminal[0]['uuid'] !== $uuid || $sifTerminal[0]['uuid'] !== $uuid
                || $terminal[0]['type'] !== $sifTerminal[0]['type']) {
                return false;
            }
        }
        return true;
    }

    private static function auditRequestKey(array $event): ?string
    {
        $request = $event['REQUEST_ID'] ?? null;
        $correlation = $event['CORRELATION_ID'] ?? null;
        if (!is_string($request) || trim($request) === ''
            || !is_string($correlation) || trim($correlation) === '') {
            return null;
        }
        return $request . "\0" . $correlation;
    }

    private static function terminalAuditType(array $event): ?string
    {
        return match ([$event['ACTION'] ?? null, $event['RESULT'] ?? null]) {
            ['CREATE', 'SUCCEEDED'] => 'NEW',
            ['IDEMPOTENCY_REUSE', 'REUSED'] => 'REUSED',
            default => null,
        };
    }

    private static function positiveId(mixed $raw): ?int
    {
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $raw) !== 1) {
            return null;
        }
        $id = filter_var((string) $raw, FILTER_VALIDATE_INT);
        return $id === false || $id <= 0 ? null : $id;
    }

    private static function cents(mixed $raw): ?int
    {
        if (!is_string($raw) && !is_int($raw)) {
            return null;
        }
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private static function money(?int $cents): ?string
    {
        if ($cents === null) {
            return null;
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
