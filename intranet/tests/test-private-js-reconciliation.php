<?php
declare(strict_types=1);

/**
 * Checks that six recovered scripts remain private until backend,
 * live-server byte parity and functional security gates are passed.
 * Read-only, CLI-only: no HTTP, database or user data.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = dirname(__DIR__);
$sourceRoot = $root . '/tools/dev-shell-migration/candidates-js';
$sourceBlobs = [
    'general.js' => 'b408129d284b89a436e8d0225719833748026236',
    'general_v5.js' => '2313ec0507b3ee8af8bccc2c789d84c7454ef666',
    'alumnes-mostrar-alumne.js' => 'e2c11a4db8b19b3783ac859a46fabe1ea91dec95',
    'alumnes-mostrar-alumne-economica-sif.js' => 'bf3db65d951e4477733a13f21ece7dc29a0b65af',
    'alumnes-canvi-curs-sif.js' => 'c3549ab4262395b801cc4c04f16023514c938b78',
    'alumnes-mostrar-alumne-uc111.js' => '787605d9fb23257ae432a5a34345f4f819ab978e',
];
$menuAjax = [
    'mostrarSideBar.php',
    'mostrarSideBarUser.php',
    'actualitzarDesplegableMenu.php',
    'mostrarSideBarMenu.php',
    'mostrarSideBarMenu_v5.php',
    'consultaMenuLateralDesplegat.php',
    'consultaRolsEdicio.php',
    'consultaRolsUsuari.php',
];
$missingTemplates = [
    'templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php',
    'templates/inscripcions/enviaments/inscripcio.php',
    'templates/inscripcions/enviaments/novell_usoc.php',
];
$violations = [];
foreach ($sourceBlobs as $filename => $sha) {
    $source = $sourceRoot . '/' . $filename;
    $public = $root . '/public/js/' . $filename;
    if (!is_file($source) || is_link($source) || !is_readable($source)) {
        $violations[] = 'MISSING_PRIVATE_CANDIDATE:' . $filename;
        continue;
    }
    $code = file_get_contents($source);
    if (!is_string($code) || !str_contains($code, 'SOURCE RECONCILIATION CANDIDATE ' . $filename)
        || !str_contains($code, 'historical Git blob ' . $sha)) {
        $violations[] = 'MISSING_SOURCE_PROVENANCE:' . $filename;
    }
    if (is_string($code) && (str_contains($code, 'https://intranet.prisma.cat')
        || str_contains($code, 'http://intranet.prisma.cat')
        || str_contains($code, '/intranet-dev/')
        || str_contains($code, 'https://intranet-pre.prisma.cat')
        || str_contains($code, 'http://intranet-pre.prisma.cat'))) {
        $violations[] = 'UNSCOPED_LEGACY_URL:' . $filename;
    }
    // Only the two read-only menu clients are staged under public/js on
    // the DRAFT migration branch. Business JS stays private until its
    // legacy mutations and Comvive parity are reconciled.
    $menuOnly = in_array($filename, ['general.js', 'general_v5.js'], true);
    $readOnly = in_array($filename, ['alumnes-mostrar-alumne-economica-sif.js', 'alumnes-mostrar-alumne-uc111.js'], true);
    if ($menuOnly) {
        $browserCode = is_file($public) && !is_link($public) ? file_get_contents($public) : false;
        if (!is_string($browserCode)
            || !str_contains($browserCode, '/ajax/menu.php?action=nav')
            || str_contains($browserCode, 'actualitzarDesplegableMenu.php')
            || preg_match('~(?:mostrarSideBar|consultaRolsEdicio|consultaRolsUsuari)\.php~', $browserCode)) {
            $violations[] = 'UNSAFE_OR_MISSING_MENU_BROWSER_FILE:' . $filename;
        }
    } elseif ($readOnly) {
        $browserCode = is_file($public) && !is_link($public) ? file_get_contents($public) : false;
        $expectedRead = $filename === 'alumnes-mostrar-alumne-economica-sif.js'
            ? 'sifSituacioEconomica.php' : 'mostrarPromocioDocentNovell.php';
        if (!is_string($browserCode) || !str_contains($browserCode, $expectedRead)
            || str_contains($browserCode, '/intranet-dev/')
            || str_contains($browserCode, 'https://intranet.prisma.cat')
            || ($filename === 'alumnes-mostrar-alumne-economica-sif.js'
                && !str_contains($browserCode, "'X-CSRF-Token'"))) {
            $violations[] = 'UNSAFE_OR_MISSING_READ_ONLY_BROWSER_FILE:' . $filename;
        }
    } elseif (file_exists($public) || is_link($public)) {
        $violations[] = 'PREMATURE_PUBLIC_BUSINESS_COPY:' . $filename;
    }
}
// Compatibility endpoints are reviewed thin aliases to the unified
// menu.php controller, not resurrected historical PHP implementations.
$unportedAjax = [];
$legacyCompatible = [];
foreach ($menuAjax as $filename) {
    $public = $root . '/public/ajax/' . $filename;
    $private = $root . '/app/ajax/' . $filename;
    $publicCode = is_file($public) && !is_link($public) ? file_get_contents($public) : false;
    $privateCode = is_file($private) && !is_link($private) ? file_get_contents($private) : false;
    if (!is_string($publicCode) || !is_string($privateCode)
        || !str_contains($publicCode, 'IntranetPublicBoundary::enforce(__FILE__)')
        || !str_contains($publicCode, '/app/ajax/' . $filename)
        || !str_contains($privateCode, "require __DIR__ . '/menu.php';")
        || str_contains($privateCode, 'session_start(')
        || str_contains($privateCode, 'unserialize(')) {
        $violations[] = 'UNREVIEWED_LEGACY_MENU_ENDPOINT:' . $filename;
    } else {
        $legacyCompatible[] = $filename;
    }
}
if (!is_file($root . '/app/ajax/menu.php')
    || !is_file($root . '/public/ajax/menu.php')) {
    $violations[] = 'MENU_ADAPTER_MISSING';
}
$absentTemplates = [];
foreach ($missingTemplates as $file) {
    if (!is_file($root . '/' . $file) || is_link($root . '/' . $file)) {
        $absentTemplates[] = $file;
    }
}
sort($violations, SORT_STRING);
$status = $violations === [] ? 'PRIVATE_SOURCES_RECONCILED_RELEASE_BLOCKED'
    : 'NO_GO_PRIVATE_SOURCE_RECONCILIATION';
echo json_encode([
    'audit' => 'INTRA_DEV_JS_SOURCE_RECONCILIATION_V1',
    'status' => $status,
    'source_candidates' => count($sourceBlobs),
    'menu_assets_staged_in_public_js' => ['general.js','general_v5.js'],
    'read_only_assets_staged_in_public_js' => ['alumnes-mostrar-alumne-economica-sif.js','alumnes-mostrar-alumne-uc111.js'],
    'business_assets_still_private' => 2,
    'source_violations' => $violations,
    'legacy_menu_endpoints_unported' => $unportedAjax,
    'legacy_menu_endpoints_compatibility' => $legacyCompatible,
    'menu_replacement' => '/ajax/menu.php (authenticated, CSRF-guarded optional preference write)',
    'private_templates_unavailable' => $absentTemplates,
    'browser_ready' => false,
    'safe_to_deploy' => false,
    'limits' => 'Offline code changes only; student legacy GET writes still unported, Comvive byte parity, PHP integration, Apache, RBAC, CSRF and HTTP unverified',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($violations === [] ? 0 : 2);
