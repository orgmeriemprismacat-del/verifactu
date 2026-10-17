<?php

declare(strict_types=1);

// Isolated PHP CLI probes of the staged HTTP endpoint. No application
// autoload, config, database, HMAC secrets, network or fiscal writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$endpoint = realpath(__DIR__ . '/../public/api/factures/before-payment.php');
if (!is_string($endpoint)) {
    throw new RuntimeException('UC069 SIF endpoint is absent');
}

$ok = 0;
foreach ([
    ['GET', null],
    ['POST', null],
    ['POST', '1'],
] as [$method, $enable]) {
    $child = '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . ';'
        . ($enable === null ? '' : 'putenv("SIF_UC004_SIF_HTTP_ENABLED=1");')
        . '$before = get_included_files(); $session = session_status();'
        . 'ob_start(); include ' . var_export($endpoint, true) . ';'
        . '$body = ob_get_clean();'
        . 'echo json_encode(["http" => http_response_code(),'
        . '"body" => json_decode($body, true),'
        . '"included" => array_values(array_diff(get_included_files(), $before)),'
        . '"session_unchanged" => session_status() === $session]);';

    $process = proc_open(
        [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-r', $child],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not execute isolated UC069 release gate');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $stderr !== '') {
        throw new RuntimeException('UC069 HTTP gate had unexpected PHP execution: ' . $stderr);
    }

    $result = json_decode((string) $stdout, true, 512, JSON_THROW_ON_ERROR);
    if (($result['http'] ?? null) !== 503
        || ($result['body']['ok'] ?? null) !== false
        || ($result['body']['code'] ?? null) !== 'UC069_SIF_HTTP_RELEASE_PENDING'
        || ($result['included'] ?? []) !== [$endpoint]
        || ($result['session_unchanged'] ?? false) !== true) {
        throw new RuntimeException('SIF HTTP route reached dependencies or allowed fiscal execution');
    }
    ++$ok;
    echo 'PASS ' . $method . ($enable === null ? ' default OFF' : ' even with flag=1')
        . ': unconditional 503 before autoload/config/DB' . PHP_EOL;
}

echo "{$ok}/3 PASS UC069 SIF HTTP staged release boundary (CLI only)" . PHP_EOL;
