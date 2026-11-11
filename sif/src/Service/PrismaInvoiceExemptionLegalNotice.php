<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Human-readable legal note for the educational IVA exemption only.
 *
 * The fiscal ALTA snapshot has already been hash-verified by
 * InvoiceDocumentSnapshotRepository. Do not infer a legal exemption from a
 * course name, the payer, a current commercial setting, or a zero IVA alone.
 * E1 plus a wholly exempt IVA breakdown is the required evidence here.
 */
final class PrismaInvoiceExemptionLegalNotice
{
    public const ARTICLE_20_UNO_9 = "Factura exempta d'IVA d'acord amb l'article 20.1.9 de la Llei 37/1992, de 28 de desembre, de l'Impost sobre el Valor Afegit (formació i reciclatge professionals realitzats per entitats privades autoritzades per a l'exercici de les activitats).";

    /** @param array<string,mixed> $payload */
    public static function fromFrozenPayload(array $payload): ?string
    {
        $totals = $payload['totals'] ?? null;
        $details = $payload['aeat']['record']['Desglose']['DetalleDesglose'] ?? null;
        $lines = $payload['lines'] ?? null;
        if (!is_array($totals) || !is_array($details) || $details === []
            || !is_array($lines) || $lines === []) {
            return null;
        }
        if (strtoupper(trim((string) ($totals['iva_regim'] ?? ''))) !== 'EXEMPT'
            || !self::zeroAmount($totals['iva_import'] ?? null)) {
            return null;
        }

        // A combined invoice with a non-E1 or taxable line cannot carry
        // this specific educational exemption statement as a blanket note.
        foreach ($details as $detail) {
            if (!is_array($detail)
                || trim((string) ($detail['Impuesto'] ?? '')) !== '01'
                || strtoupper(trim((string) ($detail['OperacionExenta'] ?? ''))) !== 'E1'
                || !self::zeroAmount($detail['CuotaRepercutida'] ?? '0.00')) {
                return null;
            }
        }
        foreach ($lines as $line) {
            if (!is_array($line)
                || strtoupper(trim((string) ($line['iva_regim'] ?? ''))) !== 'EXEMPT'
                || !self::zeroAmount($line['iva_import'] ?? null)) {
                return null;
            }
            $lineReason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
            if ($lineReason !== '' && $lineReason !== 'E1') {
                return null;
            }
        }
        $reason = strtoupper(trim((string) ($totals['exemption_reason'] ?? '')));
        if ($reason !== '' && $reason !== 'E1') {
            return null;
        }

        return self::ARTICLE_20_UNO_9;
    }

    private static function zeroAmount(mixed $value): bool
    {
        // Fiscal amounts arrive as DECIMAL strings from frozen inputs.
        // Floats are not accepted as proof of exemption.
        return is_string($value)
            && preg_match('/^\+?0+(?:\.0{1,6})?$/D', trim($value)) === 1;
    }
}
