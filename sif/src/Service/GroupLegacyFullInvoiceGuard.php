<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail-closed bridge for the OLD group worker. It can only issue/collect on
 * one fully invoiced group obligation. Partial/mixed/uncovered receipts must
 * use the new, still-to-be-connected shared receipt fiscal settlement.
 *
 * This is not the general PACK/GRUP installment orchestrator.
 */
final class GroupLegacyFullInvoiceGuard
{
    public function assertNewInvoiceWouldBeFullCoverage(string $contractTotal, string $receiptAmount): void
    {
        if ($this->cents($contractTotal) <= 0
            || $this->cents($receiptAmount) !== $this->cents($contractTotal)) {
            throw SifException::conflict(
                'Group partial first receipt requires an installment invoice; legacy full-invoice route is blocked'
            );
        }
    }

    /**
     * @param string $contractTotal SIF commercial obligation, not browser-provided amount
     */
    public function assertExistingInvoiceHasFullCoverage(
        \PDO $db,
        string $uuidOperation,
        string $uuidFactura,
        string $contractTotal
    ): void {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Group fiscal coverage must be verified inside a transaction');
        }
        $operation = $db->prepare(
            'SELECT UUID_FACTURA, NET_AMOUNT, SOURCE_TYPE, SOURCE_ID
             FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $operation->execute([$uuidOperation]);
        $row = $operation->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)
            || (string) ($row['UUID_FACTURA'] ?? '') !== $uuidFactura
            || (string) ($row['SOURCE_TYPE'] ?? '') !== 'GRUP_INVOICE'
            || trim((string) ($row['SOURCE_ID'] ?? '')) === '') {
            throw SifException::conflict('Group invoice is not the verified primary invoice of this operation');
        }
        $operationNet = $this->cents((string) ($row['NET_AMOUNT'] ?? ''));
        if ($operationNet === 0 || $operationNet !== $this->cents($contractTotal)) {
            throw SifException::conflict('Group commercial obligation and frozen billing amount differ');
        }

        $invoice = $db->prepare(
            'SELECT TOTAL, ESTAT_FACTURA
             FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $invoice->execute([$uuidFactura]);
        $fiscal = $invoice->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($fiscal)
            || (string) ($fiscal['ESTAT_FACTURA'] ?? '') !== 'ISSUED'
            || $this->cents((string) ($fiscal['TOTAL'] ?? '')) !== $operationNet) {
            throw SifException::conflict(
                'Group prior invoice does not fully cover the commercial obligation; shared route required'
            );
        }

        // UUID_FACTURA is only the FIRST pointer; never assume it enumerates
        // every invoice linked to a commercial operation.
        $other = $db->prepare(
            'SELECT fl.UUID_FACTURA
             FROM commercial_operation_line col
             JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ? AND fl.UUID_FACTURA <> ?
             LIMIT 1 FOR UPDATE'
        );
        $other->execute([$uuidOperation, $uuidFactura]);
        if ($other->fetchColumn() !== false) {
            throw SifException::conflict(
                'Group has several linked invoices; legacy single-invoice payment route is blocked'
            );
        }
    }

    private function cents(string $value): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Group fiscal coverage requires exact decimal EUR amounts');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
