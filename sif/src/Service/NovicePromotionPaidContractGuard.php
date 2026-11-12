<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Revalidate the paid source before activating, delivering or spending an existing right. */
final class NovicePromotionPaidContractGuard
{
    /** The amount is read from the durable grant, never from the browser. */
    public static function assertReconciled(\PDO $db, string $originUuid, int $originalGrantCashCents): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Novice payment verification requires the caller transaction.');
        }
        $operations = self::rows($db,
            'SELECT * FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE', [$originUuid]);
        if (count($operations) !== 1 || $originalGrantCashCents <= 0) {
            throw SifException::conflict('Novice grant origin or original value is missing.');
        }
        $operation = $operations[0];
        $sourceId = (string) ($operation['SOURCE_ID'] ?? '');
        $invoiceUuid = (string) ($operation['UUID_FACTURA'] ?? '');
        if (($operation['UUID_OPERATION'] ?? null) !== $originUuid
            || ($operation['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($operation['PRODUCT_CODE'] ?? null) !== 'JASOM'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || !in_array($operation['STATUS'] ?? null, ['PAID', 'INVOICED', 'COMPLETED'], true)
            || !ctype_digit($sourceId) || (int) $sourceId < 1 || $invoiceUuid === '') {
            throw SifException::conflict('Novice origin is not a reconciled JASOM enrollment.');
        }

        $contract = NovicePromotionResolvedContract::read($db, $operation);
        $eligibleExpected = $contract['amount_cents'];
        $totalExpected = $contract['total_amount_cents'] ?? $eligibleExpected;
        $financing = $contract['financing'] ?? null;
        if (!is_int($eligibleExpected) || $eligibleExpected !== $originalGrantCashCents
            || !is_int($totalExpected) || $totalExpected < $eligibleExpected
            || (is_array($financing) && (($financing['ready'] ?? false) !== true
                || ($financing['student_invoice_uuid'] ?? null) !== $invoiceUuid))) {
            throw SifException::conflict('Novice grant does not match its fully reconciled paid contract.');
        }

        $invoices = self::rows($db,
            "SELECT f.UUID_FACTURA, f.TOTAL, f.ESTAT_FACTURA, f.ESTAT_COBRAMENT
             FROM factura f
             WHERE f.TIPUS_FACTURA IN ('F1', 'F2')
               AND EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA = f.UUID_FACTURA
                   AND r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?)
             ORDER BY f.DATA_EMISSIO, f.UUID_FACTURA FOR UPDATE", [(int) $sourceId]);
        $seen = [];
        $invoiced = $cashTotal = $eligible = 0;
        foreach ($invoices as $invoice) {
            $uuid = (string) ($invoice['UUID_FACTURA'] ?? '');
            $amount = self::cents($invoice['TOTAL'] ?? null);
            if ($uuid === '' || isset($seen[$uuid]) || $amount <= 0
                || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || ($invoice['ESTAT_COBRAMENT'] ?? null) !== 'PAID') {
                throw SifException::conflict('Every novice origin invoice must remain fully paid and issued.');
            }
            $seen[$uuid] = true;
            $payments = self::rows($db,
                "SELECT COALESCE(SUM(CASE
                    WHEN pt.TIPUS_MOVIMENT = 'CHARGE' THEN pa.IMPORT_ASSIGNAT
                    WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
                    ELSE 0 END), 0) AS NET_CASH
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'", [$uuid]);
            if (count($payments) !== 1 || self::cents($payments[0]['NET_CASH'] ?? null) !== $amount) {
                throw SifException::conflict('Novice origin cash is missing, refunded or inconsistent.');
            }
            if (is_array($financing)) {
                $student = $uuid === $financing['student_invoice_uuid'];
                if ((!$student && $uuid !== $financing['entity_invoice_uuid'])
                    || $amount !== ($student ? $eligibleExpected : $contract['entity_amount_cents'])) {
                    throw SifException::conflict('Novice financing invoice does not match its payer obligation.');
                }
                if ($student) $eligible += $amount;
            } else {
                $eligible += $amount;
            }
            $invoiced += $amount;
            $cashTotal += $amount;
        }
        if (!isset($seen[$invoiceUuid]) || $invoiced !== $totalExpected || $cashTotal !== $totalExpected
            || $eligible !== $eligibleExpected || (is_array($financing) && count($seen) !== 2)) {
            throw SifException::conflict('Novice enrollment is not fully reconciled across all origin invoices.');
        }
        return $contract;
    }

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('Novice paid contract read failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $stmt->errorCode() !== '00000') {
            throw SifException::unavailable('Novice paid contract read is untrusted.');
        }
        return $rows;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', (string) $value, $m) !== 1) {
            throw SifException::conflict('Novice paid contract amount is invalid.');
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }
}
