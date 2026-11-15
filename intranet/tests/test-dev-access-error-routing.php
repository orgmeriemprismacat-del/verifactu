<?php
declare(strict_types=1);

/**
 * Regression for the DEV index/login dispatcher failure boundary.
 * The subprocess exercises the private fail() exit path without sessions,
 * database connections, real HTTP requests, credentials or production calls.
 * Run: php intranet/tests/test-dev-access-error-routing.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root . '/app/IntranetDevAccess.php';
require_once $root . '/app/IntranetErrorPage.php';

$failures = [];
$checks = 0;
$check = static function (bool $pass, string $label) use (&$checks, &$failures): void {
    ++$checks;
    if (!$pass) $failures[] = $label;
};

$reason = new ReflectionMethod(IntranetDevAccess::class, 'safeFailureReason');
$check($reason->invoke(null, new RuntimeException('INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED', 503))
    === 'INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED', 'SAFE_CONFIG_REASON');
$check($reason->invoke(null, new RuntimeException('INTRA_NOTIFICATIONS_SECTION_FORBIDDEN', 403))
    === 'INTRA_NOTIFICATIONS_SECTION_FORBIDDEN', 'SAFE_NOTIFICATION_ACL_REASON');
$check($reason->invoke(null, new RuntimeException('password=do-not-log', 503))
    === 'UNCLASSIFIED', 'UNTRUSTED_MESSAGE_NOT_LOGGED');

$run = static function (bool $browser, int $status, string $route) use ($root): array {
    $source = 'putenv("INTRA_ERROR_NOTIFICATIONS_ENABLED=0");'
        . 'require ' . var_export($root . '/app/IntranetDevAccess.php', true) . ';'
        . '$_SERVER["REQUEST_URI"]=' . var_export($route, true) . ';'
        . '(new ReflectionProperty(IntranetDevAccess::class,"browserErrors"))'
        . '->setValue(null,' . ($browser ? 'true' : 'false') . ');'
        . 'register_shutdown_function(static function():void{'
        . 'file_put_contents("php://stderr","STATUS:".http_response_code());});'
        . '(new ReflectionMethod(IntranetDevAccess::class,"fail"))'
        . '->invoke(null,"DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED",' . $status . ');';
    $process = proc_open([PHP_BINARY, '-r', $source], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) throw new RuntimeException('PHP child unavailable');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [$output, $stderr, proc_close($process)];
};

foreach ([401, 403, 404, 405, 426, 503] as $status) {
    [$body, $stderr, $exit] = $run(true, $status, '/notificacions/');
    $check($exit === 0, 'BROWSER_EXIT_' . $status);
    $check(str_contains($body, '<!doctype html>')
        && str_contains($body, '<title>Error ' . $status . ' | Intranet DEV</title>')
        && str_contains($body, 'Apartat: Notificacions'), 'BROWSER_HTML_' . $status);
    $check(str_contains($stderr, 'STATUS:' . $status), 'BROWSER_STATUS_' . $status);
    $check(!str_contains($body, 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED')
        && !str_contains($body, '{'), 'NO_JSON_OR_INTERNAL_REASON_' . $status);
}
[$rootHtml, $rootStderr, $rootExit] = $run(true, 503, '/');
$check($rootExit === 0 && str_contains($rootHtml, 'Apartat: Intranet')
    && str_contains($rootStderr, 'STATUS:503'), 'ROOT_PAGE_IS_HTML');
[$avatarBody, $avatarStderr, $avatarExit] = $run(false, 503, '/foto-perfil.php');
$check($avatarExit === 0
    && json_decode($avatarBody, true) === ['status' => 'DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED']
    && str_contains($avatarStderr, 'STATUS:503'), 'NON_PAGE_CONTRACT_RETAINS_JSON');

$accessSource = (string) file_get_contents($root . '/app/IntranetDevAccess.php');
$check(str_contains($accessSource, 'self::logFailure($error)')
    && str_contains($accessSource, 'INTRA_DEV_ACCESS_FAILURE stage=')
    && str_contains($accessSource, "self::\$failureStage = 'HOME_RENDER'")
    && !str_contains($accessSource, '$error->getMessage() . '), 'SAFE_DIAGNOSTICS_PRESENT');

echo json_encode([
    'test' => 'DEV_ACCESS_ERROR_ROUTING',
    'checked' => $checks,
    'status' => $failures === [] ? 'PASS' : 'FAIL',
    'failures' => $failures,
    'http_hosting_verified' => false,
    'database_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($failures === [] ? 0 : 2);
