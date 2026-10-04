<?php

namespace Prisma\Sif\Aeat;

/** Call only inside the transaction holding fiscal_chain_state row 1. */
final class RegistrationSnapshot
{
    public function previous(\PDO $db, array $chain, bool $requested): ?array
    {
        if ((int) $chain['LAST_FISCAL_ORDER'] === 0) {
            return null;
        }
        $stmt = $db->prepare('SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = ?');
        $stmt->execute([$chain['LAST_FISCAL_ORDER']]);
        $payload = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $previous = $payload['aeat'] ?? null;
        if ($requested !== is_array($previous)) {
            throw new \RuntimeException('Cannot mix internal prototype and official AEAT chains. Use an empty test database.');
        }
        return $previous;
    }

    public function invoice(\PDO $db, array $chain, array $payload, string $number,
        \DateTimeImmutable $issuedAt): ?array
    {
        $official = $this->officialEnvironment();

        if ($official) {
            // PREPRODUCTION/PRODUCTION always derive AEAT data centrally from the
            // immutable validated invoice payload plus server-owned SIF identity.
            // No channel may inject/override AEAT XML fields.
            if (array_key_exists('aeat_fields', $payload) || array_key_exists('aeat_header', $payload)) {
                throw new \RuntimeException(
                    'Caller supplied AEAT fields are forbidden in PREPRODUCTION/PRODUCTION.'
                );
            }
            $mapped = AeatInvoiceRecordMapper::fromEnvironment()->map($payload);
            $fields = $mapped['fields'];
            $header = $mapped['header'];
            $requested = true;
        } else {
            // Synthetic/local protocol tests may still provide an explicit fixture.
            $requested = isset($payload['aeat_fields']);
            if (!$requested) {
                $this->previous($db, $chain, false);
                return null;
            }
            if (!is_array($payload['aeat_fields'])) {
                throw new \RuntimeException('Invalid AEAT fixture fields.');
            }
            $fields = $payload['aeat_fields'];
            $header = $payload['aeat_header'] ?? [];
        }

        $previous = $this->previous($db, $chain, $requested);

        $issuerNif = (string) ($header['ObligadoEmision']['NIF'] ?? '');
        $issuerName = (string) ($header['ObligadoEmision']['NombreRazon'] ?? '');
        if ($issuerNif === '' || $issuerName === '') {
            throw new \RuntimeException('Incomplete AEAT issuer identity.');
        }

        if ($official) {
            if ($number === '' || strlen($number) > 60
                || preg_match('/^[\\x20-\\x7E]+$/D', $number) !== 1) {
                throw new \RuntimeException(
                    'AEAT invoice number must contain 1..60 printable ASCII characters.'
                );
            }
            if ($issuedAt < new \DateTimeImmutable('2024-10-28T00:00:00+02:00')) {
                throw new \RuntimeException('AEAT invoice issue date predates the VERI*FACTU order.');
            }
            if (isset($fields['FechaOperacion'])) {
                $operationDate = \DateTimeImmutable::createFromFormat(
                    '!d-m-Y',
                    (string) $fields['FechaOperacion'],
                    new \DateTimeZone('Europe/Madrid')
                );
                if ($operationDate === false) {
                    throw new \RuntimeException('Invalid AEAT operation date.');
                }
                if ($issuedAt->format('Y-m-d') < $operationDate->format('Y-m-d')) {
                    throw new \RuntimeException(
                        'Operation date after issue date requires an AEAT regime not enabled in the PrisMa scope.'
                    );
                }
            }
        }

        $fields['IDFactura'] = [
            'IDEmisorFactura' => $issuerNif,
            'NumSerieFactura' => $number,
            'FechaExpedicionFactura' => $issuedAt->format('d-m-Y'),
        ];
        $fields['NombreRazonEmisor'] = $issuerName;
        $fields['TipoFactura'] = strtoupper((string) $payload['type']);
        $fields['CuotaTotal'] = $this->money($payload['totals']['iva_import'] ?? '0.00');
        $fields['ImporteTotal'] = $this->money($payload['totals']['total'] ?? null);

        // These flags belong only to a later immutable subsanation record.
        unset($fields['Subsanacion'], $fields['RechazoPrevio']);

        return (new RecordFactory())->freeze('RegistroAlta', $header, $fields, $previous, $issuedAt);
    }

    private function officialEnvironment(): bool
    {
        return in_array(
            strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT'))),
            ['PREPROD', 'PREPRODUCTION', 'PROD', 'PRODUCTION'],
            true
        );
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw new \RuntimeException('Invalid AEAT invoice total.');
        }

        return number_format((float) $value, 2, '.', '');
    }
}
