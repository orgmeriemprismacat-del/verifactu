<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc001LegacyWriterStaticAudit.php';

$root = dirname(__DIR__, 2);
$paths = [
    'writer' => 'codi-drive/intranet-actual/Intranet.php',
    'connection' => 'codi-drive/intranet-actual/ConnexioWeb.php',
    'edit_ajax' => 'codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php',
    'cancel_ajax' => 'codi-drive/intranet-actual/ajax/alumnes/anularFactura_Factures.php',
];

$sources = [];
foreach ($paths as $name => $relative) {
    $path = $root . '/' . $relative;
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, 'NO_GO: no es pot llegir ' . $relative . "\n");
        exit(3);
    }
    $contents = file_get_contents($path);
    if ($contents === false) {
        fwrite(STDERR, 'NO_GO: error llegint ' . $relative . "\n");
        exit(3);
    }
    $sources[$name] = $contents;
}

try {
    $report = Uc001LegacyWriterStaticAudit::analyze($sources);
    $report['paths'] = $paths;
    $report['evaluated_ref'] = 'local checkout; compare with git rev-parse HEAD externally';
    echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'NO_GO: anàlisi incompleta (' . get_class($error) . ')' . "\n");
    exit(3);
}

// This command is a release-blocking risk report, never a sign-off:
// 2 = observed blockers; 3 = no observed static blockers, E2E still required.
exit($report['blockers'] === [] ? 3 : 2);
