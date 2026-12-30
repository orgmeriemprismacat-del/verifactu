<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletMultiOriginTransfer as Batch;
use Prisma\Sif\Service\StudentWalletDirectTransfer as Free;
use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Scope;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder as Builder;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\StudentWalletFamilyEvidence as Family;
use Prisma\Sif\Service\SharedTransitionalProjectionFence as Fence;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void {global $n;if(!$b)throw new RuntimeException('Unexpected result '.($n+1));$n++;}
function reject(Closure $f):void {try{$f();}catch(DomainException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $n):string{return sprintf('11111111-1111-4111-8111-%012d',$n);}
$request=u(1);$target=43;$actor='actor';
$cmd=['action'=>'draft_wallet_multi_origin','request_id'=>$request,'selected'=>['id'=>43,'dni'=>'DEST'],
    'origins'=>[['id'=>44,'dni'=>'OTHER','amount_cents'=>1200],['id'=>42,'dni'=>'SOURCE','amount_cents'=>1000]]];
ck(Batch::command($cmd)===['draft_wallet_multi_origin',$request,['id'=>43,'dni'=>'DEST'],[42=>'SOURCE',44=>'OTHER'],[42=>1000,44=>1200],null]);
ck(Batch::childRequest($request,42)!==Batch::childRequest($request,44));
ck(Batch::childRequest($request,42)===Batch::childRequest($request,42));
foreach([array_replace($cmd,['origins'=>[$cmd['origins'][0]]]),array_replace($cmd,['origins'=>[$cmd['origins'][0],$cmd['origins'][0]]]),
    array_replace($cmd,['origins'=>[$cmd['origins'][0],['id'=>43,'dni'=>'DEST','amount_cents'=>1000]]]),
    array_replace($cmd,['origins'=>[$cmd['origins'][0],['id'=>42,'dni'=>'SOURCE','amount_cents'=>'1000']]]),
    $cmd+['flag'=>true],array_replace($cmd,['action'=>'confirm_wallet_multi_origin'])] as $bad)reject(fn()=>Batch::command($bad));
$baseline=[42=>['idpag'=>73,'before_cents'=>2000],43=>['idpag'=>74,'before_cents'=>500],44=>['idpag'=>75,'before_cents'=>2400]];
function fresh(int $id,int $n,array $baseline,int $root,int $doc,int $cap=2300,int $price=3000,?int $lot=null,?array $original=null,?int $targetDoc=null,?array $targetCap=null):array{
    $lot=$lot??$root;
    $req=Batch::childRequest(u(1),$id);$part=[u($lot)=>$n];
    $a=[u($lot)=>['current_invoice_uuid'=>u($doc),'remaining_cents'=>3000,'root_movement_uuid'=>u($root)]
        +($original??['uuid_payment'=>u($root+20),'uuid_factura'=>u($doc),'line_id'=>$id,'root_enrollment_id'=>$id])
        +($lot===$root?[]:['incoming_transfer_uuid'=>u($lot)])];
    $p=(new Builder())->build(['idempotency_key'=>'FAC044|FREE|'.$req,'uuid_operation'=>Free::operation($req),
        'source_enrollment_id'=>$id,'target_enrollment_id'=>43,'amount'=>sprintf('%d.%02d',intdiv($n,100),$n%100)]);
    $pair=[$id=>$baseline[$id],43=>$baseline[43]];ksort($pair,SORT_NUMERIC);
    return ['scope'=>['origin'=>$id,'destination'=>43,'baseline'=>$pair,'parts'=>$part,'attributions'=>$a,
        'terms'=>['destination_capacity'=>$targetCap??[u(8)=>$cap],'destination'=>['price_cents'=>$price,'payment_cents'=>500]]],
        'plan'=>Scope::prepare($p,$part,[u($lot)=>u($targetDoc??8)],$a)];
}
$f=[42=>fresh(42,1000,$baseline,3,5),44=>fresh(44,1200,$baseline,4,6)];
ck(Batch::aggregate($f,$baseline,43)===['cents'=>2200,'amount_by_origin'=>[42=>1000,44=>1200],'retained_by_origin'=>[42=>1000,44=>1200],
    'target_after_cents'=>2700,'invoice_count'=>1,'lot_count'=>2,'origin_count'=>2]);
reject(fn()=>Batch::aggregate([42=>fresh(42,1000,$baseline,3,5,2100),44=>fresh(44,1200,$baseline,4,6,2100)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>fresh(42,1000,$baseline,3,5,2300,2600),44=>fresh(44,1200,$baseline,4,6,2300,2600)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,3,6)],$baseline,43));
// Independent residuals from a common native receipt, never the same lot.
$original=['uuid_payment'=>u(23),'uuid_factura'=>u(5),'line_id'=>42,'root_enrollment_id'=>42];
$historical=fresh(44,1200,$baseline,3,6,2300,3000,33,$original);
ck(Batch::aggregate([42=>$f[42],44=>$historical],$baseline,43)['cents']===2200);
$twoHistorical=[42=>fresh(42,1000,$baseline,3,7,2300,3000,34,$original),44=>$historical];
ck(Batch::aggregate($twoHistorical,$baseline,43)['cents']===2200);
reject(fn()=>Batch::aggregate([42=>$twoHistorical[42],44=>fresh(44,1200,$baseline,3,6,2300,3000,34,$original)],$baseline,43));
foreach(['uuid_payment'=>u(99),'uuid_factura'=>u(99),'line_id'=>99,'root_enrollment_id'=>99] as $key=>$value)
    reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,3,6,2300,3000,33,array_replace($original,[$key=>$value]))],$baseline,43));
