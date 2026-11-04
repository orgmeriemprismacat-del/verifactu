<?php

declare(strict_types=1);

// UC-011 approved legacy aliases cannot be imported twice based on number alone.
// This suite exercises the real SOURCE_ID/UUID-first reconciler without MySQL.
// Every identity, number and year below is invented test data. The complete
// fixture set was checked absent from the private original and target indexes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceTargetReconciliationIndex;

$index = new HistoricalInvoiceTargetReconciliationIndex();
$legacy = ['id'=>1900000456,'num'=>'A2098/9700042','tipus'=>'A','any'=>2098,'ordre'=>9700042];
$sif = [
    'UUID_FACTURA'=>'f0000000-0000-4000-8000-000000000001',
    'IDEMPOTENCY_KEY'=>'synthetic-archive-1900000456','NUM_VISIBLE'=>'D2098/9700002',
    'TIPUS_SERIE'=>'D','ANY_FACT'=>2098,'NUM_SEQ'=>9700002,
    'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
];
$relation = [
    'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>1900000456,
    'UUID_FACTURA'=>$sif['UUID_FACTURA'],'RELATION_TYPE'=>'HISTORIC_LINK',
];
$claim = [
    'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>1900000456,
    'UUID_FACTURA'=>$sif['UUID_FACTURA'],'IDEMPOTENCY_KEY'=>'synthetic-archive-1900000456',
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
    $another=$sif;$another['NUM_VISIBLE']='A2098/9700042';$another['TIPUS_SERIE']='A';
    $another['NUM_SEQ']=9700042; $another['UUID_FACTURA']='different';
    $expect('LEGACY_CLAIM_WITHOUT_ORIGIN_RELATION',$inspect([$legacy],[$sif,$another],[$claim],[]));
});
$case('number-only-coincidence-is-unverified', static function() use($inspect,$legacy,$sif,$expect):void {
    $same=$sif;$same['NUM_VISIBLE']='A2098/9700042';$same['TIPUS_SERIE']='A';$same['NUM_SEQ']=9700042;
    $expect('NUMBER_MATCH_BUT_ORIGIN_ID_UNVERIFIED',$inspect([$legacy],[$same],[],[]));
});
$case('irregular-original-number-reconciles-by-id', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $irregular=$legacy;$irregular['num']='SYNTHETIC-UNCANONICAL';
    $expect('LINKED_NONCANONICAL_ORIGINAL_NUMBER_REVIEW',$inspect([$irregular],[$sif],[$claim],[$relation]));
});
$case('correctly-linked-ordinary-invoice', static function() use($inspect,$legacy,$sif,$relation,$claim,$expect):void {
    $normal=$sif;$normal['NUM_VISIBLE']='A2098/9700042';$normal['TIPUS_SERIE']='A';$normal['NUM_SEQ']=9700042;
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
    $extra=$sif;$extra['UUID_FACTURA']='f0000000-0000-4000-8000-000000000002';
    $extra['NUM_VISIBLE']='A2097/9800011';$extra['TIPUS_SERIE']='A';$extra['ANY_FACT']=2097;$extra['NUM_SEQ']=9800011;
    $r=$inspect([$legacy],[$sif,$extra],[$claim],[$relation]);
    if($r['sif_without_legacy_origin_rows']!==1)throw new \RuntimeException('Bad missing-origin count');
});
echo json_encode(['passed'=>$passed,'failed'=>$failed,'real_mysql'=>false],JSON_THROW_ON_ERROR),"\n";
exit($failed===0?0:1);
