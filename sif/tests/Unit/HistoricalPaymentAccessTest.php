<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/LegacyPaymentToken.php';

use Prisma\Sif\Service\HistoricalPaymentAccess as Access;
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;
use Prisma\Sif\Http\PayWebRouter;

$count = 0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Assertion failed #' . ($count + 1));
    ++$count;
}
function denied(callable $fn): void {
    try { $fn(); } catch (RuntimeException) { check(true); return; }
    check(false);
}
function row(int $id, string $type, string $status = '1'): array {
    return ['ID' => $id, 'TIPUS_INSC' => $type, 'INSC CURS' => $status];
}
$token = base64_encode(str_repeat("\xfb\xff\x00", 21) . "\x01");
check(Access::legacyShape($token));
check(!Access::legacyShape(rawurlencode($token)));
check(!Access::legacyShape('gp2.example'));
check(!Access::legacyShape(base64_encode(str_repeat('a', 65))));
check(!Access::legacyShape($token . ' '));
check(Access::scope([row(10, 'I')], 'pagament') === ['source' => 'CURS', 'id_insc' => 10]);
check(Access::scope([row(11, 'P'), row(12, 'P')], 'pagaments') === ['source' => 'PACK']);
check(Access::scope([row(13, 'G')], 'pagaments') === ['source' => 'GRUP']);
denied(fn() => Access::scope([], 'pagament'));
denied(fn() => Access::scope([row(1, 'I'), row(2, 'I')], 'pagament'));
denied(fn() => Access::scope([row(1, 'P'), row(2, 'G')], 'pagaments'));
denied(fn() => Access::scope([row(1, 'P'), row(1, 'P')], 'pagaments'));
denied(fn() => Access::scope([row(1, 'P')], 'pagaments'));
denied(fn() => Access::scope([row(1, 'I', 'B')], 'pagament'));
denied(fn() => Access::scope([row(1, 'T')], 'pagament'));
denied(fn() => Access::scope([row(1, 'G')], 'pagament'));
denied(fn() => Access::scope([row(1, 'I')], 'pagaments'));
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=' . str_repeat('synthetic-secret-', 4));
$view = str_repeat('a', 16);
$now = 1800000000;
$router = new PayWebRouter(require dirname(__DIR__, 2) . '/config/pay-web-routes.php');
foreach (['pagament', 'pagaments', 'regal/pagament'] as $prefix) {
    $route = $router->resolve('/' . $prefix . '/' . rawurlencode($token), 'GET');
    check(Controller::candidate($route, 'GET') === ['prefix' => $prefix, 'token' => $token]);
    $candidate = ['prefix' => $prefix, 'token' => $token];
    $sealed = Controller::seal($view, $candidate, $now);
    check(Controller::parseCookie($view, $sealed, $now) === $candidate);
    denied(fn() => Controller::parseCookie(str_repeat('b', 16), $sealed, $now));
    denied(fn() => Controller::parseCookie($view, $sealed, $now + 900));
    denied(fn() => Controller::parseCookie($view, substr($sealed, 0, -1) . ($sealed[-1] === 'a' ? 'b' : 'a'), $now));
}
check(Controller::candidate($router->resolve('/confirmacio/' . $token, 'GET'), 'GET') === null);
check(Controller::candidate($router->resolve('/pagament/v1.modern', 'GET'), 'GET') === null);
check(Controller::candidate($router->resolve('/pagament/', 'POST'), 'POST', $token) === ['prefix' => 'pagament', 'token' => $token]);
denied(fn() => Controller::parseCookie($view, 'confirmacio:' . $token, $now));
denied(fn() => Controller::cookieName('../invalid'));
check(Controller::cookieName($view) === 'prisma_historical_pay_' . $view);
putenv('SIF_ENV=production');
putenv(Access::FLAG . '=1');
check(!Access::enabled());
putenv('SIF_ENV=development');
putenv(Access::FLAG . '=0');
check(!Access::enabled());
putenv(Access::FLAG . '=1');
check(Access::enabled());
$_GET['view'] = $view;
$_COOKIE[Controller::cookieName($view)] = Controller::seal($view, ['prefix' => 'pagament', 'token' => $token], time());
ob_start();
check(Controller::renderIfHistorical(['file' => 'ajax/mostrar_pagina_pagament_automatic.php'], 'GET'));
$html = ob_get_clean();
check(str_contains($html, 'data-prisma-historical-access="1"'));
check(str_contains($html, 'h1.' . $view));
check(!str_contains($html, $token));
check(!str_contains($html, 'name="email"'));
check(!str_contains($html, 'form_enviar_dades'));
check(!str_contains($html, 'masked_destination'));
ob_start();
check(Controller::renderIfHistorical(['file' => 'ajax/mostrar_pagina_pagament_grup_automatic.php'], 'GET'));
$denial = ob_get_clean();
check(!str_contains($denial, 'h1.'));
unset($_COOKIE[Controller::cookieName($view)], $_GET['view']);
check(!Controller::renderIfHistorical(['file' => 'ajax/mostrar_pagina_pagament_automatic.php'], 'GET'));

putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
denied(fn() => Access::assertCanonicalGates('CURS'));
// Synthetic CBC token with authenticated ciphertext, no production key.
$key = str_repeat('synthetic-key-', 4);
function legacy(string $plaintext, string $key): string {
    $iv = str_repeat("\x01", 16);
    $cipher = openssl_encrypt($plaintext, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if (!is_string($cipher)) throw new RuntimeException('Synthetic encryption failed');
    return base64_encode($iv . hash_hmac('sha256', $cipher, $key, true) . $cipher);
}
check(LegacyPaymentToken::decode(legacy('12345', $key), $key) === 12345);
denied(fn() => LegacyPaymentToken::decode(legacy('999999999999999999999999', $key), $key));
denied(fn() => LegacyPaymentToken::decode(legacy('12345', $key), 'wrong-key'));
echo "PASS $count assertions\n";
