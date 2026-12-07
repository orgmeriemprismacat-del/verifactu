<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc001StagedInvoiceJsAudit.php';

$root = dirname(__DIR__, 2);
$paths = [
    'developed' => 'codi-drive/intranet-actual/js/alumnes-factura.js',
    'staged' => 'intranet/public/js/alumnes-factura.js',
];
$sources = [];
foreach ($paths as $key => $relative) {
    $absolute = $root . '/' . $relative;
    if (!is_file($absolute) || !is_readable($absolute)) {
        fwrite(STDERR, 'NO_GO: manca la font JS obligatòria ' . $relative . "\n");
        exit(3);
    }
    $body = file_get_contents($absolute);
    if (!is_string($body) || $body === '') {
        fwrite(STDERR, 'NO_GO: no es pot llegir el JS ' . $relative . "\n");
        exit(3);
    }
    $sources[$key] = $body;
}

try {
    $report = Uc001StagedInvoiceJsAudit::inspect($sources['developed'], $sources['staged']);
    $report['paths'] = $paths;
    $report['evaluated_ref'] = 'checkout local; revalidate git rev-parse HEAD and path SHAs before release';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'NO_GO: comparació de JS no executable (' . get_class($e) . ')' . "\n");
    exit(3);
}

// Even a pristine staged diff is not evidence of deployed JS or UC-005/007 E2E.
exit($report['blockers'] === [] ? 3 : 2);
