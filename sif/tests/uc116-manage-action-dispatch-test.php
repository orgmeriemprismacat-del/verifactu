<?php
declare(strict_types=1);

/**
 * Execute the unmodified manage.php and role configuration over loopback HTTP.
 * Only auth, DB and custody services are synthetic. No external service or
 * production credentials are used; this verifies dispatch, not physical custody.
 * Optional argv[1] selects a baseline policy file for a negative control.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (count($argv) > 2) {
    fwrite(STDERR, "Usage: php uc116-manage-action-dispatch-test.php [policy-file]\n");
    exit(64);
}

$sifRoot = dirname(__DIR__);
$policySource = $argv[1] ?? $sifRoot . '/config/discount-evidence.php';
$root = sys_get_temp_dir() . '/uc116-dispatch-' . bin2hex(random_bytes(8));
$server = null;
$failures = [];
$passed = 0;
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') $remove($path . '/' . $name);
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
};

try {
    foreach (['public/api/discount-evidence', 'config', 'src/Http', 'private'] as $directory) {
        if (!mkdir($root . '/' . $directory, 0700, true) && !is_dir($root . '/' . $directory)) {
            throw new RuntimeException('Could not prepare isolated HTTP fixture.');
        }
    }
    foreach ([
        $sifRoot . '/public/api/discount-evidence/manage.php' => 'public/api/discount-evidence/manage.php',
        $policySource => 'config/discount-evidence.php',
        $sifRoot . '/src/Http/Uc116EnrollmentFailureDiagnostic.php' => 'src/Http/Uc116EnrollmentFailureDiagnostic.php',
        __DIR__ . '/fixtures/uc116-manage-action/boundaries.php' => 'src/autoload.php',
    ] as $source => $target) {
        if (!is_file($source) || !copy($source, $root . '/' . $target)) {
            throw new RuntimeException('Missing dispatch fixture source: ' . $source);
        }
    }
    file_put_contents($root . '/config/sif.php', "<?php return [];\n");

    // Reserve an ephemeral loopback port; no public interface is opened.
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) throw new RuntimeException('Loopback port unavailable.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if (!is_string($address)) throw new RuntimeException('Loopback address unavailable.');
    $server = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', $address, '-t', $root . '/public'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']],
        $pipes,
        $root,
        array_merge(getenv(), ['UC116_DISPATCH_FIXTURE_ACTIVE' => '1'])
    );
    if (!is_resource($server)) throw new RuntimeException('Could not start loopback PHP server.');
    $ready = false;
    for ($attempt = 0; $attempt < 100; ++$attempt) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.05);
        if (is_resource($probe)) { fclose($probe); $ready = true; break; }
        if (!proc_get_status($server)['running']) break;
        usleep(20000);
    }
    if (!$ready) throw new RuntimeException('Loopback PHP fixture did not become ready.');

    $bytes = "%PDF-1.4\nSynthetic UC116 dispatch fixture\n";
    $cases = [
        ['submit', 'WEB', 200, 'submission', ['authorize:SUBMIT_EVIDENCE', 'submission']],
        ['preview', 'WEB', 403, null, ['preview', 'authorize:READ_EVIDENCE']],
        ['submit', 'DENIED', 403, null, ['authorize:SUBMIT_EVIDENCE']],
        ['download', 'STAFF', 200, 'download', ['download', 'authorize:READ_EVIDENCE']],
        ['resolve', 'STAFF', 200, 'resolve', ['resolve', 'authorize:DECIDE_DISCOUNT']],
        ['preview', 'STAFF', 200, 'preview', ['preview', 'authorize:READ_EVIDENCE']],
    ];
    foreach (['forward', 'reverse'] as $order) {
        foreach ($cases as [$action, $identity, $expectedStatus, $expectedCall, $expectedTrace]) {
            $label = $order . '/' . $identity . '/' . $action;
            $payload = [
                'action' => $action,
                'uuid_validation' => '11111111-1111-4111-8111-111111111111',
                'content_base64' => base64_encode($bytes),
                'request_id' => 'UC116-DISPATCH-TEST',
                'decision' => 'APPROVED',
                'content_hash' => hash('sha256', $bytes),
            ];
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Host: pay-dev.prisma.cat\r\nContent-Type: application/json\r\n"
                    . "Connection: close\r\nX-UC116-Test-Identity: " . $identity . "\r\n"
                    . "X-UC116-Test-Order: " . $order . "\r\n",
                'content' => json_encode($payload, JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 5,
            ]]);
            $http_response_header = [];
            $raw = file_get_contents('http://' . $address . '/api/discount-evidence/manage.php', false, $context);
            preg_match('~^HTTP/\S+ (\d{3})~', $http_response_header[0] ?? '', $statusMatch);
            $status = (int) ($statusMatch[1] ?? 0);
            $response = is_string($raw) ? json_decode($raw, true) : null;
            $trace = is_array($response) ? ($response['_fixture_calls'] ?? null) : null;
            $call = is_array($response) ? ($response['result']['called'] ?? null) : null;
            $ok = $status === $expectedStatus && $trace === $expectedTrace && $call === $expectedCall
                && ($response['ok'] ?? null) === ($expectedStatus === 200)
                && glob($root . '/private/.uc116-input-*') === [];
            if ($action === 'download' && $expectedStatus === 200) {
                $ok = $ok && ($response['result']['content_base64'] ?? null) === base64_encode($bytes)
                    && !array_key_exists('bytes', $response['result']);
            }
            if ($action === 'submit' && $expectedStatus === 200) {
                $ok = $ok && ($response['result']['content_hash'] ?? null) === hash('sha256', $bytes)
                    && ($response['result']['storage_status'] ?? null) === 'READY';
            }
            if ($ok) {
                ++$passed;
            } else {
                $failures[] = $label . ': expected HTTP ' . $expectedStatus . ' / '
                    . json_encode($expectedTrace) . '; got HTTP ' . $status . ' / ' . json_encode($trace);
            }
        }
    }
} catch (Throwable $error) {
    $failures[] = $error->getMessage();
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if (is_dir($root)) $remove($root);
}

foreach ($failures as $failure) fwrite(STDERR, 'FAIL ' . $failure . PHP_EOL);
echo 'UC116 actual manage.php dispatch: ' . $passed . ' PASS, ' . count($failures)
    . " FAIL (loopback HTTP; synthetic auth/DB/custody boundaries)\n";
exit($failures === [] ? 0 : 1);
