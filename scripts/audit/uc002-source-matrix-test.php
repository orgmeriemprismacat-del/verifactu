<?php
declare(strict_types=1);

require __DIR__ . '/uc002-source-matrix.php';
$root = sys_get_temp_dir() . '/uc002-matrix-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
$source = $root . '/source.php';
$canonical = $root . '/canonical.php';
$entry = [
    'source' => 'source.php', 'canonical' => 'canonical.php',
    'source_sha' => uc002GitBlob('source'), 'canonical_sha' => uc002GitBlob('source'),
    'policy' => 'reviewed_exact', 'owner' => 'fixture',
];
$checks = 0;
$check = static function (string $state) use ($root, &$entry, &$checks): void {
    $found = uc002SourceRow($root, $entry)['state'];
    if ($found !== $state) {
        throw new RuntimeException("Expected {$state}; got {$found}");
    }
    ++$checks;
};
try {
    file_put_contents($source, 'source');
    file_put_contents($canonical, 'source');
    $check('ja consolidat');
    file_put_contents($canonical, 'adapted');
    $entry['policy'] = 'reviewed_adaptation';
    $entry['canonical_sha'] = uc002GitBlob('adapted');
    $check('adaptat');
    $entry['policy'] = 'retired';
    $check('substituït');
    unlink($canonical);
    $check('pendent de promoció');
    file_put_contents($canonical, 'changed without review');
    $check('pendent de determinar');
    unlink($source);
    $check('pendent de determinar');
    $entry['source_sha'] = uc002GitBlob('wrong origin');
    file_put_contents($source, 'source');
    $check('pendent de determinar');
    echo "PASS {$checks}/{$checks} UC-002 source classifications (synthetic files; no DB/HTTP)\n";
} finally {
    @unlink($source);
    @unlink($canonical);
    @rmdir($root);
}
