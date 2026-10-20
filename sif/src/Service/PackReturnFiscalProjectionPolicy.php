<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only cross-check of a finished PACK worker result against the original
 * SIF payment allocations. Neither the result JSON nor the browser authorizes
 * a new invoice, CHARGE or correction of immutable financial records.
 */
final class PackReturnFiscalProjectionPolicy
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di';

    /**
     * Historic worker results had only ok, uuid_payment and uuid_factura.
     * Preserve that format; whenever newer allocation/document evidence is
     * supplied, require it to match the actual locked-in SIF receipt.
     *
     * @param list<array<string,mixed>> $persistedAllocations
     */
    public static function matches(array $result, array $persistedAllocations): bool
    {
        $actual = [];
        $visibleNumbers = [];
        $invalidVisibleNumber = false;
        foreach ($persistedAllocations as $allocation) {
            if (!is_array($allocation)) return false;
            $uuid = self::uuid($allocation['UUID_FACTURA'] ?? null);
            $cents = self::cents($allocation['IMPORT_ASSIGNAT'] ?? null);
            if ($uuid === null || $cents === null || $cents <= 0) return false;
            $actual[$uuid] = ($actual[$uuid] ?? 0) + $cents;
            // For worker results with fiscal_documents, the visible fiscal
            // number is immutable and must still match the issued F1 in SIF.
            // Older result JSON has no documents; keep its ledger-based path.
            $number = $allocation['FISCAL_NUM_VISIBLE'] ?? null;
            if (!is_string($number) || trim($number) === ''
                || (isset($visibleNumbers[$uuid]) && $visibleNumbers[$uuid] !== $number)) {
                $invalidVisibleNumber = true;
            } else {
                $visibleNumbers[$uuid] = $number;
            }
        }
        if ($actual === []) return false;

        $fields = ['invoice_allocations', 'fiscal_documents',
            'fiscal_document_count', 'fiscal_document_scope', 'new_invoice_uuid'];
        $present = [];
        foreach ($fields as $field) $present[$field] = array_key_exists($field, $result);
        if (!in_array(true, $present, true)) return true; // Old worker JSON.
        if (!$present['invoice_allocations']) return false;

        $reported = self::amountMap($result['invoice_allocations'], 'uuid_factura', 'amount');
        if ($reported === null || !self::sameAmounts($actual, $reported)) return false;

        $anchor = self::uuid($result['uuid_factura'] ?? null);
        if ($anchor === null || !isset($actual[$anchor])) return false;
        if ($present['new_invoice_uuid'] && $result['new_invoice_uuid'] !== null) {
            $newUuid = self::uuid($result['new_invoice_uuid']);
            if ($newUuid === null || $newUuid !== $anchor) return false;
        }

        $anyFiscal = $present['fiscal_documents'] || $present['fiscal_document_count']
            || $present['fiscal_document_scope'];
        if (!$anyFiscal) return true; // Intermediate historical allocation-only result.
        if ($invalidVisibleNumber) return false;
        if (!$present['fiscal_documents'] || !$present['fiscal_document_count']
            || !$present['fiscal_document_scope']) return false;
        $rows = $result['fiscal_documents'];
        if (!is_array($rows) || !array_is_list($rows) || $rows === []
            || count($rows) > 10000 || !is_int($result['fiscal_document_count'])
            || $result['fiscal_document_count'] !== count($rows)
            || $result['fiscal_document_scope'] !== (count($rows) === 1 ? 'SINGLE' : 'MULTIPLE')) {
            return false;
        }
        $documents = self::amountMap($rows, 'uuid_factura', 'allocated_amount');
        if ($documents === null || !self::sameAmounts($reported, $documents)) return false;
        foreach ($rows as $row) {
            $uuid = self::uuid($row['uuid_factura'] ?? null);
            $status = $row['status'] ?? null;
            if ($uuid === null || !is_string($row['num_visible'] ?? null)
                || trim($row['num_visible']) === ''
                || !isset($visibleNumbers[$uuid])
                || $visibleNumbers[$uuid] !== $row['num_visible']
                || !is_array($status) || ($status['invoice'] ?? null) !== 'ISSUED'
                || !is_string($status['payment'] ?? null)
                || !is_string($status['aeat'] ?? null)) return false;
            // Payment/AEAT states can progress asynchronously after settlement:
            // verify their structure, never compare stale worker values with
            // the current mutable SIF invoice projection.
        }
        // These scalar projections and worker status are persisted in the
        // SAME terminal RESULT_JSON as the detailed fiscal_documents. When
        // present they must describe the identical issued receipt, never a
        // different visible F1, nonterminal worker or unrelated status.
        // Historic receipts with no such fields retain the ledger checks above.
        if (array_key_exists('status', $result) && $result['status'] !== 'PROCESSED') {
            return false;
        }
        if (array_key_exists('num_visible', $result)
            && (!is_string($result['num_visible'])
                || !isset($visibleNumbers[$anchor])
                || $result['num_visible'] !== $visibleNumbers[$anchor])) {
            return false;
        }
        if (array_key_exists('fiscal_status', $result)
            && (count($rows) !== 1 || !is_array($result['fiscal_status'])
                || $result['fiscal_status'] !== $rows[0]['status'])) {
            // The worker only emits a scalar fiscal_status for a SINGLE F1.
            // It is a snapshot of the same document, not a fresh AEAT query.
            return false;
        }

        // The worker uses the newly issued invoice as anchor, if any, or
        // the first routed existing F1. It does not choose an arbitrary F1.
        if ((!$present['new_invoice_uuid'] || $result['new_invoice_uuid'] === null)
            && self::uuid($rows[0]['uuid_factura'] ?? null) !== $anchor) return false;
        return true;
    }

    /** @return array<string,int>|null */
    private static function amountMap(mixed $rows, string $uuidField, string $amountField): ?array
    {
        if (!is_array($rows) || !array_is_list($rows) || $rows === []
            || count($rows) > 10000) return null;
        $amounts = [];
        foreach ($rows as $row) {
            if (!is_array($row)) return null;
            $uuid = self::uuid($row[$uuidField] ?? null);
            $cents = self::cents($row[$amountField] ?? null);
            if ($uuid === null || isset($amounts[$uuid]) || $cents === null || $cents <= 0) {
                return null;
            }
            $amounts[$uuid] = $cents;
        }
        return $amounts;
    }

    private static function sameAmounts(array $left, array $right): bool
    {
        ksort($left);
        ksort($right);
        return $left === $right;
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1
            ? strtolower($value) : null;
    }

    private static function cents(mixed $amount): ?int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,10})(?:\.([0-9]{1,2}))?$/D', $amount, $m) !== 1) {
            return null;
        }
        [$whole] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) str_pad($m[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
