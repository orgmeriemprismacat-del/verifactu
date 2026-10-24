<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * An approved UC-074 record must refer to the immutable AEAT ALTA of the
 * SAME locked SIF invoice. A syntactically present ALTA is not sufficient.
 *
 * Intentionally restricted to the NEW approved route, not legacy records.
 */
final class FiscalRecordUc074AeatOriginGuard
{
    public function assertOfficial(array $recordPayload, array $invoice): void
    {
        $original = $recordPayload['aeat_original'] ?? null;
        $record = is_array($original) ? ($original['record'] ?? null) : null;
        $header = is_array($original) ? ($original['header'] ?? null) : null;
        $id = is_array($record) ? ($record['IDFactura'] ?? null) : null;
        $system = is_array($record) ? ($record['SistemaInformatico'] ?? null) : null;
        $issuer = is_array($header) ? ($header['ObligadoEmision']['NIF'] ?? null) : null;

        if (!is_array($original)
            || ($original['type'] ?? null) !== 'RegistroAlta'
            || !is_array($header)
            || !is_array($record)
            || !is_array($id)
            || !is_array($system)
            || !is_string($issuer)
            || trim($issuer) === ''
            || !is_string($id['IDEmisorFactura'] ?? null)
            || !hash_equals($issuer, (string) $id['IDEmisorFactura'])
            || !is_string($id['NumSerieFactura'] ?? null)
            || trim((string) $id['NumSerieFactura']) === ''
            || !is_string($invoice['NUM_VISIBLE'] ?? null)
            || !hash_equals(trim((string) $invoice['NUM_VISIBLE']), trim((string) $id['NumSerieFactura']))
            || !is_string($id['FechaExpedicionFactura'] ?? null)
            || preg_match('/^\\d{2}-\\d{2}-\\d{4}$/D', (string) ($id['FechaExpedicionFactura'] ?? '')) !== 1
            || ($system['TipoUsoPosibleSoloVerifactu'] ?? null) !== 'S'
            || ($system['TipoUsoPosibleMultiOT'] ?? null) !== 'N'
            || ($system['IndicadorMultiplesOT'] ?? null) !== 'N'
        ) {
            throw SifException::conflict(
                'UC-074 requires an AEAT original ALTA bound to the same issued SIF invoice'
            );
        }

        $date = \DateTimeImmutable::createFromFormat(
            '!d-m-Y', $id['FechaExpedicionFactura']
        );
        if (!$date || $date->format('d-m-Y') !== $id['FechaExpedicionFactura']) {
            throw SifException::conflict('UC-074 original AEAT issue date is invalid');
        }
    }
}
