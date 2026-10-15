<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Binds invoice issuance to the immutable commercial tax snapshot.
 *
 * A commercial operation may be created before Redsys. When the invoice is
 * eventually issued, totals and every fiscal line must still match the tax
 * classification that was frozen in commercial_operation.TAX_SNAPSHOT_JSON.
 */
final class CommercialTaxSnapshotGuard
{
    private const EXEMPTIONS = ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'];

    public function bind(array $operation, array $payload): array
    {
        $operationUuid = strtolower(trim((string) ($operation['UUID_OPERATION'] ?? '')));
        $payloadUuid = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        if ($operationUuid === '' || $payloadUuid === '' || !hash_equals($operationUuid, $payloadUuid)) {
            throw SifException::conflict(
                'Invoice commercial operation does not match the frozen tax snapshot owner'
            );
        }

        $snapshot = $this->decode($operation['TAX_SNAPSHOT_JSON'] ?? null);
        $this->assertMatches($snapshot, $payload);

        $payload['commercial_tax_snapshot'] = $snapshot;
        $payload['commercial_tax_snapshot_sha256'] =
            (new PayloadIdempotencyValidator())->calculateHash($snapshot);

        return $payload;
    }

    private function decode(mixed $value): array
    {
        $json = trim((string) $value);
        if ($json === '') {
            throw SifException::conflict('Commercial operation has no frozen tax snapshot');
        }

        try {
            $snapshot = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Commercial operation tax snapshot is invalid JSON');
        }

        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::conflict('Commercial operation tax snapshot is empty');
        }

        return $snapshot;
    }

    private function assertMatches(array $snapshot, array $payload): void
    {
        $totals = $payload['totals'] ?? null;
        $lines = $payload['lines'] ?? null;
        if (!is_array($totals) || !is_array($lines) || $lines === []) {
            throw SifException::validation(
                'Invoice fiscal blocks are required before commercial tax reconciliation'
            );
        }

        $regime = $this->requiredCode(
            $snapshot,
            ['regime', 'tax_regime', 'iva_regim'],
            'commercial tax regime'
        );
        $invoiceRegime = strtoupper(trim((string) ($totals['iva_regim'] ?? '')));
        if ($invoiceRegime === '' || $invoiceRegime !== $regime) {
            throw SifException::conflict(
                'Invoice IVA regime differs from the frozen commercial tax snapshot'
            );
        }

        $reason = $this->optionalCode(
            $snapshot,
            ['exemption_reason', 'causa_exempcio_no_subjecta']
        );
        if ($regime === 'EXEMPT') {
            if ($reason === null || !in_array($reason, self::EXEMPTIONS, true)) {
                throw SifException::conflict(
                    'Frozen EXEMPT commercial tax snapshot requires an AEAT exemption reason'
                );
            }
            if (strtoupper(trim((string) ($totals['exemption_reason'] ?? ''))) !== $reason) {
                throw SifException::conflict(
                    'Invoice exemption reason differs from the frozen commercial tax snapshot'
                );
            }
        } elseif ($reason !== null
            && strtoupper(trim((string) ($totals['exemption_reason'] ?? ''))) !== $reason
        ) {
            throw SifException::conflict(
                'Invoice fiscal reason differs from the frozen commercial tax snapshot'
            );
        }

        $rate = $this->optionalMoney($snapshot, ['rate', 'tax_rate', 'iva_pct']);
        if ($rate !== null) {
            $this->assertMoneyMatches(
                $rate,
                $totals['iva_pct'] ?? null,
                'Invoice VAT rate differs from the frozen commercial tax snapshot'
            );
        }

        $taxAmount = $this->optionalMoney(
            $snapshot,
            ['tax_amount', 'iva_import', 'tax']
        );
        if ($taxAmount !== null) {
            $this->assertMoneyMatches(
                $taxAmount,
                $totals['iva_import'] ?? null,
                'Invoice VAT amount differs from the frozen commercial tax snapshot'
            );
        }

        $taxableBase = $this->optionalMoney(
            $snapshot,
            ['taxable_base', 'base_imposable']
        );
        if ($taxableBase !== null) {
            $this->assertMoneyMatches(
                $taxableBase,
                $totals['taxable_base'] ?? null,
                'Invoice taxable base differs from the frozen commercial tax snapshot'
            );
        }

        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation("Invalid invoice fiscal line {$index}");
            }

            $lineRegime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
            if ($lineRegime !== $regime) {
                throw SifException::conflict(
                    "Invoice line {$index} IVA regime differs from the frozen commercial tax snapshot"
                );
            }

            if ($regime === 'EXEMPT') {
                $lineReason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
                if ($lineReason !== $reason) {
                    throw SifException::conflict(
                        "Invoice line {$index} exemption reason differs from the frozen commercial tax snapshot"
                    );
                }
            }

            if ($rate !== null) {
                $this->assertMoneyMatches(
                    $rate,
                    $line['iva_pct'] ?? null,
                    "Invoice line {$index} VAT rate differs from the frozen commercial tax snapshot"
                );
            }
        }
    }

    private function requiredCode(array $snapshot, array $keys, string $label): string
    {
        $value = $this->optionalCode($snapshot, $keys);
        if ($value === null) {
            throw SifException::conflict('Missing ' . $label . ' in commercial tax snapshot');
        }

        return $value;
    }

    private function optionalCode(array $snapshot, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $snapshot)) {
                continue;
            }

            $value = strtoupper(trim((string) $snapshot[$key]));
            return $value === '' ? null : $value;
        }

        return null;
    }

    private function optionalMoney(array $snapshot, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $snapshot)) {
                continue;
            }

            return $this->money($snapshot[$key], 'commercial tax snapshot ' . $key);
        }

        return null;
    }

    private function assertMoneyMatches(string $expected, mixed $actual, string $message): void
    {
        if ($this->money($actual, 'invoice fiscal amount') !== $expected) {
            throw SifException::conflict($message);
        }
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::conflict('Invalid ' . $label);
        }

        return number_format((float) $value, 2, '.', '');
    }
}
