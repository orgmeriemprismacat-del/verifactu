<?php
declare(strict_types=1);

/**
 * Offline unit/structure gate for the transitional root-to-app class bridges.
 * Never contacts DB, SIF, HTTP, or the INTRANET-DEV server.
 */
$root = dirname(__DIR__);
$failed = [];
$passed = 0;
$check = static function (bool $condition, string $label) use (&$failed, &$passed): void {
    if ($condition) { ++$passed; } else { $failed[] = $label; }
};

$names = [
    'ConnexioIntranet', 'ConnexioWeb', 'IntranetIdentityEnvironment',
    'InvoiceReadDatabaseConnection', 'LegacyInvoiceReadAuthorization',
    'Text', 'Usuari',
];
foreach ($names as $name) {
    $file = $name . '.php';
    $bridge = file_get_contents($root . '/' . $file);
    $target = $root . '/app/' . $file;
    $check(is_string($bridge) && str_contains($bridge, "require_once __DIR__ . '/app/" . $file . "';"),
        'root forwards to app: ' . $file);
    $check(is_file($target), 'canonical exists: ' . $file);
    require $root . '/' . $file;
    require_once $target;
    $reflection = new ReflectionClass($name);
    $check(realpath((string) $reflection->getFileName()) === realpath($target),
        'only app declares class: ' . $name);
}

$sessionBridge = file_get_contents($root . '/inc/comprovarSessio.php');
$check(is_string($sessionBridge) && str_contains($sessionBridge,
    "require __DIR__ . '/../app/inc/comprovarSessio.php';")
    && preg_match('/^\s*require_once\b/m', $sessionBridge) === 0,
    'session bridge always revalidates');

$temp = sys_get_temp_dir() . '/intra-private-bridge-' . bin2hex(random_bytes(8));
if (!mkdir($temp . '/app/inc', 0700, true) || !mkdir($temp . '/inc', 0700, true)) {
    throw new RuntimeException('Cannot create private bridge fixture');
}
try {
    if (!copy($root . '/inc/comprovarSessio.php', $temp . '/inc/comprovarSessio.php')) {
        throw new RuntimeException('Cannot copy session bridge fixture');
    }
    file_put_contents($temp . '/app/inc/comprovarSessio.php',
        '<?php $GLOBALS["intra_private_bridge_runs"] = ($GLOBALS["intra_private_bridge_runs"] ?? 0) + 1;');
    $GLOBALS['intra_private_bridge_runs'] = 0;
    require $temp . '/inc/comprovarSessio.php';
    require $temp . '/inc/comprovarSessio.php';
    $check($GLOBALS['intra_private_bridge_runs'] === 2, 'session script is run for every require');
} finally {
    unset($GLOBALS['intra_private_bridge_runs']);
    unlink($temp . '/app/inc/comprovarSessio.php');
    unlink($temp . '/inc/comprovarSessio.php');
    rmdir($temp . '/app/inc');
    rmdir($temp . '/app');
    rmdir($temp . '/inc');
    rmdir($temp);
}

$identitySource = file_get_contents($root . '/app/IntranetIdentityEnvironment.php');
$check(is_string($identitySource)
    && str_contains($identitySource, "'inc/comprovarSessio.php',")
    && str_contains($identitySource, "'../inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB'")
    && str_contains($identitySource, "'../LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB'")
    && str_contains($identitySource, "'../SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'"),
    'SHA pins cover canonical and existing legacy session contexts');
$check(preg_match('/^[0-9a-f]{64}$/D', IntranetIdentityEnvironment::sourceDigest()) === 1,
    'identity digest resolves all canonical sources');
$check(str_contains((string) file_get_contents($root . '/app/Usuari.php'), 'RBAC_LEGACY_ACL_CALLER_NOT_ADAPTED')
    && str_contains((string) file_get_contents($root . '/app/LegacyInvoiceReadAuthorization.php'), 'assertUsernameRoute'),
    'app RBAC behavior preserved');
$check(str_contains((string) file_get_contents($root . '/app/Text.php'),
    "require_once __DIR__ . '/ConnexioWeb.php';"), 'Text uses private absolute class path');

foreach ($failed as $item) fwrite(STDERR, "FAIL: " . $item . "\n");
echo sprintf("INTRANET private class reconciliation: %d PASS / %d FAIL\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
