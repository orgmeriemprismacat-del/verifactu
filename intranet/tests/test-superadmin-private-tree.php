<?php
declare(strict_types=1);
/** Static gate for the one new ADMIN page in the post-#1554 tree. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$failed = [];
$read = static function(string $relative) use ($root, &$failed): string {
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path)) {
        $failed[] = 'MISSING_OR_SYMLINK:' . $relative;
        return '';
    }
    return (string) file_get_contents($path);
};
$gateway = $read('public/gestionar-accessos.php');
$page = $read('app/pages/gestionar-accessos.php');
$policy = $read('app/IntranetAccessManagerPolicy.php');
$home = $read('app/IntranetDevHome.php');
$route = $read('app/IntranetAccessManagerRoute.php');
$boundary = $read('app/IntranetPublicBoundary.php');
$rewrite = $read('public/.htaccess');
$profileCss = $read('public/css/perfil-info.css');
$auth = $read('app/IntranetDevAccess.php');
$config = $read('app/IntranetRuntimeEnvironment.php');
$loginScope = $read('app/IntranetDevAllowedAccount.php');
$read('database/migrations/2026_11_04_access_manager_dev.sql');
$read('database/migrations/2026_11_04_access_manager_acl_extension_dev.sql');
$read('database/diagnostics/2026_11_04_superadmin_preflight_readonly.sql');
$required = [
    'PUBLIC_FIXED_BOUNDARY' => str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__);'),
    'PUBLIC_PRIVATE_TARGET' => str_contains($gateway, "require \$intranetRoot . '/app/pages/gestionar-accessos.php';"),
    'PUBLIC_FAIL_CLOSED' => str_contains($gateway, 'is_link($privateFile)'),
    'SESSION_CANONICAL_BOOTSTRAP' => str_contains($page, "dirname(__DIR__) . '/inc/comprovarSessio.php'"),
    'SESSION_TIMEOUT' => str_contains($page, "dev_seen_at"),
    'SERVER_ROUTE_ACL' => str_contains($page, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)')
        && str_contains($page, 'IntranetAccessManagerRoute::databaseUrl($db)'),
    'SERVER_OWNER_ROLE' => str_contains($page, 'IntranetAccessManagerPolicy::allowed('),
    'ACTION_CSRF' => str_contains($page, "hash_equals(\$csrf, \$token)"),
    'ROLE_CATALOG' => str_contains($page, 'SELECT ID FROM rols WHERE UPPER(ROL) = ?'),
    'ONLY_TWO_OWNERS' => str_contains($policy, "['77922662', 'meriem_developer']"),
    'MENU_EXPLICIT_ROUTE' => str_contains($home, 'IntranetAccessManagerRoute::CANONICAL')
        && str_contains($home, 'IntranetAccessManagerRoute::isProtected'),
    'MENU_ROLE_EXCEPTION' => str_contains($home, 'IntranetAccessManagerPolicy::isOwner($username)'),
    'CLEAN_ROUTE_CANONICAL' => str_contains($route, "'/developer/gestionar-accessos/'")
        && str_contains($route, "'/superadministracio/gestionar-accessos/'"),
    'CLEAN_ROUTE_APACHE' => str_contains($rewrite, 'RewriteRule ^developer/gestionar-accessos/?$ gestionar-accessos.php [END,QSA]')
        && str_contains($rewrite, 'RewriteRule ^superadministracio/gestionar-accessos/?$ gestionar-accessos.php [END,QSA]'),
    'CLEAN_ROUTE_BOUNDARY' => str_contains($boundary, "case 'gestionar-accessos.php':")
        && str_contains($boundary, "'/developer/gestionar-accessos/'")
        && str_contains($boundary, "'/superadministracio/gestionar-accessos/'"),
    'CLEAN_ROUTE_GATEWAY_REDIRECT' => str_contains($gateway, "header('Location: /developer/gestionar-accessos/'"),
    'PROFILE_SUPERADMIN_COLOR' => str_contains($profileCss, '.prisma-profile-roles .rol-78'),
    'DEVELOPER_CHILD_MIGRATION' =>
        str_contains($read('database/migrations/2026_11_07_000006_access_manager_under_developer_dev.sql'),
            "ID_NIVELL_PARE = @developer_id")
        && str_contains($home, 'self::tree($sections)'),
    'READONLY_EXISTING_READER' => str_contains($page, 'new ConnexioIntranet()')
        && str_contains($page, 'SET SESSION TRANSACTION READ ONLY'),
    'DEV_LOGIN_PRIVATE_PIN' => str_contains($auth, 'IntranetDevAllowedAccount::expectedId('),
    'LEGACY_BOOTSTRAP_RETAINED' => str_contains($auth, "self::setup(\$scope)"),
    'SECOND_ACCOUNT_REQUIRES_PIN' => str_contains($loginScope, "'additional_admin_account'"),
    'STRING_ROLE_IDS' => str_contains($page, "array_map('strval', array_keys(\$allowedLabels))"),
    'LEGACY_ZERO_ROLE' => str_contains($page, "static fn(string \$role): bool => \$role !== ''"),
    'NO_ARBITRARY_USERNAME' => str_contains($loginScope, "'77922662'"),
    'PRIVATE_DB_CONFIG' => str_contains($config, "'INTRANET_ACCESS_MANAGER_DB_DSN'"),
    'PASSWORD_DEFAULT_OFF' => str_contains($page, "INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED"),
    'WRITE_GATED_DEFAULT_OFF' => str_contains($page, "INTRANET_ACCESS_MANAGER_WRITE_ENABLED")
        && str_contains($page, 'if (!$writeEnabled) {'),
    'PASSWORD_REQUIRES_WRITE' => str_contains($page, '$passwordResetEnabled = $writeEnabled'),
    'LEGACY_ACL_WIDTH_20' => str_contains($policy, 'strlen($result) > 20'),
    'LEGACY_USER_ROLES_WIDTH_50' => str_contains($page, 'strlen($updated) > 50'),
    'AUDIT_USERNAME_WIDTH_100' => str_contains($page, 'strlen($target) > 100'),
];
foreach ($required as $name => $ok) {
    if (!$ok) $failed[] = $name;
}
if (is_file($root . '/gestionar-accessos.php')
    || is_file($root . '/IntranetAccessManagerPolicy.php')) {
    $failed[] = 'DUPLICATE_PRIVATE_IMPLEMENTATION_AT_ROOT';
}
if ($failed !== []) {
    fwrite(STDERR, 'NO_GO_SUPERADMIN_PRIVATE_TREE ' . json_encode($failed) . "\n");
    exit(2);
}
echo "PASS SUPERADMIN public gateway -> private page, owner/role/session guard and DEV scope\n";
echo "NOT VERIFIED: DB state, deployed auth, private manifest, HTTPS, FTP, HTTP mutations\n";
