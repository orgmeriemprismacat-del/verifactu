<?php

// Standalone CLI regression. No session, configuration, database or HTTP server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$endpoint = dirname(__DIR__) . '/app/ajax/alumnes/generaFacturaElectronica_Factures.php';
$passed = 0;
foreach (['GET', 'POST'] as $method) {
    try {
        $script = '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . ';'
            . '$_POST = ["preu" => "100.00", "empresa" => 7, "inscripcions" => [11]];'
            . '$before = get_included_files(); $session = session_status();'
            . 'ob_start(); include ' . var_export($endpoint, true) . '; $body = ob_get_clean();'
            . 'echo json_encode(["http" => http_response_code(), "body" => json_decode($body, true),'
            . '"includes" => array_values(array_diff(get_included_files(), $before)),'
            . '"session_unchanged" => session_status() === $session,'
            . '"session_created" => isset($_SESSION)]);';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start isolated endpoint probe');
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0 || $error !== '') {
            throw new RuntimeException('Endpoint probe failed: ' . $error);
        }
        $result = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
        if (($result['http'] ?? null) !== 410
            || ($result['body']['ok'] ?? null) !== false
            || ($result['body']['code'] ?? null) !== 'UC004_LEGACY_MUTATION_RETIRED'
            || ($result['includes'] ?? []) !== [realpath($endpoint)]
            || ($result['session_unchanged'] ?? false) !== true
            || ($result['session_created'] ?? true) !== false) {
            throw new RuntimeException('Retired endpoint did not stop before legacy dependencies');
        }
        echo "PASS {$method}: 410, fixed JSON, no dependencies or session\n";
        $passed++;
    } catch (Throwable $error) {
        fwrite(STDERR, "FAIL {$method}: {$error->getMessage()}\n");
    }
}
echo "{$passed}/2 PASS\n";
exit($passed === 2 ? 0 : 1);
