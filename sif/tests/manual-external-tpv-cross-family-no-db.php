<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvCrossFamilyReceipt as Cross;
use Prisma\Sif\Service\ManualComplexMigratedAllocationCorrection as Correction;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $f,string $label):void{try{$f();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
$f=[['kind'=>'PACK','idpag'=>23],['kind'=>'GRUP','idpag'=>90]];
check(Cross::reference($f)==='GRUP:90|PACK:23','order-independent canonical reference');
$rosters=[23=>[1,2],90=>[4]];$split=['M:1'=>1000,'M:4'=>2000];
check(Cross::splitFamilies($rosters,$split,'30.00')===[23=>['M:1'=>1000],90=>['M:4'=>2000]],'single physical receipt distributed');
reject(fn()=>Cross::splitFamilies($rosters,$split,'30.01'),'cent mismatch');
reject(fn()=>Cross::splitFamilies([23=>[1,4],90=>[4]],$split,'30.00'),'overlapping commercial roster');
reject(fn()=>Cross::splitFamilies($rosters,['M:1'=>3000],'30.00'),'missing family');
reject(fn()=>Cross::splitFamilies($rosters,['M:1'=>1000,'M:99'=>2000],'30.00'),'foreign participant');
$a='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$b='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$alloc1=['uuid_factura'=>$a,'amount'=>'10.00'];$alloc2=['uuid_factura'=>$b,'amount'=>'20.00'];
$r1=[$a=>'11111111H'];$r2=[$b=>'12345678Z'];
$family=static fn($kind,$pag,$op,$ids,$alloc,$rec,$id)=>['scope'=>['kind'=>$kind,'shared_idpag'=>$pag,'uuid_operation'=>$op,'members'=>array_map(static fn($v)=>['id_insc'=>$v],$ids)],'allocations'=>[$alloc],'multifiscal_recipients'=>$rec,'native'=>['route'=>['receipt_amount'=>$alloc['amount']],'attributions'=>[$alloc+['id_insc'=>$id]]]];
$plan=['scope'=>['kind'=>'MIXED_SHARED','members'=>[['id_insc'=>1],['id_insc'=>2],['id_insc'=>4]]],'idpag'=>null,'allocations'=>[$alloc1,$alloc2],'multifiscal_recipients'=>$r1+$r2,
 'families'=>[$family('PACK',23,'op1',[1,2],$alloc1,$r1,1),$family('GRUP',90,'op2',[4],$alloc2,$r2,4)]];
Cross::assertPlan($plan,'30.00',$split);
$bad=$plan;$bad['families'][1]['native']['attributions'][0]['id_insc']=1;
reject(fn()=>Cross::assertPlan($bad,'30.00',$split),'foreign fiscal attribution');
$bad=$plan;$bad['families'][1]['multifiscal_recipients'][$b]='11111111H';
reject(fn()=>Cross::assertPlan($bad,'30.00',$split),'recipient custody mismatch');
reject(fn()=>Cross::assertPlan($plan,'30.00',['M:1'=>2000,'M:4'=>1000]),'same total wrong split');
$u='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
$pay=['UUID_PAYMENT'=>$u,'IMPORT'=>'30.00','SOURCE_CHANNEL'=>'MIGRACIO','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE'];
$old=[['ID'=>1,'UUID_PAYMENT'=>$u,'UUID_FACTURA'=>$a,'IMPORT_ASSIGNAT'=>'30.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
$common=['UUID_PAYMENT'=>$u,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','ID_INSC_ORIGEN'=>null,'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'UUID_OPERATION'=>null];
$lots=[$common+['UUID_MOVEMENT'=>'dddddddd-dddd-4ddd-8ddd-dddddddddddd','UUID_FACTURA'=>$a,'ID_INSC_DESTI'=>1,'ID_FACTURA_LINIA'=>10,'IMPORT'=>'10.00'],
       $common+['UUID_MOVEMENT'=>'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee','UUID_FACTURA'=>$b,'ID_INSC_DESTI'=>4,'ID_FACTURA_LINIA'=>20,'IMPORT'=>'20.00']];
$v=Correction::vector($pay,$old,$lots,1);
check($v['before']===[$a=>3000]&&$v['after']===[$a=>1000,$b=>2000]&&$v['members']===[1=>1000,4=>2000],'immutable lots determine correction across invoices');
reject(fn()=>Correction::vector($pay,$old,$lots,99),'unrelated anchor');
reject(fn()=>Correction::vector($pay,$old,[$lots[0],$lots[0]],1),'duplicate lot');
$bad=$old;$bad[0]['IMPORT_ASSIGNAT']='30.01';reject(fn()=>Correction::vector($pay,$bad,$lots,1),'overallocated original');
echo "PASS cross-family receipt and allocation vector policies\n";
