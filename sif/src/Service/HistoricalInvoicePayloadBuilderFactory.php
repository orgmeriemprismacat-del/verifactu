<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

final class HistoricalInvoicePayloadBuilderFactory
{
    public static function fromConfig(array $config): HistoricalInvoicePayloadBuilder
    {
        $migration = is_array($config['historical_invoice_migration'] ?? null)
            ? $config['historical_invoice_migration']
            : [];

        $mode = strtolower(trim((string) ($migration['issuer_mode'] ?? 'single')));
        if ($mode !== 'single') {
            throw new \RuntimeException(
                'UC-011 currently supports only explicit single-issuer migration mode'
            );
        }

        $issuerNif = strtoupper(trim((string) ($migration['issuer_nif'] ?? '')));
        if ($issuerNif === '') {
            throw new \RuntimeException(
                'UC-011 single-issuer migration requires configured issuer_nif'
            );
        }

        return new HistoricalInvoicePayloadBuilder($issuerNif, true);
    }
}
