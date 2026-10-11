<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Carries the configured gift tax profile into the central fiscal snapshot.
 *
 * Native AEAT fields and runtime issuer/system identity belong to the central
 * mapper. Keep the existing constructor/configuration checks for callers, but
 * never serialize that identity here or override an existing tax classification.
 */
final class GiftAeatInvoicePayloadEnricher
{
    public function __construct(
        private array $issuer,
        private array $aeat
    ) {
    }

    public function enrich(array $payload): array
    {
        $this->required($this->issuer['name'] ?? null, 'AEAT issuer name');
        $this->required($this->issuer['nif'] ?? null, 'AEAT issuer NIF');

        $this->required(
            $this->aeat['producer_name'] ?? null,
            'AEAT system producer name'
        );
        $this->required(
            $this->aeat['producer_nif'] ?? null,
            'AEAT system producer NIF'
        );
        $this->required(
            $this->aeat['system_name'] ?? null,
            'AEAT system name'
        );
        $systemId = $this->required(
            $this->aeat['system_id'] ?? null,
            'AEAT system ID'
        );
        if (preg_match('/^[A-Za-z0-9]{1,2}$/D', $systemId) !== 1) {
            throw SifException::validation('AEAT system ID must contain one or two alphanumeric characters');
        }

        $this->required(
            $this->aeat['system_version'] ?? null,
            'AEAT system version'
        );
        $this->required(
            $this->aeat['installation_id'] ?? null,
            'AEAT installation ID'
        );
        $taxCode = $this->required(
            $this->aeat['gift_tax_code'] ?? null,
            'AEAT gift tax code'
        );
        $regimeKey = $this->required(
            $this->aeat['gift_regime_key'] ?? null,
            'AEAT gift regime key'
        );
        $exemptionCode = strtoupper($this->required(
            $this->aeat['gift_exemption_code'] ?? null,
            'AEAT gift exemption code'
        ));

        if (!in_array($taxCode, ['01', '02', '03', '05'], true)) {
            throw SifException::validation('Invalid AEAT gift tax code');
        }
        if (!in_array(
            $regimeKey,
            ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '14', '15', '17', '18', '19', '20', '21'],
            true
        )) {
            throw SifException::validation('Invalid AEAT gift regime key');
        }
        if (!in_array($exemptionCode, ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'], true)) {
            throw SifException::validation('Invalid AEAT gift exemption code');
        }

        $totals = $payload['totals'] ?? null;
        $lines = $payload['lines'] ?? null;
        if (!is_array($totals) || !is_array($lines) || $lines === [] || !array_is_list($lines)) {
            throw SifException::validation('Gift fiscal profile requires totals and a non-empty line list');
        }

        $this->assertExemptionMatches($totals, $exemptionCode);
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid gift fiscal line');
            }
            $this->assertExemptionMatches($line, $exemptionCode);
            foreach (['tax_code' => $taxCode, 'tax_regime_key' => $regimeKey] as $key => $value) {
                if (array_key_exists($key, $line) && $line[$key] !== $value) {
                    throw SifException::validation('Configured gift tax profile conflicts with fiscal line');
                }
                $payload['lines'][$index][$key] = $value;
            }
        }

        return $payload;
    }

    private function required(mixed $value, string $label): string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            throw SifException::validation('Missing ' . $label);
        }

        return $value;
    }

    private function assertExemptionMatches(array $taxData, string $exemptionCode): void
    {
        if (strtoupper(trim((string) ($taxData['iva_regim'] ?? ''))) !== 'EXEMPT'
            || strtoupper(trim((string) ($taxData['exemption_reason'] ?? ''))) !== $exemptionCode
        ) {
            throw SifException::validation('Configured gift exemption conflicts with fiscal payload');
        }
    }
}
