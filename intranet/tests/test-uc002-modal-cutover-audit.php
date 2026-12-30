<?php

declare(strict_types=1);

require __DIR__ . '/uc002-modal-cutover-audit.php';

$cases = 0;
$failures = [];
$root = sys_get_temp_dir() . '/uc002-static-audit-' . bin2hex(random_bytes(6));
$mk = static function (string $name, string $content) use ($root): void {
    $path = $root . '/' . $name;
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    file_put_contents($path, $content);
};
$check = static function (string $name, bool $valid) use (&$cases, &$failures): void {
    ++$cases;
    if (!$valid) $failures[] = $name;
};
$oldJs = <<<'JS'
function guardarPagamentInfo(type) {
  if (type === 'save') guardarResultatPagamentInfo('guardarDadesPagament_ConsultaInformacio');
  else guardarResultatPagamentInfo('guardarEnviarDadesPagament_ConsultaInformacio');
}
function guardarResultatPagamentInfo(textFuncio) {
  $.ajax({url: 'alumnes/' + textFuncio + '.php', method: "GET", dataType: "html"});
}
JS;
$mk('codi-drive/intranet-actual/alumnes-mostrar-alumne.php', '<script src="/js/alumnes-mostrar-alumne.js?ver=2.1"></script>');
$mk('codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js', $oldJs);
$php410 = file_get_contents(__DIR__ . '/../app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
if (!is_string($php410)) throw new RuntimeException('Missing audited tombstone fixture');
foreach (['guardarDadesPagament_ConsultaInformacio.php', 'guardarEnviarDadesPagament_ConsultaInformacio.php'] as $file) {
    $mk('intranet/app/ajax/alumnes/' . $file, $php410);
}
try {
    $out = auditUc002ModalCutover($root);
    $check('legacy source fails closed', $out['status'] === 'NO_GO');
    $check('GET consumer detected', $out['checks']['legacy_get_consumer_detected'] === true);
    $check('410 paths independently checked', !in_array(false, $out['checks']['independent_410_tombstones'], true));
    $check('no production attestation', $out['production_verified'] === false);
    $check('canonical absent is blocker', in_array('CANONICAL_MODAL_NOT_PROMOTED', $out['blockers'], true));
    $check('legacy fallback is never reported as loaded canonical JS',
        $out['checks']['loaded_modal_javascript'] === false);
    $check('legacy fallback also blocks the missing canonical script',
        in_array('MODAL_JS_NOT_LINKED', $out['blockers'], true));

    $mk('intranet/alumnes-mostrar-alumne.php', '<script src="/js/alumnes-mostrar-alumne.js?ver=3"></script>');
    $mk('intranet/public/js/alumnes-mostrar-alumne.js', $oldJs);
    $out = auditUc002ModalCutover($root);
    $check('GET in promoted JS fails', $out['status'] === 'NO_GO');
    $check('actual canonical page with asset is recognized', $out['checks']['loaded_modal_javascript'] === true);

    unlink($root . '/intranet/js/alumnes-mostrar-alumne.js');
    $out = auditUc002ModalCutover($root);
    $check('canonical page with missing asset is not reported as loaded',
        $out['checks']['loaded_modal_javascript'] === false && $out['status'] === 'NO_GO');
    $mk('intranet/js/alumnes-mostrar-alumne.js', $oldJs);

    $mk('intranet/public/js/alumnes-mostrar-alumne.js', "function send() { return $.ajax({method: 'POST'}); }");
    $out = auditUc002ModalCutover($root);
    $check('safe static candidate cannot attest production', $out['status'] === 'STATIC_CANDIDATE_REQUIRES_RUNTIME'
        && $out['runtime_acceptance_required'] === true);
    $mk('intranet/public/js/alumnes-mostrar-alumne.js', $oldJs);
    $out = auditUc002ModalCutover($root);
    $check('GET recurs after replacement detected', $out['status'] === 'NO_GO');

    unlink($root . '/intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
    $out = auditUc002ModalCutover($root);
    $check('missing tombstone fails', in_array('TOMBSTONE_NOT_VERIFIED:guardarDadesPagament_ConsultaInformacio.php', $out['blockers'], true));

    $mk('intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php', $php410 . "\n// changed without review\n");
    $out = auditUc002ModalCutover($root);
    $check('changed tombstone blob fails', in_array('TOMBSTONE_NOT_VERIFIED:guardarDadesPagament_ConsultaInformacio.php', $out['blockers'], true));

    $mk('intranet/alumnes-mostrar-alumne.php', '<html></html>');
    $out = auditUc002ModalCutover($root);
    $check('unlinked JS is blocker', in_array('MODAL_JS_NOT_LINKED', $out['blockers'], true));
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($root);
}
if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . implode(', ', $failures) . PHP_EOL);
    exit(1);
}
echo 'PASS ' . $cases . '/' . $cases . ' — auditoria UC-002 fail-closed en fixtures' . PHP_EOL;
