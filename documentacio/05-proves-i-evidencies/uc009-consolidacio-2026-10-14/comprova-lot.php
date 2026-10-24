<?php

declare(strict_types=1);

// Dated evidence replay, not the full UC-009 suite. No DB bootstrap or SOAP.
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) { fwrite(STDERR, "Snapshot directory unavailable.\n"); exit(2); }
$manifest = json_decode((string) file_get_contents(__DIR__ . '/resultats.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($manifest['execution_blobs'] as $path => $sha) {
    $bytes = @file_get_contents($root . '/' . $path);
    if (!is_string($bytes) || !hash_equals($sha, sha1('blob ' . strlen($bytes) . "\0" . $bytes))) {
        fwrite(STDERR, "Snapshot mismatch before execution: " . $path . "\n");
        exit(2);
    }
}
echo "Pinned snapshot verified before executing tests.\n";
function runPhp(array $arguments): void
{
    $process = proc_open(array_merge([PHP_BINARY], $arguments), [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('PHP verification failed');
    }
}
try {
    foreach (array_keys($manifest['execution_blobs']) as $path) runPhp(['-l', $root . '/' . $path]);
    runPhp([$root . '/intranet/tests/test-uc009-menu-discovery.php']);
    runPhp([$root . '/intranet/tests/run-uc009-panel-disabled.php']);
    require $root . '/sif/src/Contract/AeatTransport.php';
    require $root . '/sif/src/Aeat/FlowControlledTransport.php';
    require $root . '/sif/tests/Support/Assert.php';
    require $root . '/sif/tests/Unit/FlowControlledTransportFailClosedTest.php';
    $test = new Prisma\Sif\Tests\Unit\FlowControlledTransportFailClosedTest();
    $passed = 0;
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) continue;
        $test->$method();
        ++$passed;
        echo "[PASS] FlowControlledTransportFailClosedTest::" . $method . "\n";
    }
    if ($passed !== 3) throw new RuntimeException('Unexpected dated flow-test count');
    echo "Flow control: 3 PASS / 0 FAIL. No MySQL, SMTP or AEAT.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "[FAIL] " . $error->getMessage() . "\n");
    exit(1);
}
