<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * The settlement ledger may allocate ONE confirmed receipt over N issued F1s.
 * A single UUID_FACTURA/NUM_VISIBLE must never stand for a multi-invoice receipt.
 * Pure projection: caller supplies fiscal rows read from SIF after settlement.
 */
final class SharedReceiptFiscalDocuments
{
    public static function project(array $result, string $receiptAmount, array $fiscalRows): array
    {
        $allocations = $result['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('Shared receipt has no fiscal allocations');
        }
        $expectedCents = self::positiveCents($receiptAmount);
        $fiscal = [];
        foreach ($fiscalRows as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid shared receipt fiscal row');
            }
            $uuid = self::uuid($row['uuid_factura'] ?? null);
            if (isset($fiscal[$uuid])) {
                throw SifException::conflict('Repeated shared receipt fiscal document');
            }
            if (($row['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || !is_string($row['NUM_VISIBLE'] ?? null)
                || trim($row['NUM_VISIBLE']) === ''
                || !is_string($row['ESTAT_COBRAMENT'] ?? null)
                || !is_string($row['ESTAT_AEAT'] ?? null)) {
                throw SifException::conflict('Shared receipt references an invalid issued invoice');
            }
            $fiscal[$uuid] = $row;
        }

        $documents = [];
        $seen = [];
        $sum = 0;
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)) {
                throw SifException::validation('Invalid shared receipt invoice allocation');
            }
            $uuid = self::uuid($allocation['uuid_factura'] ?? null);
            if (isset($seen[$uuid]) || !isset($fiscal[$uuid])) {
                throw SifException::conflict('Missing or duplicated shared receipt invoice allocation');
            }
            $seen[$uuid] = true;
            $amount = $allocation['amount'] ?? null;
            $cents = self::positiveCents($amount);
            $sum += $cents;
            $row = $fiscal[$uuid];
            $documents[] = [
                'uuid_factura' => $uuid,
                'num_visible' => $row['NUM_VISIBLE'],
                'allocated_amount' => DecimalAmount::format($cents),
                'status' => [
                    'invoice' => $row['ESTAT_FACTURA'],
                    'payment' => $row['ESTAT_COBRAMENT'],
                    'aeat' => $row['ESTAT_AEAT'],
                ],
            ];
        }
        if ($sum !== $expectedCents || count($fiscal) !== count($seen)) {
            throw SifException::conflict('Shared fiscal documents do not match single real receipt');
        }

        $newInvoice = $result['new_invoice_uuid'] ?? null;
        if ($newInvoice !== null && !isset($seen[self::uuid($newInvoice)])) {
            throw SifException::conflict('New fiscal invoice is not allocated by confirmed receipt');
        }

        $result['fiscal_documents'] = $documents;
        $result['fiscal_document_count'] = count($documents);
        $result['fiscal_document_scope'] = count($documents) === 1 ? 'SINGLE' : 'MULTIPLE';

        // Current RedsysCallbackWorker/QueueRepository still require a scalar
        // UUID_FACTURA. Keep a backward-compatible ANCHOR while making clear
        // that it does not represent the whole multi-document receipt.
        // A newly issued F1 retains historical priority; otherwise use the
        // first routed existing invoice, consistently with earlier callers.
        $anchorUuid = $newInvoice === null
            ? $documents[0]['uuid_factura'] : self::uuid($newInvoice);
        foreach ($documents as $document) {
            if ($document['uuid_factura'] !== $anchorUuid) {
                continue;
            }
            $result['uuid_factura'] = $anchorUuid;
            $result['num_visible'] = $document['num_visible'];
            break;
        }
        // The Redsys script classifies this terminal field as a STRING.
        // Invoice/payment/AEAT states belong to the fiscal document, not to
        // the callback worker state. Otherwise a settled CHARGE may be marked
        // as INCIDENT merely because PHP casts a status array to 'Array'.
        $result['status'] = 'PROCESSED';
        if (count($documents) === 1) {
            $result['fiscal_status'] = $documents[0]['status'];
        } else {
            unset($result['fiscal_status']);
        }
        return $result;
    }

    private static function positiveCents(mixed $amount): int
    {
        if (!is_string($amount) || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount)) {
            throw SifException::validation('Shared fiscal allocation must use exact decimal cents');
        }
        try {
            $value = DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException $e) {
            throw SifException::validation('Invalid shared fiscal allocation amount');
        }
        if ($value <= 0) {
            throw SifException::conflict('Shared fiscal allocation must be positive');
        }
        return $value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $value)) {
            throw SifException::validation('Shared fiscal document UUID is invalid');
        }
        return strtolower($value);
    }
}
