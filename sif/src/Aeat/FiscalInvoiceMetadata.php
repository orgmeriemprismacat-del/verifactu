<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

/**
 * Read-model columns derived ONLY from the immutable, already generated ALTA.
 * These columns are projections and never replace the frozen AEAT payload.
 */
final class FiscalInvoiceMetadata
{
    /**
     * @return array{issuer_nif:string,issuer_name:string,description:string,
     *     sif_code:string,sif_version:string,producer_nif:string,generated_timezone:string}
     */
    public static function fromFrozenRecord(array $payload): array
    {
        $snapshot = $payload['fiscal_snapshot'] ?? null;
        $record = $payload['aeat']['record'] ?? null;
        if (!is_array($snapshot) || !is_array($record)) {
            throw new \RuntimeException('Missing immutable ALTA fiscal snapshot for invoice projection');
        }
        $issuer = $snapshot['issuer'] ?? null;
        $system = $snapshot['system'] ?? null;
        $aeatSystem = $record['SistemaInformatico'] ?? null;
        $idFactura = $record['IDFactura'] ?? null;
        if (!is_array($issuer) || !is_array($system)
            || !is_array($aeatSystem) || !is_array($idFactura)) {
            throw new \RuntimeException('Incomplete immutable ALTA issuer/system identity');
        }

        $issuerNif = self::required($issuer, 'nif');
        $issuerName = self::required($issuer, 'name');
        $producerNif = self::required($system, 'producer_nif');
        $code = self::required($system, 'id');
        $version = self::required($system, 'version');
        $description = self::required($record, 'DescripcionOperacion');

        // The exact values emitted to AEAT must agree with the original freeze.
        foreach ([
            [$idFactura, 'IDEmisorFactura', $issuerNif],
            [$record, 'NombreRazonEmisor', $issuerName],
            [$aeatSystem, 'NIF', $producerNif],
            [$aeatSystem, 'IdSistemaInformatico', $code],
            [$aeatSystem, 'Version', $version],
        ] as [$source, $key, $expected]) {
            if (self::required($source, $key) !== $expected) {
                throw new \RuntimeException('Fiscal invoice projection disagrees with sealed AEAT record: ' . $key);
            }
        }

        $generated = self::required($record, 'FechaHoraHusoGenRegistro');
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $generated) !== 1) {
            throw new \RuntimeException('Invalid sealed AEAT generation timestamp');
        }
        try {
            $date = new \DateTimeImmutable($generated);
        } catch (\Throwable $error) {
            throw new \RuntimeException('Invalid sealed AEAT generation timestamp', 0, $error);
        }
        $zone = new \DateTimeZone('Europe/Madrid');
        if ($date->format('Y-m-d\TH:i:sP') !== $generated
            || $date->setTimezone($zone)->format('Y-m-d\TH:i:sP') !== $generated) {
            throw new \RuntimeException('AEAT generation timezone differs from the sealed Madrid instant');
        }

        return [
            'issuer_nif' => $issuerNif,
            'issuer_name' => $issuerName,
            'description' => $description,
            'sif_code' => $code,
            'sif_version' => $version,
            'producer_nif' => $producerNif,
            // Retain both the IANA zone and its actual winter/summer offset.
            'generated_timezone' => 'Europe/Madrid (' . $date->format('P') . ')',
        ];
    }

    private static function required(array $source, string $key): string
    {
        $value = $source[$key] ?? null;
        if (!is_string($value) || $value === '' || trim($value) !== $value) {
            throw new \RuntimeException('Missing/invalid immutable ALTA value: ' . $key);
        }
        return $value;
    }
}
