<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Compatibility gate: existing GRUP collection can reuse ONE fully-covered
 * fiscal invoice. Multi-invoice and mixed receipts need a new atomic worker.
 */
final class GroupCoveredReceiptRouteGate
{
    public function assertCompatible(array $route, string $expectedInvoice, string $receiptAmount): void
    {
        $rows = $route['invoice_allocations'] ?? null;
        if (($route['source_type'] ?? null) !== 'GRUP'
            || ($route['fiscal_action'] ?? null) !== 'REGISTER_COLLECTION_ON_ISSUED_INVOICES'
            || ($route['new_invoice_amount'] ?? null) !== null
            || !is_array($rows) || count($rows) !== 1
            || !is_array($rows[0])
            || strtolower((string) ($rows[0]['uuid_factura'] ?? '')) !== strtolower($expectedInvoice)
            || (string) ($rows[0]['amount'] ?? '') !== $receiptAmount
            || (string) ($route['receipt_amount'] ?? '') !== $receiptAmount) {
            throw SifException::conflict(
                'GRUP legacy payment cannot settle mixed, multi-invoice or unbilled fiscal coverage'
            );
        }
    }
}
