<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only PDF presentation policy. This NEVER changes fiscal lines/amounts.
 *
 * The print mode must be part of the *frozen, SHA-verified* ALTA payload. It
 * cannot come from browser input, a mutable WEB field, or the renderer's guess
 * based on line count or newline characters.
 */
final class PrismaFiscalInvoicePrintMode
{
    public const STANDARD = 'STANDARD';
    public const SCHOOL_CONCEPT_AMOUNT = 'SCHOOL_CONCEPT_AMOUNT';

    /**
     * @param array<string,mixed> $invoice
     * @param array<string,mixed> $payload
     */
    public static function resolve(array $invoice, array $payload): string
    {
        $presentation = $payload['document_presentation'] ?? null;
        if ($presentation === null) {
            // Existing frozen invoices retain their four-column format.
            return self::STANDARD;
        }
        if (!is_array($presentation) || array_keys($presentation) !== ['mode']
            || !is_string($presentation['mode'])) {
            throw SifException::conflict('Frozen invoice print presentation is malformed');
        }
        $mode = strtoupper(trim($presentation['mode']));
        if ($mode === self::STANDARD) {
            return self::STANDARD;
        }
        if ($mode !== self::SCHOOL_CONCEPT_AMOUNT) {
            throw SifException::conflict('Unrecognized frozen invoice print presentation');
        }

        // A school manual layout is a deliberately selected issuance option
        // only for complete F1 invoices originated by the intranet. It cannot
        // be silently applied to automated checkout, F2 or rectifications.
        if (strtoupper(trim((string) ($invoice['type'] ?? ''))) !== 'F1'
            || strtoupper(trim((string) ($payload['source_channel'] ?? ''))) !== 'INTRANET') {
            throw SifException::conflict('Manual invoice print mode requires intranet F1 origin');
        }
        $lines = $payload['lines'] ?? null;
        if (!is_array($lines) || $lines === [] || !array_is_list($lines)) {
            throw SifException::conflict('Manual invoice print mode requires frozen invoice lines');
        }
        foreach ($lines as $line) {
            if (!is_array($line) || !is_string($line['concept'] ?? null)
                || trim($line['concept']) === '') {
                throw SifException::conflict('Manual invoice print mode requires a frozen nonempty concept');
            }
        }
        return self::SCHOOL_CONCEPT_AMOUNT;
    }
}
