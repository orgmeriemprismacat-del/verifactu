<?php
declare(strict_types=1);

/**
 * Static contract regression: DEV HTTP authentication must never depend on
 * file SHA parity. Run locally with PHP CLI; no DB, secrets, HTTP or writes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

$root = dirname(__DIR__);
$runtime = @file_get_contents($root . '/app/IntranetDevAccess.php');
$auditor = @file_get_contents($root . '/cli/preflight-dev-login-only.php');
if (!is_string($runtime) || !is_string($auditor)
    || preg_match('~private static function scope\\(\\): array(.*?)private static function session\\(\\): void~s', $runtime, $match) !== 1) {
    fwrite(STDERR, "NO_GO_LOGIN_SCOPE_UNAVAILABLE\n");
    exit(2);
}
$scope = $match[1];
$checks = [
    'private_identity_json_still_required' =>
        str_contains($scope, 'private/config/intra-dev-access.json')
        && str_contains($scope, 'DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING'),
    'dev_document_root_bound_to_public' =>
        str_contains($scope, '$document !== $public')
        && str_contains($scope, 'DEV_ACCESS_PUBLIC_BOUNDARY_MISMATCH'),
    'private_json_not_exposed' =>
        str_contains($scope, 'DEV_ACCESS_CONFIGURATION_MUST_BE_PRIVATE'),
    'identity_and_setup_fields_still_validated' =>
        str_contains($scope, "'account_id'")
        && str_contains($scope, "'operator_sha256'")
        && str_contains($scope, "'server_uuid'"),
    'no_http_file_hash_comparison' =>
        !str_contains($scope, 'hash_file(')
        && !str_contains($scope, 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
        && !str_contains($scope, '$expectedFiles'),
    'no_http_filesystem_inventory_gate' =>
        !str_contains($scope, 'is_link($root')
        && !str_contains($scope, 'DEV_ACCESS_PACKAGE_INCOMPLETE'),
    'development_env_is_required' =>
        str_contains($scope, "getenv('SIF_ENV') !== 'development'")
        && str_contains($scope, 'INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED'),
    'login_session_and_csrf_kept' =>
        str_contains($runtime, 'DEV_ACCESS_CSRF_REQUIRED')
        && str_contains($runtime, "session_name('PRISMA_INTRA_DEV_SESSION')"),
    'account_db_identity_kept' =>
        str_contains($runtime, 'DEV_ACCESS_DATABASE_IDENTITY_MISMATCH'),
    'avatar_is_bound_to_authenticated_users_db_image' =>
        str_contains($runtime, 'IntranetProfileImages::approvedFilename($imageReference)')
        && str_contains($runtime, 'hash_equals($expectedAvatar, $filename)')
        && str_contains($runtime, 'IntranetProfileImages::privatePath($filename)'),
    'legacy_cli_audit_is_non_blocking' =>
        str_contains($auditor, "'legacy_sha_audit_blocks_login' => false")
        && str_contains($auditor, '$canAttempt = $sourceReady && $configValid'),
];
$failed = array_keys(array_filter($checks, static fn (bool $pass): bool => !$pass));
echo json_encode([
    'test' => 'DEV_LOGIN_SHA_ADVISORY_V1',
    'status' => $failed === [] ? 'PASS_STATIC_ONLY' : 'FAIL',
    'checks' => $checks,
    'failed' => $failed,
    'http_verified' => false,
    'db_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($failed === [] ? 0 : 2);
