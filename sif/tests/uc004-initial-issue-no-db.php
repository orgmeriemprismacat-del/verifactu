<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\Uc004MultilineInitialIssue as Initial;
use Prisma\Sif\Service\Uc004MultilineWebProjection as Projection;
use Prisma\Sif\Service\Uc004MultilineModel as Model;
use Prisma\Sif\Service\Uc004MultilineCommercialBinding as Binding;
use Prisma\Sif\Exception\SifException;

function check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
function blocked(callable $run,string $label):void{
    try{$run();}catch(SifException $e){check($e->getCode()===409,$label);return;}
    throw new RuntimeException('Unexpected admission: '.$label);
}
$account=['targets'=>['M:2'=>['kind'=>'MEMBER','id_insc'=>2,'idpag'=>50,'gross'=>10000,'total'=>9000,'discount'=>1000]]];
$scope=[2=>['kind'=>'PACK','image'=>['idpag'=>50,'due'=>10000,'paid'=>0]]];
$items=[];
foreach([2,10] as $id)$items[]=['inscription'=>['ID'=>$id,'IDPAG'=>50,'TIPUS_INSC'=>'P','PAGAMENT'=>'0.00','A_PAGAR'=>'100.00']];
$snapshot=['items'=>$items];
$native=['lines'=>[['source_id'=>2,'total'=>'100.00'],['source_id'=>10,'total'=>'100.00']]];
$plan=Initial::qualifyFamily($account,$scope,'PACK',50,$snapshot,$native);
check($plan['family_ids']===[2,10]&&$plan['native']===$native,'selected PACK product retains complete commercial scope and original net');
$wrong=$native;$wrong['lines'][0]['total']='90.00';
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$snapshot,$wrong),'discount never substitutes commercial source price');
$missing=$native;array_shift($missing['lines']);
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$snapshot,$missing),'selected member missing');
$paid=$snapshot;$paid['items'][1]['inscription']['PAGAMENT']='1.00';
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$paid,$native),'unselected family member with funds cannot enter initial owner');
$legacy=$snapshot;$legacy['items'][1]['inscription']['FACTURA_RELACIONADA']='123';
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$legacy,$native),'unselected historical invoice blocks initial materialization');
$group=$snapshot;foreach($group['items'] as &$item)$item['inscription']['TIPUS_INSC']='G';unset($item);
$groupScope=$scope;$groupScope[2]['kind']='GRUP';
blocked(fn()=>Initial::qualifyFamily($account,$groupScope,'GRUP',50,$group,$native),'GRUP additional discount needs verified UC091 source');
$groupAccount=$account;$groupAccount['targets']['M:2']['total']=10000;$groupAccount['targets']['M:2']['discount']=0;
check(Initial::qualifyFamily($groupAccount,$groupScope,'GRUP',50,$group,$native)['family_ids']===[2,10],'GRUP initial native product and uncovered family preserved');
check(Initial::qualifyFamily($account,$groupScope,'GRUP',50,$group,$native,null,true)['native']===$native,'accepted GRUP additional fiscal discount retains original product prices');
$history=['bound'=>[10=>['prior-root']],'debt'=>[2=>['cap'=>10000,'paid'=>0],10=>['cap'=>8000,'paid'=>4000]]];
$historic=$snapshot;$historic['items'][1]['inscription']['A_PAGAR']='80.00';$historic['items'][1]['inscription']['PAGAMENT']='40.00';
check(Initial::qualifyFamily($account,$scope,'PACK',50,$historic,$native,$history)['family_ids']===[2,10],'independently verified sibling root retained without duplicate issue');
$linked=$historic;$linked['items'][1]['inscription']['FACTURA_RELACIONADA']='123';
$claim=$history+['legacy_refs'=>[10=>['123']]];
check(Initial::qualifyFamily($account,$scope,'PACK',50,$linked,$native,$claim)['family_ids']===[2,10],'durable historical invoice claim preserves verified sibling');
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$linked,$native,$history),'legacy number without durable fiscal claim fails');
$linked['items'][1]['inscription']['FACTURA_RELACIONADA']='124';
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$linked,$native,$claim),'unrelated legacy invoice number fails');
$wrongHistory=$history;$wrongHistory['debt'][10]['paid']=3900;
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$historic,$native,$wrongHistory),'historical WEB amount must equal verified fiscal and money proof');
$wrongHistory=$history;$wrongHistory['bound'][2]=['already-issued'];
blocked(fn()=>Initial::qualifyFamily($account,$scope,'PACK',50,$historic,$native,$wrongHistory),'already covered selected product cannot receive another initial F1');
$multi=$account;$multi['context']=['course_code'=>'C','course_year'=>2026,'course_month'=>12];
$multi['targets']['M:9']=['kind'=>'MEMBER','id_insc'=>9,'idpag'=>60,'gross'=>5000,'total'=>5000,'discount'=>0];
$multi['targets']['E:2']=['kind'=>'ENTITY','total'=>1000];
$family=[2=>['PRODUCT_CODE'=>'C','PRODUCT_EDITION'=>'2026/12','NET_AMOUNT'=>'100.00']];
$other=[9=>['PRODUCT_CODE'=>'C','PRODUCT_EDITION'=>'2026/12','NET_AMOUNT'=>'50.00']];
check(array_keys(Binding::plan($multi,$family,50))===[2]&&array_keys(Binding::plan($multi,$other,60))===[9],'heterogeneous root distributes exact member scope and excludes free lines');
$multi['targets']['M:9']['idpag']=50;
blocked(fn()=>Binding::plan($multi,$family,50),'alien member on same IDPAG cannot disappear from specialist materialization');
$multi['targets']['M:9']['idpag']=70;
blocked(fn()=>Binding::plan($multi,$other,60),'signed commercial member cannot change IDPAG');
$desired=[2=>['idpag'=>50,'due'=>9000,'paid'=>0],10=>['idpag'=>60,'due'=>3000,'paid'=>500]];
$stored=[10=>['due'=>4000,'paid'=>500,'idpag'=>60],2=>['paid'=>0,'due'=>10000,'idpag'=>50]];
check(Projection::normalizeAck($stored,$desired)===[2=>['idpag'=>50,'due'=>10000,'paid'=>0],10=>['idpag'=>60,'due'=>4000,'paid'=>500]],'MySQL JSON key order does not corrupt exact ACK');
$bad=$stored;$bad[2]['idpag']=51;
blocked(fn()=>Projection::normalizeAck($bad,$desired),'changed IDPAG rejects ACK');
$bad=$stored;$bad[2]['paid']='0';
blocked(fn()=>Projection::normalizeAck($bad,$desired),'string cents rejected');
blocked(fn()=>Projection::normalizeAck([2=>$stored[2]],$desired),'missing member rejects ACK');
blocked(fn()=>Model::assertIssueSupported(['uc004_context'=>['line_schema'=>Model::SCHEMA]]),'payload alone cannot authorize V7');

