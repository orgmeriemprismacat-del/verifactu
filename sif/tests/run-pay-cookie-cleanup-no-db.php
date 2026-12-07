<?php
declare(strict_types=1);

/**
 * Read-only cookie-scope and legacy URL regression checks (no SIF, Redsys,
 * MySQL, SMTP or external HTTP). Run: php sif/tests/run-pay-cookie-cleanup-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\PayBrowserPrivacy;
use Prisma\Sif\Http\PayWebRouter;

$checks = 0;
$check = static function (bool $valid, string $label) use (&$checks): void {
    if (!$valid) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$router = new PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$path = '/pagament/v1.Valid_example_123';
$route = $router->resolve($path, 'GET');
$check($route['status'] === 200 && $route['key'] === 'v1.Valid_example_123',
    'existing /pagament/HASH route retained');
$groupPath = '/pagaments/Testing+Base64/part==';
$group = $router->resolve($groupPath, 'GET');
$check($group['status'] === 200 && $group['key'] === 'Testing+Base64/part==',
    'existing /pagaments/HASH Base64 path retained');
$check($router->resolve('/checkout-data/mostrar_pagina_pagament_automatic.php', 'GET')['status'] === 404,
    'no new checkout-data route');

$ep = 'mostrar_pagina_pagament_automatic.php';
$first = '0123456789abcdef';
$second = 'fedcba9876543210';
$name1 = PayBrowserPrivacy::cookieName($ep, $first);
$name2 = PayBrowserPrivacy::cookieName($ep, $second);
$check($name1 !== $name2, 'tabs still have separate cookie selectors');
$options = PayBrowserPrivacy::cookieOptions($ep);
$expired = PayBrowserPrivacy::cookieOptions($ep, true);
$check($options['path'] === '/ajax/' . $ep && $expired['path'] === $options['path'],
    'deletion matches the exact original cookie Path');
$check(($options['secure'] ?? false) && ($options['httponly'] ?? false)
    && ($options['samesite'] ?? '') === 'Strict', 'cookie scope and security retained');
$check($options['expires'] > time() && $options['expires'] <= time() + 901,
    'unconsumed cookie expires in 15 minutes');
$check($expired['expires'] < time(), 'consumed cookie expiration is in the past');
try {
    PayBrowserPrivacy::cookieOptions('an_unknown_reader.php');
    throw new RuntimeException('FAIL: invalid endpoint accepted');
} catch (InvalidArgumentException $ok) {
    $check($ok->getMessage() === 'PAY_COOKIE_ENDPOINT_NOT_ALLOWED', 'only registered readers allowed');
}
$_GET = ['view' => $first];
$_COOKIE = [$name1 => 'v1.TestBearer', $name2 => 'v1.OtherBearer'];
$ajax = $router->resolve('/ajax/' . $ep . '?view=' . $first, 'GET');
$check(PayBrowserPrivacy::exchange($ajax, '/ajax/' . $ep . '?view=' . $first, 'GET') === false,
    'first AJAX request may continue using its original cookie snapshot');
$check($_COOKIE[$name1] === 'v1.TestBearer' && $_COOKIE[$name2] === 'v1.OtherBearer',
    'cookie expiry response does not mutate current request or other tab');
echo "PAY scoped cookie cleanup: {$checks} PASS / 0 FAIL (no DB)\n";
