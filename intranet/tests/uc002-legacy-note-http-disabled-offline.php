<?php

declare(strict_types=1);

// HTTP release boundary for UC002 observations. Requires PHP CLI only; no DB.
if (PHP_SAPI !== 'cli') { exit(2); }
$target = dirname(__DIR__) . '/app/ajax/alumnes/uc002ObservacionsPagament.php';
$results = [];
foreach (['GET', 'POST', 'PUT', 'HEAD', 'DELETE'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['CONTENT_TYPE'] = 'application/json';
    $_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('a', 64);
    http_response_code(200);
    ob_start();
    require $target;
    $raw = (string) ob_get_clean();
    $data = json_decode($raw, true);
    $ok = http_response_code() === 503
        && is_array($data)
        && ($data['ok'] ?? null) === false
        && ($data['status'] ?? null) === 'UNAVAILABLE'
        && ($data['mutation_performed'] ?? null) === false
        && ($data['notification_queued'] ?? null) === false
        && ($data['mail_sent'] ?? null) === false;
    $results[] = [$method, $ok];
}
$passed = 0;
foreach ($results as [$method, $ok]) {
    echo $ok ? '[PASS] ' : '[FAIL] ', $method, ' UC002 note endpoint is still 503', PHP_EOL;
    $passed += (int) $ok;
}
echo 'UC002 note HTTP gate: ', $passed, '/5', PHP_EOL;
exit($passed === 5 ? 0 : 1);
