<?php

declare(strict_types=1);

/**
 * Run the REAL private UC-023 CLI with an isolated synthetic config and no
 * database classes, to prove invalid invocations fail before DB construction.
 * Never run a valid payment command, connect to a server, or mutate a ledger.
 */
$root = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/uc023-cli-preconnect-' . bin2hex(random_bytes(8));
$files = [
    'src/autoload.php',
    'src/Exception/SifException.php',
    'src/Service/ManualCliMoneyAmount.php',
    'src/Service/ManualInstallmentCliArguments.php',
    'scripts/process-manual-installment.php',
];
$pass = 0;
$fail = 0;
try {
    foreach (['', '/src', '/src/Exception', '/src/Service', '/scripts', '/config'] as $dir) {
        if (!mkdir($temp . $dir, 0700) && !is_dir($temp . $dir)) {
            throw new RuntimeException('Could not create isolated CLI fixture');
        }
    }
    foreach ($files as $relative) {
        if (!copy($root . '/' . $relative, $temp . '/' . $relative)) {
            throw new RuntimeException('Missing canonical CLI fixture file');
        }
    }
    $configFile = $temp . '/config/sif.php';
    file_put_contents($configFile, "<?php return ['env'=>'development'];\n");
    $script = $temp . '/scripts/process-manual-installment.php';
    $base = ['--uuid-factura=123e4567-e89b-42d3-a456-426614174000',
        '40.00', '2026-10-22', '--id-insc=12', '--user=operator'];
    $cases = [
        'two invoice selectors' => [...$base, '--num-visible=F1-2'],
        'unknown option' => [...$base, '--force=1'],
        'overflow inscription' => array_replace($base, [3 => '--id-insc=9223372036854775808']),
        'forged allocation classification' => [...$base, '--allocation-type=INVOICE_PAYMENT'],
        'duplicate actor' => [...$base, '--created-by=other'],
        'missing actor' => array_slice($base, 0, 4),
        'unrecognized extra positional' => [...$base, 'extra'],
        'subcent amount' => array_replace($base, [1 => '40.001']),
    ];
    foreach ($cases as $name => $args) {
        [$status, $stdout] = runUc023IsolatedCli($script, $args);
        $response = json_decode($stdout, true);
        $ok = $status === 1 && is_array($response)
            && ($response['ok'] ?? null) === false && ($response['code'] ?? null) === 422;
        echo ($ok ? 'PASS' : 'FAIL') . ' ' . $name . "\n";
        $ok ? $pass++ : $fail++;
    }
    // The production safeguard must take precedence even over malformed input.
    file_put_contents($configFile, "<?php return ['env'=>'production'];\n");
    [$status, $stdout, $stderr] = runUc023IsolatedCli($script, $cases['two invoice selectors']);
    $ok = $status === 1 && trim($stdout) === ''
        && str_contains($stderr, 'Refusing to process manual installments with SIF_ENV=production');
    echo ($ok ? 'PASS' : 'FAIL') . " production gate\n";
    $ok ? $pass++ : $fail++;
} catch (Throwable $exception) {
    $fail++;
    echo 'FAIL isolated fixture setup: ' . $exception->getMessage() . "\n";
} finally {
    // Remove only the files and directories this runner created.
    foreach ($files as $relative) {
        if (is_file($temp . '/' . $relative)) {
            unlink($temp . '/' . $relative);
        }
    }
    if (is_file($temp . '/config/sif.php')) {
        unlink($temp . '/config/sif.php');
    }
    foreach (['/config', '/scripts', '/src/Service', '/src/Exception', '/src', ''] as $dir) {
        if (is_dir($temp . $dir)) {
            rmdir($temp . $dir);
        }
    }
}
echo "UC-023 CLI preconnect: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);

/** @return array{0:int,1:string,2:string} */
function runUc023IsolatedCli(string $script, array $args): array
{
    $command = array_merge([PHP_BINARY, $script], $args);
    $pipes = [];
    $proc = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Could not spawn isolated PHP CLI');
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    return [$exit, $out === false ? '' : $out, $err === false ? '' : $err];
}
