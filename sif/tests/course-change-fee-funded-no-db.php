<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Collection;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Scope;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Event;

require_once __DIR__.'/../src/autoload.php';

$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Fee assertion '.($n+1));++$n;};
$reject=static function(callable $f)use($check):void{
    try{$f();}catch(DomainException){$check(true);return;}throw new RuntimeException('Unsupported fee effect accepted');
};
$uuid=static fn(int $id):string=>sprintf('%08d-1111-4111-8111-111111111111',$id);
$lot=$uuid(1);$root=$uuid(2);$from=$uuid(3);$to=$uuid(4);
$a=['actor'=>'secretaria','actor_role'=>'SECRETARIA','origin'=>11,'destination'=>12,
    'origin_kind'=>'COURSE_CHANGE','approved'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>true,
    'fiscal_action'=>'NONE','fiscal_plan'=>'MANUAL_REPLACEMENT','fiscal_evidence_ref'=>'fixture-fiscal',
    'operation_key'=>'cc2007:'.str_repeat('a',48),'uuid_operation'=>$uuid(6),
    'source_edition'=>[2026,'12','A'],'target_edition'=>[2027,'01','B'],
    'parts'=>[$lot=>10000],'roots'=>[$lot=>$root],'reserve_parts'=>[],
    'baseline'=>[11=>['idpag'=>101,'before_cents'=>10000],12=>['idpag'=>102,'before_cents'=>0]],
    'amounts'=>['price'=>9000,'fee'=>1000,'fee_prior'=>0,'fee_increment'=>1000,
        'paid'=>10000,'due'=>0,'refund'=>0,'treatment'=>''],
    'manual_fiscal_resolution'=>['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V1',
        'classification_event_uuid'=>$uuid(7),'rectification_invoice_uuid'=>$uuid(8),
        'rectification_audit_event_uuid'=>$uuid(9),'rectification_operational_event_uuid'=>$uuid(10),
        'source_fee_line_id'=>null,'destination_fee_line_id'=>22]];
