<?php

declare(strict_types=1);

// Smoke de la frontera fiscal sense connexio MySQL ni enviament AEAT.
// NO acredita la classificacio juridica R1-R4 ni el desplegament.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Service\InvoicePayloadValidator;

$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
};

$expectFailure = static function (
    callable $action,
    int $httpCode,
    string $label
) use ($assert): void {
    try {
        $action();
    } catch (SifException $exception) {
        $assert($exception->getCode() === $httpCode, $label . ' code');
        return;
    }
    throw new RuntimeException('FAIL: ' . $label . ' was accepted');
};

$fixture = [
    'idempotency_key' => 'TEST|TIPUS|AEAT',
    'series' => 'A',
    'type' => 'F1',
    'source_channel' => 'INTRANET',
    'billing' => [
        'name' => 'Client de prova',
        'nif' => '12345678Z',
    ],
    'totals' => [
        'import_base' => '10.00',
        'taxable_base' => '10.00',
        'iva_regim' => 'EXEMPT',
        'iva_pct' => '0.00',
        'iva_import' => '0.00',
        'total' => '10.00',
    ],
    'lines' => [[
        'concept' => 'Curs de prova',
        'quantity' => '1.00',
        'unit_price' => '10.00',
        'base' => '10.00',
        'total' => '10.00',
    ]],
];

try {
    $validator = new InvoicePayloadValidator();
    $compatibility = new FiscalRectificationTypeCompatibility();

    // Admissio NOMES de payload: no prova que el flux fiscal/AEAT sigui complet.
    foreach (['F1', 'F2', 'R1', 'R3', 'R4'] as $type) {
        $payload = $fixture;
        $payload['type'] = $type;
        $payload['series'] = str_starts_with($type, 'R') ? 'R' : 'A';
        $result = $validator->validate($payload);
        $assert($result['type'] === $type, $type . ' contract payload');
    }

    // Policy change DEC-AEAT-R2-R5-2026-10-10, provided by PR #510.
    // This smoke depends on that guard being integrated in main first.
    foreach (['R2', 'R5'] as $outOfScope) {
        foreach (['INTRANET', 'ECOMMERCE', 'REDSYS'] as $channel) {
            $payload = $fixture;
            $payload['type'] = $outOfScope;
            $payload['series'] = 'R';
            $payload['source_channel'] = $channel;
            $expectFailure(
                static fn () => $validator->validate($payload),
                422,
                $outOfScope . ' ' . $channel
            );
        }
    }

    foreach (['INTRANET', 'ECOMMERCE', 'REDSYS'] as $channel) {
        foreach (['A', 'R'] as $series) {
            $payload = $fixture;
            $payload['type'] = 'F3';
            $payload['series'] = $series;
            $payload['source_channel'] = $channel;
            $expectFailure(
                static fn () => $validator->validate($payload),
                422,
                'F3 ' . $channel . '/' . $series
            );
        }
    }

    $payload = $fixture;
    $payload['type'] = 'F1';
    $payload['series'] = 'R';
    $expectFailure(static fn () => $validator->validate($payload), 422, 'F1 in R');

    $payload['type'] = 'R1';
    $payload['series'] = 'A';
    $expectFailure(static fn () => $validator->validate($payload), 422, 'R1 in A');

    // Limitacio coneguda de F2: avui el validador exigeix NIF del destinatari.
    $payload = $fixture;
    $payload['type'] = 'F2';
    unset($payload['billing']['nif']);
    $expectFailure(static fn () => $validator->validate($payload), 422, 'F2 without NIF');

    // The current UC-005 policy expressly excludes R2 and R5 even for F1.
    foreach (['R1', 'R3', 'R4'] as $type) {
        $compatibility->assertCompatible(['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'], $type);
        $assert(true, 'F1 can enter ' . $type . ' policy');
    }

    foreach (['R2', 'R5'] as $outOfScope) {
        $expectFailure(
            static fn () => $compatibility->assertCompatible(
                ['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'],
                $outOfScope
            ),
            409,
            'F1 cannot use ' . $outOfScope
        );
    }

    foreach (['R1', 'R2', 'R3', 'R4', 'R5'] as $type) {
        $expectFailure(
            static fn () => $compatibility->assertCompatible(
                ['TIPUS_FACTURA' => 'F2', 'TIPUS_SERIE' => 'A'],
                $type
            ),
            409,
            'F2 rectification gate ' . $type
        );
    }

    $expectFailure(
        static fn () => $compatibility->assertCompatible(['TIPUS_FACTURA' => 'F3'], 'R4'),
        409,
        'F3 outside declared scope'
    );

    echo "PASS: {$checks} comprovacions pures de frontera AEAT\n";
    echo "LIMIT: sense MySQL/XML-XSD/AEAT, cap classificacio juridica ni validacio de PROD\n";
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
