<?php
declare(strict_types=1);
/** Static bridge audit; does not simulate HTTP, session, database or CSRF. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$actions = [
    'mostrarSideBar.php'=>'shell',
    'mostrarSideBarUser.php'=>'user',
    'actualitzarDesplegableMenu.php'=>'save_state',
    'mostrarSideBarMenu.php'=>'nav',
    'mostrarSideBarMenu_v5.php'=>'nav',
    'consultaMenuLateralDesplegat.php'=>'state',
    'consultaRolsEdicio.php'=>'roles_edit',
    'consultaRolsUsuari.php'=>'roles_user',
];
$problems = [];
foreach ($actions as $name => $action) {
    $public = $root . '/public/ajax/' . $name;
    $private = $root . '/app/ajax/' . $name;
    if (!is_file($public) || !is_file($private) || is_link($public) || is_link($private)) {
        $problems[] = 'MISSING:' . $name; continue;
    }
    $gateway = file_get_contents($public);
    $bridge = file_get_contents($private);
    if (!is_string($gateway) || !str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__)')
        || !str_contains($gateway, "'/app/ajax/" . $name . "'")) $problems[] = 'PUBLIC:' . $name;
    if (!is_string($bridge) || !str_contains($bridge, "'". $action . "'")
        || !str_contains($bridge, "require __DIR__ . '/menu.php';")) $problems[] = 'PRIVATE:' . $name;
}
$v5 = file_get_contents($root . '/app/ajax/mostrarSideBarMenu_v5.php');
if (!is_string($v5) || !str_contains($v5, "\$_GET['variant'] = 'v5'")) {
    $problems[] = 'V5_VARIANT';
}
$controller = file_get_contents($root . '/app/ajax/menu.php');
$writer = file_get_contents($root . '/app/IntranetMenuPreferenceWriter.php');
if (!is_string($controller) || !str_contains($controller, 'INTRA_LEGACY_MENU_WRITE_ENABLED')
    || !str_contains($controller, 'hash_equals($storedToken, $suppliedToken)')
    || !str_contains($controller, "if (\$action === 'save_state')")) $problems[] = 'WRITE_GUARDS';
if (!is_string($writer) || !str_contains($writer, 'UPDATE usuaris SET MENU_EXT = ? WHERE USUARI = ? AND PASSWORD = ?'))
    $problems[] = 'SELF_ONLY_SQL';
echo json_encode([
    'audit' => 'INTRA_DEV_MENU_LEGACY_COMPAT_STATIC_V1',
    'status' => $problems === [] ? 'STATIC_PASS_HTTP_AND_CSRF_PENDING' : 'NO_GO',
    'problems' => $problems,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($problems === [] ? 0 : 2);
