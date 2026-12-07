<?php

declare(strict_types=1);

// Exercise the real signed document endpoint with synthetic failing config,
// never connecting to a database, hosting, SMTP or external network.
if (PHP_SAPI !== 'cli') {
    exit(2);
}

// Keep test progress buffered: the included endpoint sets response codes and
// headers repeatedly while each synthetic request is captured separately.
ob_start();

$source = dirname(__DIR__) . '/public/api/documents/download.php';
if (!is_file($source)) {
    throw new RuntimeException('Missing canonical document endpoint');
}

$root = sys_get_temp_dir() . '/uc080-http-errors-' . bin2hex(random_bytes(8));
$routeDir = $root . '/public/api/documents';
$srcDir = $root . '/src';
$configDir = $root . '/config';
foreach ([$routeDir, $srcDir, $configDir] as $dir) {
    if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create synthetic runtime fixture');
    }
}

$route = $routeDir . '/download.php';
$autoload = $srcDir . '/autoload.php';
$config = $configDir . '/sif.php';
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('[FAIL] ' . $message);
    }
    ++$passed;
    echo '[PASS] ' . $message . PHP_EOL;
};

$syntheticConfig = <<<'PHP'
<?php
$case = getenv('UC080_SYNTHETIC_HTTP_ERROR');
if ($case === 'runtime') {
    throw new \RuntimeException('private configuration SENTINEL-RUNTIME');
}
if ($case === 'pdo') {
    throw new \PDOException('private SQL and DSN SENTINEL-PDO');
}
if ($case === 'storage') {
    throw \Prisma\Sif\Exception\SifException::unavailable('private document root SENTINEL-STORAGE');
}
if ($case === 'forbidden') {
    throw \Prisma\Sif\Exception\SifException::forbidden('Document access denied');
}
if ($case === 'conflict') {
    throw \Prisma\Sif\Exception\SifException::conflict('Document integrity check failed');
}
throw new \RuntimeException('Unexpected test fixture');
PHP;

try {
    if (!copy($source, $route)
        || file_put_contents($autoload,
            '<?php require ' . var_export(dirname(__DIR__) . '/src/autoload.php', true) . ';'
        ) === false
        || file_put_contents($config, $syntheticConfig) === false) {
        throw new RuntimeException('Could not stage canonical endpoint');
    }

    $invoke = static function (string $method, string $scenario) use ($route): array {
        $_SERVER['REQUEST_METHOD'] = $method;
        putenv('UC080_SYNTHETIC_HTTP_ERROR=' . $scenario);
        http_response_code(200);
        ob_start();
        try {
            include $route;
        } finally {
            $body = ob_get_clean();
        }

        return [
            'status' => http_response_code(),
            'body' => $body,
            'json' => json_decode($body, true),
        ];
    };

    $get = $invoke('GET', 'runtime');
    $check($get['status'] === 405, 'GET rejected before loading configuration');
    $check(($get['json']['error'] ?? null) === 'Method not allowed', 'GET has stable safe error');

    foreach (['runtime' => 500, 'pdo' => 500, 'storage' => 503] as $kind => $status) {
        $result = $invoke('POST', $kind);
        $check($result['status'] === $status, $kind . ' status preserved');
        $check(($result['json']['error'] ?? null) === 'Document service unavailable',
            $kind . ' server error is redacted');
        $check(!str_contains($result['body'], 'SENTINEL-')
            && !str_contains($result['body'], 'private'),
            $kind . ' does not expose private exception contents');
    }

    foreach ([
        'forbidden' => [403, 'Document access denied'],
        'conflict' => [409, 'Document integrity check failed'],
    ] as $kind => [$expectedStatus, $expectedError]) {
        $result = $invoke('POST', $kind);
        $check($result['status'] === $expectedStatus, $kind . ' client status preserved');
        $check(($result['json']['error'] ?? null) === $expectedError,
            $kind . ' safe client error remains compatible');
    }

    echo "UC-080 document HTTP errors: {$passed} PASS, 0 FAIL" . PHP_EOL;
} finally {
    putenv('UC080_SYNTHETIC_HTTP_ERROR');
    foreach ([$route, $autoload, $config] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$routeDir, dirname($routeDir), dirname(dirname($routeDir)), $srcDir, $configDir, $root] as $dir) {
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }
    ob_end_flush();
}
