<?php
declare(strict_types=1);

// Pure constructor and target-boundary regression; no sockets, BD or secrets.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/SifInternalDocumentClient.php';
$path = '/api/documents/download.php';
$secret = str_repeat('t', 40);
$cases = [
    ['TEST IPv6 loopback', 'test', '1', 'http://[::1]:18080' . $path, true],
    ['TEST IPv4 loopback', 'test', '1', 'http://127.0.0.1:18080' . $path, true],
    ['TEST localhost', 'test', '1', 'http://localhost:18080' . $path, true],
    ['TEST external HTTP rejected', 'test', '1', 'http://example.com' . $path, false],
    ['TEST production HTTPS rejected', 'test', '1', 'https://pay.prisma.cat' . $path, false],
    ['TEST disabled HTTP rejected', 'test', '0', 'http://[::1]:18080' . $path, false],
    ['DEV expected HTTPS', 'development', '0', 'https://pay-dev.prisma.cat' . $path, true],
    ['DEV prod HTTPS rejected', 'development', '0', 'https://pay.prisma.cat' . $path, false],
    ['DEV local HTTP rejected', 'development', '1', 'http://[::1]:18080' . $path, false],
    ['TEST wrong path rejected', 'test', '1', 'http://127.0.0.1:18080/api/factures/issue.php', false],
    ['TEST userinfo rejected', 'test', '1', 'http://user@localhost:18080' . $path, false],
    ['TEST query rejected', 'test', '1', 'http://localhost:18080' . $path . '?x=1', false],
];
$vars = ['SIF_ENV', 'SIF_INTERNAL_API_ALLOW_HTTP', 'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET'];
$old = [];
foreach ($vars as $name) $old[$name] = getenv($name);
$pass = 0;
$fail = 0;
try {
    foreach ($cases as [$label, $env, $http, $url, $expected]) {
        putenv('SIF_ENV=' . $env);
        putenv('SIF_INTERNAL_API_ALLOW_HTTP=' . $http);
        putenv('SIF_INTERNAL_API_KEY_ID=test-key');
        putenv('SIF_INTERNAL_API_SECRET=' . $secret);
        $allowed = true;
        try { new SifInternalDocumentClient($url, $path, 'test-key', $secret); }
        catch (Throwable $e) { $allowed = false; }
        if ($allowed === $expected) { ++$pass; echo "PASS $label\n"; }
        else { ++$fail; fwrite(STDERR, "FAIL $label\n"); }
    }
} finally {
    foreach ($old as $name => $value) {
        if ($value === false) putenv($name);
        else putenv($name . '=' . $value);
    }
}
echo "UC-001 document target: $pass PASS, $fail FAIL\n";
exit($fail === 0 ? 0 : 1);
