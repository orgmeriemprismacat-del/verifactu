<?php

declare(strict_types=1);

// Execute ONLY the selected CLI environment policy in isolated PHP children.
// No config loader, PDO, credentials, provider connection or write is invoked.
$source = file_get_contents(__DIR__ . '/../scripts/verify-manual-installment-evidence.php');
if ($source === false) {
    fwrite(STDERR, "FAIL missing CLI verifier source\n");
    exit(1);
}
$start = strpos($source, '$env = strtolower(trim(');
$end = $start === false ? false : strpos($source, '$selector = parseSelector', $start);
if ($start === false || $end === false || $end <= $start) {
    fwrite(STDERR, "FAIL missing bounded environment gate\n");
    exit(1);
}
$gate = substr($source, $start, $end - $start);
if (preg_match('/\b(?:ConnectionFactory|PDO|shell_exec|file_put_contents|INSERT|UPDATE|DELETE)\b/i', $gate) === 1
    || !str_contains($gate, 'SIF_UC023_EVIDENCE_ALLOW_PRODUCTION')
    || !str_contains($gate, 'unknown SIF_ENV')) {
    fwrite(STDERR, "FAIL unsafe or incomplete environment gate\n");
    exit(1);
}
$code = '$config = ["env" => getenv("SIF_ENV")];' . "\n" . $gate . "\necho 'ALLOWED';\n";
$cases = [
    ['PRODUCTION', '0', 1, 'production'],
    ['production', '0', 1, 'production'],
    [' Production ', '0', 1, 'production'],
    ['prod', '0', 1, 'production'],
    ['PROD', '0', 1, 'production'],
    ['production', '1', 0, 'ALLOWED'],
    ['local', '0', 0, 'ALLOWED'],
    ['test', '0', 0, 'ALLOWED'],
    ['development', '0', 0, 'ALLOWED'],
    ['preproduction', '0', 0, 'ALLOWED'],
    ['migration', '0', 0, 'ALLOWED'],
    ['unknown', '0', 1, 'unknown SIF_ENV'],
    ['', '0', 1, 'unknown SIF_ENV'],
];
$pass = 0;
$fail = 0;
foreach ($cases as [$environment, $allowProduction, $expectedExit, $expectedText]) {
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, '-r', $code],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        [
            'SIF_ENV' => $environment,
            'SIF_UC023_EVIDENCE_ALLOW_PRODUCTION' => $allowProduction,
        ]
    );
    if (!is_resource($process)) {
        fwrite(STDERR, "FAIL isolated PHP subprocess unavailable\n");
        exit(1);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $valid = $exit === $expectedExit && str_contains($stdout . $stderr, $expectedText);
    if ($valid) {
        ++$pass;
        echo "PASS env=" . var_export($environment, true) . " allow={$allowProduction}\n";
    } else {
        ++$fail;
        fwrite(STDERR, "FAIL env=" . var_export($environment, true)
            . " exit={$exit}: {$stdout} {$stderr}\n");
    }
}
echo "UC023 evidence CLI environment gate: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 && $pass === count($cases) ? 0 : 1);
