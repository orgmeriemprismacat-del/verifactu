<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Authoritative fiscal-source gate for the generic UC002 INTRANET receipt API.
 * Only ordinary invoice/enrollment families may use this writer. Shared, gift,
 * USOC, company and debt-claim payments must use their governed endpoints.
 *
 * Read-only SELECT ... FOR UPDATE inside the existing SIF payment transaction;
 * this guard never records a receipt, changes an invoice or invents a payer.
 */
final class Uc002ManualInvoiceScopeGuard
{
    private const ORDINARY_SOURCE_TYPES = ['INSCRIPCIO', 'CURS', 'COURSE'];

    public function assertOrdinary(PDO $db, array $payload): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC002 manual fiscal source guard requires SIF transaction');
        }

        if (($payload['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)) {
            return; // Other channels are governed independently.
        }

        $variant = $payload['flow_variant'] ?? 'CURS';
        if (!is_string($variant) || strtoupper(trim($variant)) !== 'CURS') {
            throw SifException::conflict('Manual receipt requires its dedicated fiscal-family route');
        }

        $allocations = $payload['allocations'] ?? null;
        if (!is_array($allocations) || !array_is_list($allocations)
            || count($allocations) !== 1 || !is_array($allocations[0])) {
            throw SifException::validation('UC002 manual receipt requires one exact invoice');
        }
        $allocation = $allocations[0];
        if (!in_array($allocation['allocation_type'] ?? null, [
            'INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT',
        ], true)) {
            throw SifException::conflict('Special payment allocation requires dedicated flow');
        }
        $invoice = $allocation['uuid_factura'] ?? null;
        if (!is_string($invoice)
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
                $invoice
            ) !== 1) {
            throw SifException::validation('UC002 requires a valid fiscal invoice UUID');
        }
        $invoice = strtolower($invoice);

        $any = false;
        foreach ([
            'SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201 FOR UPDATE',
            'SELECT SOURCE_TYPE FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201 FOR UPDATE',
        ] as $sql) {
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute([$invoice])) {
                throw SifException::conflict('Cannot prove authoritative fiscal invoice origin');
            }
            $rows = $statement->fetchAll(PDO::FETCH_COLUMN);
            if (!is_array($rows) || count($rows) > 200) {
                throw SifException::conflict('Fiscal origin is incomplete or ambiguous');
            }
            foreach ($rows as $type) {
                if (!is_string($type)
                    || !in_array(strtoupper(trim($type)), self::ORDINARY_SOURCE_TYPES, true)) {
                    throw SifException::conflict(
                        'Non-ordinary fiscal invoice requires dedicated receipt flow'
                    );
                }
                $any = true;
            }
        }
        if (!$any) {
            throw SifException::conflict('Manual receipt has no proven fiscal source');
        }
    }
}
