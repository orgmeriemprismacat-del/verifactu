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
        // The complete SIF fiscal family is authoritative. UUID_FACTURA is
        // only a first-invoice projection and cannot stand for full coverage.
        $snapshot = (new \Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository())
            ->lockCoverage($db, $uuidOperation);
        $rows = $snapshot['issued_coverage'];
        $expected = strtolower(trim($uuidFactura));
        if ($snapshot['source_type'] !== 'GRUP'
            || $this->cents($snapshot['contract_total']) !== $this->cents($contractTotal)
            || count($rows) !== 1
            || $rows[0]['uuid_factura'] !== $expected
            || $this->cents($rows[0]['covered_amount']) !== $this->cents($contractTotal)
            || !is_string($snapshot['recipient_key'])
            || $snapshot['recipient_key'] === '') {
            throw SifException::conflict(
                'Group prior invoice is not one verified full-coverage SIF invoice'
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
