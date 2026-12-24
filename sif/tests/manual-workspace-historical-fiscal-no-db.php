<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as L;
use Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand as C;

function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $f):void{try{$f();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance');}
$p='11111111-1111-4111-8111-111111111111';
$a='22222222-2222-4222-8222-222222222222';
$b='33333333-3333-4333-8333-333333333333';
$raw=static fn($u,$id,$amount)=>['UUID_MOVEMENT'=>$u,'UUID_PAYMENT'=>$p,'ID_INSC_DESTI'=>$id,'IMPORT'=>$amount,
    'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,
    'ID_INSC_ORIGEN'=>null,'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null];
$lots=[$raw($b,12,'25.00'),$raw($a,11,'50.00')];
$paid=[11=>'50.00',12=>'25.00',13=>'0.00'];
$plan=L::plan($p,'75.00',$lots,$paid);
check(array_column($plan,'uuid_movement')===[$a,$b],'stable numeric member order');
check($lots[0]['UUID_FACTURA']===null,'original lot unchanged');
reject(fn()=>L::plan($p,'75.01',$lots,$paid));
reject(fn()=>L::plan($p,'75.00',$lots,[11=>'49.99',12=>'25.01']));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['UUID_FACTURA'=>$a])],$paid));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['ID_FACTURA_LINIA'=>1])],$paid));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['UUID_PAYMENT'=>$b])],$paid));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['REVERSES_UUID_MOVEMENT'=>$b])],$paid));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['ID_INSC_DESTI'=>12])],$paid));
reject(fn()=>L::plan($p,'75.00',[$lots[0],array_replace($lots[1],['UUID_MOVEMENT'=>$b])],$paid));
$products=[['id_insc'=>12,'invoice_line_id'=>9,'net'=>'25.00'],['id_insc'=>11,'invoice_line_id'=>8,'net'=>'50.00']];
$links=L::bind($plan,$products);
check(array_column($links,'invoice_line_id')===[8,9],'positive fiscal lines linked by member net');
reject(fn()=>L::bind($plan,[$products[0],array_replace($products[1],['net'=>'66.67'])]));
reject(fn()=>L::bind($plan,[$products[0]]));
reject(fn()=>L::bind($plan,[...$products,['id_insc'=>13,'invoice_line_id'=>10,'net'=>'1.00']]));
$scope=['kind'=>'CURS','member_ids'=>[11],'idpag'=>20,'net'=>'95.00','paid'=>'50.00'];
$payload=['type'=>'F1','billing'=>['name'=>'Prova','nif'=>'12345678Z','address'=>'Carrer de Prova 1',
    'city'=>'Barcelona','cp'=>'08001','country'=>'ES','province'=>'Barcelona'],
    'totals'=>['total'=>'50.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00','iva_import'=>'0.00'],
    'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>11,'concept'=>'Curs de prova',
        'detail'=>"Operació exempta d'IVA segons l'article 20.Uno.9",'total'=>'55.00'],
        ['source_type'=>null,'source_id'=>null,'concept'=>'Descompte','total'=>'-5.00']]];
$f=C::courseFiscalSnapshot($payload,$scope,$a,'operator-test');
check($f['receipt_amount']==='50.00'&&$f['uuid_operation']===$a&&$f['product']['concept']==='Curs de prova','later course proof freezes original receiver and amount');
reject(fn()=>C::courseFiscalSnapshot($payload,array_replace($scope,['paid'=>'49.99']),$a,'operator-test'));
reject(fn()=>C::courseFiscalSnapshot(array_replace($payload,['lines'=>[$payload['lines'][0],$payload['lines'][0]]]),$scope,$a,'operator-test'));
$payload['lines'][0]['uuid_operation_line']=$b;
check(C::courseFiscalSnapshot($payload,$scope,$a,'operator-test')===$f,'server-generated commercial line identifier cannot change fiscal consent');
check(!C::enabled(['env'=>'development']),'historical terminal remains hard-disabled');
echo "PASS historical original economic identity, net links, amount conservation and transitional release fence\n";
