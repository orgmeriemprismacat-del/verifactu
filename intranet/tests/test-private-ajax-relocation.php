<?php
declare(strict_types=1);
/** Reversible legacy AJAX relocation audit. No HTTP requests, sessions or DB. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$blobs = [
    'alumnes/anularFactura_Factures.php' => ['sha' => '291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/buscarInfomacioPagament.php' => ['sha' => '593274547b5f52ad4a5f2d73170c7727842b2dc3', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/compensarSaldo.php' => ['sha' => '9566d5b4b533ac3c51c1689e35fb9fe92ba8cfe2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/confirmacioBaixaSif_DonarBaixa.php' => ['sha' => '2140eba1363013a7bdafaa92511dc83a8cb61425', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/consultaUsuarisFacturaRelacionada.php' => ['sha' => 'e2ac8d65e0468ea3b0d2c6510a744e0ffa25b5ce', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/descarregaFactura.php' => ['sha' => 'a5c495f433b250f890861d8ebc919e6dff6da100', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/efectuarPagament.php' => ['sha' => '53f33abbaad228a314784f9623ef79434beee384', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/generaFacturaElectronica_Factures.php' => ['sha' => '1c8f0754fd43758623cba1c7c53ff522844f22b7', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarDadesFactura_Factures.php' => ['sha' => '20548601e3e226e056567daea0d6f6125ac2d7e2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarDadesPagament_ConsultaInformacio.php' => ['sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php' => ['sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/manageSensitiveDiscountEvidence.php' => ['sha' => 'd7d4004f52fd562311571b6bccbf8211f8b8921d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/manageSensitiveDiscountGrants.php' => ['sha' => '4732ae5f1ac5289541fb3e1ad0f464e4e6cefe0d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostraModalConsultaInformacio_Factures.php' => ['sha' => '1bdc0c66f3f6bdb874a35879311fe929285a157a', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostraModalPrevFactura_Factures.php' => ['sha' => 'b78d75f6b28a14a960c741db5f52db6785b8a262', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarInformacioInscripcio_generaFactura.php' => ['sha' => 'eeafb7ab3908d43524b74a450d2100766b109de0', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarModalInfoPag.php' => ['sha' => '316632fc55c05ac82bb048852020965520786405', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarTaulaUsuaris2.php' => ['sha' => 'eea97a0357afa213d7572b1748a8e6acc6c01a2e', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
];
foreach ($blobs as $relative => $info) {
    $source = $root . '/app/ajax/' . $relative;
    $privateBridge = $root . '/ajax/' . $relative;
    $gateway = $root . '/public/ajax/' . $relative;
    if (!is_file($source) || !is_file($privateBridge) || !is_file($gateway)
        || is_link($source) || is_link($privateBridge) || is_link($gateway)) {
        fwrite(STDERR, "INTRANET_AJAX_RELOCATION_MISSING:" . $relative . "\n");
        exit(2);
    }
    $body = file_get_contents($source);
    if (!is_string($body) || str_contains($body, '__FILE__')) {
        fwrite(STDERR, "INTRANET_AJAX_SOURCE_INVALID:" . $relative . "\n");
        exit(2);
    }
    $original = str_replace($info['expr'], '__DIR__', $body);
    $sha = sha1('blob ' . strlen($original) . "\0" . $original);
    if (!hash_equals($info['sha'], $sha)) {
        fwrite(STDERR, "INTRANET_AJAX_SOURCE_CHANGED:" . $relative . "\n");
        exit(2);
    }
    $segments = explode('/', $relative);
    array_pop($segments);
    $depth = count($segments) + 1;
    $expected = "<?php\n// Private compatibility bridge. HTTP URL remains at public/ajax/" . $relative . ".\n"
        . "return require dirname(__DIR__, " . $depth . ") . '/app/ajax/" . $relative . "';\n";
    if (file_get_contents($privateBridge) !== $expected) {
        fwrite(STDERR, "INTRANET_AJAX_BRIDGE_INVALID:" . $relative . "\n");
        exit(2);
    }
}
echo json_encode(['test' => 'INTRANET_PRIVATE_AJAX_RELOCATION_V1', 'status' => 'PASS',
    'checked' => count($blobs), 'safe_to_deploy' => false], JSON_THROW_ON_ERROR) . "\n";
