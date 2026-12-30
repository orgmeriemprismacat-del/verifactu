<?php

declare(strict_types=1);

/**
 * Read-only UC-002 modal cutover inventory. This is NOT production acceptance.
 * Invariant: never report a ready-to-deploy status from static source inspection.
 */
function auditUc002ModalCutover(string $repoRoot): array
{
    $repoRoot = rtrim($repoRoot, DIRECTORY_SEPARATOR);
    $canonical = $repoRoot . '/intranet';
    $snapshot = $repoRoot . '/codi-drive/intranet-actual';
    $canonicalPage = $canonical . '/alumnes-mostrar-alumne.php';
    $canonicalJs = $canonical . '/public/js/alumnes-mostrar-alumne.js';
    $legacyPage = $snapshot . '/alumnes-mostrar-alumne.php';
    $legacyJs = $snapshot . '/js/alumnes-mostrar-alumne.js';

    $canonicalPresent = is_file($canonicalPage) && is_file($canonicalJs);
    $pagePath = $canonicalPresent ? $canonicalPage : $legacyPage;
    $jsPath = $canonicalPresent ? $canonicalJs : $legacyJs;
    $page = is_file($pagePath) ? file_get_contents($pagePath) : false;
    $js = is_file($jsPath) ? file_get_contents($jsPath) : false;

    $legacyRoutes = [
        'guardarDadesPagament_ConsultaInformacio.php',
        'guardarEnviarDadesPagament_ConsultaInformacio.php',
    ];
    $tombstones = [];
    foreach ($legacyRoutes as $route) {
        $sourcePath = $canonical . '/ajax/alumnes/' . $route;
        $source = is_file($sourcePath) ? file_get_contents($sourcePath) : false;
        $tombstones[$route] = is_string($source)
            && sha1('blob ' . strlen($source) . "\0" . $source)
                === '2baa1dd17eef3a195bd03bd4cc4998771526647d';
    }

    // An asset cited by a legacy snapshot is NOT an asset loaded by the
    // canonical page. Do not report it as present in intranet/.
    $canonicalPageSource = is_file($canonicalPage) ? file_get_contents($canonicalPage) : false;
    $loadedJs = $canonicalPresent && is_string($canonicalPageSource)
        && str_contains($canonicalPageSource, '/js/alumnes-mostrar-alumne.js');
    $legacyActions = is_string($js)
        && (str_contains($js, 'guardarDadesPagament_ConsultaInformacio')
            || str_contains($js, 'guardarEnviarDadesPagament_ConsultaInformacio'));

    $hasLegacyGet = false;
    if (is_string($js)) {
        $start = strpos($js, 'function guardarResultatPagamentInfo(');
        if ($start !== false) {
            $next = strpos($js, "\nfunction ", $start + 9);
            $body = substr($js, $start, $next === false ? null : $next - $start);
            $hasLegacyGet = preg_match('/\bmethod\s*:\s*[\'\"]GET[\'\"]/i', $body) === 1;
        }
    }

    $issues = [];
    if (!$canonicalPresent) {
        $issues[] = 'CANONICAL_MODAL_NOT_PROMOTED';
    }
    if (!$loadedJs) {
        $issues[] = 'MODAL_JS_NOT_LINKED';
    }
    if (!is_string($js)) {
        $issues[] = 'MODAL_JS_UNAVAILABLE';
    } elseif ($legacyActions || $hasLegacyGet) {
        $issues[] = 'LEGACY_GET_CONSUMER_PRESENT';
    }
    foreach ($tombstones as $route => $safe) {
        if (!$safe) {
            $issues[] = 'TOMBSTONE_NOT_VERIFIED:' . $route;
        }
    }

    return [
        'uc' => 'UC-002',
        'inspection' => 'static_read_only',
        'status' => $issues === [] ? 'STATIC_CANDIDATE_REQUIRES_RUNTIME' : 'NO_GO',
        'production_verified' => false,
        'runtime_acceptance_required' => true,
        'source' => $canonicalPresent ? 'intranet_candidate' : 'codi_drive_snapshot',
        'checks' => [
            'canonical_modal_present' => $canonicalPresent,
            'loaded_modal_javascript' => $loadedJs,
            'legacy_get_consumer_detected' => $legacyActions || $hasLegacyGet,
            'independent_410_tombstones' => $tombstones,
        ],
        'blockers' => $issues,
    ];
}

if (isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        exit(1);
    }
    $root = $argv[1] ?? dirname(__DIR__, 2);
    $result = auditUc002ModalCutover((string) $root);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    // A static scan can never authorize deploy: 2 = blockers, 3 = runtime acceptance needed.
    exit($result['status'] === 'NO_GO' ? 2 : 3);
}
