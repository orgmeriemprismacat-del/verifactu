<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail-closed post-COMMIT legacy PACK projector.
 * Must run only AFTER the caller has locked every WEB enrollment row.
 * Never infers paid money from WEB A_PAGAR, a callback amount or its timestamp.
 */
final class LegacyPackLedgerProjectionGuard
{
    /**
     * @param list<int> $expectedIds
     * @return array{idpag:int,paid_by_enrollment:array<int,int>}
     */
    public function verify(\PDO $sifDb, string $uuidInvoice, string $uuidPayment, array $expectedIds,
        bool $callerOwnsTransitionalFence = false): array
    {
        // Only the QA caller that already acquired FLOW before WEB may use
        // this read in its owning transaction. Never acquire FLOW here.
        if ($callerOwnsTransitionalFence && (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') !== '1'
            || $sifDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION)) {
            throw SifException::conflict('PACK transitional fence reader unavailable');
        }
        if ($sifDb->inTransaction() !== $callerOwnsTransitionalFence
            || $uuidInvoice === '' || $uuidPayment === '' || !$expectedIds) {
            throw SifException::conflict('PACK WEB projection requires fresh SIF committed evidence');
        }
        $invoiceQuery = $sifDb->prepare(
            'SELECT TOTAL, TIPUS_FACTURA, ESTAT_FACTURA, TIPUS_SERIE
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $invoiceQuery->execute([$uuidInvoice]);
        $invoice = $invoiceQuery->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice) || $invoice['TIPUS_SERIE'] !== 'A'
            || $invoice['TIPUS_FACTURA'] !== 'F1' || $invoice['ESTAT_FACTURA'] !== 'ISSUED') {
            throw SifException::conflict('PACK legacy projection requires an issued original F1');
        }
        $checkRectification = $sifDb->prepare(
            'SELECT 1 FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA = ? OR UUID_FACTURA_RECTIFICADA = ? LIMIT 1'
        );
        $checkRectification->execute([$uuidInvoice, $uuidInvoice]);
        if ($checkRectification->fetchColumn() !== false) {
            throw SifException::conflict('PACK legacy projection cannot replay rectified fiscal family');
        }
        $lines = $sifDb->prepare(
            'SELECT ID, SOURCE_TYPE, SOURCE_ID, TOTAL
             FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID'
        );
        $lines->execute([$uuidInvoice]);
        $caps = [];
        $lineOwners = [];
        $lineTotal = 0;
        foreach ($lines->fetchAll(\PDO::FETCH_ASSOC) as $line) {
            $idInsc = (int) ($line['SOURCE_ID'] ?? 0);
            $idLine = (int) ($line['ID'] ?? 0);
            $cents = $this->cents($line['TOTAL'] ?? null);
            if (($line['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO' || $idInsc <= 0
                || $idLine <= 0 || $cents <= 0 || isset($caps[$idInsc])) {
                throw SifException::conflict('PACK fiscal lines must identify unique enrollment owners');
            }
            $caps[$idInsc] = $cents;
            $lineOwners[$idLine] = $idInsc;
            $lineTotal += $cents;
        }
        $sortedExpected = array_values(array_unique($expectedIds));
        sort($sortedExpected, SORT_NUMERIC);
        $sortedReal = array_keys($caps);
        sort($sortedReal, SORT_NUMERIC);
        if ($sortedReal !== $sortedExpected || $lineTotal !== $this->cents($invoice['TOTAL'])) {
            throw SifException::conflict('PACK fiscal line total/owners differ from WEB obligation');
        }

        $allocationQuery = $sifDb->prepare(
            'SELECT pa.UUID_PAYMENT, pa.IMPORT_ASSIGNAT, pt.IMPORT AS RECEIPT_AMOUNT,
                    pt.IDPAG, pt.TIPUS_MOVIMENT, pt.ESTAT,
                    (SELECT COALESCE(SUM(pa_other.IMPORT_ASSIGNAT), 0)
                     FROM payment_allocation pa_other WHERE pa_other.UUID_PAYMENT = pa.UUID_PAYMENT) AS GLOBAL_ALLOCATED
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? ORDER BY pa.ID'
        );
        $allocationQuery->execute([$uuidInvoice]);
        $allocated = [];
        $idpag = 0;
        $seenRequired = false;
        $receiptTotal = 0;
        foreach ($allocationQuery->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $payment = (string) $row['UUID_PAYMENT'];
            $amount = $this->cents($row['IMPORT_ASSIGNAT']);
            $receipt = $this->cents($row['RECEIPT_AMOUNT']);
            $global = $this->cents($row['GLOBAL_ALLOCATED']);
            $payerGroup = (int) $row['IDPAG'];
            if ($payment === '' || $amount <= 0 || $receipt <= 0 || $global !== $receipt
                || $row['TIPUS_MOVIMENT'] !== 'CHARGE' || $row['ESTAT'] !== 'CONFIRMED'
                || $payerGroup <= 0 || ($idpag !== 0 && $idpag !== $payerGroup)) {
                throw SifException::conflict('PACK legacy invoice has unbalanced or non-CHARGE movement');
            }
            if (isset($allocated[$payment])) {
                // Legacy full PACK has exactly one invoice allocation per receipt.
                throw SifException::conflict('PACK legacy receipt has ambiguous repeated allocations');
            }
            if ($amount !== $receipt) {
                throw SifException::conflict('PACK legacy receipt allocates funds outside this invoice');
            }
            $idpag = $payerGroup;
            $seenRequired = $seenRequired || $payment === $uuidPayment;
            $allocated[$payment] = $amount;
            $receiptTotal += $amount;
        }
        if (!$seenRequired || !$allocated || $receiptTotal !== $lineTotal) {
            // Includes missing lots, a post-payment REFUND or a partial settlement.
            throw SifException::conflict('PACK legacy F1 is not exactly covered by confirmed CHARGEs');
        }

        // Also inspect all confirmed movements for this IDPAG. A REFUND
        // without a payment_allocation must not be invisible to the invoice
        // projection. A second invoice or unexplained CHARGE is unsupported by
        // the single-invoice legacy contract.
        $allPayments = $sifDb->prepare(
            "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT
             FROM payment_transaction WHERE IDPAG = ? AND ESTAT = 'CONFIRMED'
             ORDER BY ID"
        );
        $allPayments->execute([$idpag]);
        $confirmedCount = 0;
        foreach ($allPayments->fetchAll(\PDO::FETCH_ASSOC) as $pay) {
            $payment = (string) $pay['UUID_PAYMENT'];
            if (($pay['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE' || !isset($allocated[$payment])) {
                throw SifException::conflict('PACK legacy has a confirmed outside-invoice charge or adjustment');
            }
            ++$confirmedCount;
        }
        if ($confirmedCount !== count($allocated)) {
            throw SifException::conflict('PACK legacy cannot reconcile the confirmed payment family');
        }

        $lotQuery = $sifDb->prepare(
            'SELECT UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_DESTI,
                    ID_INSC_ORIGEN, MOVEMENT_TYPE, IMPORT
             FROM enrollment_fund_movement WHERE UUID_FACTURA = ? ORDER BY ID'
        );
        $lotQuery->execute([$uuidInvoice]);
        $lots = [];
        $byEnrollment = [];
        $seen = [];
        foreach ($lotQuery->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $payment = (string) $row['UUID_PAYMENT'];
            $lineId = (int) $row['ID_FACTURA_LINIA'];
            $idInsc = (int) $row['ID_INSC_DESTI'];
            $amount = $this->cents($row['IMPORT']);
            $lotKey = $payment . '|' . $lineId . '|' . $idInsc;
            if (($row['UUID_FACTURA'] ?? '') !== $uuidInvoice
                || ($row['MOVEMENT_TYPE'] ?? '') !== 'EXTERNAL_ALLOCATION'
                || $row['ID_INSC_ORIGEN'] !== null
                || !isset($allocated[$payment]) || !isset($lineOwners[$lineId])
                || $lineOwners[$lineId] !== $idInsc
                || $amount <= 0 || isset($seen[$lotKey])) {
                throw SifException::conflict('PACK legacy has orphan, transformed or duplicated enrollment lot');
            }
            $seen[$lotKey] = true;
            $lots[$payment] = ($lots[$payment] ?? 0) + $amount;
            $byEnrollment[$idInsc] = ($byEnrollment[$idInsc] ?? 0) + $amount;
        }
        ksort($lots);
        ksort($allocated);
        if ($lots !== $allocated) {
            throw SifException::conflict('PACK allocations and enrollment lots do not balance');
        }
        foreach ($caps as $idInsc => $cap) {
            if (($byEnrollment[$idInsc] ?? 0) !== $cap) {
                throw SifException::conflict('PACK enrollment cannot be projected paid without full original fund lot');
            }
        }
        ksort($byEnrollment, SORT_NUMERIC);
        return ['idpag' => $idpag, 'paid_by_enrollment' => $byEnrollment];
    }

    private function cents(mixed $raw): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw SifException::validation('PACK legacy amounts must use exact decimal strings');
        }
        $value = trim((string) $raw);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('PACK legacy amounts require EUR cents precision');
        }
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);
    }
}
