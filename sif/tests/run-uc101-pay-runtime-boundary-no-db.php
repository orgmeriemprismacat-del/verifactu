<?php

declare(strict_types=1);

// UC-101: isolated PHP CLI tests for the actual PAY router and HTTP entrypoint.
// No DB, HTTP listener, DNS, secrets or checkout writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\PayWebRouter;

$passed = 0;
$assert = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException("UC-101 FAIL: $label");
    }
    ++$passed;
};

$hostFor = [
    'development' => 'pay-dev.prisma.cat',
    'test' => 'pay-test.prisma.cat',
    'preproduction' => 'pay-pre.prisma.cat',
    'production' => 'pay.prisma.cat',
];
foreach ($hostFor as $environment => $host) {
    $assert(PayWebRouter::expectedPayHost($environment) === $host, "expected host $environment");
    $assert(PayWebRouter::isExpectedPayHost($environment, $host), "host match $environment");
    $assert(PayWebRouter::isExpectedPayHost($environment, strtoupper($host)), "DNS case $environment");
    foreach ([$host . ':443', $host . '.', ' ' . $host, $host . '.attacker.invalid',
        "evil@$host", "$host\r\nInjected: yes", '', 'www.prisma.cat'] as $bad) {
        $assert(!PayWebRouter::isExpectedPayHost($environment, $bad),
            "reject untrusted host $environment");
    }
    foreach ($hostFor as $otherEnvironment => $otherHost) {
        if ($environment === $otherEnvironment) continue;
        $assert(!PayWebRouter::isExpectedPayHost($environment, $otherHost),
            "reject $otherEnvironment host on $environment");
    }
}
$assert(PayWebRouter::expectedPayHost('local') === null, 'local not a public deployment');
$assert(PayWebRouter::expectedPayHost('') === null, 'missing SIF_ENV fails');
$assert(!PayWebRouter::isExpectedPayHost('unknown', 'pay.prisma.cat'), 'unknown fails closed');

// Private checkout must not be public itself, below it, OR a parent of it.
$tmp = sys_get_temp_dir() . '/uc101-pay-root-' . bin2hex(random_bytes(8));
$public = $tmp . '/public';
$private = $tmp . '/private/checkout';
$publicChild = $public . '/checkout';
$sibling = $tmp . '/public-backup';
foreach ([$public, $private, $publicChild, $sibling] as $directory) {
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new RuntimeException('Unable to create isolated runtime fixture');
    }
}
file_put_contents($private . '/file.txt', 'fixture');
$remove = static function (string $path) use (&$remove): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') $remove($path . '/' . $entry);
    }
    rmdir($path);
};

try {
    $assert(PayWebRouter::privateCheckoutRoot($private, $public) === realpath($private),
        'private sibling accepted');
    $assert(PayWebRouter::privateCheckoutRoot($sibling, $public) === realpath($sibling),
        'similarly named public-backup is disjoint');
    foreach ([$public, $publicChild, $tmp, dirname($tmp), '/',
        'private/checkout', '', $tmp . '/missing', $private . '/file.txt'] as $candidate) {
        $assert(PayWebRouter::privateCheckoutRoot($candidate, $public) === false,
            'unsafe runtime rejected: ' . basename($candidate));
    }
    if (function_exists('symlink') && @symlink($publicChild, $tmp . '/public-link')) {
        $assert(PayWebRouter::privateCheckoutRoot($tmp . '/public-link', $public) === false,
            'symlink into public rejected');
    }
    if (function_exists('symlink') && @symlink($private, $tmp . '/private-link')) {
        $assert(PayWebRouter::privateCheckoutRoot($tmp . '/private-link', $public) === realpath($private),
            'symlink to a real private directory resolves safely');
    }

    // Invoke the real public/pay-web.php (no fake route implementation).
    // In PHP CLI, a shutdown marker records the response code after exit.
    // 404 is a deliberately unknown route; 421 must happen before token routing.
    $code = <<<'PHP'
register_shutdown_function(static function (): void {
    echo "\nUC101_HTTP_STATUS=" . (string) http_response_code() . "\n";
});
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = (string) getenv('UC101_TEST_URI');
$_SERVER['HTTP_HOST'] = (string) getenv('UC101_TEST_HOST');
require (string) getenv('UC101_PAY_ENTRYPOINT');
PHP;
    $invoke = static function (string $env, string $host, string $uri, string $root) use ($code, $assert): array {
        $secrets = sys_get_temp_dir() . '/uc101-absent-' . getmypid() . '.ini';
        $proc = proc_open([PHP_BINARY, '-r', $code], [
            ['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'],
        ], $pipes, null, [
            'PATH' => (string) getenv('PATH'),
            'SIF_ENV' => $env,
            'SIF_RUNTIME_SECRETS_FILE' => $secrets,
            'SIF_PAY_WEB_ROOT' => $root,
            'UC101_TEST_URI' => $uri,
            'UC101_TEST_HOST' => $host,
            'UC101_PAY_ENTRYPOINT' => dirname(__DIR__) . '/public/pay-web.php',
        ]);
        if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP CLI');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $status = proc_close($proc);
        $assert($status === 0, 'PHP child clean process exit');
        $assert($stderr === '', 'No PHP warnings/errors/secret leakage');
        preg_match('/UC101_HTTP_STATUS=(\d+)\n/', (string) $stdout, $matches);
        $assert(isset($matches[1]), 'Actual response status recorded');
        return [(int) ($matches[1] ?? 0), (string) $stdout];
    };
    foreach ($hostFor as $environment => $host) {
        [$status] = $invoke($environment, $host, '/not-a-checkout-route', $private);
        $assert($status === 404, 'valid host reaches routing: ' . $environment);
        foreach (['pay.prisma.cat', 'pay-pre.prisma.cat', 'evil.invalid', $host . ':443', ''] as $invalid) {
            if ($invalid === $host) continue;
            [$status, $body] = $invoke($environment, $invalid, '/confirmacio/SENSITIVE_TOKEN', $private);
            $assert($status === 421, 'wrong host denied before rendering: ' . $environment);
            $assert(!str_contains($body, 'SENSITIVE_TOKEN'), 'no echoed checkout token');
        }
    }
    [$status] = $invoke('development', 'pay-dev.prisma.cat',
        '/ajax/mostrar_footer_2.php', $tmp);
    $assert($status === 503, 'checkout public ancestor unavailable');
    [$status] = $invoke('development', 'pay-dev.prisma.cat',
        '/ajax/mostrar_footer_2.php', $publicChild);
    $assert($status === 503, 'checkout inside public unavailable');
    [$status] = $invoke('development', 'pay-dev.prisma.cat',
        '/ajax/mostrar_footer_2.php', $private);
    $assert($status === 503, 'missing private handler not executed');
} finally {
    $remove($tmp);
}

echo "UC-101 PAY runtime: $passed PASS, 0 FAIL (PHP CLI, no DB/HTTP)\n";
