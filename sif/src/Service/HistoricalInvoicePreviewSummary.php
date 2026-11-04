<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-011: allowlisted CLI preview only. Never display tax IDs, billing details,
 * payment provider references, private paths, original UUIDs or source JSON.
 * This is NOT a reusable import payload or approval of material evidence.
 */
final class HistoricalInvoicePreviewSummary
{
    public static function fromPayload(array $payload): array
    {
        $number = $payload['num_visible'] ?? null;
        if (!is_string($number)
            || preg_match('/^[A-Z][0-9]{4}\/[0-9]{1,10}$/D', $number) !== 1) {
            throw SifException::validation('Invalid historical preview document number');
        }
        $totals = is_array($payload['totals'] ?? null) ? $payload['totals'] : [];
        $lines = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
        $relations = is_array($payload['relations'] ?? null) ? $payload['relations'] : [];
        $rectification = $payload['rectification'] ?? null;
        $originalCount = is_array($rectification)
            ? (isset($rectification['originals']) && is_array($rectification['originals'])
                ? count($rectification['originals']) : 1)
            : 0;

        return [
            'dry_run' => true,
            'ready_for_import' => false,
            'source_channel' => 'MIGRACIO',
            'historical_only' => true,
            'document_number' => $number,
            'document_type' => (string) ($payload['type'] ?? ''),
            'issue_date' => (string) ($payload['issue_date'] ?? ''),
            'payment_date_recorded' => ($payload['payment_date'] ?? null) !== null,
            'payment_proven' => false,
            'invoice_status' => 'HISTORICAL',
            'aeat_status' => 'NO_VERIFACTU',
            'line_count' => count($lines),
            'source_relation_count' => count($relations),
            'reviewed_originals_declared' => $originalCount,
            'document_custody_verified' => false,
            'total' => $totals['total'] ?? null,
            'taxable_base' => $totals['taxable_base'] ?? null,
        ];
    }
}
