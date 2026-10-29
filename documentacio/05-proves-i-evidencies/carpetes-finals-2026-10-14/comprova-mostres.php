<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if ($root === false || !is_dir($root)) {
    fwrite(STDERR, "Usage: php comprova-mostres.php /path/to/audited-checkout-or-samples\n");
    exit(2);
}
// Frozen read-only evidence: verify every blob before including any source.
$pins = [
    'web/GiftCheckoutToken.php' => '6f585b1fd1900457c7f2f92169b698880160752d',
    'web/PHPMailerAutoload.php' => '2f9985006a2dfd6459c50c1aab9d5af11f56aa35',
    'web/realitzaPagamentGrupAutomatic.php' => '240bb671b7dc96ccc24c3a86f27506f48fc31796',
    'intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php' => '2baa1dd17eef3a195bd03bd4cc4998771526647d',
];
foreach ($pins as $relative => $expected) {
    $path = realpath($root . '/' . $relative);
    if ($path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
        fwrite(STDERR, 'Source missing/outside root: ' . $relative . PHP_EOL);
        exit(2);
    }
    $bytes = file_get_contents($path);
    if ($bytes === false || sha1('blob ' . strlen($bytes) . "\0" . $bytes) !== $expected) {
        fwrite(STDERR, 'Snapshot mismatch: ' . $relative . PHP_EOL);
        exit(2);
    }
}

$results = [];
function checkCase(string $name, callable $test): void {
    global $results;
    try {
        if ($test() !== true) throw new RuntimeException('Assertion failed');
        $results[] = ['name' => $name, 'passed' => true];
    } catch (Throwable $e) {
        $results[] = ['name' => $name, 'passed' => false, 'error' => get_class($e)];
    }
}
function rejects(callable $test): bool {
    try { $test(); return false; } catch (RuntimeException $e) { return true; }
}
putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=' . str_repeat('s', 64));
putenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
require $root . '/web/GiftCheckoutToken.php';
checkCase('gift round-trip, synthetic secret', fn() => GiftCheckoutToken::verify(GiftCheckoutToken::issue(17)) === 17);
checkCase('gift invalid id rejected', fn() => rejects(fn() => GiftCheckoutToken::issue(0)));
checkCase('gift altered signature rejected', function () {
    $parts = explode('.', GiftCheckoutToken::issue(17));
    $parts[2] = ($parts[2][0] === 'A' ? 'B' : 'A') . substr($parts[2], 1);
    return rejects(fn() => GiftCheckoutToken::verify(implode('.', $parts)));
});
checkCase('gift expired token rejected', function () {
    $payload = '17.' . (time() - 60);
    $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, str_repeat('s', 64), true)), '+/', '-_'), '=');
    return rejects(fn() => GiftCheckoutToken::verify($payload . '.' . $sig));
});
checkCase('gift missing secret rejected', function () {
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET');
    return rejects(fn() => GiftCheckoutToken::issue(17));
});
foreach (['GET', 'POST'] as $method) {
    checkCase('intranet tombstone ' . $method . ' remains 410 without mutation', function () use ($root, $method) {
        $_SERVER['REQUEST_METHOD'] = $method;
        ob_start();
        include $root . '/intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php';
        $body = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        return http_response_code() === 410 && $body['ok'] === false && $body['mutation_performed'] === false;
    });
}
echo json_encode(['tests' => $results, 'passed' => count(array_filter($results, fn($x) => $x['passed'])), 'total' => count($results)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(count(array_filter($results, fn($x) => !$x['passed'])) ? 1 : 0);
