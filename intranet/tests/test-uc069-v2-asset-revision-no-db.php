<?php

declare(strict_types=1);

/** UC-069 release contract: no stale browser cache for V2 fiscal inputs. */
$root = dirname(__DIR__);
$page = file_get_contents($root . '/app/pages/alumnes-genera-factura-abans-pagar.php');
$script = file_get_contents($root . '/public/js/alumnes-genera-factura-abans-pagar.js');
if (!is_string($page) || !is_string($script)) {
    throw new RuntimeException('UC069 page or JavaScript asset missing');
}

$checks = [
    'V3 asset has new explicit cache revision' =>
        str_contains($page, '/js/alumnes-genera-factura-abans-pagar.js?ver=20261224-uc004-efact-v3'),
    'Legacy pre-V2 cache revision not reused' =>
        !str_contains($page, '20261009-p06'),
    'Document correction input is implemented in referenced asset' =>
        str_contains($script, 'uc069-billing-document')
        && str_contains($script, 'billing_document'),
    'Declared fiscal country and type are in same referenced asset' =>
        str_contains($script, 'uc069-billing-country')
        && str_contains($script, 'uc069-billing-id-type'),
    'Unconditional release gate still blocks page before output' =>
        strpos($page, 'http_response_code(503);') !== false
        && strpos($page, 'return;') !== false
        && strpos($page, 'require dirname(__DIR__) . \'/inc/comprovarSessio.php\'') !== false
        && strpos($page, 'http_response_code(503);')
            < strpos($page, 'require dirname(__DIR__) . \'/inc/comprovarSessio.php\'')
        && strpos($page, 'return;') < strpos($page, 'require dirname(__DIR__) . \'/inc/comprovarSessio.php\'')
        && !str_contains($page, 'SIF_UC004_INTRANET_HTTP_ENABLED'),
];

foreach ($checks as $name => $ok) {
    if (!$ok) {
        throw new RuntimeException('UC069 stale form asset: ' . $name);
    }
    echo '[PASS] ' . $name . PHP_EOL;
}
echo 'UC004 V3 asset revision: ' . count($checks) . " PASS / 0 FAIL (static/no-db)\n";
