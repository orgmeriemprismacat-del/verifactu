<?php
declare(strict_types=1);

// Static offline regression: no MySQL, network, browser or fiscal PDF.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$root = dirname(__DIR__);
$paths = [
    'page' => 'alumnes-factura.php',
    'gate' => 'Uc001InvoicePageCutoverGate.php',
    'helper' => 'public/js/uc001-read-ui.js',
    'detail' => 'Uc001LegacyInvoiceDetail.php',
    'info' => 'ajax/alumnes/mostraModalConsultaInformacio_Factures.php',
    'preview' => 'ajax/alumnes/mostraModalPrevFactura_Factures.php',
    'retired' => 'ajax/alumnes/descarregaFactura.php',
];
$files = [];
foreach ($paths as $key => $path) {
    $bytes = file_get_contents($root . '/' . $path);
    if (!is_string($bytes) || $bytes === '') throw new RuntimeException('Missing ' . $path);
    $files[$key] = $bytes;
}
$passed = 0;
$failed = [];
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    if ($ok) ++$passed;
    else $failed[] = $name;
};
foreach (['modalLoading','modalErrors','modalSuccess','modalConsultaInformacio',
          'modalPrevisualizaFactura'] as $id) {
    $check('modal ' . $id, str_contains($files['page'], 'id="' . $id . '"'));
}
$check('isolated helper', str_contains($files['page'], '/js/uc001-read-ui.js?'));
$check('no global bundle', !str_contains($files['page'], '/js/general.js?'));
$check('no production URL', !str_contains($files['helper'], 'intranet.prisma.cat'));
$blob = sha1('blob ' . strlen($files['helper']) . "\0" . $files['helper']);
$check('helper SHA pinned', str_contains($files['gate'], $blob));
$check('reader in gate', str_contains($files['gate'], "'Uc001LegacyInvoiceDetail.php'"));
$check('FULL access', str_contains($files['detail'], 'Uc001LegacyInvoiceLookup::assertFullReader'));
$check('same origin', str_contains($files['detail'], 'LegacyInvoiceMutationAuthorization::assertSameOrigin'));
$check('prepared historic SELECT', str_contains($files['detail'], 'new ConnexioGestio()')
    && str_contains($files['detail'], 'SELECT ID, factura_relacionada'));
$check('HTML escape', str_contains($files['detail'], 'htmlspecialchars('));
$check('no legacy mutation', !str_contains($files['detail'], 'generaFactura('));
$check('detail wrapper', str_contains($files['info'], "serve('detail')"));
$check('summary wrapper', str_contains($files['preview'], "serve('summary')"));
$check('PDF tombstone 410', str_contains($files['retired'], 'http_response_code(410)')
    && !str_contains($files['retired'], 'generaFactura('));
require_once $root . '/Uc001LegacyInvoiceDetail.php';
foreach ([[-1,'detail'],[0,'detail'],[42,'unexpected']] as [$id, $mode]) {
    $ok = false;
    try { Uc001LegacyInvoiceDetail::render($id, $mode); }
    catch (InvalidArgumentException $e) { $ok = $e->getCode() === 422; }
    $check('bad arg ' . $id . '/' . $mode, $ok);
}
foreach ($failed as $name) fwrite(STDERR, 'FAIL ' . $name . "\n");
echo "UC001 history/browser: $passed PASS / " . count($failed) . " FAIL\n";
exit($failed === [] ? 0 : 1);
