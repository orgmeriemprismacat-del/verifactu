<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletFiscalProducer as Producer;
use Prisma\Sif\Service\StudentWalletMultiOriginTransfer as Batch;
use Prisma\Sif\Service\StudentWalletDirectTransfer as Wallet;
use Prisma\Sif\Service\StudentWalletFiscalHandoff as Handoff;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected FAC044 producer result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $id):string{return sprintf('11111111-1111-4111-8111-%012d',$id);}
$l1=u(1);$l2=u(2);$o1=u(3);$o2=u(4);$s1=u(5);$s2=u(6);$r1=u(7);$r2=u(8);$f1=u(9);$f2=u(10);$request=u(11);
$payload=static fn(string $amount):array=>['series'=>'A','type'=>'F1','source_channel'=>'INTRANET','billing'=>['nif'=>'TEST'],
 'totals'=>['total'=>$amount],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>'43','total'=>$amount]],
 'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>'43','relation_type'=>'ORIGIN','idpag'=>22]]];
$a=['schema'=>Producer::APPROVAL,'request_id'=>$request,'actor_id'=>'actor','origin'=>42,'destination'=>43,
 'fiscal_resolved'=>false,'scope_sha256'=>str_repeat('a',64),'approval_ref'=>'REF','valid_from'=>'2026-12-27 00:00:00.000000',
 'valid_until'=>'2026-12-29 00:00:00.000000','parts'=>[$l1=>1100,$l2=>900],'destinations'=>[$l1=>$s1,$l2=>$s2],
 'requires_invoice_scope'=>true,'fiscal_issue_plan'=>['schema'=>'FAC044_FREE_FISCAL_ISSUE_PLAN_V1','corrections'=>[
 $o1=>['case_uuid'=>u(12),'proposal_fingerprint'=>str_repeat('b',64),'confirmed'=>true],
 $o2=>['case_uuid'=>u(13),'proposal_fingerprint'=>str_repeat('c',64),'confirmed'=>true]],
 'replacements'=>[$s1=>$payload('11.00'),$s2=>$payload('9.00')]]];
$scope=['parts'=>$a['parts'],'reserved_lots'=>[],'baseline'=>[42=>['idpag'=>11,'before_cents'=>5000],43=>['idpag'=>22,'before_cents'=>0]],
 'attributions'=>[$l1=>['current_invoice_uuid'=>$o1,'root_movement_uuid'=>$l1,'uuid_factura'=>$o1,'root_enrollment_id'=>42],
 $l2=>['current_invoice_uuid'=>$o2,'root_movement_uuid'=>$l2,'uuid_factura'=>$o2,'root_enrollment_id'=>42]],
 'terms'=>['destination_capacity'=>[]]];
$a['scope_sha256']=Binding::digest($scope);
$now='2026-12-28 00:00:00.000000';
$a=Wallet::approval($a,$request,'actor',42,43,$now);
$p=Producer::partition($a,$scope);
ck($p['originals']===[$o1=>1100,$o2=>900]&&$p['slots']===[$s1=>1100,$s2=>900]);
Producer::assertScope($a,$scope,[]);ck(true);
$incoming=$scope;
$incoming['attributions'][$l1]=['incoming_transfer_uuid'=>$l1,'root_movement_uuid'=>u(51),'root_enrollment_id'=>51,
 'uuid_payment'=>u(52),'line_id'=>501,'uuid_factura'=>u(53),'current_invoice_uuid'=>$o1,'remaining_cents'=>1200];
ck(Producer::partition($a,$incoming)===$p);
foreach(['incoming_transfer_uuid'=>u(51),'root_movement_uuid'=>$l1,'uuid_payment'=>'','line_id'=>0,'uuid_factura'=>$o1,
 'remaining_cents'=>1099,'compensation_receipt_uuid'=>u(55)] as $key=>$value){
 $invalid=$incoming;$invalid['attributions'][$l1][$key]=$value;
 reject(fn()=>Producer::partition($a,$invalid));
}
$shared=$scope;
$shared['baseline'][42]['shared_family']=['owner'=>'PACK','members'=>[42=>'2026:12:AAA',44=>'2026:12:BBB']];
$shared['baseline'][43]['shared_family']=['owner'=>'GRUP','members'=>[43=>'2027:01:CCC',45=>'2027:01:DDD']];
ck(Producer::partition($a,$shared)===$p);
$mult=$scope;$mult['fiscal_owners_by_lot']=[$l1=>str_repeat('a',64),$l2=>str_repeat('b',64)];
ck(Producer::partition($a,$mult)===$p);
reject(fn()=>Producer::partition($a,array_replace_recursive($mult,['attributions'=>[$l2=>['current_invoice_uuid'=>$o1,'uuid_factura'=>$o1]]])));
reject(fn()=>Producer::partition(array_replace($a,['destinations'=>[$l1=>$s1,$l2=>$s1]]),$mult));
reject(fn()=>Producer::partition($a,array_replace($mult,['fiscal_owners_by_lot'=>[$l1=>str_repeat('a',64)]])));
$usoc=$scope;$usoc['baseline'][43]['shared_family']=['owner'=>'USOC','members'=>[43=>'2027:01:CCC']];
Handoff::assertFamilyScope(array_replace($a,['schema'=>Handoff::APPROVAL]),$usoc);ck(true);
reject(fn()=>Producer::partition($a,$usoc));

