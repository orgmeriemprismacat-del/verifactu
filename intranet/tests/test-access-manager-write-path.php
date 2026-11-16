<?php
declare(strict_types=1);
/** Static security regression: no DB, login, secrets, HTTP nor writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$page = @file_get_contents($root . '/app/pages/gestionar-accessos.php');
$policy = @file_get_contents($root . '/app/IntranetAccessManagerPolicy.php');
$runtime = @file_get_contents($root . '/app/IntranetRuntimeEnvironment.php');
if (!is_string($page) || !is_string($policy) || !is_string($runtime)) {
    fwrite(STDERR, "MISSING_ACCESS_MANAGER_DEPENDENCY\n"); exit(2);
}
$checks = [
    'GET NEVER SELECTS WRITER' => str_contains($page, "=== 'POST' && accessManagerWriteEnabled()"),
    'GET SQL READ ONLY' => str_contains($page, 'SET SESSION TRANSACTION READ ONLY'),
    'PRIVATE WRITER SETTINGS' => str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_DB_DSN')")
        && str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_DB_USER')")
        && str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_DB_PASSWORD')"),
    'WRITER IS intra_dev' => str_contains($page, 'dbname=intra_dev;charset=utf8mb4')
        && str_contains($page, "SELECT DATABASE(), @@server_uuid"),
    'DOUBLE OPT IN' => str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_ENABLED') === '1'")
        && str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1'"),
    'BUTTONS REQUIRE WRITER SETTINGS' => str_contains($page,
        '$writeEnabled = accessManagerWriteEnabled() && accessManagerWriterSettings() !== null;'),
    'REAL ROLE CATALOG' => str_contains($page, 'SELECT ID, ROL FROM rols ORDER BY ID'),
    'ALL USERS FROM DB' => str_contains($page,
        'SELECT USUARI, ROLS FROM usuaris ORDER BY USUARI')
        && !str_contains($page, 'ORDER BY USUARI LIMIT 200'),
    'OWNER SUPERADMIN AND ACL' => str_contains($page, 'IntranetAccessManagerPolicy::isOwner($actor)')
        && str_contains($page, 'IntranetAccessManagerPolicy::allowed(')
        && str_contains($page, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)'),
    'POST CSRF' => str_contains($page, 'hash_equals($csrf, $token)'),
    'ATOMIC UPDATES AND AUDIT' => str_contains($page, '$db->begin_transaction();')
        && str_contains($page, 'INSERT INTO access_manager_audit')
        && str_contains($page, '$db->commit();') && str_contains($page, '$db->rollback();'),
    'ALL THREE ACTIONS' => str_contains($page, "'apartat_permissions'")
        && str_contains($page, "if (\$action === 'roles')")
        && str_contains($page, "if (!\$passwordResetEnabled)"),
    'RESET FLAG SEPARATE' => str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED') === '1'"),
    'TECHNICAL ACCOUNTS PROTECTED' => str_contains($policy, "['77922662', 'meriem_developer']"),
    'PRIVATE RUNTIME ALLOWLIST' => str_contains($runtime, "'INTRANET_ACCESS_MANAGER_DB_DSN'"),
    'REDACTED ERROR PHASE' => str_contains($page, 'INTRA_ACCESS_MANAGER_DB_FAILED stage=')
        && str_contains($page, 'INTRA_ACCESS_MANAGER_ACTION_FAILED stage=')
        && !str_contains($page, 'error_log($exception->getMessage())'),
];
$fail = array_keys(array_filter($checks, static fn (bool $pass): bool => !$pass));
echo json_encode(['suite'=>'INTRA_ACCESS_MANAGER_WRITE_PATH',
    'assertions'=>count($checks),'passed'=>count($checks)-count($fail),
    'failures'=>$fail,'mysql_http_ftp_verified'=>false],
    JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), "\n";
exit($fail === [] ? 0 : 2);
