<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Read a complete, locked SIF fiscal coverage graph for one PACK/GRUP
 * commercial obligation. Only safe, unrectified invoices with fully
 * attributable commercial-line coverage can be routed automatically.
 *
 * Does NOT issue invoices, record charges, or infer a recipient from legacy.
 * Caller must lock/reconcile the Redsys intent, fiscal recipient and IDPAG.
 */
final class SharedCommercialInvoiceCoverageRepository
{
    /**
     * @return array{source_type:string,uuid_operation:string,contract_total:string,
     *   paid_before:string,recipient_key:?string,
     *   issued_coverage:list<array{uuid_factura:string,issue_order:int,covered_amount:string,allocated_before:string,recipient_key:string}>}
     */
    public function lockCoverage(\PDO $db, string $uuidOperation): array
    {
        return $this->readCoverage($db, $uuidOperation, false);
    }

    /** Complete family for the dedicated UC088 per-payment scope, never a mixed CHARGE. */
    public function lockPartitionedCoverage(\PDO $db, string $uuidOperation): array
    {
        return $this->readCoverage($db, $uuidOperation, true);
    }

    private function readCoverage(\PDO $db, string $uuidOperation, bool $partitioned): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Shared fiscal coverage requires an active SIF transaction');
        }
        $uuidOperation = strtolower(trim($uuidOperation));
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('Invalid commercial operation UUID');
        }

        $operationStmt = $db->prepare(
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT, UUID_FACTURA
             FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $operationStmt->execute([$uuidOperation]);
        $operation = $operationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || !in_array((string) $operation['SOURCE_TYPE'], ['PACK_PAYMENT', 'GRUP_INVOICE'], true)
            || trim((string) ($operation['SOURCE_ID'] ?? '')) === '') {
            throw SifException::conflict('Missing or unsupported shared commercial obligation');
        }
        $contract = $this->cents($operation['NET_AMOUNT']);
        if ($contract <= 0) {
            throw SifException::conflict('Shared commercial obligation must be positive');
        }

        // Locks the complete commercial obligation BEFORE reading its fiscal
        // links. An unlinked invoice pointer is NOT proof of complete coverage.
        $lineStmt = $db->prepare(
            'SELECT UUID_LINE, NET_AMOUNT
             FROM commercial_operation_line
             WHERE UUID_OPERATION = ? ORDER BY UUID_LINE FOR UPDATE'
        );
        $lineStmt->execute([$uuidOperation]);
        $lineRows = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($lineRows) || $lineRows === []) {
            throw SifException::conflict('Shared obligation has no financial commercial lines');
        }

        $caps = [];
        $lineSum = 0;
        foreach ($lineRows as $line) {
            $uuidLine = strtolower((string) ($line['UUID_LINE'] ?? ''));
            $cents = $this->cents($line['NET_AMOUNT'] ?? null);
            if ($uuidLine === '' || isset($caps[$uuidLine]) || $cents <= 0) {
                throw SifException::conflict('Shared obligation has invalid or duplicated commercial lines');
            }
            $caps[$uuidLine] = ['cap' => $cents, 'linked' => 0];
            $lineSum += $cents;
        }
        if ($lineSum !== $contract) {
            throw SifException::conflict('Shared contract total differs from its commercial line totals');
        }

        $linkStmt = $db->prepare(
            'SELECT col.UUID_LINE, l.FACTURA_LINE_ID, l.LINK_TYPE, l.LINKED_AMOUNT,
                    fl.UUID_FACTURA, fl.TOTAL AS FISCAL_LINE_TOTAL,
                    fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE, fl.SOURCE_ID AS FISCAL_SOURCE_ID
             FROM commercial_operation_line col
             JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY col.UUID_LINE, l.FACTURA_LINE_ID FOR UPDATE'
        );
        $linkStmt->execute([$uuidOperation]);
        $linkRows = $linkStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($linkRows)) {
            throw SifException::conflict('Could not lock fiscal coverage links');
        }

        $byInvoice = [];
        $seenLinks = [];
        $seenFiscalLineIds = [];
        $inscriptionByCommercialLine = [];
        $coveredTotal = 0;
        foreach ($linkRows as $link) {
            $uuidLine = strtolower((string) $link['UUID_LINE']);
            $invoiceUuid = strtolower((string) ($link['UUID_FACTURA'] ?? ''));
            $lineId = (int) ($link['FACTURA_LINE_ID'] ?? 0);
            $key = $uuidLine . ':' . $lineId;
            $idInsc = (int) ($link['FISCAL_SOURCE_ID'] ?? 0);
            $amount = $this->cents($link['LINKED_AMOUNT'] ?? null);
            if (!isset($caps[$uuidLine]) || $lineId <= 0 || isset($seenLinks[$key])
                || isset($seenFiscalLineIds[$lineId])
                || (string) ($link['FISCAL_SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || $idInsc <= 0
                || (isset($inscriptionByCommercialLine[$uuidLine])
                    && $inscriptionByCommercialLine[$uuidLine] !== $idInsc)
                || (string) ($link['LINK_TYPE'] ?? '') !== 'MATERIALISED_AS'
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $invoiceUuid) !== 1
                || $amount <= 0 || $amount > $this->cents($link['FISCAL_LINE_TOTAL'] ?? null)) {
                throw SifException::conflict('Shared commercial invoice link is not trustworthy');
            }
            $seenLinks[$key] = true;
            $seenFiscalLineIds[$lineId] = true;
            $inscriptionByCommercialLine[$uuidLine] = $idInsc;
            $caps[$uuidLine]['linked'] += $amount;
            if ($caps[$uuidLine]['linked'] > $caps[$uuidLine]['cap']) {
                throw SifException::conflict('Shared fiscal materialization exceeds a commercial line');
            }
            $byInvoice[$invoiceUuid] = ($byInvoice[$invoiceUuid] ?? 0) + $amount;
            $coveredTotal += $amount;
        }
        if ($coveredTotal > $contract) {
            throw SifException::conflict('Shared invoice coverage exceeds the contractual amount');
        }
        $primary = strtolower(trim((string) ($operation['UUID_FACTURA'] ?? '')));
        if (($byInvoice !== [] && ($primary === '' || !isset($byInvoice[$primary])))
            || ($byInvoice === [] && $primary !== '')) {
            throw SifException::conflict('Primary invoice pointer and fiscal line ledger differ');
        }

        $coverage = [];
        $paidTotal = 0;
        $recipient = null;
        $orders = [];
        foreach ($byInvoice as $uuid => $netCents) {
            $fiscalStmt = $db->prepare(
                'SELECT f.TOTAL, f.ESTAT_FACTURA, f.TIPUS_FACTURA, f.BILLING_NIF_CIF,
                        (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                         WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                        EXISTS(SELECT 1 FROM factura_rectificacio x
                               WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA) AS HAS_RECTIFICATION
                 FROM factura f WHERE f.UUID_FACTURA = ? FOR UPDATE'
            );
            $fiscalStmt->execute([$uuid]);
            $fiscal = $fiscalStmt->fetch(\PDO::FETCH_ASSOC);
            $issueOrder = (int) ($fiscal['ISSUE_ORDER'] ?? 0);
            $nif = strtoupper(preg_replace('/[\s.\-]/u', '', (string) ($fiscal['BILLING_NIF_CIF'] ?? '')));
            if (!is_array($fiscal)
                || (string) ($fiscal['ESTAT_FACTURA'] ?? '') !== 'ISSUED'
                || (string) ($fiscal['TIPUS_FACTURA'] ?? '') !== 'F1'
                || (int) ($fiscal['HAS_RECTIFICATION'] ?? 1) !== 0
                || $issueOrder < 1 || isset($orders[$issueOrder]) || $nif === ''
                || $this->cents($fiscal['TOTAL']) !== $netCents) {
                throw SifException::conflict('Shared fiscal invoice has unverified status, recipient or net coverage');
            }
            $orders[$issueOrder] = true;
            $key = 'NIF:' . $nif;
            if (!$partitioned && $recipient !== null && $recipient !== $key) {
                throw SifException::conflict('Multiple fiscal invoice recipients require partitioned settlement');
            }
            $recipient = $key;

            $paidStmt = $db->prepare(
                'SELECT pt.TIPUS_MOVIMENT, pt.ESTAT, pa.IMPORT_ASSIGNAT
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ?
                 ORDER BY pt.ID, pa.ID FOR UPDATE'
            );
            $paidStmt->execute([$uuid]);
            $payments = $paidStmt->fetchAll(\PDO::FETCH_ASSOC);
            $allocated = 0;
            foreach ($payments as $payment) {
                // Refunds/compensations need an explicit money-lineage snapshot
                // and must not silently look like a new empty fiscal balance.
                if ((string) $payment['ESTAT'] !== 'CONFIRMED'
                    || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE') {
                    throw SifException::conflict('Shared historical payment adjustments require fiscal review');
                }
                $allocated += $this->cents($payment['IMPORT_ASSIGNAT']);
            }
            if ($allocated > $netCents) {
                throw SifException::conflict('Shared invoice is already over-allocated');
            }
            $paidTotal += $allocated;
            $coverage[] = [
                'uuid_factura' => $uuid,
                'issue_order' => $issueOrder,
                'covered_amount' => $this->money($netCents),
                'allocated_before' => $this->money($allocated),
                'recipient_key' => $key,
            ];
        }

        usort($coverage, static fn (array $a, array $b): int => $a['issue_order'] <=> $b['issue_order']);
        return [
            'source_type' => (string) $operation['SOURCE_TYPE'] === 'PACK_PAYMENT' ? 'PACK' : 'GRUP',
            'uuid_operation' => $uuidOperation,
            'contract_total' => $this->money($contract),
            'paid_before' => $this->money($paidTotal),
            'recipient_key' => $recipient,
            'issued_coverage' => $coverage,
        ];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared fiscal evidence requires exact decimal EUR amounts');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