$bad=$shared;$bad['baseline'][42]['shared_family']['owner']='USOC';$bad['baseline'][42]['shared_family']['members']=[42=>'2026:12:AAA'];
Producer::partition($a,$bad);ck(true);
$bad=$shared;$bad['baseline'][42]['shared_family']['members'][43]='2027:01:CCC';
reject(fn()=>Producer::partition($a,$bad));

reject(fn()=>Producer::plan(array_replace($a,['fiscal_resolved'=>true])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['replacements'=>[$s1=>['payment'=>['amount'=>'11.00']]]]])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['replacements'=>[$s1=>['totals'=>['total'=>'11.01']]]]])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['corrections'=>[$o2=>['case_uuid'=>u(12)]]]])));
reject(fn()=>Producer::partition($a,array_replace($scope,['reserved_lots'=>[$l1=>1]])));
reject(fn()=>Producer::partition($a,array_replace_recursive($scope,['attributions'=>[$l1=>['root_enrollment_id'=>99]]])));
reject(fn()=>Producer::partition($a,array_replace_recursive($scope,['baseline'=>[43=>['idpag'=>21]]])));
$after=$scope;$after['terms']['destination_capacity']=[$f1=>1100,$f2=>900];
$body=['map'=>[$s1=>$f1,$s2=>$f2],'documents'=>['corrections'=>[
 $o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>u(14)],
 $o2=>['rectification_invoice_uuid'=>$r2,'classification_event_uuid'=>u(15)]]]];
$resolved=Producer::resolved($a,$after,$body);
ck($resolved['schema']===Handoff::APPROVAL&&$resolved['fiscal_resolved']===true&&$resolved['destinations']===[$l1=>$f1,$l2=>$f2]);
ck($resolved['scope_sha256']===Binding::digest($after));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['terms'=>['destination_capacity'=>[$f1=>1099]]]),$body));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['baseline'=>[43=>['before_cents'=>1]]]),$body));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['terms'=>['destination_capacity'=>[u(88)=>1]]]),$body));
$combined=$after;$combined['terms']['destination_capacity'][u(88)]=700;
ck(Producer::resolved($a,$combined,$body,[u(88)=>700])['scope_sha256']===Binding::digest($combined));
reject(fn()=>Producer::resolved($a,$combined,$body,[u(88)=>701]));
reject(fn()=>Producer::resolved($a,$combined,$body,[$f1=>1100]));
$batch=['request_id'=>u(99),'actor_id'=>'actor','schema'=>'FAC044_MULTI_ORIGIN_APPROVAL_V1','destination'=>43,'children'=>[]];
foreach([42,44] as $id){
    $child=$a;$child['origin']=$id;$child['request_id']=Batch::childRequest(u(99),$id);
    if($id===44){
        $child['parts']=[u(85)=>700];$child['destinations']=[u(85)=>u(86)];
        $child['fiscal_issue_plan']['corrections']=[u(87)=>['case_uuid'=>u(89),'confirmed'=>true,'proposal_fingerprint'=>str_repeat('d',64)]];
        $child['fiscal_issue_plan']['replacements']=[u(86)=>$payload('7.00')];
    }
    $batch['children'][$id]=$child;
}
$approve=fn($v)=>Batch::approval($v,u(99),'actor',[42=>'a',44=>'b'],43,$now);
$batch=$approve($batch);ck(Batch::native($batch));
$bad=$batch;$bad['children'][44]['fiscal_issue_plan']['corrections'][u(87)]['case_uuid']=u(12);
reject(fn()=>$approve($bad));
$bad=$batch;$bad['children'][44]['fiscal_issue_plan']['corrections']=[$o1=>$child['fiscal_issue_plan']['corrections'][u(87)]];
reject(fn()=>$approve($bad));
$bad=$batch;$bad['children'][44]['parts']=[$l1=>700];$bad['children'][44]['destinations']=[$l1=>u(86)];
reject(fn()=>$approve($bad));
$bad=$batch;$bad['children'][44]['destinations']=[u(85)=>$s1];$bad['children'][44]['fiscal_issue_plan']['replacements']=[$s1=>$payload('7.00')];
reject(fn()=>$approve($bad));
$bad=$batch;$bad['children'][44]['request_id']=u(98);reject(fn()=>$approve($bad));
// A V1 sibling uses an already existing exclusive destination invoice;
// V3 siblings issue only their own new dedicated invoices.
$mixed=$batch;$free=$mixed['children'][44];unset($free['fiscal_issue_plan']);
$free['schema']='FAC044_FREE_SCOPED_APPROVAL_V1';$free['fiscal_resolved']=true;$free['destinations']=[u(85)=>u(92)];
$freeScope=['parts'=>$free['parts'],'baseline'=>[43=>['idpag'=>22,'before_cents'=>0],44=>['idpag'=>33,'before_cents'=>700]],
 'attributions'=>[u(85)=>['current_invoice_uuid'=>u(87),'root_movement_uuid'=>u(85),'uuid_payment'=>u(93),
 'uuid_factura'=>u(87),'line_id'=>85,'root_enrollment_id'=>44,'remaining_cents'=>700]],
 'terms'=>['destination_capacity'=>[u(92)=>1000]]];
