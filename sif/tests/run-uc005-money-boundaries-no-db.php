<?php

declare(strict_types=1);

// Pure regression only. Never opens a DB or activates an application flag.
// Optional argv[1] selects a baseline snapshot for red/green reproduction.
$repository = realpath($argv[1] ?? dirname(__DIR__, 2));
if ($repository === false || PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI and a readable repository/snapshot are required.\n");
    exit(2);
}
foreach ([
    'sif/src/Exception/SifException.php',
    'sif/src/Domain/DecimalAmount.php',
    'sif/src/Service/FiscalYearResolver.php',
    'sif/src/Service/ManualRectificationPayloadBuilder.php',
] as $relative) {
    require_once $repository . '/' . $relative;
}

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;

$results = [];
$check = static function (string $name, callable $test) use (&$results): void {
    try {
        $test();
        $results[] = ['test' => $name, 'status' => 'PASS'];
    } catch (Throwable $error) {
        $results[] = ['test' => $name, 'status' => 'FAIL', 'error' => $error->getMessage()];
    }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};
$rejects = static function (callable $call) use ($same): void {
    try {
        $call();
    } catch (RuntimeException $error) {
        $same(422, $error->getCode());
        return;
    }
    throw new RuntimeException('Invalid original monetary value was accepted instead of HTTP-equivalent 422');
};
$builder = new ManualRectificationPayloadBuilder(new FiscalYearResolver(new DateTimeImmutable('2026-10-14T12:00:00+02:00')));
$invoice = [
    'ID' => 1, 'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
    'NUM_VISIBLE' => 'A2026/000001', 'DATA_EMISSIO' => '2026-10-01 10:00:00',
    'BILLING_NOM_RAO' => 'Synthetic recipient', 'BILLING_NIF_CIF' => 'B12345678',
    'BILLING_PAIS' => 'ES', 'IVA_REGIM' => 'EXEMPT', 'IVA_PCT' => '0.00',
    'IVA_IMPORT' => '0.00', 'BASE_IMPOSABLE' => '120.00',
    'CAUSA_EXEMPCIO_NO_SUBJECTA' => 'E1',
];
$base = ['reason' => 'ERROR_IMPORT', 'mode' => 'DIFERENCIES'];
$valid = ['-40' => '-40.00', '-40.0' => '-40.00', '-40.00' => '-40.00',
    '0.29' => '0.29', '0.58' => '0.58', '1.13' => '1.13', '-0.01' => '-0.01',
    '19.99' => '19.99', '9999999999.99' => '9999999999.99', '-9999999999.99' => '-9999999999.99'];
foreach ($valid as $amount => $expected) {
    $check('builder exact ' . $amount, static function () use ($builder, $invoice, $base, $amount, $expected, $same): void {
        $payload = $builder->forOriginalInvoice($invoice, $base + ['amount' => (string) $amount]);
        $same($expected, $payload['totals']['total']);
        $same($expected, $payload['lines'][0]['unit_price']);
        $same('E1', $payload['lines'][0]['exemption_reason']);
        $same(0, $payload['relations'][0]['visible_alumne']);
    });
}
$invalid = ['-40.001', '-40.000', '-4e1', '-40,00', '+40.00', '-.40', '10000000000.00',
    -40.0, 0.29, INF, NAN, true, [], new stdClass()];
