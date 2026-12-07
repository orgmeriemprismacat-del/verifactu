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
$originalForms = $read('public/css/forms.min.css');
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
        && str_contains($manager, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)'),
    'writer still gated' => str_contains($manager, 'if (!$writeEnabled) {')
        && str_contains($manager, '$passwordResetEnabled = $writeEnabled'),
    'read screen is authorized by real ACL, not an extra toggle' =>
        str_contains($manager, "if (getenv('SIF_ENV') !== 'development')")
        && !str_contains($manager, "|| getenv('INTRANET_ACCESS_MANAGER_ENABLED') !== '1'")
        && str_contains($manager, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)'),
    'database writer and POST both require double opt in' =>
        str_contains($manager, 'function accessManagerWriteEnabled(): bool')
        && substr_count($manager, 'accessManagerWriteEnabled()') === 3
        && str_contains($manager, "getenv('INTRANET_ACCESS_MANAGER_ENABLED') === '1'")
        && str_contains($manager, "getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1'"),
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
    'original forms CSS enabled only for manager' =>
        str_contains($access, "/css/forms.min.css?v=")
        && str_contains($access, 'managerFormsVersion')
        && str_contains($originalForms, '.apartat .form-group')
        && str_contains($originalForms, '.form-control'),
    'original card layout reused' => substr_count($manager, 'card card-blau mt-5') === 1
        && str_contains($manager, 'titol-apartat')
        && str_contains($manager, 'apartat d-flex flex-column')
        && str_contains($manager, 'border-bottom card-header'),
    'original form group/input markup' =>
        str_contains($manager, 'form-group field-wrap position-relative mb-0 p-1 w-100')
        && str_contains($manager, 'class="form-control"')
        && str_contains($manager, 'label lightBlue manager-option'),
    'original Prisma button style' => str_contains($manager, 'boto-blau px-4 py-2')
        && !str_contains($manager, 'save-button'),
    'native form identifiers retained' => str_contains($manager, 'id="target" name="target"')
        && str_contains($manager, 'id="role_id" name="role_id"')
        && str_contains($manager, 'id="apartat_id" name="apartat_id"')
        && str_contains($manager, 'id="reset_target" name="target"')
        && str_contains($manager, 'name="roles[]"')
        && str_contains($manager, 'name="allow_read"')
        && str_contains($manager, 'name="allow_edit"')
        && str_contains($manager, 'name="allow_send"'),
    'scoped support CSS does not replace shared card styling' =>
        str_contains($css, '#content-page .prisma-access-manager .manager-section')
        && str_contains($css, '#content-page .prisma-access-manager label.manager-option')
        && !str_contains($css, '.card-header {'),
    'legacy monolith not loaded inside protected manager' =>
        !str_contains($manager, "require_once 'Intranet.php'")
        && !str_contains($manager, "require_once 'IntranetProva.php'"),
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