$scope=static function(array $v)use($lot,$root,$from,$to,$uuid):array{
    $v['invoice_scope_proposal']=Scope::prepare(11,12,$from,$to,$v['operation_key'],array_sum($v['parts']),
        $v['parts'],[$lot=>['uuid_payment'=>$uuid(11),'uuid_factura'=>$from,'line_id'=>12,
            'root_enrollment_id'=>11,'root_movement_uuid'=>$root,'current_invoice_uuid'=>$from,
            'remaining_cents'=>$v['parts'][$lot]+($v['reserve_parts'][$lot]??0)]]);
    return $v;
};
$a=$scope($a);
$run=static fn(array $v):array=>Event::preflight($v,'secretaria',11,12);
$plan=$run($a);
$check($plan['input']['amount']==='100.00'&&$plan['invoice_destination_coverage']===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>10000]);
$lines=static fn(int $course,int $fee):array=>[
    ['ID'=>21,'CONCEPTE'=>'Curs de formació','TOTAL'=>number_format($course/100,2,'.',''),'DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12'],
    ['ID'=>22,'CONCEPTE'=>'Despeses de gestió','TOTAL'=>number_format($fee/100,2,'.',''),'DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null]];
Fiscal::assertFeeLines($lines(9000,1000),12,9000,1000,22);$check(true);
// A second change carries the old fee once, then adds a separate increment.
$b=$a;$b['amounts']['price']=8000;$b['amounts']['fee']=2000;
$b['amounts']['fee_prior']=1000;$b['manual_fiscal_resolution']['source_fee_line_id']=12;
$check($run($b)['input']['amount']==='100.00'&&Fiscal::feePlan($b)['prior']===1000);
Fiscal::assertFeeLines($lines(8000,2000),12,8000,2000,22);$check(true);
// A lower total is allowed only with an exact FAC044 reservation.
$c=$b;$c['amounts']['price']=7000;$c['amounts']['due']=-1000;
$c['amounts']['treatment']='devolucio-total';$c['amounts']['refund']=1000;
$c['parts'][$lot]=9000;$c['reserve_parts'][$lot]=1000;
$c['case_id']=$uuid(12);$c['actor_name']='Secretaria';$c['grants']=[['actor_id'=>'secretaria','manage'=>true,'decide'=>true]];$c['display']=[];
$c=$scope($c);$res=$run($c);
$check($res['input']['amount']==='90.00'&&$res['reserve_parts'][$lot]===1000);
$linked=$c;$linked['amounts']['treatment']='reserva-vinculada';$linked['amounts']['refund']=0;
$held=$run($linked);
$check($held['decision']===true&&$held['reserve_parts'][$lot]===1000&&$held['input']['amount']==='90.00');
$bad=$linked;$bad['amounts']['refund']=1;$reject(fn()=>$run($bad));
$bad=$linked;$bad['reserve_parts'][$lot]=999;$reject(fn()=>$run($bad));
$partial=$c;$partial['amounts']['treatment']='parcial-pendent';$partial['amounts']['refund']=400;
$split=$run($partial);
$check($split['decision']===true&&$split['reserve_parts'][$lot]===1000&&$split['input']['amount']==='90.00');
foreach([0,1000,1001] as $invalid){
    $bad=$partial;$bad['amounts']['refund']=$invalid;$reject(fn()=>$run($bad));
}
$c['amounts']['treatment']='decisio-pendent';$c['amounts']['refund']=0;
$check($run($c)['decision']===true);
foreach (['fee_prior'=>999,'fee_increment'=>999,'price'=>9001,'paid'=>9999,'due'=>1,'refund'=>1,'treatment'=>'reserva'] as $k=>$v) {
    $bad=$a;$bad['amounts'][$k]=$v;$reject(fn()=>$run($bad));
}
foreach (['requires_invoice_scope'=>false,'fiscal_plan'=>'OTHER','invoice_coverage_mode'=>'RECEIVED_ONLY'] as $k=>$v) {
    $bad=$a;$bad[$k]=$v;$reject(fn()=>$run($bad));
}
$bad=$a;$bad['manual_fiscal_resolution']['destination_fee_line_id']=null;$reject(fn()=>$run($bad));
$bad=$b;$bad['manual_fiscal_resolution']['source_fee_line_id']=null;$reject(fn()=>$run($bad));
$bad=$c;$bad['reserve_parts']=[];$reject(fn()=>$run($bad));
$bad=$c;$bad['amounts']['treatment']='devolucio-parcial';$bad['amounts']['refund']=500;$reject(fn()=>$run($bad));
foreach (['TOTAL'=>'9.99','CONCEPTE'=>'Altres serveis','SOURCE_ID'=>'99','DESC_IMPORT'=>'1.00','ID'=>21] as $k=>$v) {
    $bad=$lines(9000,1000);$bad[1][$k]=$v;$reject(fn()=>Fiscal::assertFeeLines($bad,12,9000,1000,22));
}
$bad=$lines(9000,1000);$bad[0]['SOURCE_ID']='99';$reject(fn()=>Fiscal::assertFeeLines($bad,12,9000,1000,22));
$bad=$lines(9000,1000);$bad[]=$bad[1];$reject(fn()=>Fiscal::assertFeeLines($bad,12,9000,1000,22));
// First change: 80 paid -> course 100 + 15 fee, debt 35. The signed
// allocation attests that the transfer covers the fee; it does not create
// a receipt. The F1 prior obligation must cover the entire 115.
$d=$a;$d['amounts']=['price'=>10000,'fee'=>1500,'fee_prior'=>0,'fee_increment'=>1500,
    'paid'=>8000,'due'=>3500,'refund'=>0,'treatment'=>''];
$d['baseline'][11]['before_cents']=8000;$d['parts'][$lot]=8000;
$d['manual_fiscal_resolution']['fee_transfer_cents']=1500;$d=$scope($d);
$result=$run($d);
$check($result['input']['amount']==='80.00'&&$result['reserve_parts']===[]
    &&$result['invoice_destination_coverage']===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>11500]);
$check(Fiscal::assertFeeLines($lines(10000,1500),12,10000,1500,22,true)===21);
$linkedFee=$lines(10000,1500);$linkedFee[1]['SOURCE_TYPE']='INSCRIPCIO';$linkedFee[1]['SOURCE_ID']='12';
$reject(fn()=>Fiscal::assertFeeLines($linkedFee,12,10000,1500,22,true));
foreach ([null,1499,1501,'1500'] as $wrong) {
    $bad=$d;$bad['manual_fiscal_resolution']['fee_transfer_cents']=$wrong;$reject(fn()=>$run($bad));
}
$bad=$d;unset($bad['manual_fiscal_resolution']['fee_transfer_cents']);$reject(fn()=>$run($bad));
$bad=$d;$bad['amounts']['paid']=1499;$bad['amounts']['due']=10001;
$bad['baseline'][11]['before_cents']=1499;$bad['parts'][$lot]=1499;$bad=$scope($bad);
$reject(fn()=>$run($bad));
$bad=$a;$bad['manual_fiscal_resolution']['fee_transfer_cents']=1000;$reject(fn()=>$run($bad));
// Successive change after the earlier obligation was fully paid.
$next=$b;$next['amounts']['price']=10000;$next['amounts']['due']=2000;
$next['manual_fiscal_resolution']['fee_transfer_cents']=2000;$next=$scope($next);
$check($run($next)['invoice_destination_coverage']['destination_line_cents']===12000);
// Successive partially paid source: same 15 carried + new 10.
// Source 115 with 100 paid, destination 95 + 25 = 120, debt 20.
$again=$d;$again['amounts']=['price'=>9500,'fee'=>2500,'fee_prior'=>1500,'fee_increment'=>1000,
    'paid'=>10000,'due'=>2000,'refund'=>0,'treatment'=>''];
$again['baseline'][11]['before_cents']=10000;$again['parts'][$lot]=10000;
$again['manual_fiscal_resolution']['source_fee_line_id']=12;
$again['manual_fiscal_resolution']['fee_transfer_cents']=2500;$again=$scope($again);
$check($run($again)['input']['amount']==='100.00'
    &&$run($again)['invoice_destination_coverage']['destination_line_cents']===12000);
// New approval: existing money stays with the course first. Fees are part
// of the full F1 debt even when the transferred money is less than the fee.
$reject(fn()=>Fiscal::assertNewFeePolicy($d));
foreach ([1,1499,8000,10000,11000,11499] as $paid) {
    $v=$d;$v['amounts']['paid']=$paid;$v['amounts']['due']=11500-$paid;
    $v['baseline'][11]['before_cents']=$paid;$v['parts'][$lot]=$paid;
    $v['manual_fiscal_resolution']['schema']='UC071_MANUAL_FISCAL_RESOLUTION_V2';
    $v['manual_fiscal_resolution']['fee_transfer_cents']=max(0,$paid-10000);
    $v=$scope($v);
    Fiscal::assertNewFeePolicy($v);
    $check($run($v)['invoice_destination_coverage']['destination_line_cents']===11500);
    $bad=$v;$bad['manual_fiscal_resolution']['fee_transfer_cents']++;
    $reject(fn()=>$run($bad));
}
$again['manual_fiscal_resolution']['schema']='UC071_MANUAL_FISCAL_RESOLUTION_V2';
$again['manual_fiscal_resolution']['fee_transfer_cents']=500;
Fiscal::assertNewFeePolicy($again);
$check($run($again)['invoice_destination_coverage']['destination_line_cents']===12000);
foreach ([0,8000,10000,13000] as $course)
    foreach ([0,1500,2500] as $fees)
        foreach ([0,6000,8000,10000,11500,12500,15000] as $paid) {
            $c=Fiscal::courseFirst($course,$fees,$paid);
            if ($c['course_paid']+$c['fee_paid']+$c['excess']!==$paid
                ||$c['course_pending']+$c['fee_pending']!==max(0,$course+$fees-$paid)
                ||$c['course_paid']+$c['course_pending']!==$course
                ||$c['fee_paid']+$c['fee_pending']!==$fees
                ||($c['fee_paid']>0&&$c['course_pending']!==0))
                throw new RuntimeException('Course-first partition failed');
            ++$n;
        }
// MAIN manual workspace and ordinary CURS issue one gross course line
// and explicit negative discount rows. The separate fee is not discounted.
$discounted=$lines(12000,1500);
$discounted[]=['ID'=>23,'CONCEPTE'=>'Descompte Alumne PrisMa','TOTAL'=>'-15.00',
    'DESC_IMPORT'=>'15.00','IMPORT_BASE'=>'0.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null];
$discounted[]=['ID'=>24,'CONCEPTE'=>'Descompte comercial','TOTAL'=>'-5.00',
    'DESC_IMPORT'=>'5.00','IMPORT_BASE'=>'0.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null];
$check(Fiscal::assertFeeLines($discounted,12,10000,1500,22,true)===21);
$check(Fiscal::assertFeeLines(array_reverse($discounted),12,10000,1500,22,true)===21);
$check(Fiscal::identifyFeeLine($discounted,12,10000,1500,true)===22);
$proof=['destination'=>12,'invoice_uuid'=>$to,'fee_collection'=>[
    'price'=>10000,'fee'=>1500,'total'=>11500,'fee_line_id'=>22,'course_line_id'=>21,'course_first'=>true]];
$check(Collection::collectibleFeeLine($proof,$to,12,11500,$discounted)===21);
$check(Collection::feeReceiptCapacity($proof,12000,$discounted)===11500);
$old=$proof;$old['fee_collection']['course_first']=false;
$check(Collection::feeReceiptCapacity($old,12000,$discounted)===10000);
$check(Collection::feeReceiptCapacity($proof,10000)===11500);
$reject(fn()=>Collection::feeReceiptCapacity($proof,12000));
$reject(fn()=>Collection::feeReceiptCapacity($proof,10000,$discounted));
$reject(fn()=>Collection::collectibleFeeLine($proof,$to,12,12000,$discounted));
foreach (['ID'=>21,'TOTAL'=>'-14.99','DESC_IMPORT'=>'14.99','IMPORT_BASE'=>'1.00',
    'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12','CONCEPTE'=>'Despeses de gestió'] as $k=>$v) {
    $bad=$discounted;$bad[2][$k]=$v;
    $reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
    $reject(fn()=>Collection::feeReceiptCapacity($proof,12000,$bad));
}
$bad=$discounted;$bad[1]['TOTAL']='14.00';
$reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
$bad=$discounted;$bad[2]['TOTAL']='15.00';
$reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
$bad=$discounted;$bad[2]['CONCEPTE']='';$reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
$bad=$discounted;unset($bad[2]['IMPORT_BASE']);$reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
$bad=$discounted;$bad[]=['ID'=>25,'CONCEPTE'=>'Servei aliè','TOTAL'=>'1.00',
    'DESC_IMPORT'=>'0.00','IMPORT_BASE'=>'1.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null];
$reject(fn()=>Fiscal::assertFeeLines($bad,12,10000,1500,22,true));
$bad=$proof;$bad['fee_collection']['course_line_id']=23;
$reject(fn()=>Collection::feeReceiptCapacity($bad,12000,$discounted));
echo "PASS $n fully and partially funded course-change fee assertions (no DB)\n";
