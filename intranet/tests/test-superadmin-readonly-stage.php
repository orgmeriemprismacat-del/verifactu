<?php
declare(strict_types=1);

/**
 * Read-only activation contract; no DB access, no secrets, no HTTP.
 * Run: php intranet/tests/test-superadmin-readonly-stage.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$load = static function (string $file) use ($root): string {
    $path = $root . '/' . $file;
    if (!is_file($path) || is_link($path)) throw new RuntimeException('SOURCE_MISSING:' . $file);
    $source = file_get_contents($path);
    if (!is_string($source)) throw new RuntimeException('SOURCE_UNREADABLE:' . $file);
    return $source;
};
$fail = [];
$check = static function (string $id, bool $ok) use (&$fail): void {
    if (!$ok) $fail[] = $id;
};
try {
    require_once $root . '/app/IntranetAccessManagerPolicy.php';
    $page = $load('app/pages/gestionar-accessos.php');
    $auth = $load('app/IntranetDevAccess.php');
    $gateway = $load('public/gestionar-accessos.php');
    $home = $load('app/IntranetDevHome.php');
    $policy = $load('app/IntranetAccessManagerPolicy.php');

    $readStart = strpos($page, 'if (!$writeEnabled) {');
    $writerStart = strpos($page, '} else {', $readStart === false ? 0 : $readStart);
    $writerEnd = strpos($page, '$scopePath =', $writerStart === false ? 0 : $writerStart);
    $readSource = $readStart !== false && $writerStart !== false
        ? substr($page, $readStart, $writerStart - $readStart) : '';
    $writerSource = $writerStart !== false && $writerEnd !== false
        ? substr($page, $writerStart, $writerEnd - $writerStart) : '';

    $check('READER_USES_EXISTING_INTRA_DEV_IDENTITY', str_contains($readSource, 'new ConnexioIntranet()')
        && str_contains($readSource, 'connectarBD()'));
    $check('READER_HAS_SESSION_READ_ONLY', str_contains($readSource, 'SET SESSION TRANSACTION READ ONLY'));
    $check('READER_CONFIRMS_SESSION_READ_ONLY', str_contains($readSource, 'SELECT @@SESSION.transaction_read_only'));
    $check('NO_WRITER_SECRETS_IN_READER', !str_contains($readSource, 'INTRANET_ACCESS_MANAGER_DB_'));
    $check('WRITER_SEPARATE_CREDENTIALS', str_contains($writerSource, 'INTRANET_ACCESS_MANAGER_DB_DSN')
        && str_contains($writerSource, 'INTRANET_ACCESS_MANAGER_DB_USER')
        && str_contains($writerSource, 'INTRANET_ACCESS_MANAGER_DB_PASSWORD'));
    $check('ROLE_CHECK_BEFORE_DB', strpos($page, 'IntranetAccessManagerPolicy::isOwner($actor)')
        < strpos($page, '$db = accessManagerDb($writeEnabled);'));
    $check('WRITE_MODE_EXPLICIT', str_contains($page, "\$writeEnabled = getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1';"));
    $check('WRITER_SELECTED_BY_FLAG', str_contains($page, '$db = accessManagerDb($writeEnabled);'));
    $check('PASSWORD_RESET_REQUIRES_WRITE', str_contains($page, '$passwordResetEnabled = $writeEnabled')
        && str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED') === '1'"));
    $check('POST_FAILS_WHEN_READ_ONLY', str_contains($page, 'if (!$writeEnabled) {')
        && str_contains($page, 'accessManagerError(403);'));
    $check('PINNED_DB_IDENTITY', str_contains($page, 'SELECT DATABASE(), @@server_uuid')
        && str_contains($page, "['intra_dev', \$scope['server_uuid']]"));
    $check('SESSION_BOOTSTRAP_RETAINED', str_contains($page, "require dirname(__DIR__) . '/inc/comprovarSessio.php'"));
    $check('PROTECTED_ROUTE_GATE', str_contains($page, "assertCanView(\$user, '/gestionar-accessos.php')")
        && str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__);'));
    $check('MENU_IN_APP', str_contains($home, "'/gestionar-accessos.php'"));
    $check('TWO_EXPLICIT_OWNERS', str_contains($policy, "['77922662', 'meriem_developer']"));
    $check('OWNER_ROLE_78_DEV', IntranetAccessManagerPolicy::allowed(
        'meriem_developer', ['1', '8', '78'], 78)
        && IntranetAccessManagerPolicy::allowed(
            '77922662', ['6','7','70','71','77','0','78'], 78)
        && !IntranetAccessManagerPolicy::allowed('other', ['78'], 78));

    // READ access never performs DDL, writes, or password reset.
    $check('AUDIT_WRITER_ONLY', str_contains($page, 'INSERT INTO access_manager_audit')
        && str_contains($page, '$db->begin_transaction();')
        && str_contains($page, '$db->rollback();'));
    $check('DEV_ONLY', str_contains($page, "getenv('SIF_ENV') !== 'development'")
        && str_contains($page, "getenv('INTRANET_ACCESS_MANAGER_ENABLED') !== '1'"));
    $check('LOGIN_CREDENTIAL_GATE_UNCHANGED', str_contains($auth, 'self::intra($scope)')
        && str_contains($auth, "session_name('PRISMA_INTRA_DEV_SESSION')"));
    // Both the login and protected page must keep the isolated DEV session.
    $session = $load('app/inc/comprovarSessio.php');
    $check('DEV_HOST_ONLY_SESSION', str_contains($session, "session_name('PRISMA_INTRA_DEV_SESSION')"));
} catch (Throwable $error) {
    $fail[] = 'EXCEPTION:' . $error->getMessage();
}
echo json_encode([
    'test' => 'SUPERADMIN_READ_ONLY_STAGE',
    'status' => $fail === [] ? 'PASS_OFFLINE_SERVER_PENDING' : 'FAIL',
    'errors' => $fail,
    'http_verified' => false,
    'mysql_verified' => false,
    'safe_to_activate_writer' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($fail === [] ? 0 : 2);
