<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationSpecialistFac044 as Native;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
use Prisma\Sif\Service\CourseCancellationOperationSummary as Summary;
use Prisma\Sif\Service\PendingRefundCases as Cases;
function ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
function reject(Closure $f,string $msg):void{try{$f();}catch(DomainException){ok(true,$msg);return;}throw new RuntimeException('Unexpected acceptance '.$msg);}
$b=['owner'=>'USOC','enrollment_id'=>9,'edition_id'=>'2027:01:ACO','actor'=>'secretaria'];
$u1='11111111-1111-4111-8111-111111111111';$u2='22222222-2222-4222-8222-222222222222';
$i1='33333333-3333-4333-8333-333333333333';$i2='44444444-4444-4444-8444-444444444444';
$grants=[['actor_id'=>'secretaria','manage'=>true,'decide'=>true]];
$student=['lots'=>[$u1=>1000],'invoice_ids'=>[$i1],'display'=>[],'grants'=>$grants];
$entity=['lots'=>[$u2=>3500],'invoice_ids'=>[$i2],'display'=>[],'grants'=>$grants];
$parts=Native::validatePartitions($b,['STUDENT'=>$student,'ENTITY'=>$entity]);
ok(array_keys($parts)===['ENTITY','STUDENT'],'USOC separate canonical partitions');
reject(fn()=>Native::validatePartitions($b,['STUDENT'=>$student,'ENTITY'=>array_replace($entity,['lots'=>[$u1=>1000]])]),'reject same receipt lot in two roles');
reject(fn()=>Native::validatePartitions($b,['STUDENT'=>$student,'ENTITY'=>array_replace($entity,['invoice_ids'=>[$i1]])]),'reject same document in two roles');
reject(fn()=>Native::validatePartitions($b,['ENTITY'=>$entity]),'reject missing student role');
reject(fn()=>Native::validatePartitions($b,['STUDENT'=>array_replace($student,['grants'=>[['actor_id'=>'stranger','manage'=>true,'decide'=>true]]])]),'reject missing actor grant');
ok(Native::originKey($b,'STUDENT')!==Native::originKey($b,'ENTITY'),'stable unique origins per payer role');
$pack=array_replace($b,['owner'=>'PACK']);$owner='OWNER-'.str_repeat('a',64);
ok(isset(Native::validatePartitions($pack,[$owner=>$student])[$owner]),'PACK actual owner partition');
$group=array_replace($pack,['owner'=>'GRUP']);
reject(fn()=>Native::validatePartitions($group,['UNPAID'=>$student]),'GRUP cannot hold money without owner');
$gift=array_replace($b,['owner'=>'REGAL']);
$zero=['lots'=>[],'invoice_ids'=>[],'display'=>[],'grants'=>$grants];
ok(Native::validatePartitions($gift,['REGAL'=>$zero])===['REGAL'=>$zero],'REGAL zero money exact entitlement review');
reject(fn()=>Native::validatePartitions($gift,['REGAL'=>$student]),'REGAL cannot reserve beneficiary money');
$c=['STUDENT'=>['case_id'=>$u1,'cents'=>1000,'kind'=>'DECISION_REQUIRED'],'ENTITY'=>['case_id'=>$u2,'cents'=>3500,'kind'=>'DECISION_REQUIRED']];
$r=Roots::specialistCases('USOC',$c);
ok($r['released_cents']===4500 && $r['reservation']==='RESERVED' && count($r['cases'])===2,'ACK aggregate retains both case IDs');
reject(fn()=>Roots::specialistCases('USOC',array_replace($c,['ENTITY'=>['case_id'=>$u1,'cents'=>3500,'kind'=>'DECISION_REQUIRED']])),'ACK rejects duplicate case');
$right=Roots::specialistCases('REGAL',['REGAL'=>['case_id'=>$u1,'cents'=>0,'kind'=>'ENTITLEMENT_REVIEW']]);
ok($right['reservation']==='ENTITLEMENT_ONLY' && $right['released_cents']===0,'REGAL ACK is not fiscal or no-case');
ok(Policy::project('ENTITLEMENT_REVIEW',0,0,0,0)['unresolved']===true,'entitlement unresolved without money');
reject(fn()=>Policy::project('ENTITLEMENT_REVIEW',1,0,0,1),'reject monetary entitlement');
reject(fn()=>Cases::next('ENTITLEMENT_REVIEW','authorize',0),'no automatic or manual generic refund authorization');
reject(fn()=>Cases::next('ENTITLEMENT_REVIEW','retain',0),'generic retention cannot resolve a right');
ok(Cases::next('ENTITLEMENT_REVIEW','note',0)==='ENTITLEMENT_REVIEW','notes can be recorded without resolving right');
$m=['operation_id'=>'a','event_uuid'=>'b','digest'=>'c','edition_id'=>'2027:01:ACO','children'=>[['enrollment_id'=>9,'child_key'=>'child']]];
$facts=['operation_id'=>'a','event_uuid'=>'b','manifest_digest'=>'c','children'=>[9=>['enrollment_id'=>9,'child_key'=>'child',
    'academic'=>'COMMITTED','reservation'=>'RESERVED','specialist_owner'=>'USOC','reservation_cases'=>$r['cases'],'initial_reserved_cents'=>4500,
    'case_decisions'=>['STUDENT'=>true,'ENTITY'=>true]]]];
$x=Summary::fromFacts($m,$facts);
ok($x['money']['linked_cases']===2 && $x['money']['pending_decision_cases']===2 && $x['money']['initial_reserved_cents']===4500,'summary shows two cases and exact cents');
echo "CUR010 FAC044 specialist policy PASS\n";
