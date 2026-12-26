<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014 / DEC-FRAC / DEC-UC088: the fiscal recipient belongs to EACH receipt.
 *
 * An older fully collected F1 does not force the next, independently invoiced
 * Redsys fraction to use its recipient. Conversely, a receipt allocating any
 * amount to an older F1 must retain that F1's original fiscal recipient.
 *
 * Read only. No bank, payment, fiscal, AEAT or queue mutations.
 */
final class CourseReceiptFiscalRecipientGuard
{
    /**
     * Check only the existing invoices actually collected by this receipt.
     * Called in the signed worker and in PAY preflight; the final issuer
     * repeats this check in its own transaction before any fiscal numbering.
     *
     * @param list<array{uuid_factura:string,amount:string}> $allocations
     */
    public function assertAllocationsMatch(\PDO $db, array $allocations, array $currentBilling): void
    {
        if ($allocations === []) {
            return;
        }

        $currentIdentifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($currentBilling);
        $lock = $db->inTransaction() ? ' FOR UPDATE' : '';
        $invoiceStmt = $db->prepare(
            'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA = ?' . $lock
        );
        $recordStmt = $db->prepare(
            "SELECT PAYLOAD_JSON FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY ID ASC LIMIT 1" . $lock
        );

        if (!$invoiceStmt instanceof \PDOStatement || !$recordStmt instanceof \PDOStatement) {
            throw SifException::unavailable('Allocated course invoice recipient evidence query unavailable');
        }

        $seen = [];
        foreach ($allocations as $allocation) {
            $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
            if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)
                || isset($seen[$uuid])) {
                throw SifException::conflict('Course receipt has duplicate or invalid existing invoice allocation');
            }
            $seen[$uuid] = true;

            $document=GroupedUc004Coverage::effectiveDocument($db,$uuid,$db->inTransaction());
            if ($invoiceStmt->execute([$document]) !== true
                || $recordStmt->execute([$document]) !== true) {
                throw SifException::unavailable('Cannot read allocated course invoice recipient evidence');
            }
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            $recordJson = $recordStmt->fetchColumn();
            if (!is_array($invoice) || !is_string($recordJson) || $recordJson === '') {
                throw SifException::conflict('Allocated course invoice lacks original fiscal recipient evidence');
            }
            try {
                $snapshot = json_decode($recordJson, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('Allocated course invoice has invalid fiscal recipient evidence');
            }
            $frozenBilling = is_array($snapshot) ? ($snapshot['billing'] ?? null) : null;
            if (!is_array($frozenBilling)) {
                throw SifException::conflict('Allocated course invoice has no frozen fiscal recipient');
            }

            self::assertSameInvoiceRecipient(
                $frozenBilling,
                (string) ($invoice['BILLING_NIF_CIF'] ?? ''),
                $currentIdentifier
            );
        }
    }

    /**
     * Pure invariant for no-DB tests. An immutable invoice header must match
     * its own ALTA snapshot, then the receipt's confirmed recipient.
     *
     * @param array<string,mixed> $frozenBilling
     * @param array{NIF:string}|array{IDOtro:array{CodigoPais:string,IDType:string,ID:string}} $currentIdentifier
     */
    public static function assertSameInvoiceRecipient(
        array $frozenBilling,
        string $invoiceHeaderDocument,
        array $currentIdentifier
    ): void {
        $frozenIdentifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($frozenBilling);
        $header = trim($invoiceHeaderDocument);
        if (isset($frozenIdentifier['NIF'])) {
            $header = strtoupper((string) preg_replace('/[\s.\-]/u', '', $header));
            if ($header !== $frozenIdentifier['NIF']) {
                throw SifException::conflict('Historic course invoice header differs from its immutable ALTA');
            }
        } elseif ($header !== trim((string) ($frozenBilling['nif'] ?? ''))) {
            throw SifException::conflict('Historic foreign invoice header differs from its immutable ALTA');
        }

        if ($frozenIdentifier !== $currentIdentifier) {
            throw SifException::conflict(
                'An existing course invoice cannot be collected by a payment for a different fiscal recipient'
            );
        }
    }
}
