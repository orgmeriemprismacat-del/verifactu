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