$free['scope_sha256']=Binding::digest($freeScope);$mixed['children'][44]=$free;
$mixed=$approve($mixed);ck(Batch::native($mixed));
$collision=$mixed;$collision['children'][44]['destinations']=[u(85)=>$s1];reject(fn()=>$approve($collision));
$collision=$mixed;$collision['children'][44]['parts']=[$l1=>700];$collision['children'][44]['destinations']=[$l1=>u(92)];
reject(fn()=>$approve($collision));
$collision=$mixed;$collision['children'][44]['schema']=Handoff::APPROVAL;reject(fn()=>Batch::batchClaims($collision));
$boundFree=$mixed['children'][44]+['batch_sha256'=>Binding::digest($mixed)];
$withOutputs=$freeScope;$withOutputs['terms']['destination_capacity']+=[$f1=>1100,$f2=>900];
Producer::assertExistingSiblingScope($boundFree,$withOutputs,[$f1=>1100,$f2=>900]);ck(true);
reject(fn()=>Producer::assertExistingSiblingScope($free,$withOutputs,[$f1=>1100,$f2=>900]));
reject(fn()=>Producer::assertExistingSiblingScope($boundFree,$withOutputs,[$f1=>1100]));
reject(fn()=>Producer::assertExistingSiblingScope($boundFree,$withOutputs,[$f1=>1101,$f2=>900]));
reject(fn()=>Producer::assertExistingSiblingScope($boundFree,$withOutputs,[u(92)=>1000,$f1=>1100,$f2=>900]));
$changed=$withOutputs;$changed['terms']['destination_capacity'][u(92)]=999;
reject(fn()=>Producer::assertExistingSiblingScope($boundFree,$changed,[$f1=>1100,$f2=>900]));
$changed=$withOutputs;$changed['baseline'][43]['before_cents']=1;
reject(fn()=>Producer::assertExistingSiblingScope($boundFree,$changed,[$f1=>1100,$f2=>900]));
$sourceScope=$scope;
foreach($sourceScope['attributions'] as $lot=>&$at){
 $at['uuid_payment']=($lot===$l1?u(71):u(72));$at['line_id']=($lot===$l1?1:2);$at['remaining_cents']=2000;
}unset($at);
$scopes=[42=>$sourceScope,44=>$freeScope];
ck(Batch::mixedExistingDocuments($mixed['children'],$scopes,[$f1=>1100,$f2=>900])===[u(92)]);
$changed=$scopes;$changed[44]['attributions'][u(85)]['current_invoice_uuid']=$o1;
$changed[44]['attributions'][u(85)]['uuid_factura']=$o1;
reject(fn()=>Batch::mixedExistingDocuments($mixed['children'],$changed,[]));
$changed=$scopes;$changed[44]['attributions'][u(85)]['current_invoice_uuid']=u(92);
$changed[44]['attributions'][u(85)]['uuid_factura']=u(92);
reject(fn()=>Batch::mixedExistingDocuments($mixed['children'],$changed,[]));
reject(fn()=>Batch::mixedExistingDocuments($mixed['children'],$scopes,[u(92)=>1000]));
reject(fn()=>Batch::mixedExistingDocuments($mixed['children'],$scopes,[$o1=>1100]));
$changed=$scopes;$changed[44]['attributions'][u(85)]['remaining_cents']=699;
reject(fn()=>Batch::mixedExistingDocuments($mixed['children'],$changed,[]));

// A V2 sibling already has real correction and replacement identities.
// The V3 slot remains a separate fiscal action; no new V2 document.
$mixedV2=$mixed;$old=$free;$old['schema']=Handoff::APPROVAL;
$old['fiscal_documents']=['corrections'=>[u(87)=>['rectification_invoice_uuid'=>u(94),'classification_event_uuid'=>u(95)]]];
$oldScope=$freeScope;$oldScope['terms']['destination_capacity'][u(92)]=700;
$old['scope_sha256']=Binding::digest($oldScope);$mixedV2['children'][44]=$old;
$mixedV2=$approve($mixedV2);ck(Batch::native($mixedV2));
$old=$mixedV2['children'][44];
$oldBound=$old+['batch_sha256'=>Binding::digest($mixedV2)];
$oldFacts=Handoff::partition($old,$oldScope);
ck($oldFacts['original_cents']===[u(87)=>700]&&$oldFacts['replacement_cents']===[u(92)=>700]);
$oldWithOutputs=$oldScope;$oldWithOutputs['terms']['destination_capacity']+=[$f1=>1100,$f2=>900];
Producer::assertExistingSiblingScope($oldBound,$oldWithOutputs,[$f1=>1100,$f2=>900]);ck(true);
reject(fn()=>Producer::assertExistingSiblingScope($old,$oldWithOutputs,[$f1=>1100,$f2=>900]));
reject(fn()=>Producer::assertExistingSiblingScope($oldBound,$oldWithOutputs,[$f1=>1100]));
$changed=$oldWithOutputs;$changed['attributions'][u(85)]['uuid_payment']=u(97);
reject(fn()=>Producer::assertExistingSiblingScope($oldBound,$changed,[$f1=>1100,$f2=>900]));
$changed=$oldWithOutputs;$changed['baseline'][43]['shared_family']=['owner'=>'USOC'];
reject(fn()=>Producer::assertExistingSiblingScope($oldBound,$changed,[$f1=>1100,$f2=>900]));
$collision=$mixedV2;$collision['children'][44]['fiscal_documents']['corrections']=[u(87)=>['rectification_invoice_uuid'=>$s1,'classification_event_uuid'=>u(95)]];
reject(fn()=>$approve($collision));
$collision=$mixedV2;$collision['children'][44]['fiscal_documents']['corrections']=[u(87)=>['rectification_invoice_uuid'=>u(94),'classification_event_uuid'=>u(12)]];
reject(fn()=>$approve($collision));
$collision=$mixedV2;$collision['children'][44]['fiscal_documents']['corrections']=[$o1=>['rectification_invoice_uuid'=>u(94),'classification_event_uuid'=>u(95)]];
reject(fn()=>$approve($collision));
$collision=$mixedV2;$collision['children'][44]['destinations']=[u(85)=>u(94)];
reject(fn()=>$approve($collision));
$v2Scopes=[42=>$sourceScope,44=>$oldScope];
ck(Batch::mixedExistingDocuments($mixedV2['children'],$v2Scopes,[$f1=>1100,$f2=>900])===[u(92)]);
reject(fn()=>Batch::mixedExistingDocuments($mixedV2['children'],$v2Scopes,[u(94)=>1100]));
reject(fn()=>Batch::mixedExistingDocuments($mixedV2['children'],$v2Scopes,[u(95)=>1100]));
$changed=$v2Scopes;$changed[42]['attributions'][$l1]['current_invoice_uuid']=u(94);
$changed[42]['attributions'][$l1]['uuid_factura']=u(94);
reject(fn()=>Batch::mixedExistingDocuments($mixedV2['children'],$changed,[]));


