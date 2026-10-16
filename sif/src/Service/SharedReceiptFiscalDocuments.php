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
        if (count($documents) === 1) {
            $result['uuid_factura'] = $documents[0]['uuid_factura'];
            $result['num_visible'] = $documents[0]['num_visible'];
            $result['status'] = $documents[0]['status'];
        } else {
            // The receipt is real but no single invoice represents it.
            unset($result['uuid_factura'], $result['num_visible'], $result['status']);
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
