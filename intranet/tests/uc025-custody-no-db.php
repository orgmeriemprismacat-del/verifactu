<?php

declare(strict_types=1);

// Real TpvStatementEvidenceStore class, real temporary filesystem, NO bank data.
require dirname(__DIR__) . '/TpvStatementEvidenceStore.php';
// Only a size constant is required by the store; do not load a CSV parser or
// require mbstring for this independent custody test.
final class TpvStatementParser { public const MAX_BYTES = 5242880; }

$base = sys_get_temp_dir() . '/uc025-evidence-' . bin2hex(random_bytes(8));
$root = $base . '/private';
$public = $base . '/public';
mkdir($base, 0700);
mkdir($root, 0700);
mkdir($public, 0700);
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $label);
    ++$passed;
    echo '[PASS] ', $label, PHP_EOL;
};
$reject = static function (callable $work, string $label) use ($check): void {
    try {
        $work();
        throw new RuntimeException('[FAIL] ' . $label . ': accepted');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
        $check(true, $label);
    }
};
try {
    $store = new TpvStatementEvidenceStore($root, $public);
    $bytes = "Synthetic TPV CSV custody fixture; NOT banking data\n";
    $hash = hash('sha256', $bytes);
    $target = $root . '/' . $hash . '.tpv';
    $check($store->put($bytes) === $hash, 'new custody hash is exact');
    $check((fileperms($target) & 0777) === 0600, 'new custody file has mode 0600');
    $check($store->put($bytes) === $hash, 'existing private custody is idempotent');

    chmod($target, 0644);
    $reject(fn () => $store->put($bytes), 'world-readable existing evidence rejected');
    $check(file_get_contents($target) === $bytes, 'unsafe file is not overwritten');
    chmod($target, 0600);
    $check($store->put($bytes) === $hash, 'owner-only file accepted after operator correction');

    chmod($root, 0777);
    $reject(fn () => new TpvStatementEvidenceStore($root, $public),
        'world-writable root rejected on construction');
    $reject(fn () => $store->put($bytes), 'root mode drift rejected on reuse');
    chmod($root, 0700);
    $check($store->put($bytes) === $hash, 'safe root accepted after correction');

    $reject(fn () => new TpvStatementEvidenceStore($public, $public),
        'public custody directory rejected');
    file_put_contents($target, 'corrupted');
    $reject(fn () => $store->put($bytes), 'modified bytes rejected');
} finally {
    @chmod($root, 0700);
    foreach (glob($root . '/*') ?: [] as $file) @unlink($file);
    @rmdir($root);
    @rmdir($public);
    @rmdir($base);
}
echo "UC025 TPV filesystem custody: $passed PASS / 0 FAIL\n";
