<?php
declare(strict_types=1);

/**
 * UC-023 pure staging guard regression. No INTRANET session, network, SQL,
 * fiscal issue, payment execution or release-flag activation.
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$root = dirname(__DIR__);
require_once $root . '/Uc023PassarPagamentsPageIntegration.php';

$prior = getenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED');
putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED=0');
try {
    if (Uc023PassarPagamentsPageIntegration::render() !== '') {
        throw new RuntimeException('UC023 must be absent with its independent flag OFF');
    }
} finally {
    $prior === false
        ? putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED')
        : putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED=' . $prior);
}
$read = static function (string $file) use ($root): string {
    $absolute = $root . '/' . $file;
    if (!is_file($absolute) || is_link($absolute)) {
        throw new RuntimeException('Unsafe or missing UC023 source: ' . $file);
    }
    return (string) file_get_contents($absolute);
};
$page = $read('app/pages/alumnes-pagaments.php');
$integration = $read('app/Uc023PassarPagamentsPageIntegration.php');
$bridge = $read('Uc023PassarPagamentsPageIntegration.php');
$js = $read('public/js/uc023-passar-pagaments-page-mount.js');
$fragment = $read('templates/inscripcions/pagaments/uc023-passar-pagaments-form.fragment.html');
$at503 = strpos($page, 'http_response_code(503);');
$atReturn = preg_match("~return;\\s+require_once~", $page, $match, PREG_OFFSET_CAPTURE) ? $match[0][1] : false;
$atGate = strpos($page, 'Uc023PassarPagamentsPageIntegration::render()');
$cases = [
    'Page is still 503 before any integration load' =>
        $at503 !== false && $atReturn !== false && $atGate !== false
        && $at503 < $atReturn && $atReturn < $atGate,
    'Editing ACL revalidated independently' =>
        str_contains($integration, 'Uc002PaymentAccess::open(true)')
        && str_contains($integration, "SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED")
        && str_contains($integration, "['development', 'test', 'preproduction']"),
    'Template remains in private templates/ and resolves without cwd' =>
        str_contains($integration, "realpath(\$file)")
        && str_contains($integration, '|| is_link($file)')
        && str_contains($integration, "realpath(dirname(__DIR__) . '/templates')")
        && str_contains($integration, '$templateRoot !== $root'),
    'Class has only one canonical app definition' =>
        str_contains($bridge, "require_once __DIR__ . '/app/Uc023PassarPagamentsPageIntegration.php';")
        && str_contains($page, "require_once dirname(__DIR__, 2) . '/app/Uc023PassarPagamentsPageIntegration.php';"),
    'Feature-gated scripts never alter main payment JS' =>
        str_contains($page, "<?php if (\$uc023Panel !== ''): ?>")
        && str_contains($page, '/js/passar-pagaments-uc023-form.js')
        && str_contains($page, '/js/uc023-passar-pagaments-page-mount.js'),
    'Only local form-mount, no submission interface' =>
        str_contains($js, 'form.mount(host, function')
        && !preg_match('/\\b(?:fetch|XMLHttpRequest|sendBeacon|submit)\\s*\\(/', $js),
    'Three origins, independent bank and fiscal confirmations' =>
        str_contains($fragment, 'value="TPV"')
        && str_contains($fragment, 'value="BBVA"')
        && str_contains($fragment, 'value="CAIXA"')
        && str_contains($fragment, 'data-uc023-bank-review')
        && str_contains($fragment, 'data-uc023-fiscal-confirmation'),
];
$passed = 0;
foreach ($cases as $label => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL " . $label . "\n");
        exit(1);
    }
    $passed++;
}
echo "UC023 page composition staging: {$passed}/" . count($cases)
    . " static/pure checks PASS; HTTP/MySQL/SMTP NOT TESTED\n";
