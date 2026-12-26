<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\TransitionalCourseChangeScopedTransfer as Scoped;
use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Multi;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder as Builder;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

spl_autoload_register(static function(string $name):void {
    $prefix='Prisma\\Sif\\';
    if (str_starts_with($name,$prefix)) require_once __DIR__.'/../src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
});
$u=static fn(int $i):string=>sprintf('%08d-1111-4111-8111-111111111111',$i);
$l1=$u(1);$l2=$u(2);$s1=$u(3);$s2=$u(4);$t1=$u(5);$t2=$u(6);
$a=['event'=>$u(7),'uuid_operation'=>$u(8),'actor'=>'secretaria','actor_role'=>'GESTIO',
    'origin'=>11,'destination'=>12,'operation_key'=>'change-1','approved'=>true,'fiscal_resolved'=>true,
    'origin_kind'=>'COURSE_CHANGE','requires_invoice_scope'=>true,'fiscal_action'=>'NONE','fiscal_evidence_ref'=>'independent-1',
    'source_edition'=>[2026,'12','A'],'target_edition'=>[2027,'01','B'],
    'amounts'=>['price'=>5000,'fee'=>0,'paid'=>5000,'due'=>0,'refund'=>0,'treatment'=>''],
    'parts'=>[$l1=>3000,$l2=>2000],'roots'=>[$l1=>$u(9),$l2=>$u(10)],
    'baseline'=>[11=>['idpag'=>101,'before_cents'=>5000],12=>['idpag'=>102,'before_cents'=>0]],
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[
        $l1=>['source_invoice'=>$s1,'destination_invoice'=>$t1],
        $l2=>['source_invoice'=>$s2,'destination_invoice'=>$t2]]]];
$p=Funds::approvedPartition($a,$a['event'],$a['actor'],11,12);
$payload=(new Builder())->build($p['input']);
$attrs=[];
foreach ([[$l1,$s1,3000,9,13],[$l2,$s2,2000,10,14]] as [$lot,$invoice,$n,$root,$pay])
    $attrs[$lot]=['current_invoice_uuid'=>$invoice,'remaining_cents'=>$n,'root_movement_uuid'=>$u($root),
        'uuid_payment'=>$u($pay),'uuid_factura'=>$invoice,'line_id'=>$pay,'root_enrollment_id'=>11];
$plan=Multi::prepare($payload,$a['parts'],[$l1=>$t1,$l2=>$t2],$attrs);
Scoped::assertPlan($plan,$p,$a);
$n=1;
$reject=static function(callable $f)use(&$n):void {
    try {$f();} catch (DomainException) {++$n;return;} throw new RuntimeException('Unexpected acceptance');
};
foreach (['source_invoice','destination_invoice'] as $field) {
    $bad=$a;$bad['invoice_scope']['by_lot'][$l2][$field]=$u(99);
    $reject(fn()=>Scoped::assertPlan($plan,$p,$bad));
}
$bad=$a;unset($bad['invoice_scope']['by_lot'][$l2]);$reject(fn()=>Scoped::scope($bad));
$bad=$a;$bad['requires_invoice_scope']=false;$reject(fn()=>Scoped::scope($bad));
$bad=$p;$bad['roots'][$l1]=$u(98);$reject(fn()=>Scoped::assertPlan($plan,$bad,$a));
$bad=$p;$bad['parts'][$l1]=2999;$reject(fn()=>Scoped::assertPlan($plan,$bad,$a));
$bad=$plan;$bad['manifest']['payload']['uuid_operation']=$u(99);$reject(fn()=>Scoped::assertPlan($bad,$p,$a));
$digest=Binding::digest($a);
$d=['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest,'target_enrollment_id'=>12,
    'uuid_operation'=>$a['uuid_operation'],'fiscal_action'=>'NONE','invoice_scope'=>'UC071_EXISTING_INVOICE_SCOPE_V1'];
$row=['UUID_EVENT'=>$a['event'],'ACTOR_ID'=>'secretaria','ACTOR_ROLE'=>'GESTIO','STATUS'=>'ECONOMIC_PENDING',
    'ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','FISCAL_ACTION'=>'NONE','SOURCE_ENROLLMENT_ID'=>'11',
    'TARGET_ENROLLMENT_ID'=>'12','IDEMPOTENCY_KEY'=>'change-1','SOURCE_COURSE'=>'A','TARGET_COURSE'=>'B',
    'PREVIEW_FINGERPRINT'=>$digest,'DECISION_JSON'=>json_encode($d,JSON_THROW_ON_ERROR)];
Binding::assertRow($row,$a,$a['event'],$a['actor'],11,12);++$n;
unset($d['invoice_scope']);$row['DECISION_JSON']=json_encode($d,JSON_THROW_ON_ERROR);
$reject(fn()=>Binding::assertRow($row,$a,$a['event'],$a['actor'],11,12));
echo "UC071 scoped approval: $n assertions PASS\n";
