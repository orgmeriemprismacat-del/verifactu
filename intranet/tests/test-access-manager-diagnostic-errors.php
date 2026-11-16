<?php
declare(strict_types=1);

// Offline regression of the access-manager error view and secure fail-closed contract.
// No hosting, session, database, credentials, POST or writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root . '/app/IntranetErrorPage.php';
$manager = @file_get_contents($root . '/app/pages/gestionar-accessos.php');
if (!is_string($manager)) { fwrite(STDERR, "FAIL manager source missing\n"); exit(2); }

$tests = [
    '401 session help' => str_contains(IntranetErrorPage::markup(401, 'access-manager'),
        'La sessió ha caducat o no està iniciada'),
    '403 permissions help' => str_contains(IntranetErrorPage::markup(403, 'access-manager'),
        'No tens permís per consultar aquest apartat'),
    '503 access manager support' => str_contains(IntranetErrorPage::markup(503, 'access-manager'),
        'suport.informatic@prisma.cat'),
    'panel error title' => str_contains(IntranetErrorPage::markup(503, 'access-manager'),
        'Error 503') && str_contains(IntranetErrorPage::markup(503, 'access-manager'),
        'Gestionar accessos'),
    'other pages unchanged' => str_contains(IntranetErrorPage::markup(503, 'history'),
        'contacta amb secretaria'),
    'manager uses common error view' => str_contains($manager,
        "IntranetErrorPage::render(\$status, 'access-manager');"),
    'generic text removed' => !str_contains($manager,
        'Accés no autoritzat o funcionalitat no disponible.'),
    'owner and superadmin gate retained' => str_contains($manager,
        'IntranetAccessManagerPolicy::isOwner($actor)')
        && str_contains($manager, 'IntranetAccessManagerPolicy::allowed('),
    'ACL real route retained' => str_contains($manager,
        'IntranetAccessManagerRoute::databaseUrl($db)')
        && str_contains($manager, 'IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)'),
    'password changes still gated' => str_contains($manager,
        "getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1'")
        && str_contains($manager,
        "getenv('INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED') === '1'"),
    'GET always uses read-only database' => str_contains($manager,
        "if ((" . '$_SERVER' . "['REQUEST_METHOD'] ?? 'GET') === 'POST' && accessManagerWriteEnabled())")
        && str_contains($manager, 'SET SESSION TRANSACTION READ ONLY'),
    'audits retained' => str_contains($manager, 'INSERT INTO access_manager_audit')
        && str_contains($manager, '$db->begin_transaction();')
        && str_contains($manager, '$db->commit();'),
    'diagnostic DB stage' => str_contains($manager, 'INTRA_ACCESS_MANAGER_DB_FAILED stage=')
        && str_contains($manager, 'DATABASE_IDENTITY'),
    'diagnostic ACL stage' => str_contains($manager, 'INTRA_ACCESS_MANAGER_AUTH_FAILED stage=')
        && str_contains($manager, 'ACL_READ'),
    'specific 503 reason codes with no raw exception logging' =>
        str_contains($manager, "'Apartat SUPERADMIN absent o duplicat' => 'PROTECTED_ROUTE_NOT_UNIQUE'")
        && str_contains($manager, "'Destinació BD no verificada' => 'DATABASE_IDENTITY_NOT_VERIFIED'")
        && str_contains($manager, "'Role mapping unavailable' => 'SUPERADMIN_MAPPING_NOT_UNIQUE'")
        && !str_contains($manager, 'error_log($exception->getMessage())'),
    'no raw secret in new log message' => !str_contains($manager,
        "error_log('INTRA_ACCESS_MANAGER_DB_FAILED ' . \$dsn"),
];
$failed = array_keys(array_filter($tests, static fn (bool $passed): bool => !$passed));
echo json_encode([
    'suite' => 'INTRA_DEV_ACCESS_MANAGER_DIAGNOSTIC',
    'total' => count($tests), 'passed' => count($tests)-count($failed),
    'failed' => $failed, 'http_verified' => false, 'database_verified' => false,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($failed === [] ? 0 : 2);
