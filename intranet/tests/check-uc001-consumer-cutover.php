<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc001LegacyConsumerCutoverGate.php';

$root = dirname(__DIR__, 2);
$paths = [
    'original_js' => 'original/intranet/js/alumnes-factura.js',
    'developed_js' => 'codi-drive/intranet-actual/js/alumnes-factura.js',
    'student_js' => 'codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js',
    'developed_page' => 'codi-drive/intranet-actual/alumnes-factura.php',
    'edit_tombstone' => 'intranet/app/ajax/alumnes/guardarDadesFactura_Factures.php',
    'cancel_tombstone' => 'intranet/app/ajax/alumnes/anularFactura_Factures.php',
];

$sources = [];
foreach ($paths as $key => $relative) {
    $path = $root . '/' . $relative;
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, 'NO_GO: no es pot llegir ' . $relative . "\n");
        exit(3);
    }
    $body = file_get_contents($path);
    if (!is_string($body) || $body === '') {
        fwrite(STDERR, 'NO_GO: font absent o buida ' . $relative . "\n");
        exit(3);
    }
    $sources[$key] = $body;
}

try {
    $report = Uc001LegacyConsumerCutoverGate::analyze($sources);
    $report['paths'] = $paths;
    $report['evaluated_ref'] = 'local checkout; compare HEAD and source_blobs with Git before deciding release';
    echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'NO_GO: auditoria UI incompleta (' . get_class($e) . ')' . "\n");
    exit(3);
}

// A static scan never grants a release:
// 2: residual UI blockers; 3: none found, real E2E/deploy evidence still required.
exit($report['blockers'] === [] ? 3 : 2);
