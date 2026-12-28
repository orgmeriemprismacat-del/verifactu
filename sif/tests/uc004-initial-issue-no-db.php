<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\Uc004MultilineInitialIssue as Initial;
use Prisma\Sif\Service\Uc004MultilineWebProjection as Projection;
use Prisma\Sif\Service\Uc004MultilineModel as Model;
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
blocked(fn()=>Initial::qualifyFamily($account,$groupScope,'GRUP',50,$group,$native),'GRUP additional discount remains blocked until native baseline recovery');
$groupAccount=$account;$groupAccount['targets']['M:2']['total']=10000;$groupAccount['targets']['M:2']['discount']=0;
check(Initial::qualifyFamily($groupAccount,$groupScope,'GRUP',50,$group,$native)['family_ids']===[2,10],'GRUP initial native product and uncovered family preserved');
$desired=[2=>['idpag'=>50,'due'=>9000,'paid'=>0],10=>['idpag'=>60,'due'=>3000,'paid'=>500]];
$stored=[10=>['due'=>4000,'paid'=>500,'idpag'=>60],2=>['paid'=>0,'due'=>10000,'idpag'=>50]];
check(Projection::normalizeAck($stored,$desired)===[2=>['idpag'=>50,'due'=>10000,'paid'=>0],10=>['idpag'=>60,'due'=>4000,'paid'=>500]],'MySQL JSON key order does not corrupt exact ACK');
$bad=$stored;$bad[2]['idpag']=51;
blocked(fn()=>Projection::normalizeAck($bad,$desired),'changed IDPAG rejects ACK');
$bad=$stored;$bad[2]['paid']='0';
blocked(fn()=>Projection::normalizeAck($bad,$desired),'string cents rejected');
blocked(fn()=>Projection::normalizeAck([2=>$stored[2]],$desired),'missing member rejects ACK');
blocked(fn()=>Model::assertIssueSupported(['uc004_context'=>['line_schema'=>Model::SCHEMA]]),'payload alone cannot authorize V7');
