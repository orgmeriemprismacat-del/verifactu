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

function uc002SourceRow(string $root, array $entry): array
{
    $relative = static fn (string $key): string => rtrim($root, '/\\') . '/' . $entry[$key];
    $src = @file_get_contents($relative('source'));
    $dst = @file_get_contents($relative('canonical'));
    $srcSha = is_string($src) ? uc002GitBlob($src) : null;
    $dstSha = is_string($dst) ? uc002GitBlob($dst) : null;
    $expectedSrc = $entry['source_sha'];
    $expectedDst = $entry['canonical_sha'];
    $state = 'pendent de determinar';
    if ($srcSha === $expectedSrc && $dstSha === null) {
        $state = 'pendent de promoció';
    } elseif ($srcSha === $expectedSrc && $dstSha === $expectedDst) {
        if ($entry['policy'] === 'retired') {
            $state = 'substituït';
        } elseif ($srcSha === $dstSha) {
            $state = 'ja consolidat';
        } elseif ($entry['policy'] === 'reviewed_adaptation') {
            $state = 'adaptat';
        }
    }
    return [
        'canonical' => $entry['canonical'],
        'source' => $entry['source'],
        'owner' => $entry['owner'],
        'state' => $state,
        'canonical_blob' => $dstSha,
        'source_blob' => $srcSha,
        'pinned_match' => $srcSha === $expectedSrc && ($dstSha === $expectedDst || $dstSha === null),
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

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $root = realpath($argv[1] ?? dirname(__DIR__, 2));
    if ($root === false || !is_dir($root . '/intranet')) {
        fwrite(STDERR, "Usage: php scripts/audit/uc002-source-matrix.php [checkout-root]\n");
        exit(2);
    }
    $rows = array_map(static fn (array $e): array => uc002SourceRow($root, $e), uc002Matrix());
    echo json_encode(['baseline_main' => '8ad7eadac467e089cb1e672b240563f391288cc5', 'runtime_acceptance' => 'NO_GO', 'note' => 'Static inventory only; rerun on new refs and validate different blobs manually.', 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