$graphPayload=['uc004_context'=>['line_schema'=>Model::SCHEMA]];
$graphMethod=new ReflectionMethod(\Prisma\Sif\Repository\InvoiceRepository::class,'createInvoiceGraph');
check($graphMethod->getParameters()[5]->getName()==='initialOwner'&&$graphMethod->getParameters()[5]->allowsNull(),
    'fiscal graph accepts the internal typed owner, old callers retain the optional argument');
// No fiscal writes or synthetic successful owner: exercise the direct
// repository guard before any SQL, and reject a candidate without FLOW.
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
    $db=new PDO('sqlite::memory:');$web=new PDO('sqlite::memory:');$db->beginTransaction();
    $repo=(new ReflectionClass(\Prisma\Sif\Repository\InvoiceRepository::class))->newInstanceWithoutConstructor();
    blocked(fn()=>$repo->createInvoiceGraph($db,$graphPayload,1,[]),'direct V7 graph without internal owner is rejected before SQL');
    $ownerClass=new ReflectionClass(Initial::class);
    $candidate=$ownerClass->newInstanceWithoutConstructor();
    $constructor=$ownerClass->getConstructor();
    $constructor->invoke($candidate,$db,$web,str_repeat('a',64),[],static fn()=>null);
    blocked(fn()=>$repo->createInvoiceGraph($db,$graphPayload,1,[],false,$candidate),'V7 graph without FLOW admission remains blocked');
    $db->rollBack();
}
$serviceCode=file_get_contents(__DIR__.'/../src/Service/InvoiceService.php');
$repositoryCode=file_get_contents(__DIR__.'/../src/Repository/InvoiceRepository.php');
$ownerCode=file_get_contents(__DIR__.'/../src/Service/Uc004MultilineInitialIssue.php');
check(str_contains($serviceCode,'createInvoiceGraph($db, $payload, $seq, $chainState, $courseInstallment, $initialOwner)'),
    'central fiscal transaction forwards the actual V7 owner to the graph repository');
