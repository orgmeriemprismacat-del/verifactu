<?php
declare(strict_types=1);

require __DIR__ . '/uc002-source-matrix.php';

$root = sys_get_temp_dir() . '/uc002-matrix-' . bin2hex(random_bytes(6));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Could not make private temporary fixture');
}
$source = $root . '/source.php';
$canonical = $root . '/canonical.php';
$entry = [
    'source' => 'source.php', 'canonical' => 'canonical.php',
    'source_sha' => uc002GitBlob('source'),
    'canonical_sha' => uc002GitBlob('source'),
    'policy' => 'reviewed_exact', 'owner' => 'synthetic fixture',
];
$checks = 0;
$assert = static function (bool $value, string $label) use (&$checks): void {
    if (!$value) {
        throw new RuntimeException('FAIL ' . $label);
    }
    ++$checks;
};
$check = static function (string $state, string $reason, bool $pinned) use ($root, &$entry, $assert): void {
    $row = uc002SourceRow($root, $entry);
    $assert($row['state'] === $state, 'state ' . $state . ' (actual ' . $row['state'] . ')');
    $assert($row['reason'] === $reason, 'reason ' . $reason . ' (actual ' . $row['reason'] . ')');
    $assert($row['pinned_match'] === $pinned, 'pinned ' . ($pinned ? 'true' : 'false'));
};
try {
    file_put_contents($source, 'source');
    file_put_contents($canonical, 'source');
    $check('ja consolidat', 'REVIEWED_EXACT_SOURCE', true);

    file_put_contents($canonical, 'adapted');
    $entry['policy'] = 'reviewed_adaptation';
    $entry['canonical_sha'] = uc002GitBlob('adapted');
    $check('adaptat', 'REVIEWED_CANONICAL_ADAPTATION', true);
    $entry['policy'] = 'retired';
    $check('substituït', 'REVIEWED_TOMBSTONE', true);

    unlink($canonical);
    $check('pendent de determinar', 'CANONICAL_ABSENT', false); // Regression: expected to exist.
    $entry['policy'] = 'needs_promotion';
    $entry['canonical_sha'] = null;
    $check('pendent de promoció', 'EXPECTED_PROMOTION_GAP', true); // Expected absent.

    file_put_contents($canonical, 'unexpected promotion');
    $check('pendent de determinar', 'CANONICAL_BLOB_DRIFT', false);
    $entry['canonical_sha'] = uc002GitBlob('expected promotion');
    $entry['policy'] = 'reviewed_adaptation';
    $check('pendent de determinar', 'CANONICAL_BLOB_DRIFT', false);
    file_put_contents($canonical, 'expected promotion');
    $check('adaptat', 'REVIEWED_CANONICAL_ADAPTATION', true);

    // Matching hashes alone cannot validate a contradictory policy in the
    // manifest. The former implementation returned pinned_match=true here.
    $entry['policy'] = 'reviewed_exact';
    $check('pendent de determinar', 'PINNED_POLICY_INCONSISTENT', false);
    $entry['policy'] = 'needs_promotion';
    $check('pendent de determinar', 'PINNED_POLICY_INCONSISTENT', false);
    $entry['policy'] = 'unknown';
    $check('pendent de determinar', 'PINNED_POLICY_INCONSISTENT', false);
    $entry['policy'] = 'retired';
    $check('substituït', 'REVIEWED_TOMBSTONE', true);
    $entry['policy'] = 'reviewed_adaptation';

    unlink($source);
    $check('pendent de determinar', 'SOURCE_ABSENT', false);
    file_put_contents($source, 'source changed');
    $check('pendent de determinar', 'SOURCE_BLOB_DRIFT', false);
    file_put_contents($source, 'source');

    unlink($canonical);
    mkdir($canonical, 0700);
    $check('pendent de determinar', 'CANONICAL_NOT_REGULAR', false);
    rmdir($canonical);

    if (function_exists('symlink')) {
        symlink($source, $canonical);
        $check('pendent de determinar', 'CANONICAL_SYMLINK', false);
        unlink($canonical);
        $outside = tempnam(sys_get_temp_dir(), 'uc002-outside-');
        if ($outside === false) {
            throw new RuntimeException('Could not make outside fixture');
        }
        file_put_contents($outside, 'unrelated data');
        try {
            symlink($outside, $canonical);
            $check('pendent de determinar', 'CANONICAL_SYMLINK', false);
            unlink($canonical);
        } finally {
            @unlink($outside);
        }
    }

    $entry['source'] = '../outside.php';
    $check('pendent de determinar', 'SOURCE_INVALID_PATH', false);
    $entry['source'] = 'source.php';
    $entry['canonical'] = 'missing/../canonical.php';
    $check('pendent de determinar', 'CANONICAL_INVALID_PATH', false);
    $entry['canonical'] = 'canonical.php';

    // A missing parent directory may mean a partial checkout. Never classify
    // it as the expected absence of an unpromoted source file.
    $entry['canonical'] = 'nested/missing.js';
    $entry['canonical_sha'] = null;
    $entry['policy'] = 'needs_promotion';
    $check('pendent de determinar', 'CANONICAL_PARENT_ABSENT', false);
    file_put_contents($root . '/nested', 'not a directory');
    $check('pendent de determinar', 'CANONICAL_PARENT_NOT_DIRECTORY', false);
    unlink($root . '/nested');
    if (function_exists('symlink') && @symlink($root, $root . '/nested')) {
        $check('pendent de determinar', 'CANONICAL_SYMLINK', false);
        unlink($root . '/nested');
    }
    mkdir($root . '/nested', 0700);
    $check('pendent de promoció', 'EXPECTED_PROMOTION_GAP', true);
    rmdir($root . '/nested');
    $entry['canonical'] = 'canonical.php';

    // The source inventory itself must not reference the live fiscal writers or
    // any paths outside the agreed original/codi-drive → intranet comparison.
    $matrix = uc002Matrix();
    $assert(count($matrix) === 8, 'pinned eight sources');
    $destinations = [];
    foreach ($matrix as $item) {
        $assert(!isset($destinations[$item['canonical']]), 'unique destination');
        $destinations[$item['canonical']] = true;
        $assert(str_starts_with($item['canonical'], 'intranet/'), 'canonical intranet only');
        $assert(str_starts_with($item['source'], 'original/')
            || str_starts_with($item['source'], 'codi-drive/'), 'read-only source tree');
        $assert(preg_match('/^[0-9a-f]{40}$/D', $item['source_sha']) === 1, 'source blob SHA');
        $assert($item['canonical_sha'] === null
            || preg_match('/^[0-9a-f]{40}$/D', $item['canonical_sha']) === 1, 'canonical SHA');
        $assert(in_array($item['policy'], ['needs_promotion', 'reviewed_exact', 'reviewed_adaptation', 'retired'], true), 'explicit policy');
    }
    mkdir($root . '/intranet', 0700);
    $report = uc002SourceReport($root);
    $assert($report['summary']['total'] === 8, 'report cardinality');
    $assert($report['summary']['snapshot_drift'] === 8, 'no fictional complete checkout');
    $assert($report['snapshot_matches'] === false, 'do not claim matching without sources');
    $assert($report['runtime_acceptance'] === 'NO_GO', 'read-only never GO');
    $assert(uc002GitBlob('source') === sha1("blob 6\0source"), 'Git-compatible blob hashing');
    echo "PASS {$checks}/{$checks} UC-002 provenance assertions (synthetic files; no BD/HTTP)\n";
} finally {
    @unlink($source);
    if (is_link($canonical) || is_file($canonical)) {
        @unlink($canonical);
    } elseif (is_dir($canonical)) {
        @rmdir($canonical);
    }
    @unlink($root . '/nested');
    @rmdir($root . '/nested');
    @rmdir($root . '/intranet');
    @rmdir($root);
}
