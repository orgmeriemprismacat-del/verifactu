<?php
declare(strict_types=1);

require __DIR__ . '/SourceInventory.php';

use Prisma\Intranet\Audit\SourceInventory;

// CLI only, explicit fixed source files; no application bootstrap, DB or network.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 3);
$names = [
    'anularFactura', 'modalAnularFactura_Factures', 'guardarDadesFactura_Factures',
    'confirmaBaixa_modalDonarBaixa', 'realitzarCanviCurs_modalCanviCurs',
    '__donarBaixaRegistreInscripcions', '__donarBaixaMoodleNou', '__donarBaixaMoodleAntic',
    '__modalAnularFactura_Factures', 'modalDonarBaixa_resultatCerca',
    'modalCanviCurs_resultatCerca', '__mostrarInput', '__mostrarTextarea', '__mostrarDatesIniciFi',
];
try {
    $result = ['schema_version' => 1, 'evidence_kind' => 'STATIC_SOURCE_INVENTORY',
        'runtime_verified' => false, 'sources' => []];
    foreach (['original/intranet/Intranet.php', 'codi-drive/intranet-actual/Intranet.php', 'intranet/Intranet.php'] as $path) {
        $source = file_get_contents($root . '/' . $path);
        if ($source === false) throw new RuntimeException("Unreadable source: $path");
        $methods = SourceInventory::requireMethods($source, $names);
        $all = SourceInventory::methods($source);
        foreach (['aplicaBaixaAcademicaSif', 'projectarEconomiaCanviCursSif_modalCanviCurs',
            'finalitzarCanviCursSif_modalCanviCurs'] as $adapter) {
            if (isset($all[$adapter])) $methods[$adapter] = $all[$adapter];
        }
        // Follow the actual helper graph, not just the five entry points.
        do {
            $before = count($methods);
            foreach ($methods as $method) foreach ($method['calls'] as $callee) {
                if (!isset($all[$callee])) throw new RuntimeException("Unresolved helper: $path::$callee");
                $methods[$callee] = $all[$callee];
            }
        } while (count($methods) !== $before);
        $references = [];
        foreach ($methods as $method) $references = array_merge($references, $method['query_references']);
        $definitions = SourceInventory::queryDefinitions($source, array_values(array_unique($references)));
        foreach ($methods as &$method) unset($method['source']);
        unset($method);
        $result['sources'][] = ['path' => $path,
            'git_blob_sha1' => sha1('blob ' . strlen($source) . "\0" . $source),
            'sha256' => hash('sha256', $source), 'methods' => $methods, 'query_definitions' => $definitions];
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
