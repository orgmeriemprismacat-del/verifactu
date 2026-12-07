<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/Service/Uc002PayRuntimeInventory.php';
require dirname(__DIR__) . '/src/Service/Uc002PayManifestCandidate.php';

use Prisma\Sif\Service\Uc002PayManifestCandidate as Candidate;
use Prisma\Sif\Service\Uc002PayRuntimeInventory as Inventory;

$base = ['environment' => 'development',
    'sifFiles' => ['src/autoload.php', 'src/Service/PaymentService.php'],
    'webFiles' => ['index.php'], 'kind' => 'pay', 'webScope' => ['read_only' => true]];
$valid = static fn(string $path): bool => true;
$cases = [
    '21 required paths, all distinct and rooted' =>
        count(Inventory::PATHS) === 21 && count(array_unique(Inventory::PATHS)) === 21,
    'candidate never grants deployment' => (static function () use ($base,$valid): bool {
        $x = Candidate::compose($base, Inventory::PATHS, $valid);
        return $x['status'] === 'CANDIDATE_ONLY' && $x['production_authorized'] === false
            && $x['deploy_allowed'] === false && $x['source_validated'] === true;
    })(),
    'original manifest left unchanged' => (static function () use ($base,$valid): bool {
        $before = serialize($base);
        Candidate::compose($base, Inventory::PATHS, $valid);
        return serialize($base) === $before;
    })(),
    'candidate preserves unrelated fields' => (static function () use ($base,$valid): bool {
        $x = Candidate::compose($base, Inventory::PATHS, $valid)['candidate_manifest'];
        return $x['webFiles'] === $base['webFiles'] && $x['webScope'] === $base['webScope']
            && $x['environment'] === $base['environment'];
    })(),
    'append only in canonical order' => (static function () use ($base,$valid): bool {
        $x = Candidate::compose($base, Inventory::PATHS, $valid);
        return $x['added_paths'] === Inventory::PATHS
            && $x['candidate_manifest']['sifFiles']
                === array_merge($base['sifFiles'], Inventory::PATHS);
    })(),
    'idempotent candidate replay' => (static function () use ($base,$valid): bool {
        $x = Candidate::compose($base, Inventory::PATHS, $valid);
        $y = Candidate::compose($x['candidate_manifest'], Inventory::PATHS, $valid);
        return $y['added_paths'] === [] && $x['candidate_manifest'] === $y['candidate_manifest'];
    })(),
    'partially complete manifest only appends gaps' => (static function () use ($base,$valid): bool {
        $copy = $base;
        $copy['sifFiles'][] = Inventory::PATHS[0];
        $x = Candidate::compose($copy, Inventory::PATHS, $valid);
        return count($x['added_paths']) === 20 && $x['added_paths'][0] === Inventory::PATHS[1];
    })(),
    'missing repository source cannot create candidate' => (static function () use ($base): bool {
        $x = Candidate::compose($base, Inventory::PATHS,
            static fn(string $path): bool => $path !== Inventory::PATHS[2]);
        return $x['status'] === 'MISSING_SOURCE' && $x['candidate_manifest'] === null
            && $x['missing_source'] === [Inventory::PATHS[2]];
    })(),
    'thrown source check fails closed' => (static function () use ($base): bool {
        $x = Candidate::compose($base, Inventory::PATHS,
            static function (string $path): bool { throw new RuntimeException('read failure'); });
        return $x['status'] === 'MISSING_SOURCE'
            && count($x['missing_source']) === 21 && !$x['deploy_allowed'];
    })(),
    'duplicate manifest entry rejected' =>
        Candidate::compose(['sifFiles' => ['a.php','a.php']], Inventory::PATHS, $valid)['status'] === 'INVALID_MANIFEST',
    'non-list manifest rejected' =>
        Candidate::compose(['sifFiles' => ['not-index' => 'x.php']], Inventory::PATHS, $valid)['status'] === 'INVALID_INVENTORY',
    'missing sifFiles rejected' =>
        Candidate::compose(['webFiles' => []], Inventory::PATHS, $valid)['status'] === 'INVALID_INVENTORY',
    'invalid required list rejected' =>
        Candidate::compose($base, ['valid.php','valid.php'], $valid)['status'] === 'INVALID_REQUIREMENTS',
    'parent path rejected' =>
        Candidate::compose($base, ['src/../secrets.php'], $valid)['status'] === 'INVALID_REQUIREMENTS',
    'absolute path rejected' =>
        Candidate::compose($base, ['/etc/passwd'], $valid)['status'] === 'INVALID_REQUIREMENTS',
    'directory traversal in manifest rejected' =>
        Candidate::compose(['sifFiles' => ['scripts/../../secret']], Inventory::PATHS, $valid)['status'] === 'INVALID_MANIFEST',
    'malformed null required path rejected' =>
        Candidate::compose($base, [null], $valid)['status'] === 'INVALID_REQUIREMENTS',
    'backslash path rejected' =>
        Candidate::compose($base, ['src\\Service\\Unsafe.php'], $valid)['status'] === 'INVALID_REQUIREMENTS',
];
$passed = 0;
foreach ($cases as $label => $ok) {
    if ($ok !== true) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    echo "PASS $label\n";
    ++$passed;
}
echo "UC002 PAY manifest candidate: $passed/" . count($cases) . " PASS\n";
