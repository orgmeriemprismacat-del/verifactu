<?php
declare(strict_types=1);

/**
 * Static, offline regression for the private CURS payment endpoint.
 * This page is transactional: CMS metadata must not introduce a second,
 * unrelated SQL dependency before the Redsys form is rendered.
 * Run: php web/tests/uc014_payment_head_isolation_no_db_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$checkout = file_get_contents($root . '/web/public/pagina_efectuar_pagament_automatic.php');
$router = file_get_contents($root . '/sif/public/pay-web.php');
$routes = file_get_contents($root . '/sif/config/pay-web-routes.php');
if ($checkout === false || $router === false || $routes === false) {
    fwrite(STDERR, "Missing payment checkout source files.\n");
    exit(2);
}

$checks = [
    'PAY POST is mapped to the intended checkout page' =>
        str_contains($routes, "'efectPagAuto' => 'pagina_efectuar_pagament_automatic.php'"),
    'Checkout does not load the CMS metadata SQL handler' =>
        !str_contains($checkout, 'buscarMetaTags.php'),
    'Checkout has an explicit private page title' =>
        str_contains($checkout, '<title>Pagament amb targeta | PrisMa</title>'),
    'Checkout is excluded from search engine indexing' =>
        str_contains($checkout, "header('X-Robots-Tag: noindex, nofollow, noarchive')"),
    'Authorization still checks the durable enrollment before Redsys' =>
        str_contains($checkout, 'JasomNovicePaymentGate::assertCanPrepare'),
    'Router logs numeric MySQL error identifiers' =>
        str_contains($router, "'MYSQL_ERRNO_'"),
    'Router logs sanitized SQLSTATE, not the SQL query' =>
        str_contains($router, "' sqlstate='") && str_contains($router, '$exception->getSqlState()'),
];
$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) ++$failed;
}
exit($failed === 0 ? 0 : 1);