check(str_contains($repositoryCode,'$initialOwner->authorizeGraphWrite($db, $payload)') &&
    strpos($repositoryCode,'$initialOwner->authorizeGraphWrite($db, $payload)')<strpos($repositoryCode,'$this->insertInvoice($db'),
    'fiscal graph validates the capability before writing an immutable invoice');
check(str_contains($ownerCode,'$this->scopeLocked=true;')&&str_contains($ownerCode,'!$this->scopeLocked||$this->graphAuthorized')&&
    str_contains($ownerCode,'!$this->graphAuthorized||$this->boundInvoice!==null'),
    'FLOW admission, one graph and atomic bind remain mandatory');
check(\Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness::conflictCode(SifException::conflict(Model::ISSUE_BLOCK.': owner missing'))==='UC004_CONFLICT_ISSUE_OWNER',
    'original 409 guard receives specific operator diagnostic');


$root=static fn($hash,$members)=>['hash'=>$hash,'targets'=>array_combine(array_map(fn($id)=>'M:'.$id,array_keys($members)),array_map(fn($id)=>['kind'=>'MEMBER','id_insc'=>$id,'idpag'=>$members[$id]],array_keys($members))),
    'state'=>['balances'=>['M:3'=>['total'=>1000]],'paid'=>['M:3'=>300]]];
$accounts=['a'=>$root('a',[1=>20,2=>30,3=>40]),'b'=>$root('b',[1=>20]),'c'=>$root('c',[2=>30])];
$familyProofs=['pack'=>['proof'=>['roots'=>['a'=>[1=>true],'b'=>[1=>true]]]],'group'=>['proof'=>['roots'=>['a'=>[2=>true],'c'=>[2=>true]]]]];
$join=static fn($a)=>\Prisma\Sif\Service\SharedReceiptLegacyProjectionService::joinProjectionMembers($familyProofs,$a,[1=>'pack',2=>'group'],[1=>['cap'=>5000,'paid'=>2000],2=>['cap'=>6000,'paid'=>1000]],[1=>20,2=>30]);
$result=$join($accounts);
check($result['targets']===[1=>['cap'=>5000,'paid'=>2000],2=>['cap'=>6000,'paid'=>1000],3=>['cap'=>1000,'paid'=>300]],'overlapping PACK and GRUP partitions preserve aggregate and independent USOC quota');
check($result['nativeOwners']===[3=>'a']&&$result['idpags']===[1=>20,2=>30,3=>40],'joint projection preserves exact member payer identity');
$foreign=$accounts;$foreign['b']['targets']['M:3']=['kind'=>'MEMBER','id_insc'=>3,'idpag'=>40];
blocked(fn()=>$join($foreign),'unpartitioned student cannot have two native fiscal roots');
$foreign=$accounts;$foreign['c']['targets']['M:1']=['kind'=>'MEMBER','id_insc'=>1,'idpag'=>20];
blocked(fn()=>$join($foreign),'commercial member cannot be projected by an unrelated root');


