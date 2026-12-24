<?php

declare(strict_types=1);

// UC-036: the former INTRANET PDF renderer must never be resurrected.
// Only includes a deliberately retired, side-effect-free endpoint; no DB,
// network, files or fiscal state are touched.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$endpoint = dirname(__DIR__) . '/app/ajax/alumnes/descarregaFactura.php';
$passed = 0;
$failed = 0;
$messages = [];

$check = static function (string $method, int $expectedStatus, string $expectedText) use ($endpoint, &$passed, &$failed, &$messages): void {
    $_SERVER['REQUEST_METHOD'] = $method;
    http_response_code(200);
    ob_start();
    try {
        (static function () use ($endpoint): void { require $endpoint; })();
        $body = (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        ++$failed;
        fwrite(STDERR, "[FAIL] {$method}: unexpected exception: {$error->getMessage()}\n");
        return;
    }

    $status = http_response_code();
    if ($status === $expectedStatus && str_contains($body, $expectedText)
        && !str_contains($body, '%PDF-')) {
        ++$passed;
        $messages[] = "[PASS] {$method} denies legacy PDF path ({$status})";
    } else {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$method}: expected {$expectedStatus}, got {$status}\n");
    }
};

$check('GET', 405, 'mètode no permès');
$check('POST', 410, 'descàrrega històrica retirada');

foreach ($messages as $message) { echo $message, PHP_EOL; }
echo "UC-036 retired legacy download: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 2 ? 0 : 1);
