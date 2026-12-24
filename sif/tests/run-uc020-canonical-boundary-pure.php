<?php

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$endpoint = dirname(__DIR__, 2) . '/intranet/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php';
$passed = 0;
foreach (['GET', 'POST', 'PUT'] as $method) {
    $code = '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
        . 'include ' . var_export($endpoint, true) . ';'
        . 'if(http_response_code()!==503 || session_status()!==PHP_SESSION_NONE || class_exists("Intranet",false)) exit(1);';
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-r', $code],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated boundary probe');
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    $json = json_decode($output, true);
    $ok = $exit === 0 && $errors === '' && ($json['ok'] ?? null) === false && ($json['status'] ?? '') === 'UNAVAILABLE';
    echo $ok ? '[PASS] ' : '[FAIL] ', $method, ' disabled before dependencies/session', PHP_EOL;
    $passed += (int) $ok;
}
$test = new Prisma\Sif\Tests\Integration\LegacyUsocDiscountValidationSecurityTest();
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); echo '[PASS] ', $method->getName(), PHP_EOL; $passed++; }
    catch (Throwable $error) { echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL; }
}
echo "UC020 canonical boundary: {$passed}/5 passed; no DB/HTTP/SMTP", PHP_EOL;
exit($passed === 5 ? 0 : 1);
