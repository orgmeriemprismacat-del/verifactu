<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/LegacyPaymentToken.php';
require_once dirname(__DIR__, 2) . '/private/checkout-release/CourseCheckoutToken.php';
require_once dirname(__DIR__, 2) . '/private/checkout-release/inc/PayBrowserAccess.php';

use Prisma\Sif\Service\HistoricalPaymentAccess as Access;
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;
use Prisma\Sif\Http\PayWebRouter;
use Prisma\Sif\Http\PayBrowserPrivacy;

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
foreach (['D','C','X'] as $inactive) {
    denied(fn() => Access::scope([row(1, 'I', $inactive)], 'pagament'));
    denied(fn() => Access::scope([row(1, 'P', $inactive),row(2, 'P', $inactive)], 'pagaments'));
    denied(fn() => Access::scope([row(1, 'G', $inactive)], 'pagaments'));
}
$preflight = new ReflectionMethod(Controller::class, 'canPreflight');
check(!$preflight->invoke(null, ['prefix'=>'pagaments','token'=>$token], null));
check($preflight->invoke(null, ['prefix'=>'pagaments','token'=>$token], ['source'=>'PACK','idpag'=>1]));
check($preflight->invoke(null, ['prefix'=>'pagaments','token'=>'gl1.PACK.synthetic'], null));
$unavailable = (new ReflectionMethod(Controller::class,'unavailableHtml'))->invoke(null);
check(str_contains($unavailable,'Pagament no disponible'));
foreach (['prisma-pay-request-code','checkout_token','<form','h1.'] as $without) check(!str_contains($unavailable,$without));
$panel = new ReflectionMethod(Controller::class,'neutralAccessHtml');
check(str_contains($panel->invoke(null,'pagaments',str_repeat('a',16),'PACK'),'Pagament del pack'));
check(str_contains($panel->invoke(null,'pagaments',str_repeat('a',16),'GRUP'),'Pagament de grup'));
check(Access::scope([row(11, 'P'), row(12, 'P')], 'pagaments') === ['source' => 'PACK']);
check(Access::scope([row(13, 'G')], 'pagaments') === ['source' => 'GRUP']);
// A course change keeps the old economic record but never creates a second payable owner.
foreach (['0', '1', 'M'] as $activeStatus) {
    check(Access::scope([row(125548, 'I', 'C'), row(125549, 'I', $activeStatus)], 'pagament')
        === ['source' => 'CURS', 'id_insc' => 125549]);
}
check(Access::scope([row(1, 'G', 'C'), row(2, 'I')], 'pagament') === ['source' => 'CURS', 'id_insc' => 2]);
check(Access::scope([row(1, 'I', 'C'), row(2, 'P'), row(3, 'P', 'M')], 'pagaments') === ['source' => 'PACK']);
check(Access::scope([row(1, 'I', 'C'), row(2, 'G')], 'pagaments') === ['source' => 'GRUP']);
denied(fn() => Access::scope([row(1, 'I', 'C')], 'pagament'));
denied(fn() => Access::scope([row(1, 'I', 'C'), row(2, 'I'), row(3, 'I')], 'pagament'));
denied(fn() => Access::scope([row(1, 'P', 'C'), row(2, 'P')], 'pagaments'));
denied(fn() => Access::scope([row(1, 'G', 'C'), row(2, 'G'), row(3, 'P')], 'pagaments'));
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
// Direct GET keeps the invitation URL; it only creates a signed per-view cookie.
// POST/HEAD and denied queries remain terminal and cannot reach the ordinary shell.
foreach (['pagament', 'pagaments', 'regal/pagament'] as $prefix) {
    $candidate = ['prefix' => $prefix, 'token' => $token];
    check(Controller::start($candidate, 'GET', '/' . $prefix . '/' . rawurlencode($token)) === false);
    check(preg_match('/^[a-f0-9]{16}$/D', $_GET['view']) === 1);
    check(Controller::start($candidate, 'HEAD', '/' . $prefix . '/' . rawurlencode($token)) === true);
    check(Controller::start($candidate, 'GET', '/' . $prefix . '/' . rawurlencode($token) . '?unexpected=1') === true);
    check(http_response_code() === 403);
}
http_response_code(200);
$_GET['view'] = $view;
// A resolved, HMAC-signed native course may use the ordinary locked form.
// The bridge is request-local and refuses mismatched enrollment/source claims.
// This is not a real OTP verification or DB-backed native scope test.
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('synthetic-course-secret-', 3));
$bridge = new ReflectionMethod(Controller::class, 'stageNativeCourseView');
$canonicalToken = CourseCheckoutToken::issue(1234, 5678);
$courseScope = ['source' => 'CURS', 'idpag' => 1234, 'id_insc' => 5678, 'token' => $canonicalToken];
$historyCookie = Controller::cookieName($view);
$canonicalCookie = PayBrowserPrivacy::cookieName('mostrar_pagina_pagament_automatic.php', $view);
$_COOKIE[$historyCookie] = 'synthetic-historical-cookie';
foreach ([array_replace($courseScope, ['source' => 'PACK']), array_replace($courseScope, ['idpag' => 2345]), array_replace($courseScope, ['id_insc' => 5679])] as $badScope) {
    denied(fn() => $bridge->invoke(null, $view, $badScope));
    check(isset($_COOKIE[$historyCookie]));
    check(!isset($_COOKIE[$canonicalCookie]));
}
denied(fn() => $bridge->invoke(null, $view, array_replace($courseScope, ['token' => 'invalid'])));
check(!isset($_COOKIE[$canonicalCookie]));
$beforeSession = $_SESSION ?? null;
$bridge->invoke(null, $view, $courseScope);
check(!isset($_COOKIE[$historyCookie]));
check(PayBrowserAccess::token('mostrar_pagina_pagament_automatic.php') === $canonicalToken);
check(($_SESSION ?? null) === $beforeSession);
unset($_COOKIE[$canonicalCookie]);
// All three public payment shells, covering CURS, PACK/GRUP and REGAL.
$views = [
    'pagament' => ['mostrar_pagina_pagament_automatic.php'],
    'pagaments' => ['mostrar_pagina_pagament_grup_automatic.php'],
    'regal/pagament' => ['mostrar_pagina_pagament_regal_automatic.php'],
];
foreach ($views as $prefix => [$endpoint]) {
    $_COOKIE[Controller::cookieName($view)] = Controller::seal($view, ['prefix' => $prefix, 'token' => $token], time());
    ob_start();
    check(Controller::renderIfHistorical(['file' => 'ajax/' . $endpoint], 'GET'));
    $html = ob_get_clean();
    // All three neutral OTP fragments reuse the corresponding canonical CSS.
    $course = $prefix === 'pagament';
    $heading = $prefix === 'regal/pagament' ? 'Pagament d’un regal' : 'Pagament d’inscripció';
    check(str_contains($html, '<h1 class="mb-4">' . $heading . '</h1><div class="form-dades'
        . ($course ? ' prisma-course-installment-checkout' : '') . '">'
        . '<section class="prisma-pay-otp" data-prisma-historical-access="1"'));
    check(str_ends_with($html, '</section></div>'));
    check(!str_contains($html, 'prisma-pay-use-code'));
    check(str_contains($html, 'h1.' . $view));
    foreach (['prisma-pay-request-code', 'prisma-pay-verify-code', 'prisma-pay-code', 'prisma-pay-code-step', 'prisma-pay-code-status', 'prisma-pay-otp-verified'] as $id) {
        check(substr_count($html, 'id="' . $id . '"') === 1);
    }
    check(str_contains($html, 'class="prisma-pay-otp-code-step" hidden'));
    foreach ([$token, 'name="email"', 'form_enviar_dades', 'masked_destination', 'importPagare', 'prisma-installment-summary', 'name="nif"', '<form'] as $privateOrPaymentField) {
        check(!str_contains($html, $privateOrPaymentField));
    }
}
// A valid view is still bound to its original route.
$_COOKIE[Controller::cookieName($view)] = Controller::seal($view, ['prefix' => 'pagament', 'token' => $token], time());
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
