<?php
declare(strict_types=1);
/** Structural-only checks. No DB, HTTP, browser session or release approval. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$required = [
    'app/ajax/menu.php' => [
        "'shell','user','nav','state','roles_edit','roles_user'",
        '/app/inc/comprovarSessio.php',
        'SELECT ID, ICONA, NOM',
        'htmlspecialchars(',
        'dev_csrf',
    ],
    'public/ajax/menu.php' => [
        'IntranetPublicBoundary::enforce(__FILE__)',
        '/app/ajax/menu.php',
    ],
    'app/DevStudentAjaxReadContext.php' => [
        'LegacyInvoiceReadAuthorization::assertCanView',
        '/app/inc/comprovarSessio.php',
        'STUDENT_CSRF_REQUIRED',
        'RECHECKED_SESSION_REQUIRED',
        '/ajax/alumnes/',
    ],
    'app/ajax/alumnes/sifSituacioEconomica.php' => [
        "DevStudentAjaxReadContext::open('SIF_STUDENT_ECONOMIC_READ_ENABLED'",
        'viewStudentEconomics(',
    ],
    'app/ajax/alumnes/sifCanviCursPreview.php' => [
        "DevStudentAjaxReadContext::open('SIF_COURSE_CHANGE_UI_ENABLED'",
        'previewCourseChange(',
        'USOC_REQUIRES_DEDICATED_COURSE_CHANGE',
    ],
    'app/ajax/alumnes/mostrarPromocioDocentNovell.php' => [
        "DevStudentAjaxReadContext::open('SIF_NOVICE_PROMOTION_UI_ENABLED'",
        'NovicePromotionStudentSummaryService',
    ],
];
$fail = [];
foreach ($required as $rel => $needles) {
    $path = $root . '/' . $rel;
    if (!is_file($path) || is_link($path)) {
        $fail[] = 'MISSING:' . $rel;
        continue;
    }
    $source = file_get_contents($path);
    if (!is_string($source)) {
        $fail[] = 'UNREADABLE:' . $rel;
        continue;
    }
    foreach ($needles as $needle) {
        if (!str_contains($source, $needle)) $fail[] = 'CONTRACT_MISSING:' . $rel . ':' . $needle;
    }
}
foreach (['sifSituacioEconomica.php', 'sifCanviCursPreview.php', 'mostrarPromocioDocentNovell.php'] as $name) {
    $public = $root . '/public/ajax/alumnes/' . $name;
    $private = $root . '/app/ajax/alumnes/' . $name;
    $contents = is_file($public) ? file_get_contents($public) : false;
    $expected = "require " . '$intranetRoot' . " . '/app/ajax/alumnes/$name';";
    if (!is_file($private) || is_link($private) || !is_string($contents)
        || !str_contains($contents, $expected)
        || !str_contains($contents, 'IntranetPublicBoundary::enforce(__FILE__);')) {
        $fail[] = 'MISSING_PUBLIC_GATEWAY:' . $name;
    }
}
foreach (['general.js', 'general_v5.js'] as $name) {
    $path = $root . '/tools/dev-shell-migration/candidates-js/' . $name;
    $source = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($source)
        || !str_contains($source, '/ajax/menu.php?action=nav')
        || !str_contains($source, '/ajax/menu.php?action=user')
        || !str_contains($source, "window.sessionStorage.setItem('intra-dev-menu-expanded'")
        || str_contains($source, '/ajax/actualitzarDesplegableMenu.php')
        || preg_match('~(?:mostrarSideBar|consultaRolsEdicio|consultaRolsUsuari|consultaMenuLateralDesplegat)\.php~', $source)) {
        $fail[] = 'UNSAFE_MENU_CANDIDATE:' . $name;
    }
}
foreach (['general.js', 'general_v5.js'] as $name) {
    $browser = $root . '/public/js/' . $name;
    $source = is_file($browser) && !is_link($browser) ? file_get_contents($browser) : false;
    if (!is_string($source)
        || !str_contains($source, '/ajax/menu.php?action=nav')
        || str_contains($source, 'actualitzarDesplegableMenu.php')
        || preg_match('~(?:mostrarSideBar|consultaRolsEdicio|consultaRolsUsuari)\.php~', $source)) {
        $fail[] = 'UNSAFE_OR_MISSING_PUBLIC_MENU_JS:' . $name;
    }
}

$contextSource = file_get_contents($root . '/app/DevStudentAjaxReadContext.php');
$menuSource = file_get_contents($root . '/app/ajax/menu.php');
if (!is_string($contextSource) || !is_string($menuSource)
    || !str_contains($contextSource, "'intranet-dev.prisma.cat'")
    || !str_contains($menuSource, "'intranet-dev.prisma.cat'")
    || str_contains($contextSource, 'intranet-pre.prisma.cat')
    || str_contains($menuSource, 'intranet-pre.prisma.cat')
    || str_contains($contextSource, '/intranet-dev/')
    || str_contains($menuSource, '/intranet-dev/')) {
    $fail[] = 'DEDICATED_VHOST_ROOT_CONTRACT_VIOLATED';
}

foreach ([
    'alumnes-mostrar-alumne-economica-sif.js' => 'sifSituacioEconomica.php',
    'alumnes-mostrar-alumne-uc111.js' => 'mostrarPromocioDocentNovell.php',
] as $name => $endpoint) {
    $file = $root . '/public/js/' . $name;
    $source = is_file($file) && !is_link($file) ? file_get_contents($file) : false;
    if (!is_string($source) || !str_contains($source, $endpoint)
        || str_contains($source, '/intranet-dev/')
        || str_contains($source, 'https://intranet.prisma.cat')
        || ($name === 'alumnes-mostrar-alumne-economica-sif.js'
            && !str_contains($source, "'X-CSRF-Token'"))) {
        $fail[] = 'UNSAFE_OR_MISSING_STUDENT_READ_JS:' . $name;
    }
}

// comprovarSessio.php writes its own local $root when included.
// Controllers must retain a distinct intranet-root variable.
if (!is_string($contextSource) || !str_contains($contextSource, '$intranetRoot = dirname(__DIR__);')
    || !str_contains($menuSource, '$intranetRoot = dirname(__DIR__, 2);')
    || str_contains($contextSource, '$root = dirname(__DIR__);')
    || str_contains($menuSource, '$root = dirname(__DIR__, 2);')) {
    $fail[] = 'SESSION_BOOTSTRAP_ROOT_COLLISION';
}

$economicPath = $root . '/tools/dev-shell-migration/candidates-js/alumnes-mostrar-alumne-economica-sif.js';
$economicCode = is_file($economicPath) ? file_get_contents($economicPath) : false;
if (!is_string($economicCode) || !str_contains($economicCode, "'X-CSRF-Token'")) {
    $fail[] = 'MISSING_ECONOMICS_CSRF_HEADER';
}
if ($fail !== []) {
    fwrite(STDERR, "NO_GO_DEV_STUDENT_MENU_READ_ENDPOINTS\n" . implode("\n", $fail) . "\n");
    exit(2);
}
echo "PASS structural new menu and three guarded SIF student-read gateways; no runtime verification\n";
