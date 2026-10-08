<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CrossChannelOriginCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');
    if ($env === 'production') {
        fwrite(STDERR, "Refusing legacy capacity audit with SIF_ENV=production.\n");
        exit(1);
    }

    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $inventory = (new CrossChannelOriginCoverageAuditService())->audit($sifDb);

    $candidates = [];
    foreach ((array) ($inventory['multi_invoice_origins'] ?? []) as $origin) {
        if (!is_array($origin)
            || ($origin['classification'] ?? '') !== 'REDSYS_COURSE_FRACTION_CANDIDATE'
        ) {
            continue;
        }

        $sourceId = (int) ($origin['source_id'] ?? 0);
        if ($sourceId <= 0) {
            continue;
        }

        $stmt = $legacyDb->prepare(
            "SELECT ID, IDPAG, A_PAGAR, PAGAMENT, FRACCIONAT, FRACCIO
             FROM inscripcions
             WHERE ID = ?
             LIMIT 2"
        );
        $stmt->execute([$sourceId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1) {
            $candidates[] = [
                'source_id' => $sourceId,
                'status' => 'LEGACY_ENROLLMENT_NOT_UNIQUE',
                'review_required' => true,
                'invoice_count' => (int) ($origin['invoice_count'] ?? 0),
                'allocated_invoice_total' => (string) ($origin['sum_invoice_total'] ?? '0.00'),
            ];
            continue;
        }

        $legacy = $rows[0];
        $capacity = money($legacy['A_PAGAR'] ?? null, 'legacy A_PAGAR');
        $allocated = money(
            $origin['sum_invoice_total'] ?? null,
            'allocated SIF invoice total'
        );
        $deltaCents = cents($capacity) - cents($allocated);
        $invoiceIdpags = [];
        foreach ((array) ($origin['invoices'] ?? []) as $invoice) {
            if (!is_array($invoice)) {
                continue;
            }
            $value = $invoice['idpag'] ?? null;
            if (is_int($value) && $value > 0) {
                $invoiceIdpags[$value] = true;
            }
        }
        $legacyIdpag = (int) ($legacy['IDPAG'] ?? 0);
        $sameIdpag = count($invoiceIdpags) === 1
            && $legacyIdpag > 0
            && isset($invoiceIdpags[$legacyIdpag]);

        $candidates[] = [
            'source_id' => $sourceId,
            'status' => $deltaCents < 0
                ? 'OVER_LEGACY_A_PAGAR'
                : ($deltaCents === 0 ? 'MATCHES_LEGACY_A_PAGAR' : 'BELOW_LEGACY_A_PAGAR'),
            'review_required' => true,
            'legacy_idpag' => $legacyIdpag > 0 ? $legacyIdpag : null,
            'invoice_idpag_matches_legacy' => $sameIdpag,
            'legacy_fractional_flag' => truthy($legacy['FRACCIONAT'] ?? null),
            'legacy_fraction_history_present' => trim((string) ($legacy['FRACCIO'] ?? '')) !== '',
            'legacy_a_pagar_upper_bound' => $capacity,
            'legacy_pagament' => money($legacy['PAGAMENT'] ?? 0, 'legacy PAGAMENT'),
            'invoice_count' => (int) ($origin['invoice_count'] ?? 0),
            'allocated_invoice_total' => $allocated,
            'delta_vs_legacy_a_pagar' => amount($deltaCents),
            'does_not_exceed_legacy_a_pagar' => $deltaCents >= 0,
            'capacity_interpretation' =>
                'A_PAGAR is a legacy upper bound only; discounts/promotions may reduce final fiscal coverage.',
        ];
    }

    echo json_encode([
        'ok' => true,
        'environment' => $env,
        'scope' => 'REDSYS_COURSE_FRACTION_CAPACITY_AUDIT',
        'candidate_count' => count($candidates),
        'candidates' => $candidates,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function money(mixed $value, string $label): string
{
    return amount(centsValue($value, $label));
}

function cents(string $value): int
{
    return centsValue($value, 'monetary value');
}

function centsValue(mixed $value, string $label): int
{
    $value = trim(str_replace(',', '.', (string) $value));
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
        throw new RuntimeException("Invalid {$label}");
    }

    [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');

    return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
}

function amount(int $cents): string
{
    $negative = $cents < 0;
    $cents = abs($cents);
    $value = intdiv($cents, 100)
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

    return $negative ? '-' . $value : $value;
}

function truthy(mixed $value): bool
{
    return in_array(
        strtolower(trim((string) $value)),
        ['1', 'true', 'yes', 'si', 'sí'],
        true
    );
}
