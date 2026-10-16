<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\PayBrowserPrivacy;
use Prisma\Sif\Http\PayWebRouter;

$router = new PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$view = str_repeat('a', 32);
$count = 0;
function checkReturn(bool $condition, string $message): void
{
    global $count;
    if (!$condition) throw new RuntimeException('UC015 RETURN PRIVACY FAIL: ' . $message);
    ++$count;
}
$route = $router->resolve('/respostaPagamentPack.php?view=' . $view, 'GET');
checkReturn(($route['status'] ?? 0) === 200 && ($route['file'] ?? '') === 'respostaPagamentPack.php',
    'PACK return must resolve to its private PAY page');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view, 'GET') === false,
    'valid PACK selector must survive the gateway on GET');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view, 'HEAD') === false,
    'valid PACK selector must survive on HEAD');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view, 'POST') === true,
    'bank POST must be redirected to a GET without bank form replay');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view . '&Ds_Order=SECRET', 'GET') === true,
    'bank parameters must be removed before rendering');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view . '&Ds_Order=SECRET', 'POST') === true,
    'bank POST and query must be sanitized');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . $view . '&view=' . $view, 'GET') === true,
    'duplicate selectors must not be accepted');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=' . strtoupper($view), 'GET') === true,
    'noncanonical selector must be removed');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?view=%61' . substr($view, 1), 'GET') === true,
    'encoded/mutated selector must be removed');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php?anything=1', 'GET') === true,
    'unknown query must be removed');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php', 'GET') === false,
    'missing selector may render neutral page but cannot look up a receipt');
checkReturn(PayBrowserPrivacy::exchange($route, '/respostaPagamentPack.php', 'POST') === true,
    'bank POST without selector still redirects to harmless GET');
$course = $router->resolve('/respostaOkPagamentAutomatic.php?view=' . $view, 'GET');
checkReturn(($course['status'] ?? null) === 200, 'existing course return remains routable');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?view=' . $view, 'GET') === false,
    'existing course selector must survive');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?view=' . $view . '&Ds_Order=SECRET', 'GET') === true,
    'course return must still sanitize bank parameters');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?view=' . $view, 'POST') === true,
    'course POST semantics unchanged');
// Both generic return pages are shared by CURS and the GRUP reader of #1002.
// This test covers only the router; it does not implement the GRUP reader.
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=' . $view, 'GET') === false,
    'valid GRUP selector must survive on the common return page');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=' . $view, 'HEAD') === false,
    'valid GRUP selector must survive HEAD');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=' . $view, 'POST') === true,
    'GRUP bank POST always redirects to GET');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php', 'POST') === true,
    'bank POST with no selector also redirects and discards the payload');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?view=' . $view . '&groupview=' . $view, 'GET') === true,
    'CURS and GRUP selectors must not coexist');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=' . $view . '&groupview=' . $view, 'GET') === true,
    'duplicate GRUP selectors are rejected');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=' . $view . '&Ds_Order=SECRET', 'GET') === true,
    'GRUP return strips bank parameters');
checkReturn(PayBrowserPrivacy::exchange($course, '/respostaOkPagamentAutomatic.php?groupview=invalid', 'GET') === true,
    'invalid GRUP selector is stripped');
$gift = $router->resolve('/respostaOkPagamentRegal.php?auth=SECRET', 'GET');
checkReturn(PayBrowserPrivacy::exchange($gift, '/respostaOkPagamentRegal.php?auth=SECRET', 'GET') === true,
    'legacy gift query remains stripped');
echo "UC015 PAY return gateway: {$count}/{$count} PASS\n";