// Signed joint V3: same native case, exact two-member scope, dedicated
// destination F1s and one aggregate reservation on the canonical child.
$joint=$batch;
$joint['children'][42]['parts']=[$l1=>1100];
$joint['children'][42]['destinations']=[$l1=>$s1];
$joint['children'][42]['fiscal_issue_plan']['corrections']=[$o1=>$a['fiscal_issue_plan']['corrections'][$o1]];
$joint['children'][42]['fiscal_issue_plan']['replacements']=[$s1=>$payload('11.00')];
$joint['children'][44]['fiscal_issue_plan']['corrections']=$joint['children'][42]['fiscal_issue_plan']['corrections'];
$family=['owner'=>'PACK','members'=>[42=>'2026:12:AAA',44=>'2026:12:BBB']];
$jointBaseline=[42=>['idpag'=>11,'before_cents'=>5000,'shared_family'=>$family],
 43=>['idpag'=>22,'before_cents'=>0],44=>['idpag'=>11,'before_cents'=>700,'shared_family'=>$family]];
$jointScopes=[42=>['parts'=>[$l1=>1100],'reserved_lots'=>[],'baseline'=>array_intersect_key($jointBaseline,[42=>true,43=>true]),
 'attributions'=>[$l1=>$scope['attributions'][$l1]+['remaining_cents'=>5000,'line_id'=>501]],'terms'=>['destination_capacity'=>[]]],
 44=>['parts'=>[u(85)=>700],'reserved_lots'=>[],'baseline'=>array_intersect_key($jointBaseline,[44=>true,43=>true]),
 'attributions'=>[u(85)=>['current_invoice_uuid'=>$o1,'uuid_factura'=>$o1,'root_movement_uuid'=>u(85),'root_enrollment_id'=>44,'remaining_cents'=>700,'line_id'=>501]],
 'terms'=>['destination_capacity'=>[]]]];
foreach($joint['children'] as $id=>&$child)$child['scope_sha256']=Binding::digest($jointScopes[$id]);unset($child);
$joint=$approve($joint);$group=Batch::nativeJointPlan($joint);ck($group['member_cents']===[42=>1100,44=>700]&&$group['original']===$o1);
ck(Batch::assertNativeJointScopes($joint,$jointBaseline,$jointScopes,[])===$group);
// Native UC004 planner produces the multi-member reduction (not a
// fabricated monetary allocation). Different member reductions with the
// same gross R must still be rejected by the FAC044 signed vector.
$nativeMembers=[42=>['ID'=>501,'TOTAL'=>'50.00'],44=>['ID'=>501,'TOTAL'=>'20.00'],46=>['ID'=>501,'TOTAL'=>'15.00']];
$nativeBefore=[42=>'50.00',44=>'20.00',46=>'15.00'];
$tax=['total'=>'-18.00','iva_regim'=>'EXEMPT','iva_import'=>'0.00','exemption_reason'=>'E1'];
$rectPayload=['rectification'=>['mode'=>'DIFERENCIES'],'totals'=>$tax,'lines'=>[$tax]];
$nativeProof=\Prisma\Sif\Service\GroupedUc004Coverage::correctionPlan($o1,$nativeBefore,
 [['id_insc'=>42,'final_amount'=>'39.00'],['id_insc'=>44,'final_amount'=>'13.00']],$rectPayload);
ck(Handoff::assertGroupedReduction($o1,42,$nativeMembers,$nativeBefore,$nativeProof,[501=>1100],1100,[42,44])===$group['member_cents']);
ck(Handoff::assertGroupedReduction($o1,44,$nativeMembers,$nativeBefore,$nativeProof,[501=>700],700,[42,44])===$group['member_cents']);
$wrongNative=\Prisma\Sif\Service\GroupedUc004Coverage::correctionPlan($o1,$nativeBefore,
 [['id_insc'=>42,'final_amount'=>'40.00'],['id_insc'=>44,'final_amount'=>'12.00']],$rectPayload);
