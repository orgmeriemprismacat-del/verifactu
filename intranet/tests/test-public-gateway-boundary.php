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
$ajaxIter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/ajax', FilesystemIterator::SKIP_DOTS));
foreach ($ajaxIter as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rel = substr($file->getPathname(), strlen($root . '/app') + 1);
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
    $code = preg_replace('/\s+/', ' ', $code);
    $code = preg_replace('/\s*=\s*/', ' = ', $code);
    $code = preg_replace('/\s*\.\s*(?=\x27\/)/', ' . ', $code);
    $code = str_replace('__DIR__,3', '__DIR__, 3', $code);
    $target = str_starts_with($relative, 'ajax/') ? 'app/' . $relative : 'app/pages/' . $relative;
    $fixed = str_contains($code, "require " . '$intranetRoot' . " . '/" . $target . "';");
    foreach (['$intranetRoot', '$root'] as $rootVar) foreach (['$privateFile', '$target', '$private', '$file'] as $targetVar) {
        $fixed = $fixed || (str_contains($code, $targetVar . ' = ' . $rootVar . " . '/" . $target . "';") && str_contains($code, 'require ' . $targetVar . ';'));
    }
    $blocked = in_array($relative, ['ajax/cursos/insertComunicate_AulesObertes.php', 'ajax/cursos/insertComunicate_Tancament.php', 'ajax/cursos/insertComunicate_ServeiAtencio.php', 'ajax/cursos/insertComunicate_PuntComencar.php', 'ajax/cursos/insertComunicate_Certificat.php', 'ajax/cursos/insertComunicate_OberturaAules.php', 'ajax/cursos/insertComunicate_IA.php', 'ajax/alumnes/sendMsgAvisCertificat.php'], true) && str_contains($code, 'http_response_code(503)') && !preg_match('/\brequire\s+(?!_once)/', $code);
    $redirect = $relative === 'notificacions.php' && str_contains($code, "header('Location: /notificacions/', true, 308)");
    $check($fixed || $blocked || $redirect,
        'gateway fixed target: ' . $relative);
    $parts = explode('/', $relative);
    $expectedParents = count($parts);
    $rootExpr = $expectedParents === 1 ? 'dirname(__DIR__)' : "dirname(__DIR__, " . $expectedParents . ")";
    $check(str_contains($code, $rootExpr),
        'gateway root depth: ' . $relative);
    $check(!str_contains($code, '$_GET') && !str_contains($code, '$_POST')
        && !str_contains($code, 'eval(') && !str_contains($code, 'include $_'),
        'gateway cannot dispatch arbitrary user input: ' . $relative);
}
foreach (['css/general.min.css', 'css/variables.css', 'js/alumnes-factura.js', 'img/sidebar.jpg'] as $asset) {
    $check(is_file($public . '/' . $asset), 'public asset exists: ' . $asset);
}
foreach (['css', 'js', 'ajax'] as $legacyAssetDirectory) {
    $check(!is_dir($root . '/' . $legacyAssetDirectory), 'legacy asset directory removed: ' . $legacyAssetDirectory);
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
echo 'PUBLIC GATEWAY STATIC: ' . $pass . ' PASS / ' . count($fail) . " FAIL\n";
foreach ($fail as $f) fwrite(STDERR, 'FAIL ' . $f . "\n");
exit($fail === [] ? 0 : 1);
