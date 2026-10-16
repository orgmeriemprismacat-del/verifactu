<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only PACK intent status; neither browser return nor worker status alone
 * is evidence of an issued invoice and its confirmed, allocated CHARGE.
 * Incomplete, contradictory or uncertain fiscal evidence fails to REVIEW.
 */
final class PackReturnReceiptStatusPolicy
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di';

    public static function classify(
        array $intent,
        ?array $notification,
        ?array $job,
        array $charges = [],
        array $allocations = [],
        array $funds = []
    ): array {
        $out = static fn (string $state, ?string $payment = null, int $invoices = 0): array => [
            'status' => $state,
            'uuid_payment' => $payment,
            'invoice_count' => $invoices,
        ];
        $idpag = filter_var($intent['IDPAG'] ?? null, FILTER_VALIDATE_INT);
        $intentState = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        $source = strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? '')));
        $expected = self::cents($intent['EXPECTED_AMOUNT'] ?? null);
        $order = $intent['DS_ORDER'] ?? null;
        $intentUuid = $intent['UUID_INTENT'] ?? null;
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($intentUuid) || preg_match(self::UUID, $intentUuid) !== 1
            || $source !== 'PACK' || $idpag === false || $idpag < 1
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($intent['SOURCE_ID'] ?? ''))
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || $expected === null || $expected < 1) {
            return $out('REVIEW');
        }
        // A missing or nonterminal worker cannot explain a recorded movement.
        // Reconcile the economic ledger before displaying PENDING, CANCELLED
        // or a signed bank REJECTED response.
        $processedJob = is_array($job)
            && strtoupper(trim((string) ($job['STATUS'] ?? ''))) === 'PROCESSED';
        if ($charges !== [] && (!$processedJob || $notification === null)) {
            return $out('REVIEW');
        }
        if ($intentState === 'CANCELLED' || $intentState === 'REVOKED') {
            return $out($notification === null ? 'CANCELLED' : 'REVIEW');
        }
        if ($intentState === 'REVIEW' || !in_array($intentState, ['PENDING', 'PROCESSING', 'PROCESSED'], true)) {
            return $out('REVIEW');
        }
        if ($notification === null) {
            $expires = trim((string) ($intent['EXPIRES_AT'] ?? ''));
            if ($expires !== '') {
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expires, new \DateTimeZone('UTC'));
                if (!$dt || $dt->getTimestamp() <= time()) return $out('REVIEW');
            }
            return $out('PENDING');
        }
        $status = strtoupper(trim((string) ($notification['STATUS'] ?? '')));
        $responseCode = (string) ($notification['RESPONSE_CODE'] ?? '');
        // Never call a callback approved OR rejected without the original
        // immutable signed order, amount, terminal and Redsys numeric currency.
        if (($notification['DS_ORDER'] ?? null) !== $order
            || (int) ($notification['ID'] ?? 0) < 1
            || (string) ($notification['IDPAG'] ?? '') !== (string) $idpag
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || preg_match('/^[0-9]{1,4}$/D', $responseCode) !== 1
            || self::cents($notification['IMPORT'] ?? null) !== $expected
            || (string) ($notification['CURRENCY_CODE'] ?? '') !== '978'
            || trim((string) ($notification['TERMINAL'] ?? '')) !== trim((string) ($intent['TERMINAL'] ?? ''))) {
            return $out('REVIEW');
        }
        $approvedCode = (int) $responseCode <= 99;
        if ($status === 'ERROR') {
            // A real rejected Redsys response cannot have a processed job.
            // Any contradictory queue evidence merits human review.
            return $out(!$approvedCode && $job === null ? 'REJECTED' : 'REVIEW');
        }
        if ($status === 'REVIEW') return $out('REVIEW');
        if ($status !== 'VALIDATED' || !$approvedCode) return $out('REVIEW');
        if ($job === null) return $out('PROCESSING');
        if (($job['UUID_INTENT'] ?? null) !== $intentUuid
            || (string) ($job['NOTIFICATION_ID'] ?? '') !== (string) $notification['ID']) {
            return $out('REVIEW');
        }
        $queueState = strtoupper(trim((string) ($job['STATUS'] ?? '')));
        if ($queueState === 'INCIDENT') return $out('REVIEW');
        if (in_array($queueState, ['QUEUED', 'RETRY', 'PROCESSING'], true)) return $out('PROCESSING');
        if ($queueState !== 'PROCESSED') return $out('REVIEW');

        $result = json_decode((string) ($job['RESULT_JSON'] ?? ''), true);
        if (!is_array($result) || ($result['ok'] ?? null) !== true) {
            return $out('REVIEW');
        }
        $jobPayment = strtolower(trim((string) ($job['UUID_PAYMENT'] ?? '')));
        $jobInvoice = strtolower(trim((string) ($job['UUID_FACTURA'] ?? '')));
        if (!preg_match(self::UUID, $jobPayment) || !preg_match(self::UUID, $jobInvoice)
            || strtolower((string) ($result['uuid_payment'] ?? '')) !== $jobPayment
            || strtolower((string) ($result['uuid_factura'] ?? '')) !== $jobInvoice
            || count($charges) !== 1 || count($allocations) < 1) return $out('REVIEW');
        $charge = $charges[0];
        if (strtolower(trim((string) ($charge['UUID_PAYMENT'] ?? ''))) !== $jobPayment
            || ($charge['DS_ORDER'] ?? null) !== $order
            || (string) ($charge['IDPAG'] ?? '') !== (string) $idpag
            || strtoupper(trim((string) ($charge['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
            || strtoupper(trim((string) ($charge['ESTAT'] ?? ''))) !== 'CONFIRMED'
            || self::cents($charge['IMPORT'] ?? null) !== $expected) return $out('REVIEW');
        $sum = 0;
        $uniqueInvoices = [];
        foreach ($allocations as $allocation) {
            $invoice = strtolower(trim((string) ($allocation['UUID_FACTURA'] ?? '')));
            $amount = self::cents($allocation['IMPORT_ASSIGNAT'] ?? null);
            if (!preg_match(self::UUID, $invoice) || ($allocation['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
                || $amount === null || $amount < 1
                || strtoupper(trim((string) ($allocation['ESTAT_FACTURA'] ?? ''))) !== 'ISSUED') return $out('REVIEW');
            $sum += $amount;
            $uniqueInvoices[$invoice] = true;
        }
        if ($sum !== $expected || !isset($uniqueInvoices[$jobInvoice]) || $funds === []) return $out('REVIEW');
        // Allocation totals are not sufficient unless original enrollment fund
        // lots are present and attributable to the same fiscal invoice lines.
        $fundSums = [];
        foreach ($funds as $fund) {
            $invoice = strtolower(trim((string) ($fund['UUID_FACTURA'] ?? '')));
            $amount = self::cents($fund['IMPORT'] ?? null);
            $enrollment = (string) ($fund['ID_INSC_DESTI'] ?? '');
            if (!isset($uniqueInvoices[$invoice]) || $amount === null || $amount < 1
                || (string) ($fund['CURRENCY'] ?? '') !== 'EUR'
                || !preg_match('/^[1-9][0-9]*$/D', $enrollment)
                || (string) ($fund['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || (string) ($fund['SOURCE_ID'] ?? '') !== $enrollment) return $out('REVIEW');
            $fundSums[$invoice] = ($fundSums[$invoice] ?? 0) + $amount;
        }
        $allocated = [];
        foreach ($allocations as $allocation) {
            $invoice = strtolower((string) $allocation['UUID_FACTURA']);
            $allocated[$invoice] = ($allocated[$invoice] ?? 0) + self::cents($allocation['IMPORT_ASSIGNAT']);
        }
        ksort($fundSums);
        ksort($allocated);
        if ($fundSums !== $allocated) return $out('REVIEW');
        return $out('CONFIRMED', $jobPayment, count($uniqueInvoices));
    }

    private static function cents(mixed $value): ?int
    {
        // MySQL DECIMAL values are strings, never round-trip via float.
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,10})(?:\.([0-9]{1,2}))?$/D', $value, $m) !== 1) {
            return null;
        }
        [$integer] = explode('.', $value, 2);
        return (int) $integer * 100 + (int) str_pad($m[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
