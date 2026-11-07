<?php
declare(strict_types=1);
/**
 * Offline source contract: security remains in the private controller and the
 * panel uses the same INTRA-DEV portal shell, with scoped external assets.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$read = static function (string $relative) use ($root): string {
    $file = $root . '/' . $relative;
    if (!is_file($file) || is_link($file)) {
        throw new RuntimeException('MISSING_OR_SYMLINK ' . $relative);
    }
    return (string) file_get_contents($file);
};
$access = $read('app/IntranetDevAccess.php');
$home = $read('app/IntranetDevHome.php');
$manager = $read('app/pages/gestionar-accessos.php');
$css = $read('public/css/gestionar-accessos.css');
$js = $read('public/js/gestionar-accessos.js');
$checks = [
    'same INTRA portal document' => str_contains($access, 'renderAccessManagerPortal')
        && str_contains($access, 'self::page($body, true, true)'),
    'same sidebar and heading' => str_contains($home, "self::tree(\$sections)")
        && str_contains($home, 'class="page-heading"')
        && str_contains($home, '?string $accessManagerContent = null'),
    'protected page override' => str_contains($home, 'if (!$showProtectedMenu || count($protected) !== 1)'),
    'private controller still checks session and ACL' =>
        str_contains($manager, "dirname(__DIR__) . '/inc/comprovarSessio.php'")
        && str_contains($manager, 'IntranetAccessManagerPolicy::allowed(')
        && str_contains($manager, 'assertCanView($user, $aclRoute)'),
    'writer still gated' => str_contains($manager, 'if (!$writeEnabled) {')
        && str_contains($manager, '$passwordResetEnabled = $writeEnabled'),
    'audit still in same transaction' => str_contains($manager, '$db->begin_transaction();')
        && str_contains($manager, 'INSERT INTO access_manager_audit')
        && str_contains($manager, '$db->commit();'),
    'output inside shared shell' => str_contains($manager, "ob_start();")
        && str_contains($manager, 'IntranetDevHome::render(')
        && str_contains($manager, 'IntranetDevAccess::renderAccessManagerPortal($portalHtml)'),
    'source no standalone HTML/style/script' => !str_contains($manager, '<!doctype html>')
        && !str_contains($manager, '<style')
        && !str_contains($manager, '<script'),
    '3 self-contained forms and CSRF' => substr_count($manager, '<form method="post"') === 3
        && substr_count($manager, 'accessManagerEsc($csrf)') >= 3,
    'read-only buttons' => substr_count($manager, 'disabled') >= 3,
    'external page assets' => str_contains($access, '/css/gestionar-accessos.css?v=')
        && str_contains($access, '/js/gestionar-accessos.js?v='),
    'same-origin CSP' => str_contains($access, "script-src 'self'; form-action 'self'"),
    'scoped UI styles' => str_contains($css, '#content-page .prisma-access-manager .card')
        && str_contains($css, '#content-page .prisma-access-manager .permissions-grid'),
    'scoped JS' => str_contains($js, "document.getElementById('gestionar-accessos')")
        && str_contains($js, "input[name=\"roles[]\"]"),
    'legacy profile shortcut retained' => str_contains($home, 'class="profile-link" href="/perfil/mostra-perfil/"'),
];
$fail = [];
foreach ($checks as $label => $ok) {
    if (!$ok) $fail[] = $label;
}
echo json_encode(['suite'=>'INTRA_DEV_ACCESS_MANAGER_SHARED_SHELL',
    'assertions'=>count($checks), 'passed'=>count($checks)-count($fail),
    'failures'=>$fail, 'http_verified'=>false],
    JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT), "\n";
exit($fail === [] ? 0 : 2);
