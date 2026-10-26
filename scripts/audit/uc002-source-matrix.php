<?php
declare(strict_types=1);

/**
 * UC-002 source classification at a pinned main snapshot, not a deployment gate.
 * Different bytes are never automatically interpreted as a defect or a valid port.
 */
function uc002GitBlob(string $content): string
{
    return sha1('blob ' . strlen($content) . "\0" . $content);
}

/**
 * Never follow a checkout symlink or read a directory as a source file.
 * This inspector only needs Git blob identities, never full file content in JSON.
 * Missing, unreadable and unsafe sources have different meanings.
 */
function uc002ReadCheckoutBlob(string $root, string $relative): array
{
    $base = realpath($root);
    $parts = explode('/', $relative);
    if ($base === false || $parts === []
        || array_filter($parts, static fn (string $p): bool =>
            $p === '' || $p === '.' || $p === '..' || str_contains($p, chr(92))) !== []
    ) {
        return ['status' => 'invalid_path', 'sha' => null];
    }

    $path = $base;
    $lastIndex = count($parts) - 1;
    foreach ($parts as $index => $part) {
        $path .= DIRECTORY_SEPARATOR . $part;
        if (is_link($path)) {
            return ['status' => 'symlink', 'sha' => null];
        }
        // Missing an intermediate directory means an incomplete checkout,
        // not proof that the expected destination file was never promoted.
        if ($index < $lastIndex) {
            if (!file_exists($path)) {
                return ['status' => 'parent_absent', 'sha' => null];
            }
            if (!is_dir($path)) {
                return ['status' => 'parent_not_directory', 'sha' => null];
            }
        }
    }
    if (!file_exists($path)) {
        return ['status' => 'absent', 'sha' => null];
    }
    if (!is_file($path)) {
        return ['status' => 'not_regular', 'sha' => null];
    }
    $actual = realpath($path);
    if ($actual === false || !str_starts_with($actual, $base . DIRECTORY_SEPARATOR)) {
        return ['status' => 'outside_checkout', 'sha' => null];
    }
    $content = @file_get_contents($actual);
    return is_string($content)
        ? ['status' => 'present', 'sha' => uc002GitBlob($content)]
        : ['status' => 'unreadable', 'sha' => null];
}

function uc002SourceRow(string $root, array $entry): array
{
    $src = uc002ReadCheckoutBlob($root, $entry['source']);
    $dst = uc002ReadCheckoutBlob($root, $entry['canonical']);
    $expectedSrc = $entry['source_sha'];
    $expectedDst = $entry['canonical_sha'];
    $sourceMatch = $src['status'] === 'present' && $src['sha'] === $expectedSrc;
    $canonicalMatch = $expectedDst === null
        ? $dst['status'] === 'absent'
        : $dst['status'] === 'present' && $dst['sha'] === $expectedDst;
    // A matching pair of blobs does not validate contradictory inventory
    // metadata. Refuse a green snapshot when the policy cannot describe them.
    $policyConsistent = match ($entry['policy']) {
        'needs_promotion' => $expectedDst === null,
        'reviewed_exact' => $expectedDst !== null && $expectedDst === $expectedSrc,
        'reviewed_adaptation', 'retired' =>
            $expectedDst !== null && $expectedDst !== $expectedSrc,
        default => false,
    };
    $pinnedMatch = $sourceMatch && $canonicalMatch && $policyConsistent;

    $state = 'pendent de determinar';
    $reason = 'UNREVIEWED_COMBINATION';
    if ($src['status'] !== 'present') {
        $reason = 'SOURCE_' . strtoupper($src['status']);
    } elseif (!$sourceMatch) {
        $reason = 'SOURCE_BLOB_DRIFT';
    } elseif ($dst['status'] === 'absent' && $expectedDst === null
        && $entry['policy'] === 'needs_promotion') {
        $state = 'pendent de promoció';
        $reason = 'EXPECTED_PROMOTION_GAP';
    } elseif ($dst['status'] !== 'present') {
        $reason = 'CANONICAL_' . strtoupper($dst['status']);
    } elseif (!$canonicalMatch) {
        $reason = 'CANONICAL_BLOB_DRIFT';
    } elseif (!$policyConsistent) {
        $reason = 'PINNED_POLICY_INCONSISTENT';
    } elseif ($entry['policy'] === 'retired') {
        $state = 'substituït';
        $reason = 'REVIEWED_TOMBSTONE';
    } elseif ($entry['policy'] === 'reviewed_exact' && $src['sha'] === $dst['sha']) {
        $state = 'ja consolidat';
        $reason = 'REVIEWED_EXACT_SOURCE';
    } elseif ($entry['policy'] === 'reviewed_adaptation' && $src['sha'] !== $dst['sha']) {
        $state = 'adaptat';
        $reason = 'REVIEWED_CANONICAL_ADAPTATION';
    }

    return [
        'canonical' => $entry['canonical'],
        'source' => $entry['source'],
        'owner' => $entry['owner'],
        'state' => $state,
        'reason' => $reason,
        'source_status' => $src['status'],
        'canonical_status' => $dst['status'],
        'source_blob' => $src['sha'],
        'canonical_blob' => $dst['sha'],
        'pinned_match' => $pinnedMatch,
    ];
}

