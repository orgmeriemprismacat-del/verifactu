<?php

declare(strict_types=1);

// Synthetic isolated filesystem; no real source changes, SQL, HTTP or config.
$load = require dirname(__DIR__, 2) . '/documentacio/05-proves-i-evidencies/UC-077/load-candidate-provenance.php';
$root = sys_get_temp_dir() . '/uc077-provenance-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$put = static function (string $path, string $bytes) use ($root): void {
    $full = $root . '/' . $path;
    if (!is_dir(dirname($full))) { mkdir(dirname($full), 0700, true); }
    file_put_contents($full, $bytes);
};
$blob = static fn (string $bytes): string => sha1('blob ' . strlen($bytes) . "\0" . $bytes);
$historical = ['files' => [['path' => 'sif/src/a.php', 'candidate_blob_sha' => $blob('old')]], 'additional_integration_file_blobs' => []];
$raw = json_encode($historical, JSON_THROW_ON_ERROR);
$put('sif/src/a.php', 'new'); $put('web/b.php', 'web');
$deployment = ['sifFiles' => ['src/a.php'], 'webFiles' => ['b.php'], 'webRuntimeFiles' => []];
$put('sif/config/pay-domain-deployment.json', json_encode($deployment, JSON_THROW_ON_ERROR));
$layer = ['schema' => 'UC077_CANDIDATE_PROVENANCE_V1', 'base_main_sha' => 'cf062bcf0260d551f0c0f2d6dfd4471adfbc718c',
    'historical_manifest_sha256' => hash('sha256', $raw), 'approval' => 'PROPOSED_PENDING_REVIEW',
    'historical_files' => ['sif/src/a.php' => ['historical_blob_sha' => $blob('old'), 'candidate_blob_sha' => $blob('new'), 'base_main_blob_sha' => $blob('old'), 'action' => 'UC077_ADAPTED', 'reason' => 'Synthetic reviewed change']],
    'release_sources' => ['sif/src/a.php' => $blob('new'), 'web/b.php' => $blob('web')],
    'inventory' => ['sifFiles' => 1, 'webFiles' => 1, 'webRuntimeFiles' => 0]];
$failed = 0; $passed = 0;
$case = static function (string $label, callable $change, bool $reject = true) use ($root, $put, $load, $raw, $historical, $layer, &$failed, &$passed): void {
    $candidate = $layer;
    try {
        $change($candidate);
        $put('documentacio/04-casos-us/UC-077/2026-10-26-candidate-provenance.json', json_encode($candidate, JSON_THROW_ON_ERROR));
        ob_start();
        try { $load($root, $raw, $historical); } finally { ob_end_clean(); }
        if ($reject) { throw new LogicException('Tampered provenance was accepted'); }
        ++$passed; echo "[PASS] {$label}\n";
    } catch (RuntimeException $error) {
        if ($reject) { ++$passed; echo "[PASS] {$label} rejected\n"; }
        else { ++$failed; fwrite(STDERR, "[FAIL] {$label}: {$error->getMessage()}\n"); }
    } catch (Throwable $error) {
        ++$failed; fwrite(STDERR, "[FAIL] {$label}: {$error->getMessage()}\n");
    } finally {
        if (is_link($root . '/sif/src')) { unlink($root . '/sif/src'); }
        if (is_link($root . '/sif/src/a.php')) { unlink($root . '/sif/src/a.php'); }
        $put('sif/src/a.php', 'new'); $put('web/b.php', 'web');
    }
};
try {
    $case('valid explicit candidate retains historical identity', static function (&$x): void {}, false);
    $case('changed release bytes', static function (&$x) use ($put): void { $put('web/b.php', 'tampered'); });
    $case('deleted release source', static function (&$x) use ($root): void { unlink($root . '/web/b.php'); });
    $case('same count different release path', static function (&$x): void { $x['release_sources']['web/other.php'] = $x['release_sources']['web/b.php']; unset($x['release_sources']['web/b.php']); });
    $case('omitted historical source', static function (&$x): void { $x['historical_files'] = []; });
    $case('replaced historical origin', static function (&$x): void { $x['historical_files']['sif/src/a.php']['historical_blob_sha'] = str_repeat('0', 40); });
    $case('missing adaptation reason', static function (&$x): void { $x['historical_files']['sif/src/a.php']['reason'] = ''; });
    $case('adaptation disguised as unchanged', static function (&$x): void { $x['historical_files']['sif/src/a.php']['action'] = 'UNCHANGED'; });
    $case('adaptation disguised as integrated main', static function (&$x): void { $x['historical_files']['sif/src/a.php']['action'] = 'MAIN_INTEGRATED'; });
    $case('unknown action', static function (&$x): void { $x['historical_files']['sif/src/a.php']['action'] = 'SKIP'; });
    $case('unbound historical manifest', static function (&$x): void { $x['historical_manifest_sha256'] = str_repeat('0', 64); });
    $case('different main base', static function (&$x): void { $x['base_main_sha'] = str_repeat('0', 40); });
    $case('invented approval', static function (&$x): void { $x['approval'] = 'APPROVED'; });
    $case('wrong release inventory', static function (&$x): void { $x['inventory']['sifFiles'] = 2; });
    $case('symlink file', static function (&$x) use ($root): void { unlink($root . '/sif/src/a.php'); symlink($root . '/web/b.php', $root . '/sif/src/a.php'); });
    $case('symlink directory', static function (&$x) use ($root): void { unlink($root . '/sif/src/a.php'); rmdir($root . '/sif/src'); symlink($root . '/web', $root . '/sif/src'); });
} finally {
    $scan = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($scan as $entry) { $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir($root);
}
echo "UC077 provenance: {$passed} passed, {$failed} failed; synthetic filesystem only\n";
exit($failed ? 1 : 0);
