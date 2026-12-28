<?php
declare(strict_types=1);

/**
 * Real HTTP regression for the final shell CSP, including notifications.
 * Uses the actual renderer on a temporary loopback PHP server; no DB, session,
 * private document, external request, validation, SMTP or hosting configuration.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

$checks = 0;
$problems = [];
$check = static function (bool $condition, string $name) use (&$checks, &$problems): void {
    ++$checks;
    if (!$condition) $problems[] = $name;
};
$temporary = sys_get_temp_dir() . '/prisma-discount-csp-' . bin2hex(random_bytes(8));
$process = null;
$pipes = [];
$results = [];

try {
    if (!mkdir($temporary, 0700)) throw new RuntimeException('TEMP_DIRECTORY_UNAVAILABLE');
    $source = realpath(dirname(__DIR__) . '/app/IntranetDevAccess.php');
    if ($source === false || !is_file($source)) throw new RuntimeException('RENDERER_MISSING');
    // Fixed source path embedded by the test, never supplied by an HTTP client.
    $router = '<?php declare(strict_types=1); require_once ' . var_export($source, true) . ';' . <<<'PHP'

putenv('INTRA_NOTIFICACIONS_ENABLED=' . (($_GET['notices'] ?? '') === '1' ? '1' : '0'));
$portal = $_GET['portal'] ?? '';
$body = '<main id="csp-fixture">Synthetic shell body</main>';
if ($portal === 'access') IntranetDevAccess::renderAccessManagerPortal($body);
if ($portal === 'payment') IntranetDevAccess::renderPaymentLinkAdminPortal($body);
if ($portal === 'manual') IntranetDevAccess::renderManualInvoicePortal($body);
if ($portal === 'uc004') IntranetDevAccess::renderUc004Portal($body);
if ($portal !== 'discount') { http_response_code(404); exit; }
IntranetDevAccess::renderDiscountPortal($body, [
    'actor_scope' => str_repeat('a', 64),
    'can_write' => false,
    'validation_tables' => true,
    'layout' => ($_GET['layout'] ?? '') === 'alternative' ? 'alternative' : 'original',
]);
PHP;
    if (file_put_contents($temporary . '/router.php', $router) === false) {
        throw new RuntimeException('ROUTER_UNAVAILABLE');
    }
    $listener = @stream_socket_server('tcp://127.0.0.1:0', $socketCode, $socketMessage);
    if (!is_resource($listener)) throw new RuntimeException('LOOPBACK_UNAVAILABLE');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    if (!is_string($address) || !preg_match('/^127\.0\.0\.1:([0-9]+)$/D', $address, $match)) {
        throw new RuntimeException('LOOPBACK_ADDRESS_INVALID');
    }
    $port = (int) $match[1];
    $process = proc_open([
        PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1',
        '-S', $address, '-t', $temporary, $temporary . '/router.php',
    ], [0 => ['pipe', 'r'], 1 => ['file', $temporary . '/server.log', 'a'],
        2 => ['file', $temporary . '/server.log', 'a']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('SERVER_START_FAILED');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; ++$attempt) {
        $socket = @fsockopen('127.0.0.1', $port, $socketCode, $socketMessage, 0.05);
        if (is_resource($socket)) { fclose($socket); $ready = true; break; }
        if (!(proc_get_status($process)['running'] ?? false)) break;
        usleep(20000);
    }
    if (!$ready) throw new RuntimeException('SERVER_NOT_READY');

    $read = static function (array $query) use ($address): array {
        $context = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $html = file_get_contents('http://' . $address . '/?' . http_build_query($query), false, $context);
        $headers = $http_response_header ?? [];
        $policies = [];
        foreach ($headers as $header) {
            if (str_starts_with(strtolower($header), 'content-security-policy:')) {
                $policies[] = trim(substr($header, strlen('content-security-policy:')));
            }
        }
        $directives = [];
        foreach (explode(';', $policies[0] ?? '') as $directive) {
            $tokens = preg_split('/\s+/', trim($directive));
            if (is_array($tokens) && $tokens[0] !== '') {
                $name = array_shift($tokens);
                $directives[$name] = $tokens;
            }
        }
        return ['status' => $headers[0] ?? '', 'policies' => $policies,
            'directives' => $directives, 'html' => is_string($html) ? $html : ''];
    };

    foreach (['original', 'alternative'] as $layout) {
        foreach ([0, 1] as $notices) {
            $name = 'discount-' . $layout . '-notices-' . $notices;
            $response = $read(['portal' => 'discount', 'layout' => $layout, 'notices' => $notices]);
            $directives = $response['directives'];
            $check(str_contains($response['status'], ' 200 '), $name . ':HTTP_200');
            $check(count($response['policies']) === 1, $name . ':SINGLE_EFFECTIVE_CSP');
            $check(in_array('blob:', $directives['img-src'] ?? [], true), $name . ':IMAGE_BLOB_ALLOWED');
            $check(($directives['frame-src'] ?? []) === ['blob:'], $name . ':PDF_BLOB_ALLOWED');
            $check(($directives['default-src'] ?? []) === ["'none'"], $name . ':DEFAULT_DENY');
            $check(($directives['object-src'] ?? []) === ["'none'"], $name . ':OBJECT_DENY');
            $check(($directives['frame-ancestors'] ?? []) === ["'none'"], $name . ':EMBEDDING_DENY');
            $check(($directives['connect-src'] ?? []) === ["'self'"], $name . ':API_SAME_ORIGIN');
            $check(str_contains($response['html'], '/js/validar-descomptes-taules.js?v='), $name . ':SHARED_SCRIPT');
            $check(str_contains($response['html'], '/css/validar-descomptes-alternatiu.css?v=') === ($layout === 'alternative'), $name . ':LAYOUT_ASSET');
            $check(str_contains($response['html'], '/js/notificacions.js?v=') === (bool) $notices, $name . ':NOTIFICATION_ASSET_PRESERVED');
            $results[$name] = $response['policies'];
        }
    }
    foreach (['manual' => ['blob:'], 'uc004' => ["'self'", 'blob:']] as $portal => $expectedFrames) {
        foreach ([0, 1] as $notices) {
            $name = $portal . '-notices-' . $notices;
            $response = $read(['portal' => $portal, 'notices' => $notices]);
            $directives = $response['directives'];
            $check(str_contains($response['status'], ' 200 '), $name . ':HTTP_200');
            $check(count($response['policies']) === 1, $name . ':SINGLE_EFFECTIVE_CSP');
            $check(($directives['frame-src'] ?? []) === $expectedFrames, $name . ':EXACT_PRIVATE_PDF_FRAME_POLICY');
            $check(($directives['default-src'] ?? []) === ["'none'"], $name . ':DEFAULT_DENY');
            $check(($directives['object-src'] ?? []) === ["'none'"], $name . ':OBJECT_DENY');
            $check(($directives['frame-ancestors'] ?? []) === ["'none'"], $name . ':EMBEDDING_DENY');
            $check(($directives['connect-src'] ?? []) === ["'self'"], $name . ':API_SAME_ORIGIN');
            $check(($directives['script-src'] ?? []) === ["'self'"], $name . ':SCRIPTS_SAME_ORIGIN');
            $check(str_contains($response['html'], '/js/notificacions.js?v=') === (bool) $notices, $name . ':NOTIFICATION_ASSET_PRESERVED');
            $asset = $portal === 'manual' ? 'facturacio-crear-factura-manual.js' : 'alumnes-genera-factura-abans-pagar.js';
            $check(str_contains($response['html'], '/js/' . $asset . '?v='), $name . ':WORKSPACE_ASSET_PRESERVED');
            $results[$name] = $response['policies'];
        }
        $check($results[$portal . '-notices-0'] === $results[$portal . '-notices-1'], $portal . ':POLICY_UNCHANGED_WITH_NOTIFICATIONS');
    }
    foreach (['access', 'payment'] as $portal) {
        foreach ([0, 1] as $notices) {
            $name = $portal . '-notices-' . $notices;
            $response = $read(['portal' => $portal, 'notices' => $notices]);
            $check(str_contains($response['status'], ' 200 '), $name . ':HTTP_200');
            $check(count($response['policies']) === 1, $name . ':SINGLE_EFFECTIVE_CSP');
            $check(!str_contains(implode(';', $response['policies']), 'blob:'), $name . ':NO_BLOB_EXPANSION');
            $check(($response['directives']['default-src'] ?? []) === ["'none'"], $name . ':DEFAULT_DENY');
            $check(($response['directives']['frame-ancestors'] ?? []) === ["'none'"], $name . ':EMBEDDING_DENY');
            $check(str_contains($response['html'], '/js/notificacions.js?v=') === (bool) $notices, $name . ':NOTIFICATION_ASSET_PRESERVED');
            $results[$name] = $response['policies'];
        }
    }
} catch (Throwable $error) {
    $problems[] = 'HARNESS:' . $error->getMessage();
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    foreach (['router.php', 'server.log'] as $file) {
        if (is_file($temporary . '/' . $file)) unlink($temporary . '/' . $file);
    }
    if (is_dir($temporary)) rmdir($temporary);
}

echo json_encode(['test' => 'discount-portal-csp-http', 'checks' => $checks,
    'status' => $problems === [] ? 'PASS' : 'FAIL', 'problems' => $problems,
    'http_cases' => count($results), 'final_policies' => $results,
    'scope' => 'loopback HTTP renderer only; no browser, DB, SMTP or real document'],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($problems === [] ? 0 : 1);
