<?php
declare(strict_types=1);
/** Policy regression without any DB, HTTP session, password or writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root . '/app/IntranetAccessManagerPolicy.php';
$page = (string)file_get_contents($root . '/app/pages/gestionar-accessos.php');
$menu = (string)file_get_contents($root . '/app/IntranetDevHome.php');
$checks = [
    'owner and SUPERADMIN string' => IntranetAccessManagerPolicy::allowed('meriem_developer', ['78'], 78),
    'owner and SUPERADMIN integer' => IntranetAccessManagerPolicy::allowed('meriem_developer', [78], 78),
    'second owner' => IntranetAccessManagerPolicy::allowed('77922662', ['1', '78'], 78),
    'unknown user denied' => !IntranetAccessManagerPolicy::allowed('unapproved', ['78'], 78),
    'non-SUPERADMIN denied' => !IntranetAccessManagerPolicy::allowed('meriem_developer', ['1'], 78),
    'protected ACL allows 78' => IntranetAccessManagerPolicy::hasProtectedRead('78', 78),
    'protected ACL can retain other roles' => IntranetAccessManagerPolicy::hasProtectedRead('1|78', 78),
    'no 78 means denial' => !IntranetAccessManagerPolicy::hasProtectedRead('1|2', 78),
    'blank denied' => !IntranetAccessManagerPolicy::hasProtectedRead('', 78),
    'malformed denied' => !IntranetAccessManagerPolicy::hasProtectedRead('1||78', 78),
    'padded role denied' => !IntranetAccessManagerPolicy::hasProtectedRead('078', 78),
    'page reuses verified database' => str_contains($page, 'IntranetAccessManagerRoute::databaseUrl($db)')
        && str_contains($page, 'SELECT ROLS_VISUALITZAR FROM apartats WHERE URL = ? LIMIT 2')
        && !str_contains($page, 'LegacyInvoiceReadAuthorization::assertCanView('),
    'page requires role ACL' => str_contains($page, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)'),
    'menu uses same owner/role policy' => str_contains($menu, 'IntranetAccessManagerPolicy::allowed(')
        && !str_contains($menu, 'in_array((string)$adminRole'),
    'errors remain private and coded' => str_contains($page, 'INTRA_ACCESS_MANAGER_PROTECTED_ACL_DENIED')
        && str_contains($page, 'INTRA_ACCESS_MANAGER_SUPERADMIN_ROLE_DENIED')
        && str_contains($page, 'INTRA_ACCESS_MANAGER_SHELL_FAILED reason='),
    'POST auth/CSRF/audit preserved' => str_contains($page, 'hash_equals($csrf, $token)')
        && str_contains($page, 'INSERT INTO access_manager_audit')
        && str_contains($page, 'INTRANET_ACCESS_MANAGER_WRITE_ENABLED'),
];
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode(['suite' => 'INTRA_ACCESS_MANAGER_PROTECTED_READ',
    'total' => count($checks), 'passed' => count($checks) - count($failed),
    'failed' => $failed, 'http_verified' => false, 'database_verified' => false],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($failed === [] ? 0 : 2);
