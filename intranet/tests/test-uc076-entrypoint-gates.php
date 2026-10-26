<?php
declare(strict_types=1);
/** Execute actual entrypoints in isolated PHP subprocesses with channel OFF. */
$count = 0;
foreach (['uc076-registre-subsanacio.php' => ['GET' => 503, 'POST' => 503, 'PUT' => 405],
    'ajax/alumnes/uc076-registre-subsanacio.php' => ['GET' => 405, 'POST' => 503],
    'ajax/alumnes/uc076-invoice-selection.php' => ['GET' => 405, 'POST' => 503]] as $file => $methods) {
    foreach ($methods as $method => $expected) {
        $code = 'putenv("SIF_UC076_INTRANET_ENABLED=0"); $_GET=[]; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
            . 'ob_start(); require ' . var_export(dirname(__DIR__) . '/' . $file, true) . '; $body=ob_get_clean();'
            . 'echo json_encode(["status"=>http_response_code(),"session"=>session_status(),"body"=>$body,'
            . '"client_loaded"=>class_exists("SifInternalApiClient",false)]);';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated PHP');
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
        $result = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
        if ($exit !== 0 || $stderr !== '' || $result['status'] !== $expected || $result['session'] !== PHP_SESSION_NONE
            || $result['client_loaded'] || str_contains($result['body'], 'data-csrf')) throw new RuntimeException('FAIL gate ' . $file . ' ' . $method);
        ++$count; echo "[PASS] $file $method -> $expected before session/client/token\n";
    }
}
echo "UC076 entrypoint gates: $count PASS / 0 FAIL; PHP subprocesses, no HTTP/DB\n";
