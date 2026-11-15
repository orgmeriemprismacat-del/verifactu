<?php
declare(strict_types=1);

/**
 * CLI-only unit tests for generic INTRA DEV login failure categories.
 * No DB, session, runtime secrets, HTTP response or log writes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';

$method = new ReflectionMethod(IntranetDevAccess::class, 'safeDiagnosticCategory');
$cases = [
    ['recognized_runtime_error', new RuntimeException('INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED'), 'INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED'],
    ['json_parse_error', new JsonException('invalid JSON containing secret abc123'), 'DEV_PRIVATE_JSON_PARSE_FAILED'],
    ['untrusted_message', new RuntimeException('DB_HOST=secret.internal PASSWORD=sensitive'), 'DEV_UNEXPECTED_EXCEPTION'],
    ['malformed_runtime_code', new RuntimeException('INTRA_RUNTIME_BAD_VALUE password=secret'), 'DEV_UNEXPECTED_EXCEPTION'],
];
$skipped = [];
if (class_exists('mysqli_sql_exception')) {
    $cases[] = ['sql_exception', new mysqli_sql_exception('Access denied for user: sensitive'), 'DEV_DATABASE_EXCEPTION'];
} else {
    $skipped[] = 'sql_exception:mysqli_extension_not_available_in_cli';
}
$checks = [];
foreach ($cases as [$name, $exception, $expected]) {
    $checks[$name] = $method->invoke(null, $exception) === $expected;
}

$source = file_get_contents(dirname(__DIR__) . '/app/IntranetDevAccess.php');
$checks['opaque_reference_present'] = is_string($source)
    && str_contains($source, "'diagnostic_id'")
    && str_contains($source, "INTRA_DEV_ACCESS_FAILURE diagnostic_id=")
    && str_contains($source, "self::logUnexpectedAccessError(\$error)");
$checks['generic_http_status_preserved'] = is_string($source)
    && str_contains($source, "'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED'")
    && str_contains($source, "'DEV_ACCESS_CSRF_REQUIRED'");
$checks['no_raw_exception_message_in_log'] = is_string($source)
    && !preg_match('/error_log\\s*\\(\\s*\\$error(?:->getMessage\\(\\))?\\s*\\)/', $source);

$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
echo json_encode([
    'test' => 'DEV_ACCESS_SAFE_DIAGNOSTICS_V1',
    'status' => $failed === [] ? 'PASS' : 'FAIL',
    'checks' => $checks,
    'failed' => $failed,
    'skipped' => $skipped,
    'http_verified' => false,
    'hosting_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($failed === [] ? 0 : 2);
