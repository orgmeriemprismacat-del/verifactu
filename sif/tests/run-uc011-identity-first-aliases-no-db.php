<?php

declare(strict_types=1);

// UC-011 approved legacy aliases cannot be imported twice based on number alone.
// This suite exercises the real SOURCE_ID/UUID-first reconciler without MySQL.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceTargetReconciliationIndex;

$index = new HistoricalInvoiceTargetReconciliationIndex();
$legacy = ['id'=>4556,'num'=>'A2015/4542','tipus'=>'A','any'=>2015,'ordre'=>4542];
$sif = [
    'UUID_FACTURA'=>'11111111-2222-3333-4444-555555555555',
    'IDEMPOTENCY_KEY'=>'archival-4556','NUM_VISIBLE'=>'D2015/2',
    'TIPUS_SERIE'=>'D','ANY_FACT'=>2015,'NUM_SEQ'=>2,
    'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
];
$relation = [
    'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>4556,
    'UUID_FACTURA'=>$sif['UUID_FACTURA'],'RELATION_TYPE'=>'HISTORIC_LINK',
];
$claim = [
    'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>4556,
    'UUID_FACTURA'=>$sif['UUID_FACTURA'],'IDEMPOTENCY_KEY'=>'archival-4556',
];
$case = static function (string $name, callable $fn) use (&$passed,&$failed): void {
    try { $fn(); $passed++; echo "[PASS] {$name}\n"; }
    catch (\Throwable $e) { $failed++; echo "[FAIL] {$name}: ".get_class($e)."\n"; }
};
$inspect = static fn (array $l,array $s,array $c,array $r):array =>
    $index->inspect($l,$s,$c,$r);
$expect = static function (string $expected,array $result):void {
    if (($result['items'][0]['status'] ?? null)!==$expected
        || ($result['items'][0]['eligible_for_import'] ?? null)!==false
        || $result['ready_for_import']!==false) {
        throw new \RuntimeException('Unexpected identity classification');
    }
};
$passed=0; $failed=0;
$case('archive-alias-correctly-owned', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $r=$inspect([$legacy],[$sif],[$claim],[$relation]);
    $expect('LINKED_RENUMBERED_ALIAS_EVIDENCE_REVIEW',$r);
    if($r['sif_without_legacy_origin_rows']!==0 || $r['invalid_sif_numbers']!==0)
        throw new \RuntimeException('SIF D-number miscounted');
});
$case('archive-claim-migration-missing', static function() use($inspect,$legacy,$sif,$relation,$expect):void {
    $expect('LEGACY_CLAIM_BACKFILL_REQUIRED',$inspect([$legacy],[$sif],[],[$relation]));
});
$case('archive-incorrect-claim', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $bad=$claim; $bad['UUID_FACTURA']='other';
    $expect('LEGACY_CLAIM_MISSING_OR_CONFLICT',$inspect([$legacy],[$sif],[$bad],[$relation]));
});
$case('number-only-collision-is-not-origin', static function() use($inspect,$legacy,$sif,$claim,$expect):void {
    $another=$sif;$another['NUM_VISIBLE']='A2015/4542';$another['TIPUS_SERIE']='A';
    $another['NUM_SEQ']=4542; $another['UUID_FACTURA']='different';
    $expect('LEGACY_CLAIM_WITHOUT_ORIGIN_RELATION',$inspect([$legacy],[$sif,$another],[$claim],[]));
});
$case('number-only-coincidence-is-unverified', static function() use($inspect,$legacy,$sif,$expect):void {
    $same=$sif;$same['NUM_VISIBLE']='A2015/4542';$same['TIPUS_SERIE']='A';$same['NUM_SEQ']=4542;
    $expect('NUMBER_MATCH_BUT_ORIGIN_ID_UNVERIFIED',$inspect([$legacy],[$same],[],[]));
});
$case('irregular-original-number-reconciles-by-id', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $irregular=$legacy;$irregular['num']='09-24';
    $expect('LINKED_NONCANONICAL_ORIGINAL_NUMBER_REVIEW',$inspect([$irregular],[$sif],[$claim],[$relation]));
});
$case('correctly-linked-ordinary-invoice', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $normal=$sif;$normal['NUM_VISIBLE']='A2015/4542';$normal['TIPUS_SERIE']='A';$normal['NUM_SEQ']=4542;
    $expect('LINKED_REQUIRES_MATERIAL_REVIEW',$inspect([$legacy],[$normal],[$claim],[$relation]));
});
$case('bad-origin-uuid', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $wrong=$relation;$wrong['UUID_FACTURA']='missing';
    $expect('LEGACY_ORIGIN_TARGET_MISSING_OR_DUPLICATED',$inspect([$legacy],[$sif],[$claim],[$wrong]));
});
$case('duplicate-origin-relations', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $expect('LEGACY_ORIGIN_RELATION_MISSING_OR_CONFLICT',$inspect([$legacy],[$sif],[$claim],[$relation,$relation]));
});
$case('sif-only-by-origin-not-number', static function() use($inspect,$legacy,$sif,$relation,$claim):void {
    $extra=$sif;$extra['UUID_FACTURA']='22222222-3333-4444-5555-666666666666';
    $extra['NUM_VISIBLE']='A2020/10';$extra['TIPUS_SERIE']='A';$extra['ANY_FACT']=2020;$extra['NUM_SEQ']=10;
    $r=$inspect([$legacy],[$sif,$extra],[$claim],[$relation]);
    if($r['sif_without_legacy_origin_rows']!==1)throw new \RuntimeException('Bad missing-origin count');
});
echo json_encode(['passed'=>$passed,'failed'=>$failed,'real_mysql'=>false],JSON_THROW_ON_ERROR),"\n";
exit($failed===0?0:1);