function uc002Matrix(): array
{
    $snap = 'codi-drive/intranet-actual/';
    $modal = 'original/intranet/ajax/alumnes/';
    return [
        ['canonical' => 'intranet/SifPaymentWorkspace.php', 'source' => $snap . 'SifPaymentWorkspace.php', 'source_sha' => '06d007416e9bbb8e924ebd4006e7bc3d97d63867', 'canonical_sha' => '06d007416e9bbb8e924ebd4006e7bc3d97d63867', 'policy' => 'reviewed_exact', 'owner' => '#903/#1016'],
        ['canonical' => 'intranet/alumnes-pagaments.php', 'source' => $snap . 'alumnes-pagaments.php', 'source_sha' => '70582a23f0637ed99fb0683f89a1240339d7f0df', 'canonical_sha' => 'a8d690f915b39c18cd83def7552cb2197a1d25b3', 'policy' => 'reviewed_adaptation', 'owner' => '#903'],
        ['canonical' => 'intranet/ajax/alumnes/efectuarPagament.php', 'source' => $snap . 'ajax/alumnes/efectuarPagament.php', 'source_sha' => 'c8494ae641e924352e5cb92b81bfd1278761c659', 'canonical_sha' => 'd79af654a4caccc6764b646f9cd3649641b5d4b8', 'policy' => 'reviewed_adaptation', 'owner' => '#903'],
        ['canonical' => 'intranet/js/alumnes-pagaments.js', 'source' => $snap . 'js/alumnes-pagaments.js', 'source_sha' => 'ae4c48f87d5487d4a6085205ac9a11f6e05acf90', 'canonical_sha' => 'bb2e2f49dc56b0509e295abbed99abd3ab19f414', 'policy' => 'reviewed_adaptation', 'owner' => '#903'],
        ['canonical' => 'intranet/alumnes-mostrar-alumne.php', 'source' => $snap . 'alumnes-mostrar-alumne.php', 'source_sha' => '83d6165b3e0fb243e475cbf5663b0dd6cc316e69', 'canonical_sha' => '7c047b7323a5b29e09ae98c31d4a3b7f4974324b', 'policy' => 'reviewed_adaptation', 'owner' => '#1167/#1130'],
        ['canonical' => 'intranet/js/alumnes-mostrar-alumne.js', 'source' => $snap . 'js/alumnes-mostrar-alumne.js', 'source_sha' => 'e2c11a4db8b19b3783ac859a46fabe1ea91dec95', 'canonical_sha' => null, 'policy' => 'needs_promotion', 'owner' => '#1130/#1167'],
        ['canonical' => 'intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php', 'source' => $modal . 'guardarDadesPagament_ConsultaInformacio.php', 'source_sha' => '46d8277e43e58f57bf91a8dd5346089b22c36b5f', 'canonical_sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'policy' => 'retired', 'owner' => 'main (HTTP 410)'],
        ['canonical' => 'intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php', 'source' => $modal . 'guardarEnviarDadesPagament_ConsultaInformacio.php', 'source_sha' => '627575a766158d3d26013ffb82c041131c2ad5d2', 'canonical_sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'policy' => 'retired', 'owner' => 'main (HTTP 410)'],
    ];
}

/** Inspect the pinned snapshot; do not infer readiness to merge or deploy. */
function uc002SourceReport(string $root): array
{
    $rows = array_map(static fn (array $e): array => uc002SourceRow($root, $e), uc002Matrix());
    $counts = [];
    $snapshotDrift = 0;
    foreach ($rows as $row) {
        $counts[$row['state']] = ($counts[$row['state']] ?? 0) + 1;
        if (!$row['pinned_match']) {
            ++$snapshotDrift;
        }
    }
    return [
        'baseline_main' => '8ad7eadac467e089cb1e672b240563f391288cc5',
        'runtime_acceptance' => 'NO_GO',
        'snapshot_matches' => $snapshotDrift === 0,
        'summary' => ['total' => count($rows), 'snapshot_drift' => $snapshotDrift, 'states' => $counts],
        'note' => 'Read-only SHA comparison, not a deployment gate. Re-review on changed refs.',
        'rows' => $rows,
    ];
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $args = $argv;
    array_shift($args);
    $verify = false;
    if (in_array('--verify-snapshot', $args, true)) {
        $verify = true;
        $args = array_values(array_filter($args, static fn (string $arg): bool => $arg !== '--verify-snapshot'));
    }
    if (count($args) > 1) {
        fwrite(STDERR, "Usage: php scripts/audit/uc002-source-matrix.php [--verify-snapshot] [checkout-root]\n");
        exit(2);
    }
    $root = realpath($args[0] ?? dirname(__DIR__, 2));
    if ($root === false || !is_dir($root . '/intranet')) {
        fwrite(STDERR, "A complete checkout-root with intranet/ is required.\n");
        exit(2);
    }
    $report = uc002SourceReport($root);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    // Only compares historical Git blobs. Not a production readiness check.
    if ($verify && !$report['snapshot_matches']) {
        exit(1);
    }
}
