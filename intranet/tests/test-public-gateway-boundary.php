<?php
declare(strict_types=1);
/**
 * Read-only migration gate. No HTTP, DB, FTP or credentials.
 * Execute: php intranet/tests/test-public-gateway-boundary.php
 */
$root = dirname(__DIR__);
$public = $root . '/public';
$fail = [];
$pass = 0;
$check = static function (bool $ok, string $name) use (&$fail, &$pass): void {
    if ($ok) { ++$pass; } else { $fail[] = $name; }
};
$expected = [];
$ajaxIter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/ajax', FilesystemIterator::SKIP_DOTS));
foreach ($ajaxIter as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rel = substr($file->getPathname(), strlen($root) + 1);
    $expected[] = $rel;
}
foreach (glob($root . '/*.php') ?: [] as $file) {
    $base = basename($file);
    if (preg_match('/^[a-z][A-Za-z0-9-]*\\.php$/D', $base) && !str_starts_with($base, 'preflight-')) {
        $expected[] = $base;
    }
}
foreach ($expected as $relative) {
    $gateway = $public . '/' . $relative;
    $code = is_file($gateway) ? file_get_contents($gateway) : false;
    $check(is_string($code), 'gateway exists: ' . $relative);
    if (!is_string($code)) continue;
    $check(str_contains($code, "require " . '$intranetRoot' . " . '/" . $relative . "';"),
        'gateway fixed target: ' . $relative);
    $parts = explode('/', $relative);
    $expectedParents = count($parts);
    // PHP allows dirname(__DIR__) for one level, or dirname(__DIR__, N).
    // Page gateways use the first form; nested AJAX gateways use the second.
    $expectedRootExpression = $expectedParents === 1
        ? 'dirname(__DIR__)'
        : 'dirname(__DIR__, ' . $expectedParents . ')';
    $check(str_contains($code, $expectedRootExpression),
        'gateway root depth: ' . $relative);
    $check(!str_contains($code, '$_GET') && !str_contains($code, '$_POST')
        && !str_contains($code, 'eval(') && !str_contains($code, 'include $_'),
        'gateway cannot dispatch arbitrary user input: ' . $relative);
}
foreach (['css/general.min.css', 'css/variables.css', 'img/sidebar.jpg'] as $asset) {
    $check(is_file($public . '/' . $asset), 'public asset exists: ' . $asset);
    $check(is_file($root . '/' . $asset) && is_file($public . '/' . $asset)
        && hash_file('sha256', $root . '/' . $asset) === hash_file('sha256', $public . '/' . $asset),
        'asset identical to source: ' . $asset);
}
foreach (['inc/comprovarSessio.php', 'inc/missatgesError.php', 'ConnexioIntranet.php', 'Intranet.php'] as $private) {
    $check(!is_file($public . '/' . $private), 'private PHP not copied to DocumentRoot: ' . $private);
}
if (is_file($public . '/index.php')) {
    $bootstrap = file_get_contents($public . '/index.php');
    $check(is_string($bootstrap) && str_contains($bootstrap, "dirname(__DIR__) . '/app/IntranetDevAccess.php'"),
        'public login delegates to private app');
} else {
    $check(true, 'login kept as NO-GO until full DEV shell import');
}
// Remove reliance on a gateway chdir() for the three legacy page session includes.
foreach (['alumnes-genera-factura-abans-pagar.php', 'alumnes-mostrar-alumne.php', 'sif-verifactu.php'] as $page) {
    $source = file_get_contents($root . '/' . $page);
    $check(is_string($source)
        && str_contains($source, "require __DIR__ . '/inc/comprovarSessio.php';")
        && !str_contains($source, 'include("inc/comprovarSessio.php")'),
        'private session include anchored: ' . $page);
}
$uc023Bridge = file_get_contents($root . '/Uc023PassarPagamentsPageIntegration.php');
$uc023Canonical = $root . '/app/Uc023PassarPagamentsPageIntegration.php';
$uc023Source = is_file($uc023Canonical) ? file_get_contents($uc023Canonical) : false;
$check(is_string($uc023Bridge)
    && str_contains($uc023Bridge, "require_once __DIR__ . '/app/Uc023PassarPagamentsPageIntegration.php';")
    && is_string($uc023Source), 'UC023 canonical implementation lives in app');
$check(is_string($uc023Source)
    && str_contains($uc023Source, "realpath(dirname(__DIR__) . '/templates')")
    && str_contains($uc023Source, '$templateRoot !== $root')
    && is_file($root . '/templates/inscripcions/pagaments/uc023-passar-pagaments-form.fragment.html')
    && !is_dir($public . '/templates'), 'UC023 template remains private');

// All canonical browser JS files must call /ajax from the DocumentRoot,
// never resolve AJAX relative to the current page's URL.
$relativeAjaxLiterals = ["'ajax/", '"ajax/', "`ajax/", "'./ajax/", '"./ajax/', "`./ajax/"];
foreach (glob($public . '/js/*.js') ?: [] as $script) {
    $source = file_get_contents($script);
    $relative = [];
    foreach ($relativeAjaxLiterals as $literal) {
        if (is_string($source) && str_contains($source, $literal)) {
            $relative[] = $literal;
        }
    }
    $check(is_string($source) && $relative === [],
        'AJAX URL rooted to /ajax in public JS: ' . basename($script));
}
// Transitional duplicate JS remains byte-for-byte in sync until old js/ is removed.
foreach ([
    'facturacio-relacions.js', 'sif-verifactu.js', 'uc019-secretaria.js',
    'uc020b-price-projection.js', 'uc075-registre-anullacio.js',
    'uc090-autoritzar-pagador.js', 'uc090-correccio-fiscal.js',
    'uc090-liquidacio-devolucio.js', 'uc090-liquidacio-saldo.js', 'uc116-secretaria.js',
] as $scriptName) {
    $legacy = $root . '/js/' . $scriptName;
    $canonical = $public . '/js/' . $scriptName;
    $check(is_file($legacy) && is_file($canonical)
        && hash_file('sha256', $legacy) === hash_file('sha256', $canonical),
        'temporary legacy JS mirrors public JS: ' . $scriptName);
}

echo 'PUBLIC GATEWAY STATIC: ' . $pass . ' PASS / ' . count($fail) . " FAIL\n";
foreach ($fail as $f) fwrite(STDERR, 'FAIL ' . $f . "\n");
exit($fail === [] ? 0 : 1);
