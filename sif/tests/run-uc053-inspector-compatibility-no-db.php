<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
// Expected hashes: cc978ddd v1 root; f9e673df FULL identity-v2 root.
// Preserve the concurrent FULL/RELATIONS_ONLY modes and both frozen item plans.
$fixtures = json_decode(file_get_contents(__DIR__ . '/fixtures/uc053-inspector-v1.json'), true, 64, JSON_THROW_ON_ERROR);
$pass = 0;
foreach ($fixtures as $name => $fixture) {
    $result = (new LegacyDivergenceSnapshotInspector())->inspect($fixture['snapshot']);
    $hash = hash('sha256', json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    if (!hash_equals($fixture['expected_full_sha256'], $hash)) throw new RuntimeException('FAIL FULL v2 compatibility: ' . $name);
    $pass++; echo 'PASS concurrent FULL output: ' . $name . "\n";
    $fixture['snapshot']['inventory_mode'] = 'RELATIONS_ONLY';
    $old = (new LegacyDivergenceSnapshotInspector())->inspect($fixture['snapshot']);
    unset($old['inspector_version'], $old['inventory_mode']);
    $hash = hash('sha256', json_encode($old, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    if (!hash_equals($fixture['expected_sha256'], $hash)) throw new RuntimeException('FAIL historical v1 item compatibility: ' . $name);
    $pass++; echo 'PASS frozen historical mode: ' . $name . "\n";
}
echo "UC-053 inspector compatibility: {$pass} PASS / 0 FAIL.\n";