$bad=$historical;unset($bad['scope']['attributions'][u(33)]['incoming_transfer_uuid']);
reject(fn()=>Batch::aggregate([42=>$f[42],44=>$bad],$baseline,43));
$bad=$historical;$bad['scope']['attributions'][u(33)]['remaining_cents']=1199;
reject(fn()=>Batch::aggregate([42=>$f[42],44=>$bad],$baseline,43));
$bad=$historical;$bad['scope']['attributions'][u(33)]['remaining_cents']=2500;
reject(fn()=>Batch::aggregate([42=>$f[42],44=>$bad],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,3,5,2300,3000,33,$original)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,3,6,2100,3000,33,$original)],$baseline,43));

reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,4,5)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42]+['fiscal_facts'=>[]],44=>$f[44]],$baseline,43));
// A free child and a fiscal child can only share the commercial target,
// not a fiscal invoice, and must see identical complete capacity.
$cap=[u(8)=>1200,u(9)=>1100];
$mixed=[42=>fresh(42,1000,$baseline,3,5,2300,3000,null,null,9,$cap)+['fiscal_facts'=>[]],
    44=>fresh(44,1200,$baseline,4,6,2300,3000,null,null,8,$cap)];
ck(Batch::aggregate($mixed,$baseline,43)===['cents'=>2200,'amount_by_origin'=>[42=>1000,44=>1200],
    'retained_by_origin'=>[42=>1000,44=>1200],'target_after_cents'=>2700,'invoice_count'=>2,'lot_count'=>2,'origin_count'=>2]);
$small=[u(8)=>1199,u(9)=>1100];
reject(fn()=>Batch::aggregate([42=>fresh(42,1000,$baseline,3,5,2300,3000,null,null,9,$small)+['fiscal_facts'=>[]],
    44=>fresh(44,1200,$baseline,4,6,2300,3000,null,null,8,$small)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$mixed[42],44=>fresh(44,1200,$baseline,4,6,2300,3000,null,null,9,$cap)],$baseline,43));

reject(fn()=>Batch::aggregate($f,array_replace($baseline,[44=>['idpag'=>75,'before_cents'=>2300]]),43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>array_replace($f[44],['plan'=>$f[42]['plan']])],$baseline,43));
$projection=Projection::plan('TRANSFER',[['movement_uuid'=>u(31),'origin'=>42,'destination'=>43,'cents'=>1000],
    ['movement_uuid'=>u(32),'origin'=>44,'destination'=>43,'cents'=>1200]],$baseline);
ck(count($projection['rows'])===3&&$projection['rows'][1]['after_cents']===2700);
ck(Projection::normalizeStored($projection)===$projection);
ck($projection['movements']===[u(31),u(32)]);
// Exact family identity shared by two sources, distinct target. The third
// sibling needs a single dependency on the complete parent PREPARE/ACK.
$pack=['owner'=>'PACK','members'=>[42=>'2027:01:TEST',44=>'2027:02:TEST',45=>'2027:03:TEST']];
$familyBase=$baseline;$familyBase[42]['shared_family']=$pack;$familyBase[44]['shared_family']=$pack;$familyBase[44]['idpag']=73;
$familyEffects=[['movement_uuid'=>u(31),'origin'=>42,'destination'=>43,'cents'=>1000],
    ['movement_uuid'=>u(32),'origin'=>44,'destination'=>43,'cents'=>1200]];
