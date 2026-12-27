<?php
declare(strict_types=1);
use Prisma\Sif\Service\HistoricalReceiptExactPartition as Exact;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected historical partition result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(SifException $e){ck($e->getCode()===409);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $id):string{return sprintf('11111111-1111-4111-8111-%012d',$id);}
$a=u(1);$b=u(2);$c=u(3);$l=u(4);$m=u(5);
$lots=[$l=>['id_insc'=>1,'amount'=>'60.00'],$m=>['id_insc'=>2,'amount'=>'40.00']];
$lines=[11=>['uuid_factura'=>$a,'id_insc'=>1,'net_cents'=>2000],22=>['uuid_factura'=>$b,'id_insc'=>1,'net_cents'=>4000],
 33=>['uuid_factura'=>$c,'id_insc'=>2,'net_cents'=>4000]];
$caps=[$a=>2000,$b=>4000,$c=>4000];
$actual=Exact::solve($lots,$lines,[],$caps);
ck(array_column($actual,'amount')===['20.00','40.00','40.00']);ck(array_column($actual,'uuid_movement')===[$l,$l,$m]);
reject(fn()=>Exact::solve($lots,$lines,[11=>1],$caps));
reject(fn()=>Exact::solve($lots,$lines,[],array_replace($caps,[$a=>1999])));
$ambig=[$l=>['id_insc'=>1,'amount'=>'50.00'],$m=>['id_insc'=>1,'amount'=>'50.00']];
$two=[11=>['uuid_factura'=>$a,'id_insc'=>1,'net_cents'=>5000],22=>['uuid_factura'=>$b,'id_insc'=>1,'net_cents'=>5000]];
reject(fn()=>Exact::solve($ambig,$two,[],[$a=>5000,$b=>5000]));
$split=[11=>['uuid_factura'=>$a,'id_insc'=>1,'net_cents'=>2000],22=>['uuid_factura'=>$b,'id_insc'=>1,'net_cents'=>8000]];
ck(count(Exact::solve([$l=>['id_insc'=>1,'amount'=>'100.00']],$split,[],[$a=>2000,$b=>8000]))===2);
$forced=[$l=>['id_insc'=>1,'amount'=>'50.00'],$m=>['id_insc'=>2,'amount'=>'50.00']];
$three=$two+[33=>['uuid_factura'=>$a,'id_insc'=>2,'net_cents'=>5000]];
ck(array_column(Exact::solve($forced,$three,[],[$a=>5000,$b=>5000]),'invoice_line_id')===[22,33]);
$payment=u(20);$root=static fn($u,$id,$amount,$invoice,$line)=>['UUID_MOVEMENT'=>$u,'UUID_PAYMENT'=>$payment,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
 'ID_INSC_DESTI'=>$id,'IMPORT'=>$amount,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>$line,'CURRENCY'=>'EUR','ID_INSC_ORIGEN'=>null,
 'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null];
$invoices=[$a=>['net_cents'=>4000,'issue_order'=>1,'recipient'=>['nif'=>'TEST']],
 $b=>['net_cents'=>6000,'issue_order'=>2,'recipient'=>['nif'=>'TEST']],
 $c=>['net_cents'=>4000,'issue_order'=>3,'recipient'=>['nif'=>'TEST']]];
$lineSet=[11=>['uuid_factura'=>$a,'id_insc'=>1,'net_cents'=>4000],
 22=>['uuid_factura'=>$b,'id_insc'=>1,'net_cents'=>6000],33=>['uuid_factura'=>$c,'id_insc'=>2,'net_cents'=>4000]];
$alloc=static fn($f,$n)=>['UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$f,'IMPORT_ASSIGNAT'=>$n,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
$bank=\Prisma\Sif\Service\ManualMixedHistoricalReceiptAssignment::plan($payment,
 [$payment=>['TIPUS_MOVIMENT'=>'CHARGE','IDPAG'=>null,'IMPORT'=>'100.00']],
 [$root($l,1,'60.00',null,null),$root($m,2,'40.00',$c,33)],
 [$payment=>[$alloc($a,'20.00'),$alloc($b,'40.00'),$alloc($c,'40.00')]],
 [1=>'60.00',2=>'40.00'],$lineSet,$invoices);
ck(array_column($bank['bindings'],'amount')===['20.00','40.00']&&$bank['plan']['append']===[]);
echo "Historical exact split receipt: $n assertions PASS\n";
