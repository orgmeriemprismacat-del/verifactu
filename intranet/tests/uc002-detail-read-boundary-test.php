<?php

declare(strict_types=1);

// The staged invoice-detail adapter must be closed for every request method.
// No authenticated session, SIF call, SQL query or side effect is performed.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
ob_start(); // Keep headers writable for each isolated include.
$path = dirname(__DIR__) . '/ajax/alumnes/mostrarModalInfoPag.php';
if (!is_file($path)) {
    fwrite(STDERR, "FAIL missing canonical read route\n");
    exit(1);
}
$contents = file_get_contents($path);
$gate = strpos($contents, 'http_response_code(503);');
$cutover = strpos($contents, '$root = dirname(__DIR__, 2);');
if ($gate === false || $cutover === false || $gate >= $cutover) {
    fwrite(STDERR, "FAIL read route not fail-closed before dependencies\n");
    exit(1);
}
$passed = 1;
echo "PASS read adapter gates before dependencies\n";
foreach (['GET', 'POST', 'PUT'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = ['uuid_factura' => 'untrusted'];
    $_POST = ['uuid_factura' => 'untrusted'];
    http_response_code(200);
    ob_start();
    require $path;
    $payload = json_decode(ob_get_clean(), true);
    if (http_response_code() !== 503
        || !is_array($payload)
        || ($payload['ok'] ?? null) !== false
        || ($payload['status'] ?? '') !== 'UNAVAILABLE'
        || ($payload['mutation_performed'] ?? null) !== false
    ) {
        fwrite(STDERR, "FAIL read adapter leaked HTTP/JSON for {$method}\n");
        exit(1);
    }
    echo "PASS read adapter {$method} -> 503 / no mutation\n";
    ++$passed;
}
printf("UC002 detail read cutover: %d passed, 0 failed\n", $passed);
ob_end_flush();