reject(fn()=>Handoff::assertGroupedReduction($o1,42,$nativeMembers,$nativeBefore,$wrongNative,[501=>1100],1100,[42,44]));
$wrongNative=\Prisma\Sif\Service\GroupedUc004Coverage::correctionPlan($o1,$nativeBefore,
 [['id_insc'=>42,'final_amount'=>'39.00'],['id_insc'=>46,'final_amount'=>'8.00']],$rectPayload);
reject(fn()=>Handoff::assertGroupedReduction($o1,42,$nativeMembers,$nativeBefore,$wrongNative,[501=>1100],1100,[42,44]));

$stateJoint=['journal'=>[],'children'=>$joint['children'],'checks'=>[]];
foreach($stateJoint['children'] as $id=>&$child){
 $child['batch_sha256']=Binding::digest($joint);
 $part=Producer::partition($child,$jointScopes[$id]);
 $stateJoint['checks'][$id]=['checkpoint'=>[],'partition'=>Producer::reservationPartition($child,$part,$group),'scoped_originals'=>[$o1]];
}unset($child);
ck($stateJoint['checks'][42]['partition']['originals']===[]);
ck($stateJoint['checks'][44]['partition']['originals']===[$o1=>1800]);
ck($group['owner_request']===$stateJoint['children'][44]['request_id']);
$alter=$joint;$alter['children'][44]['fiscal_issue_plan']['corrections'][$o1]['proposal_fingerprint']=str_repeat('f',64);
reject(fn()=>$approve($alter));
$alter=$joint;$alter['children'][44]['fiscal_issue_plan']['corrections'][$o1]['case_uuid']=u(89);
reject(fn()=>$approve($alter));
$alter=$joint;$alter['children'][44]['destinations']=[u(85)=>$s1];$alter['children'][44]['fiscal_issue_plan']['replacements']=[$s1=>$payload('7.00')];
reject(fn()=>$approve($alter));
$alter=$jointBaseline;$alter[44]['idpag']=33;
reject(fn()=>Batch::assertNativeJointScopes($joint,$alter,$jointScopes,[]));
$alter=$jointBaseline;$alter[43]['shared_family']=['owner'=>'GRUP','members'=>[43=>'2026:12:XX',45=>'2026:12:YY']];
reject(fn()=>Batch::assertNativeJointScopes($joint,$alter,$jointScopes,[]));
$alter=$jointScopes;$alter[44]['attributions'][u(85)]['incoming_transfer_uuid']=u(85);
reject(fn()=>Batch::assertNativeJointScopes($joint,$jointBaseline,$alter,[]));
$alter=$jointScopes;$alter[44]['attributions'][u(85)]['remaining_cents']=699;
reject(fn()=>Batch::assertNativeJointScopes($joint,$jointBaseline,$alter,[]));
reject(fn()=>Batch::assertNativeJointScopes($joint,$jointBaseline,$jointScopes,[$o1=>1100]));
$alter=$group;$alter['member_cents'][42]=1099;
reject(fn()=>Producer::reservationPartition($stateJoint['children'][42],Producer::partition($stateJoint['children'][42],$jointScopes[42]),$alter));
$alter=$group;$alter['owner_request']=$stateJoint['children'][42]['request_id'];
reject(fn()=>Producer::reservationPartition($stateJoint['children'][42],Producer::partition($stateJoint['children'][42],$jointScopes[42]),$alter));
$jointDocs=[42=>['map'=>[$s1=>$f1],'documents'=>['corrections'=>[$o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>u(14)]]]],
 44=>['map'=>[u(86)=>$f2],'documents'=>['corrections'=>[$o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>u(14)]]]]];
foreach($jointDocs as $id=>$out)$stateJoint['checks'][$id]['native_rectifications']=$out['documents']['corrections'];
Producer::assertJointReadyDocuments($joint,$stateJoint,$jointDocs);ck(true);
$alter=$jointDocs;$alter[44]['documents']['corrections'][$o1]['rectification_invoice_uuid']=$r2;
reject(fn()=>Producer::assertJointReadyDocuments($joint,$stateJoint,$alter));
$alter=$jointDocs;$alter[44]['map'][u(86)]=$f1;
reject(fn()=>Producer::assertJointReadyDocuments($joint,$stateJoint,$alter));
$alter=$jointDocs;$alter[44]['map'][u(86)]=$r1;
reject(fn()=>Producer::assertJointReadyDocuments($joint,$stateJoint,$alter));

