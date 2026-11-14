<?php
declare(strict_types=1);

// HTTP transport unit checks without DB, Redsys, SMTP, AEAT or a real server.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\PayBrowserAccessSession;
use Prisma\Sif\Http\PayWebRouter;

$passes = 0;
$ok = static function (bool $condition, string $name) use (&$passes): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $name);
    ++$passes;
};

$router = new PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$endpoint = 'mostrar_pagina_pagament_automatic.php';
$group = 'mostrar_pagina_pagament_grup_automatic.php';
$ok($router->resolve('/checkout-data/' . $endpoint, 'GET')['file'] === 'ajax/' . $endpoint, 'clean GET');
$ok($router->resolve('/checkout-data/' . $endpoint, 'HEAD')['status'] === 200, 'HEAD allowed');
$ok($router->resolve('/checkout-data/' . $endpoint, 'POST')['status'] === 405, 'POST denied');
$ok($router->resolve('/checkout-data/unknown.php', 'GET')['status'] === 404, 'reader allowlist');
$ok($router->resolve('/ajax/' . $endpoint, 'GET')['status'] === 200, 'legacy route remains');

$dir = sys_get_temp_dir() . '/pay-browser-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('TEST_SESSION_DIR_UNAVAILABLE');
session_save_path($dir);
register_shutdown_function(static function () use ($dir): void {
    foreach (glob($dir . '/*') ?: [] as $file) @unlink($file);
    @rmdir($dir);
});

$first = PayBrowserAccessSession::remember($endpoint, 'v1.1234.ABC');
$_COOKIE['PRISMA_PAY_BROWSER_ACCESS'] = session_id();
$second = PayBrowserAccessSession::remember($endpoint, 'v1.5678.DEF');
$ok($first !== $second, 'different opaque views for distinct tabs');
$ok(PayBrowserAccessSession::resolve($endpoint, $first) === 'v1.1234.ABC', 'first tab after second open');
$ok(PayBrowserAccessSession::resolve($endpoint, $second) === 'v1.5678.DEF', 'second tab after first open');

try {
    PayBrowserAccessSession::resolve($group, $first);
    throw new RuntimeException('FAIL cross-endpoint view');
} catch (RuntimeException $error) {
    $ok($error->getCode() === 410, 'cannot reuse view for another consumer');
}
try {
    PayBrowserAccessSession::resolve($endpoint, '../');
    throw new RuntimeException('FAIL invalid view');
} catch (RuntimeException $error) {
    $ok($error->getCode() === 410, 'malformed view denied');
}

$latest = '';
for ($i = 0; $i < 40; ++$i) {
    $latest = PayBrowserAccessSession::remember($endpoint, 'v1.LOOP_' . $i);
}
$ok(PayBrowserAccessSession::resolve($endpoint, $latest) === 'v1.LOOP_39', 'bounded session keeps latest');
try {
    PayBrowserAccessSession::resolve($endpoint, $first);
    throw new RuntimeException('FAIL old view evicted');
} catch (RuntimeException $error) {
    $ok($error->getCode() === 410, 'oldest view evicted at limit');
}

$legacyCount = count(array_filter(array_keys($_COOKIE), static fn (string $name): bool =>
    str_starts_with($name, 'pay_access_')));
$ok($legacyCount === 0, 'session path creates no additional per-view cookies');
echo "PAY browser access transport: {$passes} PASS / 0 FAIL (no DB)\n";
