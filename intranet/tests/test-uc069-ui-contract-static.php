<?php

declare(strict_types=1);

/** UC069 staged UI contract on the ACTUAL source files; no DB/HTTP. */
$root = dirname(__DIR__);
$entries = [
    'alumnes-genera-factura-abans-pagar.php',
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
];
$pass = 0;
foreach ($entries as $path) {
    $source = file_get_contents($root . '/' . $path);
    if (!is_string($source)) throw new RuntimeException("Missing staged UI path: {$path}");
    $gate = strpos($source, "if (getenv('SIF_UC004_INTRANET_HTTP_ENABLED') !== '1') {");
    $unavailable = strpos($source, 'http_response_code(503);');
    $stop = strpos($source, 'return;', $unavailable === false ? 0 : $unavailable);
    if ($gate === false || $unavailable === false || $stop === false
        || $gate > $unavailable || $stop < $unavailable
        || strpos($source, 'comprovarSessio.php') <= $stop) {
        throw new RuntimeException("UC069 UI route bypassed disabled release gate: {$path}");
    }
    $pass++;
}
$js = file_get_contents($root . '/js/alumnes-genera-factura-abans-pagar.js');
$page = file_get_contents($root . '/alumnes-genera-factura-abans-pagar.php');
if (!is_string($js) || !is_string($page)) throw new RuntimeException('Missing form or JavaScript');
foreach ([
    'sifFacturaAbansPagarToken.php',
    'sifFacturaAbansPagarEntitats.php',
    'sifFacturaAbansPagar.php', // Separate owner: #944 atomic/typed receiver integration.
    'sifFacturaAbansPagarDocument.php',
    'mostrarInformacioInscripcio_generaFactura.php',
] as $api) {
    if (!str_contains($js, $api)) throw new RuntimeException("Missing UI API consumer: {$api}");
    $pass++;
}
if (!str_contains($page, '?ver=20261017-uc069-v2')
    || str_contains($page, '20261009-p06')
    || !str_contains($js, 'uc069-accept-fiscal-preview')
    || !str_contains($js, 'billing_document')
    || !str_contains($js, 'billing_country')) {
    throw new RuntimeException('UC069 stale or unsafe fiscal V2 form');
}
$pass++;
foreach ([
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
] as $path) {
    $contents = file_get_contents($root . '/' . $path);
    if (!str_contains($contents, 'SifUc004SessionContext::decode($_SESSION)')
        || str_contains($contents, 'unserialize(')) {
        throw new RuntimeException("Unsafe UC069 UI session boundary: {$path}");
    }
    $pass++;
}
echo "UC069 staged UI boundaries: {$pass} PASS / 0 FAIL (static/no-db)\n";