if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
 $db=new class('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]) extends PDO{
  public function prepare(string $sql,array $opts=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$opts);}
 };
 $db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,
 ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,
 ACTOR_ID TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)');
 $audit=['request_id'=>$request,'correlation_id'=>$request,'source_environment'=>'DEVELOPMENT','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>'actor'];
 $db->beginTransaction();
 $state=['journal'=>[],'children'=>$batch['children'],'checks'=>[]];
 foreach($state['children'] as $id=>$item){
    $state['children'][$id]['batch_sha256']=Binding::digest($batch);
    $state['checks'][$id]=['checkpoint'=>[],'partition'=>$id===42?$p:['originals'=>[u(87)=>700],'slots'=>[u(86)=>700]]];
 }
 Producer::prepareBatch($db,$batch,$state,$audit);
 $state['journal']=Producer::checkpoint($db,$batch);
 Producer::prepareBatch($db,$batch,$state,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===6);
 reject(fn()=>Producer::checkpoint($db,$batch['children'][42]));
 reject(fn()=>Producer::checkpoint($db,$bad));
 $docs=[42=>$body,44=>['map'=>[u(86)=>u(88)],'documents'=>['corrections'=>[u(87)=>['rectification_invoice_uuid'=>u(90),'classification_event_uuid'=>u(91)]]]]];
 reject(fn()=>Producer::readyBatch($db,$batch,$state,[42=>$body],$audit));
 reject(fn()=>Producer::readyBatch($db,$bad,$state,$docs,$audit));
 Producer::readyBatch($db,$batch,$state,$docs,$audit);
 foreach($state['children']+['parent'=>$batch] as $item)ck(isset(Producer::checkpoint($db,$item)['FAC044_FISCAL_READY']));
 reject(fn()=>Producer::readyBatch($db,$batch,$state,$docs,$audit));
 $db->rollBack();
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
 $db->beginTransaction();
 $state=['journal'=>[],'children'=>$mixed['children'],'checks'=>[]];
 foreach($state['children'] as $id=>$item){
    $state['children'][$id]['batch_sha256']=Binding::digest($mixed);
    $state['checks'][$id]=['checkpoint'=>[],'partition'=>$id===42?$p:['originals'=>[],'slots'=>[]]];
 }
 $invalid=$state;$invalid['checks'][44]['partition']['originals'][u(87)]=700;
 reject(fn()=>Producer::prepareBatch($db,$mixed,$invalid,$audit));
 Producer::prepareBatch($db,$mixed,$state,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===5);
 $state['journal']=Producer::checkpoint($db,$mixed);
 Producer::prepareBatch($db,$mixed,$state,$audit);
 reject(fn()=>Producer::checkpoint($db,$mixed['children'][44]));
 reject(fn()=>Producer::assertNoPreparation($db,$free['request_id']));
 reject(fn()=>Producer::readyBatch($db,$mixed,$state,[42=>$body,44=>['map'=>[u(92)=>u(88)]]],$audit));
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===5);
 Producer::readyBatch($db,$mixed,$state,[42=>$body,44=>[]],$audit);
 foreach($state['children']+['parent'=>$mixed] as $item)ck(isset(Producer::checkpoint($db,$item)['FAC044_FISCAL_READY']));
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===8);
 $db->rollBack();
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);


 // Prepared V2 keeps its exact existing correction claim across independent
 // V3 commits. Check JSON object reordering, missing or tampered claims,
 // independent retries, and fail-before-writing any READY event.
 $db->beginTransaction();
 $state=['journal'=>[],'children'=>$mixedV2['children'],'checks'=>[]];
 foreach($state['children'] as $id=>$item){
    $state['children'][$id]['batch_sha256']=Binding::digest($mixedV2);
    $state['checks'][$id]=['checkpoint'=>[],'partition'=>$id===42?$p:['originals'=>[u(87)=>700],'slots'=>[]]];
 }
 $invalid=$state;$invalid['checks'][44]['partition']['originals'][u(87)]=701;
 reject(fn()=>Producer::prepareBatch($db,$mixedV2,$invalid,$audit));
 Producer::prepareBatch($db,$mixedV2,$state,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===6);
 $state['journal']=Producer::checkpoint($db,$mixedV2);
 $v2=$state['children'][44];$v2part=$state['checks'][44]['partition'];
 $j2=Producer::checkpoint($db,$v2);
 Producer::assertPreparedPartition($db,$v2,$v2part,$j2);ck(true);
 Producer::assertReservation($db,u(87),$v2['request_id']);ck(true);
 reject(fn()=>Producer::assertReservation($db,u(87),u(19)));
 reject(fn()=>Producer::assertNoPreparation($db,$old['request_id']));
 reject(fn()=>Producer::checkpoint($db,$old));
 $q=$db->prepare("SELECT ID,CHANGESET_JSON FROM sif_audit_event WHERE CORRELATION_ID=? AND ACTION='FAC044_FISCAL_RESERVE'");
 $q->execute(['FAC044|FISCAL|'.$v2['request_id']]);$reserve=$q->fetch(PDO::FETCH_ASSOC);
 $reservation=json_decode($reserve['CHANGESET_JSON'],true);
 $putClaim=$db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=?,AFTER_HASH=? WHERE ID=?');
 $putClaim->execute([json_encode(array_reverse($reservation,true)),Binding::digest($reservation),$reserve['ID']]);
 $q=$db->prepare("SELECT ID,CHANGESET_JSON FROM sif_audit_event WHERE CORRELATION_ID=? AND ACTION='FAC044_FISCAL_PREPARED'");
 $q->execute(['FAC044|FISCAL|'.$v2['request_id']]);$prepared=$q->fetch(PDO::FETCH_ASSOC);
 $b=json_decode($prepared['CHANGESET_JSON'],true);$b['partition']=array_reverse($b['partition'],true);
 $putClaim->execute([json_encode(array_reverse($b,true)),Binding::digest($b),$prepared['ID']]);
 $j2=Producer::checkpoint($db,$v2);Producer::assertPreparedPartition($db,$v2,$v2part,$j2);ck(true);
 Producer::prepareBatch($db,$mixedV2,$state,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===6);
 $db->exec('SAVEPOINT missing_claim');
 $db->prepare('DELETE FROM sif_audit_event WHERE ID=?')->execute([$reserve['ID']]);
 reject(fn()=>Producer::assertPreparedPartition($db,$v2,$v2part,$j2));
 reject(fn()=>Producer::prepareBatch($db,$mixedV2,$state,$audit));
 reject(fn()=>Producer::readyBatch($db,$mixedV2,$state,[42=>$body,44=>[]],$audit));
 ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_FISCAL_READY'")->fetchColumn()===0);
 $db->exec('ROLLBACK TO SAVEPOINT missing_claim');$db->exec('RELEASE SAVEPOINT missing_claim');
 $db->exec('SAVEPOINT changed_claim');
 $wrong=$reservation;$wrong['cents']=699;
 $putClaim->execute([json_encode($wrong),Binding::digest($wrong),$reserve['ID']]);
 reject(fn()=>Producer::assertPreparedPartition($db,$v2,$v2part,$j2));
 reject(fn()=>Producer::readyBatch($db,$mixedV2,$state,[42=>$body,44=>[]],$audit));
 $db->exec('ROLLBACK TO SAVEPOINT changed_claim');$db->exec('RELEASE SAVEPOINT changed_claim');
 $db->exec('SAVEPOINT wrong_cause');
 $db->prepare('UPDATE sif_audit_event SET CAUSATION_ID=? WHERE ID=?')->execute([u(19),$reserve['ID']]);
 reject(fn()=>Producer::assertPreparedPartition($db,$v2,$v2part,$j2));
 $db->exec('ROLLBACK TO SAVEPOINT wrong_cause');$db->exec('RELEASE SAVEPOINT wrong_cause');
 reject(fn()=>Producer::readyBatch($db,$mixedV2,$state,[42=>$body,44=>['map'=>[u(92)=>u(88)]]],$audit));
 ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_FISCAL_READY'")->fetchColumn()===0);
 Producer::readyBatch($db,$mixedV2,$state,[42=>$body,44=>[]],$audit);
 foreach($state['children']+['parent'=>$mixedV2] as $item)ck(isset(Producer::checkpoint($db,$item)['FAC044_FISCAL_READY']));
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===9);
 $db->rollBack();
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);

 // Across lost responses there is exactly ONE active fiscal original
 // reservation (full 18 EUR), with both children separately PREPARED.
 $db->beginTransaction();
 $wrong=$stateJoint;$wrong['checks'][42]['partition']['originals']=[$o1=>1100];
 reject(fn()=>Producer::prepareBatch($db,$joint,$wrong,$audit));
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
 Producer::prepareBatch($db,$joint,$stateJoint,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===4);
 $claim=json_decode($db->query("SELECT CHANGESET_JSON FROM sif_audit_event WHERE ACTION='FAC044_FISCAL_RESERVE'")->fetchColumn(),true);
 ck($claim['cents']===1800&&$claim['request']===$group['owner_request']);
 $stateJoint['journal']=Producer::checkpoint($db,$joint);
 Producer::prepareBatch($db,$joint,$stateJoint,$audit);
 Producer::assertReservation($db,$o1,$group['owner_request']);ck(true);
 reject(fn()=>Producer::assertReservation($db,$o1,$stateJoint['children'][42]['request_id']));
 reject(fn()=>Producer::assertReservation($db,$o1,null));
 reject(fn()=>Producer::checkpoint($db,$joint['children'][42]));
 $db->exec('SAVEPOINT missing_joint_claim');
 $db->exec("DELETE FROM sif_audit_event WHERE ACTION='FAC044_FISCAL_RESERVE'");
 reject(fn()=>Producer::prepareBatch($db,$joint,$stateJoint,$audit));
 reject(fn()=>Producer::readyBatch($db,$joint,$stateJoint,$jointDocs,$audit));
 ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_FISCAL_READY'")->fetchColumn()===0);
 $db->exec('ROLLBACK TO SAVEPOINT missing_joint_claim');$db->exec('RELEASE SAVEPOINT missing_joint_claim');
 $changed=$jointDocs;$changed[44]['documents']['corrections'][$o1]['classification_event_uuid']=u(77);
 reject(fn()=>Producer::readyBatch($db,$joint,$stateJoint,$changed,$audit));
 Producer::readyBatch($db,$joint,$stateJoint,$jointDocs,$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===7);
 foreach($stateJoint['children']+['parent'=>$joint] as $item)ck(isset(Producer::checkpoint($db,$item)['FAC044_FISCAL_READY']));
 $db->rollBack();
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);

 $db->exec("CREATE TABLE factura(UUID_FACTURA TEXT,TIPUS_FACTURA TEXT,TOTAL TEXT);
 CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT);
 CREATE TABLE fact_rels(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INTEGER,RELATION_TYPE TEXT,VISIBLE_ALUMNE INTEGER)");
 $db->beginTransaction();
 $put=function($uuid,$id,$idpag,$line)use($db){
   $db->prepare("INSERT INTO factura VALUES (?,'F1','10.00')")->execute([$uuid]);
   $db->prepare("INSERT INTO factura_linia VALUES (?,?,'INSCRIPCIO',?,'10.00')")->execute([$line,$uuid,(string)$id]);
   $db->prepare("INSERT INTO fact_rels VALUES (?,?,'INSCRIPCIO',?,?,'ORIGIN',1)")->execute([$line,$uuid,(string)$id,$idpag]);
 };
 $put($o1,42,11,1);$put(u(88),45,22,2);
 ck(Handoff::arrivalLine($db,$o1,42,11,1000)===1);
 reject(fn()=>Handoff::arrivalLine($db,$o1,42,12,1000));
 reject(fn()=>Handoff::arrivalLine($db,$o1,44,11,1000));
 reject(fn()=>Handoff::arrivalLine($db,$o1,42,11,1001));
 Handoff::memberDocument($db,$o1,42,$shared['baseline'][42]);ck(true);
 Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[]);ck(true);
 $put($f1,43,22,3);
 $db->exec('CREATE TABLE usoc_financing_case(ID_INSC INTEGER,IDPAG INTEGER,UUID_STUDENT_INVOICE TEXT,UUID_ENTITY_INVOICE TEXT,STUDENT_AMOUNT TEXT)');
 $db->prepare("INSERT INTO usoc_financing_case VALUES (43,22,?,?,'10.00')")->execute([$f1,$f2]);
 $put($f2,43,22,10);
 $db->prepare("UPDATE fact_rels SET RELATION_TYPE='USOC_ENTITY',VISIBLE_ALUMNE=0 WHERE UUID_FACTURA=?")->execute([$f2]);
 Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]);ck(true);
 $db->prepare("UPDATE fact_rels SET VISIBLE_ALUMNE=1 WHERE UUID_FACTURA=?")->execute([$f2]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 $db->prepare("UPDATE fact_rels SET VISIBLE_ALUMNE=0 WHERE UUID_FACTURA=?")->execute([$f2]);
 $put(u(89),43,22,11);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 foreach(['fact_rels','factura_linia','factura'] as $table)$db->prepare("DELETE FROM $table WHERE UUID_FACTURA=?")->execute([u(89)]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f2]));
 $db->exec("UPDATE usoc_financing_case SET STUDENT_AMOUNT='9.99'");
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 $db->exec("UPDATE usoc_financing_case SET STUDENT_AMOUNT='10.00'");
 foreach(['fact_rels','factura_linia','factura'] as $table)$db->prepare("DELETE FROM $table WHERE UUID_FACTURA=?")->execute([$f2]);

 Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[$f1]);ck(true);
 // The prior F1 is already billed even if entirely unpaid: exact gross
 // cap must be checked before the first V3 fiscal effect.
 $db->exec("ALTER TABLE factura ADD COLUMN ESTAT_FACTURA TEXT DEFAULT 'ISSUED';
 ALTER TABLE factura ADD COLUMN SOURCE_CHANNEL TEXT DEFAULT 'INTRANET';
 CREATE TABLE factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT)");
 Batch::assertMixedBilling($db,43,$scope['baseline'][43],[$f1],2000,3000);ck(true);
 reject(fn()=>Batch::assertMixedBilling($db,43,$scope['baseline'][43],[$f1],2000,2999));
 reject(fn()=>Batch::assertMixedBilling($db,43,$scope['baseline'][43],[$f1],2000,1999));
 $db->prepare('INSERT INTO factura_rectificacio VALUES (?,?)')->execute([$f1,u(98)]);
 reject(fn()=>Batch::assertMixedBilling($db,43,$scope['baseline'][43],[$f1],2000,3000));
 $db->exec('DELETE FROM factura_rectificacio');
 $db->prepare("UPDATE fact_rels SET IDPAG=999 WHERE UUID_FACTURA=?")->execute([$f1]);
 reject(fn()=>Batch::assertMixedBilling($db,43,$scope['baseline'][43],[$f1],2000,3000));
 $db->prepare("UPDATE fact_rels SET IDPAG=22 WHERE UUID_FACTURA=?")->execute([$f1]);

 reject(fn()=>Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[]));
 $db->prepare("INSERT INTO factura_linia VALUES (4,?,'INSCRIPCIO','44','5.00')")->execute([$o1]);
 reject(fn()=>Handoff::arrivalLine($db,$o1,42,11,500));
 reject(fn()=>Handoff::memberDocument($db,$o1,42,$shared['baseline'][42]));
 $db->prepare("UPDATE fact_rels SET SOURCE_TYPE='GRUP' WHERE UUID_FACTURA=?")->execute([u(88)]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[$f1]));
 $db->rollBack();
 $db->beginTransaction();Producer::prepare($db,$a,['checkpoint'=>[],'partition'=>$p],$audit);$db->commit();
 $db->beginTransaction();$j=Producer::checkpoint($db,$a);ck(isset($j['FAC044_FISCAL_PREPARED']));
 Producer::assertReservation($db,$o1,$request);ck(true);reject(fn()=>Producer::assertReservation($db,$o1,u(19)));
 Producer::assertReservation($db,$o1,$request,true);ck(true);reject(fn()=>Producer::assertReservation($db,$o1,u(19),true));
 reject(fn()=>Producer::assertNoPreparation($db,$request));reject(fn()=>Producer::checkpoint($db,array_replace($a,['approval_ref'=>'other'])));
 // A free-retention request must not adopt a previously PREPARED
 // fiscal request, even before reading a destination document.
 $web=new PDO('sqlite::memory:');$web->beginTransaction();
 $baseline=[42=>['before_cents'=>5000],43=>['before_cents'=>0]];
 $native=['source'=>['payment_cents'=>5000]];
 reject(fn()=>\Prisma\Sif\Service\StudentWalletDirectTransfer::nativeFreePlan($db,$web,$request,'actor',42,43,'TEST',500,$baseline,$native));
 $web->rollBack();

 Producer::prepare($db,$a,['checkpoint'=>$j,'partition'=>$p],$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===3);$db->rollBack();
}
echo "FAC044 native fiscal producer: $n assertions PASS\n";