$familyFresh=[42=>fresh(42,1000,$familyBase,3,5),44=>fresh(44,1200,$familyBase,4,5)];
ck(Batch::aggregate($familyFresh,$familyBase,43)['cents']===2200);
reject(fn()=>Batch::aggregate([42=>$familyFresh[42]+['fiscal_facts'=>[]],44=>$familyFresh[44]],$familyBase,43));
$badLine=fresh(44,1200,$familyBase,4,5,2300,3000,null,['uuid_payment'=>u(24),'uuid_factura'=>u(5),'line_id'=>42,'root_enrollment_id'=>44]);
reject(fn()=>Batch::aggregate([42=>$familyFresh[42],44=>$badLine],$familyBase,43));
$badIncoming=fresh(44,1200,$familyBase,3,5,2300,3000,33,$original);
reject(fn()=>Batch::aggregate([42=>$familyFresh[42],44=>$badIncoming],$familyBase,43));
// Two independent native member differences on one common original, only
// after each child proved the same complete terminal correction suffix.
$fiscalSet=[42=>u(51),44=>u(52)];
$sharedCap=[u(8)=>1200,u(9)=>1100];
$sharedV2=[
    42=>fresh(42,1000,$familyBase,3,5,2300,3000,null,null,9,$sharedCap),
    44=>fresh(44,1200,$familyBase,4,5,2300,3000,null,null,8,$sharedCap)];
foreach($sharedV2 as $id=>&$child)$child['fiscal_facts']=[
    'corrections'=>[u(5)=>['rectification_invoice_uuid'=>$fiscalSet[$id],'classification_event_uuid'=>u($id+100)]],
    'scoped_originals'=>[u(5)],'batch_shared_originals'=>[u(5)=>$fiscalSet]];
unset($child);
ck(Batch::aggregate($sharedV2,$familyBase,43)['shared_fiscal_original_count']===1);
ck(Batch::aggregate($sharedV2,$familyBase,43)['cents']===2200);
$bad=$sharedV2;unset($bad[44]['fiscal_facts']['batch_shared_originals']);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]['fiscal_facts']['scoped_originals']=[];
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]['fiscal_facts']['batch_shared_originals'][u(5)][45]=u(53);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]['fiscal_facts']['corrections'][u(5)]['rectification_invoice_uuid']=u(51);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]['fiscal_facts']['corrections'][u(5)]['classification_event_uuid']=u(142);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]['fiscal_facts']['corrections'][u(5)]['classification_event_uuid']=u(9);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]=fresh(44,1200,$familyBase,4,5,2300,3000,null,
    ['uuid_payment'=>u(24),'uuid_factura'=>u(5),'line_id'=>42,'root_enrollment_id'=>44],8,$sharedCap)+['fiscal_facts'=>$sharedV2[44]['fiscal_facts']];
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;unset($bad[44]['fiscal_facts']);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$sharedV2;$bad[44]=fresh(44,1200,$baseline,4,5,2300,3000,null,null,8,$sharedCap)+['fiscal_facts'=>$sharedV2[44]['fiscal_facts']];
$bad[42]=fresh(42,1000,$baseline,3,5,2300,3000,null,null,9,$sharedCap)+['fiscal_facts'=>$sharedV2[42]['fiscal_facts']];
reject(fn()=>Batch::aggregate($bad,$baseline,43));
// One native R with a per-member vector, claimed only by the last child.
$jointV2=$sharedV2;
$jointSet=[42=>u(51),44=>u(51)];
$joint=['parent_request'=>$request,'owner_request'=>Batch::childRequest($request,44),'rectification'=>u(51),
    'classification'=>u(142),'member_cents'=>[42=>1000,44=>1200],'kind'=>'SPECIALIST_LINE_CHAIN_V1'];
