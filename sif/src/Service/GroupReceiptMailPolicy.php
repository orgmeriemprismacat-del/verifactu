<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;

/**
 * Narrow, read-only reconciliation for UC-016 GROUP_RECEIPT_CONFIRMED.
 *
 * NotificationMailComposer (already canonical in main) owns the recipient,
 * frozen scope, CHARGE, document policy and message text. This helper only
 * verifies that its frozen invoice amounts still match the persisted SIF
 * payment_allocation ledger. It never builds a second mail/SMTP consumer.
 */
final class GroupReceiptMailPolicy
{
    private const MAX_CENTS = 999999999999;

    public function assertCommittedAllocations(
        \PDO $sif,
        string $uuidPayment,
        string $receiptAmount,
        array $frozenAllocations
    ): void {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuidPayment) !== 1
            || !array_is_list($frozenAllocations) || $frozenAllocations === []) {
            throw new \RuntimeException('GRUP receipt has invalid frozen fiscal identity');
        }

        $receiptCents = self::cents($receiptAmount);
        $expected = [];
        $expectedSum = 0;
        foreach ($frozenAllocations as $allocation) {
            if (!is_array($allocation)) {
                throw new \RuntimeException('GRUP receipt has invalid frozen allocation');
            }
            $uuid = $allocation['uuid_factura'] ?? null;
            if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
                throw new \RuntimeException('GRUP receipt has invalid frozen invoice');
            }
            $uuid = strtolower($uuid);
            if (array_key_exists($uuid, $expected)) {
                throw new \RuntimeException('GRUP receipt has duplicate frozen invoice');
            }
            $amount = self::cents($allocation['amount'] ?? null);
            if ($expectedSum > self::MAX_CENTS - $amount) {
                throw new \RuntimeException('GRUP receipt frozen total overflows');
            }
            $expected[$uuid] = $amount;
            $expectedSum += $amount;
        }
        if ($expectedSum !== $receiptCents) {
            throw new \RuntimeException('GRUP receipt frozen allocations differ from CHARGE');
        }

        $stmt = $sif->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ?'
        );
        if ($stmt === false || !$stmt->execute([$uuidPayment])) {
            throw new \RuntimeException('GRUP receipt ledger read failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            throw new \RuntimeException('GRUP receipt has no persisted fiscal allocations');
        }
        $actual = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['UUID_FACTURA'] ?? null)) {
                throw new \RuntimeException('GRUP receipt stored invoice identity invalid');
            }
            $uuid = strtolower($row['UUID_FACTURA']);
            if (!array_key_exists($uuid, $expected)
                || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT') {
                throw new \RuntimeException('GRUP receipt ledger contains a foreign allocation');
            }
            $cents = self::cents($row['IMPORT_ASSIGNAT'] ?? null);
            $already = $actual[$uuid] ?? 0;
            if ($already > self::MAX_CENTS - $cents) {
                throw new \RuntimeException('GRUP receipt stored fiscal amount overflows');
            }
            $actual[$uuid] = $already + $cents;
        }
        if (count($actual) !== count($expected)) {
            throw new \RuntimeException('GRUP receipt ledger has missing fiscal invoices');
        }
        foreach ($expected as $uuid => $amount) {
            if (($actual[$uuid] ?? null) !== $amount) {
                throw new \RuntimeException('GRUP receipt ledger differs from frozen invoice allocations');
            }
        }
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1) {
            throw new \RuntimeException('GRUP receipt requires canonical string cents');
        }
        try {
            $cents = DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException $error) {
            throw new \RuntimeException('GRUP receipt amount outside fiscal range', 0, $error);
        }
        if ($cents <= 0 || $cents > self::MAX_CENTS) {
            throw new \RuntimeException('GRUP receipt requires positive in-range amount');
        }
        return $cents;
    }
}