foreach ($invalid as $i => $value) {
    $check('builder rejects amount case ' . $i, static fn () => $rejects(
        static fn () => $builder->forOriginalInvoice($invoice, $base + ['amount' => $value])
    ));
}
$check('integer amount and import alias', static function () use ($same, $builder, $invoice, $base): void {
    $same('-40.00', $builder->forOriginalInvoice($invoice, $base + ['import' => -40])['totals']['total']);
});
$check('equivalent exact amounts keep idempotency key', static function () use ($same, $builder, $invoice, $base): void {
    $one = $builder->forOriginalInvoice($invoice, $base + ['amount' => '-40']);
    $two = $builder->forOriginalInvoice($invoice, $base + ['amount' => '-40.00']);
    $same($one, $two);
});
$fiscal = ['import_base' => '-40.00', 'taxable_base' => '-40.00', 'iva_regim' => 'EXEMPT',
    'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '-40.00', 'exemption_reason' => 'E1'];
foreach (['import_base', 'taxable_base', 'iva_import', 'total'] as $field) {
    foreach (['subcent', 'trailing-zero', 'float', 'scientific'] as $kind) {
        $bad = $fiscal;
        $bad[$field] = match ($kind) {
            'subcent' => $field === 'iva_import' ? '0.001' : '-40.001',
            'trailing-zero' => $field === 'iva_import' ? '0.000' : '-40.000',
            'float' => (float) $fiscal[$field],
            'scientific' => $field === 'iva_import' ? '0e0' : '-4e1',
        };
        $check('builder fiscal ' . $field . ' rejects ' . $kind, static fn () => $rejects(
            static fn () => $builder->forOriginalInvoice($invoice, $base + ['fiscal' => $bad])
        ));
    }
}
$check('percentage contract unchanged (not money)', static function () use ($same, $builder, $invoice, $base, $fiscal): void {
    $fiscal['iva_pct'] = 0.004;
    $same('0.00', $builder->forOriginalInvoice($invoice, $base + ['fiscal' => $fiscal])['totals']['iva_pct']);
});
$check('reject zero without epsilon rounding', static fn () => $rejects(
    static fn () => $builder->forOriginalInvoice($invoice, $base + ['amount' => '-0.00'])
));
$check('immutable-source monetary column rejects subcent', static function () use ($rejects, $builder, $invoice, $base): void {
    $invoice['BASE_IMPOSABLE'] = '120.000';
    $rejects(static fn () => $builder->forOriginalInvoice($invoice, array_replace($base,
        ['mode' => 'SUBSTITUCIO', 'amount' => '100.00'])));
});
$check('substitution keeps original exact amount', static function () use ($same, $builder, $invoice, $base): void {
    $payload = $builder->forOriginalInvoice($invoice, array_replace($base,
        ['mode' => 'SUBSTITUCIO', 'amount' => '100.00']));
    $same('120.00', $payload['rectification']['original_amounts']['taxable_base']);
});
$check('native AEAT input stays forbidden', static fn () => $rejects(
    static fn () => $builder->forOriginalInvoice($invoice, $base + ['amount' => '-40.00', 'aeat_fields' => []])
));
$check('billing mutation remains forbidden for differences', static fn () => $rejects(
    static fn () => $builder->forOriginalInvoice($invoice, $base + ['amount' => '-40.00', 'billing' => ['name' => 'Other']])
));

// The GET branch returns before configuration, sessions, clients or SQL.
// Loading in a closure avoids the endpoint's $root variable affecting the runner.
$cwd = getcwd();
$server = $_SERVER;
ob_start();
$_SERVER['REQUEST_METHOD'] = 'GET';
(static function (string $file): void { require $file; })($repository . '/intranet/public/ajax/alumnes/sifRectificarFactura.php');
$body = ob_get_clean();
$endpointStatus = http_response_code();
$_SERVER = $server;
if ($cwd !== false) { chdir($cwd); }
$check('proxy GET remains 405 without dependencies', static function () use ($same, $body, $endpointStatus): void {
    $same(405, $endpointStatus);
    $same(false, json_decode($body, true, 512, JSON_THROW_ON_ERROR)['ok']);
});
if (function_exists('normalizeRectificationMoney')) {
    foreach (array_merge(array_keys($valid), [0, -40, '0', '-0.00', '000012.30']) as $value) {
        $check('proxy exact parser parity ' . (string) $value, static function () use ($same, $value): void {
            $same(DecimalAmount::normalize($value), normalizeRectificationMoney($value, 'amount'));
        });
    }
    foreach ($invalid as $i => $value) {
        $check('proxy rejects amount case ' . $i, static fn () => $rejects(
            static fn () => normalizeRectificationMoney($value, 'amount')
        ));
    }
} else {
    $results[] = ['test' => 'proxy exact parser not implemented in baseline', 'status' => 'NO EXECUTAT'];
}
// Test the original functions when the runtime actually has mbstring: no shim.
if (function_exists('mb_strlen')) {
    $check('proxy correction success through original function', static function () use ($same, $base): void {
        $same('-40.00', normalizeCorrection($base + ['amount' => '-40.0'])['amount']);
    });
    foreach ($invalid as $i => $value) {
        $check('proxy full correction rejects ' . $i, static fn () => $rejects(
            static fn () => normalizeCorrection($base + ['amount' => $value])
        ));
    }
    foreach (['import_base', 'taxable_base', 'iva_import', 'total'] as $field) {
        $bad = $fiscal;
        $bad[$field] .= '0';
        $check('proxy fiscal rejects ' . $field, static fn () => $rejects(static fn () => normalizeFiscal($bad)));
    }
} else {
    $results[] = ['test' => 'full proxy normalizers need mbstring; no substitute used', 'status' => 'NO EXECUTAT'];
}
// Run only INVALID arguments against byte-identical entry scripts in an
// isolated fixture with NO config directory: even an old baseline cannot use a DB.
$fixture = sys_get_temp_dir() . '/uc005-money-' . bin2hex(random_bytes(8));
$fixtureFiles = [
    'sif/src/autoload.php', 'sif/src/Domain/DecimalAmount.php',
    'sif/src/Exception/SifException.php',
    'sif/scripts/preview-manual-rectification.php',
    'sif/scripts/process-manual-rectification.php',
];
try {
    foreach ($fixtureFiles as $relative) {
        $directory = dirname($fixture . '/' . $relative);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create isolated CLI fixture');
        }
        if (!copy($repository . '/' . $relative, $fixture . '/' . $relative)) {
            throw new RuntimeException('Cannot copy exact CLI test source');
        }
    }
    foreach (['preview', 'process'] as $entry) {
        foreach (['-40.001', '-40.000', '-4e1', '-40,00', '+40.00', '10000000000.00', '-0.00'] as $amount) {
            $check('CLI ' . $entry . ' rejects before config ' . $amount,
                static function () use ($entry, $amount, $fixture, $same): void {
                    $command = [PHP_BINARY, $fixture . '/sif/scripts/' . $entry . '-manual-rectification.php',
                        '--uuid=11111111-1111-4111-8111-111111111111', $amount,
                        '--reason=ERROR_IMPORT', '--mode=DIFERENCIES', '--type=R4', '--reference=synthetic-test'];
                    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                    if (!is_resource($process)) { throw new RuntimeException('Cannot start isolated PHP CLI'); }
                    fclose($pipes[0]);
                    $stdout = stream_get_contents($pipes[1]);
                    $stderr = stream_get_contents($pipes[2]);
                    fclose($pipes[1]); fclose($pipes[2]);
                    $exit = proc_close($process);
                    $same(1, $exit);
                    $same('', $stderr);
                    $response = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
                    $same(false, $response['ok']);
                    $same(422, $response['code']);
                }
            );
        }
    }
} finally {
    foreach ($fixtureFiles as $relative) {
        if (is_file($fixture . '/' . $relative)) { unlink($fixture . '/' . $relative); }
    }
    foreach (['sif/src/Domain', 'sif/src/Exception', 'sif/src', 'sif/scripts', 'sif', ''] as $relative) {
        if (is_dir($fixture . '/' . $relative)) { rmdir($fixture . '/' . $relative); }
    }
}
$summary = array_count_values(array_column($results, 'status'));
echo json_encode(['php' => PHP_VERSION, 'scope' => 'pure; no DB/HTTP/HMAC/SMTP/AEAT/flags',
    'summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit(($summary['FAIL'] ?? 0) > 0 ? 1 : 0);