foreach($jointV2 as $id=>&$child){
    $child['fiscal_facts']['corrections'][u(5)]=['rectification_invoice_uuid'=>u(51),'classification_event_uuid'=>u(142)];
    $child['fiscal_facts']['batch_shared_originals'][u(5)]=$jointSet;
    $child['fiscal_facts']['joint_corrections']=[u(5)=>$joint];
    $child['fiscal_facts']['original_cents']=[u(5)=>$joint['member_cents'][$id]];
}
unset($child);
ck(Batch::aggregate($jointV2,$familyBase,43)['joint_fiscal_original_count']===1);
ck(Batch::aggregate($jointV2,$familyBase,43)['cents']===2200);
$jointFacts=array_map(static fn($v)=>$v['fiscal_facts'],$jointV2);
ck(Batch::jointGroups($jointFacts,$request)===[u(5)=>$joint]);
$bad=$jointFacts;unset($bad[44]['joint_corrections']);
reject(fn()=>Batch::jointGroups($bad,$request));
$bad=$jointFacts;$bad[44]['joint_corrections'][u(5)]['owner_request']=Batch::childRequest($request,42);
reject(fn()=>Batch::jointGroups($bad,$request));
$bad=$jointV2;$bad[44]['fiscal_facts']['original_cents'][u(5)]=1199;
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$jointV2;$bad[42]['fiscal_facts']['joint_corrections'][u(5)]['member_cents'][44]=1199;
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$jointV2;$bad[44]['fiscal_facts']['corrections'][u(5)]['classification_event_uuid']=u(144);
reject(fn()=>Batch::aggregate($bad,$familyBase,43));
$bad=$jointV2;$bad[44]=fresh(44,1200,$familyBase,4,5,2300,3000,null,
   ['uuid_payment'=>u(24),'uuid_factura'=>u(5),'line_id'=>42,'root_enrollment_id'=>44],8,$sharedCap)+['fiscal_facts'=>$jointV2[44]['fiscal_facts']];
reject(fn()=>Batch::aggregate($bad,$familyBase,43)); // not a grouped physical line proof
foreach($bad as &$child)$child['fiscal_facts']['joint_corrections'][u(5)]['kind']='UC004_MEMBER_CORRECTION_V1';
unset($child);
ck(Batch::aggregate($bad,$familyBase,43)['joint_fiscal_original_count']===1);
$familyProjection=Projection::plan('TRANSFER',$familyEffects,$familyBase);
ck(Projection::normalizeStored($familyProjection)===$familyProjection);
ck(Projection::familyDependencies($familyProjection)===[45=>42]);
ck(Fence::enrollmentIds($familyBase)===[42,43,44,45]);
ck(Fence::enrollmentIds($familyProjection)===[42,43,44,45]);
ck(Projection::recoveryDisposition($familyProjection,[42=>2000,43=>500,44=>2400])==='APPLY');
ck(Projection::recoveryDisposition($familyProjection,[42=>1000,43=>2700,44=>1200])==='ALREADY_APPLIED');
reject(fn()=>Projection::recoveryDisposition($familyProjection,[42=>1000,43=>500,44=>2400]));
$scopes=[];foreach([42,44] as $id)$scopes[$id]=['owner'=>'PACK','enrollment_id'=>$id,'idpag'=>73,
    'members'=>[42=>['id'=>42,'edition'=>'2027:01:TEST'],44=>['id'=>44,'edition'=>'2027:02:TEST'],45=>['id'=>45,'edition'=>'2027:03:TEST']]];
$scopes[43]=null;
ck(Family::transferFamilies($scopes,43)===[42=>$pack,44=>$pack]);
ck(Family::transferLockIds($scopes,43)===[42,43,44,45]);
reject(fn()=>Family::transferFamilies($scopes));
reject(fn()=>Family::transferFamilies($scopes,44));
$bad=$familyBase;unset($bad[44]['shared_family']);
reject(fn()=>Projection::plan('TRANSFER',$familyEffects,$bad));
reject(fn()=>Fence::enrollmentIds($bad));
$bad=$familyBase;$bad[44]['idpag']=74;
reject(fn()=>Projection::plan('TRANSFER',$familyEffects,$bad));
$bad=$familyBase;$bad[44]['shared_family']['members'][45]='2027:04:TEST';
reject(fn()=>Projection::plan('TRANSFER',$familyEffects,$bad));
$badEffects=[['movement_uuid'=>u(31),'origin'=>42,'destination'=>44,'cents'=>1000],
    ['movement_uuid'=>u(32),'origin'=>43,'destination'=>44,'cents'=>500]];
reject(fn()=>Projection::plan('TRANSFER',$badEffects,$familyBase));
// UC004 accepts a coherent joint refund. Each member still owns its delta.
$refundEffects=[['movement_uuid'=>u(31),'origin'=>42,'destination'=>null,'cents'=>1000],
    ['movement_uuid'=>u(32),'origin'=>44,'destination'=>null,'cents'=>1200]];
