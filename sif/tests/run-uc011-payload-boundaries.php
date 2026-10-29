<?php

declare(strict_types=1);

// Offline regression only: no config, PDO, filesystem writes or network calls.
// --helpers-only exercises the real private parsers, without replacing mbstring.
// Default mode additionally exercises build() and requires ext-mbstring.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (array_diff(array_slice($argv, 1), ['--helpers-only']) !== []) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc011-payload-boundaries.php [--helpers-only]\n");
    exit(2);
}

$helpersOnly = in_array('--helpers-only', $argv, true);
$builder = new HistoricalInvoicePayloadBuilder();
$invoke = static fn (string $method, mixed ...$args): mixed =>
    (new ReflectionMethod($builder, $method))->invoke($builder, ...$args);
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . '; got ' . var_export($actual, true));
    }
};
$reject = static function (callable $operation): void {
    try {
        $operation();
    } catch (SifException $error) {
        if ($error->getCode() === 422) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Expected SifException 422; input was accepted');
};
$passed = 0;
$failed = 0;
$run = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try {
        $test();
        $passed++;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        $failed++;
        echo "FAIL {$name}: {$error->getMessage()}\n";
    }
};

foreach (['A2024/000123' => 123, 'R2024/000004' => 4, 'A2024/2147483647' => 2147483647] as $number => $expected) {
    $run('number.valid.' . $number, static fn () => $same($expected, $invoke('parseVisibleNumber', $number)['num_seq']));
}
foreach (['A2024/2147483648', 'A2024/999999999999999999999999', 'A2024/0', 'A0000/1', 'A2024/1.5'] as $number) {
    $run('number.reject.' . $number, static fn () => $reject(static fn () => $invoke('parseVisibleNumber', $number)));
}
foreach ([[], ['visible_alumne' => null], ['visible_alumne' => ''], ['visible_alumne' => 0], ['visible_alumne' => '0']] as $i => $input) {
    $run('visibility.default-private.' . $i, static fn () => $same(0, $invoke('relations', ['legacy_id' => 123] + $input)[0]['visible_alumne']));
}
foreach ([1, '1'] as $i => $value) {
    $run('visibility.explicit-public.' . $i, static fn () => $same(1, $invoke('relations', ['legacy_id' => 123, 'visible_alumne' => $value])[0]['visible_alumne']));
}
foreach ([2, -1, 1.9, '1.9', '1e0', '01', [], 'yes'] as $i => $value) {
    $run('visibility.reject-shorthand.' . $i, static fn () => $reject(static fn () => $invoke('relations', ['legacy_id' => 123, 'visible_alumne' => $value])));
}
foreach ([2, -1, 1.9, '1.9', '1e0', '01', [], 'yes'] as $i => $value) {
    $run('visibility.reject-flag-helper.' . $i, static fn () => $reject(static fn () => $invoke('optionalFlag', ['visible_alumne' => $value], ['visible_alumne'], 0, 'visibility')));
}
$run('origin.shorthand-preserved', static function () use ($invoke, $same): void {
    $same([
        'source_type' => 'HISTORIC_WEB_FACTURES',
        'source_id' => 123,
        'relation_type' => 'HISTORIC_LINK',
        'factura_relacionada' => 700,
        'visible_alumne' => 0,
    ], $invoke('relations', ['legacy_id' => 123, 'factura_relacionada' => 700])[0]);
});

$publicNotExecuted = $helpersOnly || !extension_loaded('mbstring');
if (!$publicNotExecuted) {
    $fixture = [
        'num_visible' => 'A2024/000123',
        'legacy_id' => 123,
        'issue_date' => '2024-03-15',
        'billing' => ['name' => 'Synthetic UC011', 'nif' => 'TEST-UC011'],
        'totals' => ['import_base' => '100.00', 'taxable_base' => '100.00', 'total' => '100.00'],
        'lines' => [[
            'concept' => 'Synthetic historical invoice', 'quantity' => 1,
            'unit_price' => '100.00', 'import_base' => '100.00',
            'taxable_base' => '100.00', 'total' => '100.00',
        ]],
    ];
    $run('build.preserves-number-and-status', static function () use ($builder, $fixture, $same): void {
        $payload = $builder->build($fixture);
        $same('A2024/000123', $payload['num_visible']);
        $same('HISTORIC|FACT:A2024/000123', $payload['idempotency_key']);
        $same('HISTORICAL', $payload['invoice_status']);
        $same('NO_VERIFACTU', $payload['aeat_status']);
        $same(0, $payload['relations'][0]['visible_alumne']);
    });
    foreach (['A2024/2147483648', 'A2024/999999999999999999999999'] as $number) {
        $run('build.reject-number.' . $number, static fn () => $reject(static fn () => $builder->build(array_replace($fixture, ['num_visible' => $number]))));
    }
    foreach ([2, -1, 1.9, '1.9', '1e0', '01', [], 'yes'] as $i => $value) {
        foreach (['shorthand', 'explicit'] as $form) {
            $input = $fixture;
            if ($form === 'shorthand') {
                $input['visible_alumne'] = $value;
            } else {
                $input['relations'] = [[
                    'source_type' => 'HISTORIC_WEB_FACTURES', 'source_id' => 123,
                    'relation_type' => 'HISTORIC_LINK', 'visible_alumne' => $value,
                ]];
            }
            $run('build.reject-visibility.' . $form . '.' . $i, static fn () => $reject(static fn () => $builder->build($input)));
        }
    }
    $run('build.electronic-needs-timing', static fn () => $reject(static fn () => $builder->build($fixture + ['E_FACT' => 1])));
    foreach ([0, 1] as $timing) {
        $run('build.electronic-timing-independent.' . $timing, static function () use ($builder, $fixture, $same, $timing): void {
            $payload = $builder->build($fixture + ['E_FACT' => 1, 'emesa_abans_cobrament' => $timing]);
            $same(1, $payload['legacy_e_fact']);
            $same($timing, $payload['emesa_abans_cobrament']);
        });
    }
} else {
    echo 'NO EXECUTAT public build(): ' . ($helpersOnly ? 'explicit --helpers-only selection' : 'ext-mbstring missing') . ". No polyfill used.\n";
}

echo json_encode([
    'suite' => 'uc011-payload-boundaries', 'php' => PHP_VERSION,
    'passed' => $passed, 'failed' => $failed,
    'public_build' => $publicNotExecuted ? 'NO EXECUTAT' : 'EXECUTED',
    'database_environment' => 'NO EXECUTAT',
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($failed > 0 ? 1 : ($publicNotExecuted && !$helpersOnly ? 2 : 0));
