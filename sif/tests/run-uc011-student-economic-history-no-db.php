<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\HistoricalStudentEconomicReconstructor;

if (PHP_SAPI !== 'cli') exit(2);
$passed=0;$failed=0;
$check=static function(string $name,callable $fn)use(&$passed,&$failed):void{
    try{$fn();$passed++;echo "PASS {$name}\n";}
    catch(\Throwable $e){$failed++;echo "FAIL {$name}: ".$e->getMessage()."\n";}
};
$assert=static function(bool $condition):void{if(!$condition)throw new RuntimeException('ASSERT_FAILED');};
$failure=static function(callable $fn,string $code):void{
    try{$fn();}catch(\InvalidArgumentException $e){if($e->getMessage()===$code)return;throw $e;}
    throw new RuntimeException('EXPECTED_EXCEPTION_'.$code);
};
$engine=new HistoricalStudentEconomicReconstructor();
$student=str_repeat('a',64);
$insc=static fn(int $id,string $charge='80.00',string $paid='80.00'):array=>[
    'ID'=>(string)$id,'CURS'=>'EDU01','ANY'=>'2024','MES'=>'10','TIPUS_INSC'=>'I',
    'DATA_INSC'=>'2024-01-03 10:11:12','A_PAGAR'=>$charge,
    'PAGAMENT'=>$paid,'DATA_PAG'=>'2024-01-05 12:00:00',
    'FRACCIONAT'=>'1','FRACCIO'=>'2 terminis (text informatiu)',
    'IDPAG'=>'700','FACTURA_RELACIONADA'=>'901','DATA_BAIXA'=>'0000-00-00 00:00:00'];
$invoice=static fn(string $uuid='inv-1'):array=>[
    'UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU',
    'SOURCE_CHANNEL'=>'MIGRACIO','NUM_VISIBLE'=>'A2024/1','TOTAL'=>'80.00','DATA_EMISSIO'=>'2024-01-05'];
$relation=static fn(int $id=11,string $invoice='inv-1'):array=>[
    'SOURCE_TYPE'=>'INSCRIPCIO','RELATION_TYPE'=>'ORIGIN','SOURCE_ID'=>(string)$id,'UUID_FACTURA'=>$invoice];
$payment=static fn(string $uuid='pay-1',string $amount='80.00',string $type='CHARGE'):array=>[
    'UUID_PAYMENT'=>$uuid,'TIPUS_MOVIMENT'=>$type,'ESTAT'=>'CONFIRMED',
    'SOURCE_CHANNEL'=>'MIGRACIO','IMPORT'=>$amount,'DATA_MOVIMENT'=>'2024-01-05 12:00:00'];
