<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;

$uuid1 = '00000000-0000-4000-8000-000000000001';
$uuid2 = '00000000-0000-4000-8000-000000000002';
$base = [
    'scope_complete' => true,
    'sif_invoices' => [['uuid_factura' => $uuid1]],
    'sif_relations' => [['uuid_factura' => $uuid1, 'source_type' => 'INSCRIPCIO', 'source_id' => 5]],
    'legacy_inscriptions' => [['id' => 5]],
];
$inspector = new LegacyDivergenceSnapshotInspector();
$passed = 0;
$assert = static function (bool $condition, string $case) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $case);
    }
    $passed++;
};
$code = static fn (array $snapshot): string => $inspector->inspect($snapshot)['items'][0]['diagnostic_code'];
$assert($code($base) === 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED', 'reference is only a reference');
$assert($inspector->inspect($base)['uc053_complete'] === false, 'not complete');
$assert($inspector->inspect($base)['writes_any_database'] === false, 'no writes');

$missing = $base;
$missing['legacy_inscriptions'] = [];
$assert($code($missing) === 'LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT', 'missing legacy row');
$missing['scope_complete'] = false;
$assert($code($missing) === 'SCOPE_INCOMPLETE', 'incomplete scope cannot claim missing row');

$orphan = $base;
$orphan['sif_invoices'] = [];
$assert($code($orphan) === 'SIF_INVOICE_NOT_IN_SNAPSHOT', 'missing SIF source');

$multi = $base;
$multi['sif_invoices'][] = ['uuid_factura' => $uuid2];
$multi['sif_relations'][] = ['uuid_factura' => $uuid2, 'source_type' => 'INSCRIPCIO', 'source_id' => 5];
$assert($code($multi) === 'MULTIPLE_INVOICES_REQUIRE_HISTORY_REVIEW', 'rectification or installments not called duplicate');
$assert(count($inspector->inspect($multi)['items']) === 2, 'multiple relations preserved');

$dup = $base;
$dup['sif_relations'][] = $dup['sif_relations'][0];
$assert(in_array('DUPLICATE_SNAPSHOT_RELATION', array_column($inspector->inspect($dup)['items'], 'diagnostic_code'), true), 'exact duplicate flagged');

$other = $base;
$other['sif_relations'][] = ['source_type' => 'REGAL', 'source_id' => 4];
$assert($inspector->inspect($other)['skipped_non_inscription_relations'] === 1, 'other source excluded');

foreach ([
    ['scope_complete' => true],
    array_replace($base, ['scope_complete' => 'yes']),
    array_replace($base, ['legacy_inscriptions' => [['id' => 5], ['id' => 5]]]),
    array_replace($base, ['sif_relations' => [['uuid_factura' => 'bad', 'source_type' => 'INSCRIPCIO', 'source_id' => 5]]]),
    array_replace($base, ['sif_relations' => [['uuid_factura' => $uuid1, 'source_type' => 'INSCRIPCIO', 'source_id' => '05']]]),
] as $index => $invalid) {
    try {
        $inspector->inspect($invalid);
        throw new RuntimeException('Invalid fixture unexpectedly accepted: ' . $index);
    } catch (InvalidArgumentException $expected) {
        $passed++;
    }
}
echo "UC-053 snapshot inspection: {$passed} PASS, 0 FAIL (offline PHP)\n";
$unlinked=$base;$unlinked['sif_relations']=[];
$assert(count($inspector->inspect($unlinked)['items'])===2,'both inventories visible when bridge is absent');
$unlinked['inventory_mode']='RELATIONS_ONLY';
$assert($inspector->inspect($unlinked)['items']===[],'explicit historical mode preserves relations-only replay');
$unlinked['inventory_mode']='FULL';$unlinked['scope_complete']=false;
$assert(array_unique(array_column($inspector->inspect($unlinked)['items'],'diagnostic_code'))===['SCOPE_INCOMPLETE'],
    'unlinked rows in incomplete scope remain uncertain');
$invalidMode=$base;$invalidMode['inventory_mode']='UNKNOWN';
try{$inspector->inspect($invalidMode);throw new RuntimeException('Invalid mode accepted');}
catch(InvalidArgumentException){$passed++;}
echo "UC-053 expanded inventory: {$passed} PASS, 0 FAIL (offline PHP)\n";
