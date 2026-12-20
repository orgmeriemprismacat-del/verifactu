<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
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
echo "PASS $n fully funded course-change fee assertions (no DB)\n";