$alloc=static fn(string $id='1',string $uuid='pay-1',string $invoice='inv-1',string $amount='80.00'):array=>[
    'ID'=>$id,'UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>$invoice,
    'IMPORT_ASSIGNAT'=>$amount,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
$bundle=static fn():array=>['student_key'=>str_repeat('a',64),
    'enrollments'=>[$insc(11)],'invoices'=>[$invoice()],
    'relations'=>[$relation()],'payments'=>[$payment()],'allocations'=>[$alloc()]];
$check('confirmed-sif-charge-separate-from-legacy-snapshot',static function()use($bundle,$engine,$assert):void{
    $x=$engine->reconstruct($bundle());$s=$x['enrollments'][0];
    $assert($s['legacy_paid_snapshot_cents']===8000 && $s['sif_charge_cents']===8000);
    $assert($s['pending_balance_authoritative_cents']===null);
    $assert($x['fully_reconciled']===false && $x['economic_ledger_mutations']===false);
    $assert($x['events'][2]['evidence_class']==='SIF_CONFIRMED_MIGRATION_PROVENANCE');
});
$check('replay-hash-deterministic',static function()use($bundle,$engine,$assert):void{
    $a=$engine->reconstruct($bundle());$b=$engine->reconstruct($bundle());
    $assert($a['projection_sha256']===$b['projection_sha256']);
});
$check('legacy-indicator-is-not-sif-payment',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['invoices']=[];$a['relations']=[];$a['payments']=[];$a['allocations']=[];
    $v=$engine->reconstruct($a);
    $assert($v['enrollments'][0]['sif_charge_cents']===0);
    $assert($v['enrollments'][0]['legacy_paid_snapshot_cents']===8000);
    $assert($v['enrollments'][0]['indicative_uncovered_cents']===8000);
    $assert(count($v['issues'])>0);
});
$check('fractional-two-payments-are-not-two-invoices',static function()use($bundle,$engine,$payment,$alloc,$assert):void{
    $a=$bundle();$a['payments']=[$payment('pay-1','30.00'),$payment('pay-2','50.00')];
    $a['allocations']=[$alloc('1','pay-1','inv-1','30.00'),$alloc('2','pay-2','inv-1','50.00')];
    $v=$engine->reconstruct($a);$s=$v['enrollments'][0];
    $assert($s['sif_charge_cents']===8000&&count($s['sif_invoice_uuids'])===1);
});
$check('shared-invoice-cannot-allocate-full-amount-to-two-students',static function()use($bundle,$engine,$relation,$insc,$assert):void{
    $a=$bundle();$a['enrollments'][]=$insc(12);$a['relations'][]=$relation(12);
    $v=$engine->reconstruct($a);
    $assert($v['totals']['sif_charge_cents']===0);
    $assert(count(array_filter($v['issues'],static fn($r)=>$r['code']==='SHARED_INVOICE_UNALLOCATABLE'))===2);
});
$check('orphan-payment-not-invented',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['payments']=[];
    $v=$engine->reconstruct($a);
    $assert($v['totals']['sif_charge_cents']===0 && $v['issues'][0]['code']==='LEGACY_PAID_SNAPSHOT_DIFFERS_FROM_SIF');
});
$check('cancel-indicator-not-refund',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['enrollments'][0]['DATA_BAIXA']='2024-02-01 14:00:00';
    $v=$engine->reconstruct($a);
    $assert($v['enrollments'][0]['sif_refund_cents']===0);
    $assert(count(array_filter($v['events'],static fn($r)=>$r['type']==='CANCELLATION_INDICATOR'))===1);
});
$check('real-sif-refund-decreases-attributed-net',static function()use($bundle,$engine,$payment,$alloc,$assert):void{
    $a=$bundle();$a['payments'][]=$payment('refund-1','20.00','REFUND');
    $a['allocations'][]=$alloc('2','refund-1','inv-1','20.00');
    $v=$engine->reconstruct($a);
    $assert($v['enrollments'][0]['sif_refund_cents']===2000);
    $assert($v['enrollments'][0]['sif_net_attributed_cents']===6000);
});
$check('compensation-separate-from-external-charge',static function()use($bundle,$engine,$payment,$alloc,$assert):void{
    $a=$bundle();$a['payments'][]=$payment('comp-1','10.00','COMPENSATION');
    $a['allocations'][]=$alloc('2','comp-1','inv-1','10.00');
    $s=$engine->reconstruct($a)['enrollments'][0];
    $assert($s['sif_compensation_cents']===1000 && $s['sif_charge_cents']===8000);
});
$check('lifecyle-note-no-automatic-funds',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['lifecycle']=[['kind'=>'COURSE_CHANGE','source_enrollment_id'=>'11',
        'target_enrollment_id'=>'12','amount'=>'15.00','date'=>'2024-03-01',
        'evidence_sha256'=>str_repeat('f',64),'evidence_ref'=>'private-evidence-12']];
    $v=$engine->reconstruct($a);$assert($v['totals']['sif_charge_cents']===8000);
    $assert(count(array_filter($v['events'],static fn($r)=>$r['type']==='REFERENCED_COURSE_CHANGE'))===1);
});
$check('no-cancel-from-zero-date',static function()use($bundle,$engine,$assert):void{
    $v=$engine->reconstruct($bundle());
    $assert(count(array_filter($v['events'],static fn($e)=>$e['type']==='CANCELLATION_INDICATOR'))===0);
});
$check('invalid-float-decimal-forbidden',static function()use($engine,$failure):void{
    $failure(static fn()=> $engine->money(22.79),'INVALID_EXACT_MONEY');
});
$check('invalid-overprecision-money-forbidden',static function()use($engine,$failure):void{
    $failure(static fn()=> $engine->money('20.001'),'INVALID_EXACT_MONEY');
});
$check('negative-money-exact',static function()use($engine,$assert):void{
    $assert($engine->money('-0.25')===-25);
});
$check('long-amount-overflow-blocked',static function()use($engine,$failure):void{
    $failure(static fn()=> $engine->money('10000000000.00'),'INVALID_EXACT_MONEY');
});
$check('invalid-uuid-blocked',static function()use($bundle,$engine,$failure):void{
    $a=$bundle();$a['invoices'][0]['UUID_FACTURA']='';
    $failure(static fn()=> $engine->reconstruct($a),'INVALID_UUID_TOKEN');
});
$check('duplicate-allocation-blocked',static function()use($bundle,$engine,$failure):void{
    $a=$bundle();$a['allocations'][]=$a['allocations'][0];
    $failure(static fn()=> $engine->reconstruct($a),'DUPLICATE_ALLOCATION_ID');
});
$check('duplicate-student-id-blocked',static function()use($bundle,$engine,$failure):void{
    $a=$bundle();$a['enrollments'][]=$a['enrollments'][0];
    $failure(static fn()=> $engine->reconstruct($a),'DUPLICATE_ENROLLMENT_ID');
});
$check('bad-evidence-hash-blocked',static function()use($bundle,$engine,$failure):void{
    $a=$bundle();$a['lifecycle']=[['kind'=>'MANAGEMENT_FEE','source_enrollment_id'=>'11',
      'date'=>'2024-01-01','amount'=>'5.00','evidence_ref'=>'private','evidence_sha256'=>'garbage']];
    $failure(static fn()=> $engine->reconstruct($a),'MISSING_LIFECYCLE_EVIDENCE');
});
$check('no-identifiers-or-personal-data-in-projection',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['enrollments'][0]['DNI']='00000000X';
    $serialized=json_encode($engine->reconstruct($a),JSON_THROW_ON_ERROR);
    $assert(!str_contains($serialized,'00000000X'));
});
$check('no-automatic-sif-invoice-creation',static function()use($bundle,$engine,$assert):void{
    $a=$bundle();$a['relations']=[];$a['invoices']=[];$a['payments']=[];$a['allocations']=[];
    $v=$engine->reconstruct($a);$assert($v['fiscal_ledger_mutations']===false && $v['enrollments'][0]['sif_invoice_uuids']===[]);
});
echo json_encode(['suite'=>'UC011_STUDENT_ECONOMIC_HISTORY','passed'=>$passed,'failed'=>$failed,
 'mysql'=>'NOT_EXECUTED','real_data'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR),"\n";
exit($failed===0&&$passed>0?0:1);
