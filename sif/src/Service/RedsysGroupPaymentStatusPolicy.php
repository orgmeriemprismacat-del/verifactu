<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;

/**
 * Read-only, fail-closed evidence policy for ONE GRUP Redsys receipt.
 * A bank return, invoice reference, or callback alone is never a CHARGE.
 * This policy does not mutate the payment, fiscal state or notification queue.
 */
final class RedsysGroupPaymentStatusPolicy
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di';

    public static function project(
        array $intent,
        ?array $notification,
        ?array $job,
        ?array $payment,
        array $allocations,
        ?\DateTimeImmutable $now = null
    ): array {
        $pending = static fn (string $status, ?string $queue = null): array => [
            'status' => $status, 'queue_status' => $queue,
            'uuid_payment' => null, 'invoice_count' => null,
            'document_status' => 'NOT_CHECKED',
        ];
        $order = $intent['DS_ORDER'] ?? null;
        $idpag = $intent['IDPAG'] ?? null;
        $intentUuid = $intent['UUID_INTENT'] ?? null;
        $status = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !ctype_digit((string) $idpag) || (int) $idpag < 1
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'GRUP'
            || !is_string($intentUuid) || preg_match(self::UUID, $intentUuid) !== 1
            || !is_string($intent['SOURCE_ID'] ?? null)
            || preg_match('/^IDPAG:' . preg_quote((string) $idpag, '/') . '\|PAID_BEFORE:(?:0|[1-9][0-9]{0,12})$/D', $intent['SOURCE_ID']) !== 1) {
            return $pending('REVIEW');
        }
        $expected = self::cents($intent['EXPECTED_AMOUNT'] ?? null);
        if ($expected === null || $expected <= 0 || (string) ($intent['CURRENCY'] ?? '') !== 'EUR') {
            return $pending('REVIEW');
        }
        if ($status === 'CANCELLED') {
            return $pending($notification === null ? 'CANCELLED' : 'REVIEW');
        }
        if ($status === 'REVIEW') {
            return $pending('REVIEW');
        }
        if ($notification === null) {
            if ($status !== 'PENDING' || self::expired($intent['EXPIRES_AT'] ?? null, $now)) {
                return $pending('REVIEW');
            }
            return $pending('PENDING');
        }
        if (($notification['DS_ORDER'] ?? null) !== $order
            || (string) ($notification['IDPAG'] ?? '') !== (string) $idpag
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1) {
            return $pending('REVIEW');
        }
        $noticeStatus = strtoupper(trim((string) ($notification['STATUS'] ?? '')));
        if ($noticeStatus === 'REVIEW') {
            return $pending('REVIEW');
        }
        if ($noticeStatus === 'ERROR') {
            return $pending('REJECTED');
        }
        if ($noticeStatus !== 'VALIDATED') {
            return $pending('PENDING');
        }
        if (self::cents($notification['IMPORT'] ?? null) !== $expected
            || (string) ($notification['CURRENCY_CODE'] ?? '') !== '978') {
            return $pending('REVIEW');
        }
        if ($job === null) {
            return $pending('PROCESSING');
        }
        if ((string) ($job['UUID_INTENT'] ?? '') !== $intentUuid
            || (int) ($job['NOTIFICATION_ID'] ?? 0) !== (int) ($notification['ID'] ?? -1)) {
            return $pending('REVIEW');
        }
        $jobStatus = strtoupper(trim((string) ($job['STATUS'] ?? '')));
        if ($jobStatus === 'INCIDENT') {
            return $pending('REVIEW', $jobStatus);
        }
        if ($jobStatus !== 'PROCESSED') {
            return $pending(in_array($jobStatus, ['QUEUED', 'RETRY', 'PROCESSING'], true)
                ? 'PROCESSING' : 'REVIEW', $jobStatus);
        }
        $uuidPayment = $job['UUID_PAYMENT'] ?? null;
        $primaryInvoice = $job['UUID_FACTURA'] ?? null;
        $result = json_decode((string) ($job['RESULT_JSON'] ?? ''), true);
        if (!is_string($uuidPayment) || !is_string($primaryInvoice)
            || preg_match(self::UUID, $uuidPayment) !== 1
            || preg_match(self::UUID, $primaryInvoice) !== 1
            || !is_array($result) || ($result['ok'] ?? null) !== true
            || !is_array($payment)) {
            return $pending('REVIEW', $jobStatus);
        }
        if (strcasecmp((string) ($payment['UUID_PAYMENT'] ?? ''), $uuidPayment) !== 0
            || ($payment['DS_ORDER'] ?? null) !== $order
            || (string) ($payment['IDPAG'] ?? '') !== (string) $idpag
            || (string) ($payment['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
            || (string) ($payment['ESTAT'] ?? '') !== 'CONFIRMED'
            || self::cents($payment['IMPORT'] ?? null) !== $expected
            || count($allocations) < 1) {
            return $pending('REVIEW', $jobStatus);
        }
        $sum = 0;
        $invoices = [];
        foreach ($allocations as $row) {
            if (!is_array($row) || !is_string($row['UUID_FACTURA'] ?? null)
                || preg_match(self::UUID, $row['UUID_FACTURA']) !== 1
                || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
                || !in_array((string) ($row['ESTAT_FACTURA'] ?? ''), ['ISSUED', 'RECTIFIED'], true)) {
                return $pending('REVIEW', $jobStatus);
            }
            $cents = self::cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($cents === null || $cents <= 0 || $cents > $expected - $sum) {
                return $pending('REVIEW', $jobStatus);
            }
            $sum += $cents;
            $invoices[strtolower($row['UUID_FACTURA'])] = true;
        }
        if ($sum !== $expected || !isset($invoices[strtolower($primaryInvoice)])) {
            return $pending('REVIEW', $jobStatus);
        }
        return [
            'status' => 'CONFIRMED', 'queue_status' => 'PROCESSED',
            'uuid_payment' => strtolower($uuidPayment), 'invoice_count' => count($invoices),
            'document_status' => 'NOT_CHECKED',
        ];
    }

    private static function cents(mixed $amount): ?int
    {
        if (!is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1) {
            return null;
        }
        return DecimalAmount::cents($amount);
    }

    private static function expired(mixed $raw, ?\DateTimeImmutable $now): bool
    {
        if ($raw === null || $raw === '') {
            return false; // Historical nullable expiry stays readable.
        }
        if (!is_string($raw)) return true;
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        return !$expiry || $expiry->format('Y-m-d H:i:s') !== $raw
            || $expiry <= ($now ?? new \DateTimeImmutable('now', $utc));
    }
}
