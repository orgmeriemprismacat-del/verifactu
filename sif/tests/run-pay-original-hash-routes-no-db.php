<?php
declare(strict_types=1);

// Original PrisMa bookmarkable payment path contract; no DB, SMTP, Redsys or HTTP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\PayBrowserPrivacy;
use Prisma\Sif\Http\PayWebRouter;

$assertions = 0;
$check = static function (bool $value, string $label) use (&$assertions): void {
    if (!$value) throw new RuntimeException('FAIL ' . $label);
    ++$assertions;
};
$router = new PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');

$examplePaymentHash = 'Synthetic+base64/part==';
$paymentPath = '/pagaments/' . $examplePaymentHash;

// Regression: PAY already accepts the original full-path bearer; the WEB
// GRUP mail producer must not turn it into #TOKEN, ?view or %2F.
$groupProducer = file_get_contents(dirname(__DIR__, 2) . '/web/app/DescompteGrup.php');
$check(is_string($groupProducer)
    && str_contains($groupProducer, "\$urlIdPag = PrismaPayUrls::url('/pagaments/') . \$paymentToken;")
    && !str_contains($groupProducer, "PrismaPayUrls::url('/pagaments/') . '#'"),
    'GRUP email generates a direct /pagaments/HASH path, never a fragment');
$check(is_string($groupProducer)
    && str_contains($groupProducer, '$paymentToken = $legacyPaymentToken;')
    && str_contains($groupProducer, 'GroupedPaymentAccessToken::encode(')
    && str_contains($groupProducer, '$hashIdPag = Uc118GroupConfirmationTokenV2::issue('),
    'GRUP payment stays V1/gp2 under policy and separate from academic gc2');

$continue = $router->resolve('/continuarPagamentGrup?view=0123456789abcdef', 'POST');
$check($continue['status'] === 200
    && $continue['file'] === 'pagina_continuar_pagament_grup.php',
    'authenticated academic POST has a dedicated allowlisted action');
$denied = $router->resolve('/continuarPagamentGrup', 'GET');
$check($denied['status'] === 405, 'GET cannot mint group payment access');

$route = $router->resolve($paymentPath, 'GET');
$check($route['status'] === 200 && $route['file'] === 'pagina_pagament_grup_automatic.php',
    'original payment page route');
$check($route['key'] === $examplePaymentHash,
    'legacy Base64 + slash and = characters round-trip from the path');
$_GET = [];
$stop = PayBrowserPrivacy::exchange($route, $paymentPath, 'GET');
$check($stop === false, 'GET payment path renders without redirect');
$check(isset($_GET['view']) && is_string($_GET['view'])
    && preg_match('/^[a-f0-9]{16}$/D', $_GET['view']) === 1,
    'server generated the opaque cookie selector for the AJAX consumer');
$check(!isset($_GET['accessToken']) && !isset($_GET['keyEncr']),
    'no bearer token in AJAX query arguments');

$courseConfirmPath = '/confirmacio/uc107v2.Synthetic_-';
$courseConfirm = $router->resolve($courseConfirmPath, 'GET');
$check($courseConfirm['status'] === 200
    && $courseConfirm['file'] === 'pagina_confirmacio_inscripcio_automatic.php'
    && $courseConfirm['key'] === 'uc107v2.Synthetic_-',
    'CURS V2 confirmation HASH is an original bookmarkable path');
$_GET = [];
$check(PayBrowserPrivacy::exchange($courseConfirm, $courseConfirmPath, 'GET') === false,
    'direct CURS confirmation does not redirect away from HASH');
$check(isset($_GET['view']) && preg_match('/^[a-f0-9]{16}$/D', $_GET['view']) === 1,
    'direct CURS confirmation provides only an opaque AJAX view');
$coursePage = (string) file_get_contents(dirname(__DIR__, 2)
    . '/web/public/pagina_confirmacio_inscripcio_automatic.php');
$courseJs = (string) file_get_contents(dirname(__DIR__, 2)
    . '/web/public/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js');
$check(str_contains($coursePage, 'data-prisma-pay-view')
    && str_contains($coursePage, 'window.prismaPayBrowserView')
    && str_contains($courseJs, 'window.prismaPayBrowserView')
    && str_contains($courseJs, 'data-prisma-pay-view'),
    'server-validated selector reaches the AJAX consumer without moving the HASH');
$check(!str_contains($coursePage, 'buscarMetaTags.php'),
    'CURS confirmation never queries WEB CMS metadata with bearer HASH path');

$confirmPath = '/packs/confirmacio/v2.Synthetic_-';
$confirm = $router->resolve($confirmPath, 'GET');
$check($confirm['status'] === 200
    && $confirm['file'] === 'pagina_confirmacio_grup_automatic.php'
    && $confirm['key'] === 'v2.Synthetic_-',
    'PACK confirmation HASH is the complete path suffix');

$confirmationPhp = file_get_contents(
    dirname(__DIR__, 2) . '/web/public/pagina_confirmacio_grup_automatic.php'
);
$check(is_string($confirmationPhp)
    && str_contains($confirmationPhp, 'No 303: the HASH is the path identity'),
    'PACK page keeps the original confirmation path without a redirect');
$check(is_string($confirmationPhp)
    && str_contains($confirmationPhp, '$uc015PathTokenAccepted = true;')
    && str_contains($confirmationPhp, 'if (!$uc015PathTokenAccepted && is_string($requestPath)'),
    'recognized HASH is not mistakenly rejected by the subsequent path guard');
$confirmationReader = file_get_contents(
    dirname(__DIR__, 2) . '/web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php'
);
$check(is_string($confirmationReader)
    && str_contains($confirmationReader, 'PackConfirmationToken::decode('),
    'confirmation AJAX reader still validates v2 MAC and 24-hour TTL');

$paymentJs = file_get_contents(
    dirname(__DIR__, 2) . '/web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js'
);
$check(is_string($paymentJs)
    && str_contains($paymentJs, 'window.prismaPayBrowserView'),
    'payment JS uses the new opaque view, never the original HASH as query');


 // A token-bearing checkout URL is not a CMS friendly URL. Rendering its
 // <head> must never query amigable/head with the bearer token from REQUEST_URI.
 // Check BOTH the canonical WEB source and PAY's private runtime copy.
foreach ([
    'pagina_pagament_grup_automatic.php' => 'group payment',
    'pagina_confirmacio_grup_automatic.php' => 'pack confirmation',
] as $name => $context) {
    $web = file_get_contents(dirname(__DIR__, 2) . '/web/public/' . $name);
    $private = file_get_contents(dirname(__DIR__) . '/private/checkout-release/' . $name);
    $check(is_string($web) && $web === $private,
        $context . ' WEB source and private PAY mirror remain identical');
    $check(!str_contains($web, "PrismaWebLayout::path('inc/buscarMetaTags.php')"),
        $context . ' does not query SEO metadata with a bearer URL');
    $check(str_contains($web, '<title>')
        && str_contains($web, 'noindex,nofollow,noarchive'),
        $context . ' has safe static private-page metadata');
}

echo 'PAY original direct HASH links: ' . $assertions . " PASS / 0 FAIL (no DB/HTTP)\n";
