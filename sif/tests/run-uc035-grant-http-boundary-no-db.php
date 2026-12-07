<?php

declare(strict_types=1);

/**
 * Real loopback HTTP against byte-identical UC035 endpoint/loader/classes.
 * The application config is a deliberately failing sentinel; no DB, session,
 * migration or external service can be opened. Private INI flags are synthetic
 * fixtures only. This is not hosting validation or a successful HTTP DB roundtrip.
 */
$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/uc035-grant-http-' . bin2hex(random_bytes(8));
$fixture = $temporary . '/sif';
$files = ['public/api/fiscal-audit-grants/command.php', 'config/load-runtime-secrets.php',
    'src/autoload.php', 'src/Service/FiscalAuditGrantQueryHandler.php',
    'src/Exception/SifException.php', 'src/Http/JsonResponse.php'];
$process = null;
$passed = 0;
$failed = 0;

function uc035HttpSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', actual ' . var_export($actual, true));
    }
}

function uc035HttpRemove(string $path): void
{
    if (!is_dir($path)) {
        if (is_file($path)) { unlink($path); }
        return;
    }
    foreach (new DirectoryIterator($path) as $item) {
        if (!$item->isDot()) { uc035HttpRemove($item->getPathname()); }
    }
    rmdir($path);
}

try {
    foreach ($files as $relative) {
        $source = $root . '/' . $relative;
        if (!is_file($source)) { throw new RuntimeException('Missing source dependency: ' . $relative); }
        $target = $fixture . '/' . $relative;
        if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); }
        if (!copy($source, $target) || hash_file('sha256', $source) !== hash_file('sha256', $target)) {
            throw new RuntimeException('Cannot create exact HTTP fixture: ' . $relative);
        }
    }
    mkdir($fixture . '/private/config', 0700, true);
    $ini = $fixture . '/private/config/runtime-secrets.ini';
    $sentinel = $temporary . '/application-config-loaded';
    file_put_contents($fixture . '/config/sif.php', '<?php file_put_contents('
        . var_export($sentinel, true) . ', "loaded"); throw new RuntimeException("Synthetic application config sentinel");');

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) { throw new RuntimeException('Loopback unavailable: ' . $error); }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $command = [PHP_BINARY];
    if (php_ini_loaded_file() !== false) { $command = array_merge($command, ['-c', php_ini_loaded_file()]); }
    $command = array_merge($command, ['-d', 'display_errors=0', '-S', $address, '-t', $fixture . '/public']);
    $process = proc_open($command, [0 => ['pipe', 'r'],
        1 => ['file', $temporary . '/server.stdout', 'a'],
        2 => ['file', $temporary . '/server.stderr', 'a']], $pipes, $temporary,
        ['PATH' => (string) getenv('PATH'), 'SIF_ENV' => 'test', 'SIF_UC035_GRANTS_ENABLED' => '0', 'SIF_UC035_READ_ENABLED' => '1']);
    if (!is_resource($process)) { throw new RuntimeException('Cannot start local PHP HTTP fixture'); }
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 60; ++$attempt) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.05);
        if ($probe !== false) { fclose($probe); $ready = true; break; }
        if (!proc_get_status($process)['running']) { break; }
        usleep(20000);
    }
    if (!$ready) { throw new RuntimeException('PHP loopback HTTP server did not start'); }

    $request = static function (string $method, string $body = '', string $suffix = '') use ($address): array {
        $context = stream_context_create(['http' => ['method' => $method,
            'header' => "Content-Type: application/json\r\nConnection: close\r\n",
            'content' => $body, 'ignore_errors' => true, 'timeout' => 3]]);
        $text = file_get_contents('http://' . $address . '/api/fiscal-audit-grants/command.php' . $suffix, false, $context);
        $responseHeaders = $http_response_header ?? [];
        if ($text === false || preg_match('/^HTTP\/\S+ ([0-9]{3})/', $responseHeaders[0] ?? '', $match) !== 1) {
            throw new RuntimeException('Missing HTTP response');
        }
        $headers = [];
        foreach ($responseHeaders as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }
        uc035HttpSame('no-store, private', $headers['cache-control'] ?? null);
        uc035HttpSame('nosniff', $headers['x-content-type-options'] ?? null);
        return ['status' => (int) $match[1], 'text' => $text,
            'json' => $text === '' ? null : json_decode($text, true, 16, JSON_THROW_ON_ERROR), 'headers' => $headers];
    };
    $test = static function (string $name, callable $run) use (&$passed, &$failed, $sentinel): void {
        try {
            if (is_file($sentinel)) { unlink($sentinel); }
            $run();
            if (is_file($sentinel)) { throw new RuntimeException('Application config reached before boundary rejection'); }
            ++$passed; echo "PASS {$name}\n";
        } catch (Throwable $exception) {
            ++$failed; echo "FAIL {$name}: {$exception->getMessage()}\n";
        }
    };

    $test('Missing private runtime loader is controlled 503 before autoload/config', function () use ($request, $fixture): void {
        rename($fixture . '/config/load-runtime-secrets.php', $fixture . '/config/loader.saved');
        try {
            $response = $request('POST', '{}');
            uc035HttpSame(503, $response['status']); uc035HttpSame('UC035_RUNTIME_UNAVAILABLE', $response['json']['error']);
        } finally {
            rename($fixture . '/config/loader.saved', $fixture . '/config/load-runtime-secrets.php');
        }
    });
    $test('Default flag OFF rejects POST before application config', function () use ($request): void {
        $response = $request('POST', '{}');
        uc035HttpSame(503, $response['status']); uc035HttpSame('UC035_GRANTS_NOT_ENABLED', $response['json']['error']);
    });
    foreach (['0', 'true', '1 ', ''] as $flag) {
        $test('Exact flag gate rejects ' . var_export($flag, true), function () use ($request, $ini, $flag): void {
            file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\n" . 'SIF_ENV="test"' . "\n" . 'SIF_UC035_GRANTS_ENABLED="' . $flag . '"' . "\n");
            uc035HttpSame(503, $request('POST', '{}')['status']);
        });
    }
    foreach (['production', 'preproduction', 'local', ''] as $environment) {
        $test('Enabled flag cannot open environment ' . var_export($environment, true), function () use ($request, $ini, $environment): void {
            file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\n" . 'SIF_ENV="' . $environment . '"' . "\nSIF_UC035_GRANTS_ENABLED=1\n");
            uc035HttpSame(503, $request('POST', '{}')['status']);
        });
    }
    foreach (['GET', 'PUT', 'DELETE', 'HEAD'] as $method) {
        $test('Private runtime-loaded gate enforces POST for ' . $method, function () use ($request, $ini, $method): void {
            file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\nSIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=1\n");
            $response = $request($method); uc035HttpSame(405, $response['status']);
            uc035HttpSame('POST', $response['headers']['allow'] ?? null);
        });
    }
    foreach (['src/autoload.php', 'src/Http/JsonResponse.php'] as $missingDependency) {
        $test('Missing runtime dependency ' . $missingDependency . ' returns controlled JSON 503',
            function () use ($request, $ini, $fixture, $missingDependency): void {
                file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\nSIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=1\n");
                $file = $fixture . '/' . $missingDependency;
                rename($file, $file . '.saved');
                try {
                    $response = $request('POST', '{}');
                    uc035HttpSame(503, $response['status']);
                    uc035HttpSame(false, $response['json']['ok'] ?? null);
                    uc035HttpSame(true, is_string($response['json']['error'] ?? null));
                } finally {
                    rename($file . '.saved', $file);
                }
            });
    }
    $test('Payload larger than 8192 bytes is 413 before application config', function () use ($request, $ini): void {
        file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\nSIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=1\n");
        $response = $request('POST', str_repeat('x', 8193));
        uc035HttpSame(413, $response['status']); uc035HttpSame(false, $response['json']['ok']);
    });
    $test('Grant flag ON cannot bypass read flag OFF', function () use ($request, $ini): void {
        file_put_contents($ini, "SIF_ENV=test\nSIF_UC035_READ_ENABLED=0\nSIF_UC035_GRANTS_ENABLED=1\n");
        uc035HttpSame(503, $request('POST', '{}')['status']);
    });
    $test('Query parameters cannot activate flag OFF', function () use ($request, $ini): void {
        file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\nSIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=0\n");
        $response = $request('POST', '{}', '?SIF_UC035_GRANTS_ENABLED=1&SIF_ENV=test');
        uc035HttpSame(503, $response['status']);
    });
    $test('Ambiguous private INI files fail closed', function () use ($request, $ini, $temporary): void {
        file_put_contents($ini, "SIF_UC035_READ_ENABLED=1\nSIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=1\n");
        mkdir($temporary . '/private/config', 0700, true);
        file_put_contents($temporary . '/private/config/runtime-secrets.ini', "SIF_ENV=test\nSIF_UC035_GRANTS_ENABLED=1\n");
        $response = $request('POST', '{}');
        uc035HttpSame(503, $response['status']); uc035HttpSame('UC035_RUNTIME_UNAVAILABLE', $response['json']['error']);
    });
} catch (Throwable $exception) {
    ++$failed;
    echo 'FAIL HTTP fixture setup: ' . $exception->getMessage() . "\n";
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    uc035HttpRemove($temporary);
}

echo "UC035 grant loopback HTTP boundary: {$passed} PASS, {$failed} FAIL; config sentinel, no DB or external services.\n";
exit($failed === 0 ? 0 : 1);