$refundBase=array_intersect_key($familyBase,[42=>true,44=>true]);
$refund=Projection::plan('REFUND',$refundEffects,$refundBase,str_repeat('a',64));
ck(Projection::normalizeStored($refund)===$refund&&array_column($refund['rows'],'after_cents','enrollment_id')===[42=>1000,44=>1200]);
unset($refundBase[44]['shared_family']['members'][45]);
reject(fn()=>Projection::plan('REFUND',$refundEffects,$refundBase,str_repeat('a',64)));

$parent=['request_id'=>$request,'destination'=>43,'actor_id'=>$actor,'children'=>[]];
foreach([42,44] as $origin)$parent['children'][$origin]=[
    'schema'=>\Prisma\Sif\Service\StudentWalletFiscalHandoff::APPROVAL,
    'request_id'=>Batch::childRequest($request,$origin),'origin'=>$origin,'destination'=>43,'actor_id'=>$actor,
    'destinations'=>[u($origin+100)=>u($origin+200)],
    'fiscal_documents'=>['corrections'=>[u($origin+300)=>['rectification_invoice_uuid'=>u($origin+400),'classification_event_uuid'=>u($origin+500)]]]];
$sharedParent=$parent;
foreach([42,44] as $id)$sharedParent['children'][$id]['fiscal_documents']=[
    'corrections'=>$sharedV2[$id]['fiscal_facts']['corrections']];
foreach([42,44] as $id)ck(Batch::sharedCorrectionSet($sharedParent,$sharedParent['children'][$id],u(5),$sharedV2[$id]['scope'])===$fiscalSet);
ck(Batch::sharedCorrectionSet(null,$sharedParent['children'][42],u(5),$sharedV2[42]['scope'])===[]);
$single=$sharedParent;$single['children'][44]['fiscal_documents']=$single['children'][42]['fiscal_documents'];
ck(Batch::sharedCorrectionSet($single,$single['children'][42],u(5),$sharedV2[42]['scope'])===$jointSet);
$bad=$single;$bad['children'][44]['fiscal_documents']['corrections'][u(5)]['classification_event_uuid']=u(144);
reject(fn()=>Batch::sharedCorrectionSet($bad,$bad['children'][42],u(5),$sharedV2[42]['scope']));
$bad=$sharedParent;$bad['children'][44]['actor_id']='other';
reject(fn()=>Batch::sharedCorrectionSet($bad,$bad['children'][42],u(5),$sharedV2[42]['scope']));
$bad=$sharedV2[42]['scope'];unset($bad['baseline'][42]['shared_family']['members'][44]);
reject(fn()=>Batch::sharedCorrectionSet($sharedParent,$sharedParent['children'][42],u(5),$bad));
$bad=$sharedV2[42]['scope'];$bad['baseline'][43]['shared_family']=$pack;
reject(fn()=>Batch::sharedCorrectionSet($sharedParent,$sharedParent['children'][42],u(5),$bad));
$targetBase=['shared_family'=>['owner'=>'PACK','members'=>[43=>'2027:03:TEST',45=>'2027:04:TEST']]];
foreach($parent['children'] as $child)ck(Batch::fiscalDestinationSet($parent,$child,$targetBase)===[u(242),u(244)]);
$child=$parent['children'][42];
ck(Batch::fiscalDestinationSet($parent,$child,[])===[u(242)]);
$bad=$parent;$bad['children'][44]['destinations']=[u(144)=>u(242)];
reject(fn()=>Batch::fiscalDestinationSet($bad,$child,$targetBase));
$bad=$parent;$bad['children'][44]['fiscal_documents']=$child['fiscal_documents'];
reject(fn()=>Batch::fiscalDestinationSet($bad,$child,$targetBase));
foreach(['actor_id'=>'other','destination'=>99,'request_id'=>u(99)] as $key=>$v){
    $bad=$parent;$bad['children'][44][$key]=$v;
    reject(fn()=>Batch::fiscalDestinationSet($bad,$child,$targetBase));
}
$bad=$parent;$bad['children'][44]['schema']='FAC044_FREE_SCOPED_APPROVAL_V1';
ck(Batch::fiscalDestinationSet($bad,$child,$targetBase)===[u(242)]);
echo "Multi-origin transfer: $n assertions PASS (command, native scope, aggregate caps and shared projection; no physical money writes)\n";