// Original price is a fiscal display attribute; the existing commercial
// target and any additional operator discount remain independently conserved.
$original=['group_original_pricing'=>[
    ['id_insc'=>2,'base'=>'90.00','discount'=>'13.00','net'=>'77.00'],
    ['id_insc'=>10,'base'=>'90.00','discount'=>'13.00','net'=>'77.00'],
]];
check(Model::originalGroupDiscount($original,[2=>7700,10=>7700])===2600,'accepted group gross 180.00, commercial discount 26.00, net 154.00');
$base=['uc004_context'=>['line_schema'=>\Prisma\Sif\Service\GroupedUc004Coverage::SCHEMA,'billing_entity_id'=>7]+$original,
    'relations'=>[['source_id'=>2,'uc004_amount'=>'77.00'],['source_id'=>10,'uc004_amount'=>'77.00']],
    'lines'=>[['concept'=>'Curs','detail'=>'Realitzat per: A i B.']]];
$invoice=Model::apply($base,['course_discount'=>'0.00','free_lines'=>[]]);
check($invoice['lines'][0]['import_base']==='180.00'&&$invoice['totals']['discount']==='26.00'&&$invoice['totals']['total']==='154.00','fiscal gross and discount reflect accepted original');
$invoice=Model::apply($base,['course_discount'=>'10.00','free_lines'=>[]]);
check($invoice['totals']['discount']==='36.00'&&$invoice['totals']['total']==='144.00'
    &&array_column($invoice['uc004_context']['multiline_ownership']['members'],'gross')===['77.00','77.00'],'additional discount applies once to commercial net');
$wrong=$original;$wrong['group_original_pricing'][0]['net']='76.00';
blocked(fn()=>Model::originalGroupDiscount($wrong,[2=>7700,10=>7700]),'different original net blocked');
$wrong=$original;$wrong['group_original_pricing'][1]=$wrong['group_original_pricing'][0];
blocked(fn()=>Model::originalGroupDiscount($wrong,[2=>7700,10=>7700]),'duplicate group price member blocked');
$groupAccount['context']=['group_original_pricing'=>[['id_insc'=>2,'base'=>'120.00','discount'=>'20.00','net'=>'100.00']]];
$pricedNative=$native;$pricedNative['lines'][0]+=['import_base'=>'120.00','discount_amount'=>'20.00'];
check(Initial::qualifyFamily($groupAccount,$groupScope,'GRUP',50,$group,$pricedNative,null,true)['family_ids']===[2,10],'initial owner compares exact original gross and discount');
$wrong=$pricedNative;$wrong['lines'][0]['import_base']='125.00';
blocked(fn()=>Initial::qualifyFamily($groupAccount,$groupScope,'GRUP',50,$group,$wrong,null,true),'modified original gross blocked by native owner');

// Correlation metadata for the live PAY preflight; no raw SQL or PII.
$diagnosticError=new PDOException('private SQL detail');
$diagnosticError->errorInfo=['42000',1142,'private SQL'];
$diagnostic=\Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness::databaseDiagnostic(new SifException('UC004_SQL_WEB_GROUP_QUOTE',503,$diagnosticError));
check($diagnostic===['code'=>'UC004_ISSUE_DATABASE_PERMISSION_UNAVAILABLE','sqlstate'=>'42000','mysql_errno'=>1142,'phase'=>'WEB_GROUP_QUOTE','denied_command'=>null,'denied_table'=>null],'SQL permission rejection is correlated without raw SQL');
$diagnosticError->errorInfo=['42000',1064,'private SQL'];
$diagnostic=\Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness::databaseDiagnostic(new SifException('UC004_SQL_secret',503,$diagnosticError));
check($diagnostic['code']==='UC004_ISSUE_DATABASE_SQL_UNAVAILABLE'&&$diagnostic['phase']===null,'SQL syntax failure differs from permission and unknown phase does not leak');

$diagnosticError->errorInfo=['42000',1142,"SELECT command denied to user 'private'@'private' for table 'intra_course_change_2007'"];
$diagnostic=\Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness::databaseDiagnostic($diagnosticError);
check($diagnostic['denied_command']==='SELECT'&&$diagnostic['denied_table']==='intra_course_change_2007'
    &&!str_contains(json_encode($diagnostic),'private'),'Only safe denied command and table identifiers are logged');
