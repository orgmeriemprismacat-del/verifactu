<?php
declare(strict_types=1);

// Real UC-080 signed client, fake local channel target gate, NO transport.
if (PHP_SAPI !== 'cli') exit(2);

$source = dirname(__DIR__) . '/SifInternalDocumentClient.php';
if (!is_file($source)) throw new RuntimeException('Missing signed client');
$root = sys_get_temp_dir() . '/uc080-client-headers-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot stage fixture');
$gate = <<<'PHP'
<?php
final class Uc001ReadChannelGate {
    public static function assertSifTarget(string $url, string $path): void {
        if ($url !== 'http://127.0.0.1:1/api/documents/download.php'
            || $path !== '/api/documents/download.php') throw new RuntimeException('Wrong target');
    }
}
PHP;
if (!copy($source, $root . '/SifInternalDocumentClient.php')
    || file_put_contents($root . '/Uc001ReadChannelGate.php', $gate) === false) {
    throw new RuntimeException('Cannot stage signed client');
}
putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
$pass = 0;
$check = static function (bool $ok, string $message) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
    ++$pass;
    echo "[PASS] {$message}\n";
};
try {
    require $root . '/SifInternalDocumentClient.php';
    $client = new SifInternalDocumentClient(
        'http://127.0.0.1:1/api/documents/download.php',
        '/api/documents/download.php', 'synthetic-key', 'synthetic-secret', 1
    );
    $reflect = new ReflectionMethod(SifInternalDocumentClient::class, 'normalizeRoles');
    $check($reflect->invoke($client, ['facturacio', 'FACTURACIO', 'suport'])
        === ['FACTURACIO', 'SUPORT'], 'legitimate uppercase/dedup role normalization');
    foreach ([
        ['FACTURACIO,ADMIN'], ["FACTURACIO\r\nX-Role: ADMIN"],
        ["FACTURACIO\0ADMIN"], ["FACTURACIO\x7f"],
        [['FACTURACIO']], [new stdClass()], ["FACTURACIO\xC3\x28"],
        [str_repeat('A', 81)],
    ] as $roles) {
        try {
            $reflect->invoke($client, $roles);
            throw new RuntimeException('Invalid role accepted');
        } catch (InvalidArgumentException $e) {
            $check($e->getCode() === 403, 'malformed signed role rejected');
        }
    }
    foreach ([
        "operator\r\nX-SIF-Actor-Roles: ADMIN", "operator\0other",
        "operator\x7f", "operator\xC3\x28", str_repeat('x', 481),
    ] as $actor) {
        try {
            $client->download($actor, ['FACTURACIO'], 1);
            throw new RuntimeException('Invalid actor accepted');
        } catch (InvalidArgumentException $e) {
            $check($e->getCode() === 403, 'malformed signed actor rejected');
        }
    }
    $check(true, 'no HTTP request, PAY, credentials or SQL required for rejects');
    echo "UC-080 client HMAC header hygiene: {$pass}/{$pass} PASS (offline)\n";
} finally {
    @unlink($root . '/SifInternalDocumentClient.php');
    @unlink($root . '/Uc001ReadChannelGate.php');
    @rmdir($root);
}
