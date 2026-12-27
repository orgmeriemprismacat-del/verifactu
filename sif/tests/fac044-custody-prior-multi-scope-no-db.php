<?php
declare(strict_types=1);
spl_autoload_register(static function(string $name):void {
    $prefix='Prisma\\Sif\\';
    if(str_starts_with($name,$prefix)){
        $f=__DIR__.'/../src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
        if(is_file($f))require_once $f;
    }
});
use Prisma\Sif\Service\RedsysCustodyEnrollmentPriorScope as Scope;
use Prisma\Sif\Service\ManualHistoricalConsumptionGraph as Graph;
use Prisma\Sif\Exception\SifException;
function reject(callable $fn):void{
    try{$fn();}catch(DomainException|SifException){return;}
    throw new RuntimeException('Invalid prior scope accepted');
}
$totals=['old1'=>3000,'old2'=>2000,'target'=>5000];
$paid=['old1'=>3000,'old2'=>2000,'target'=>1000];
Scope::assertBalances($totals,$paid,'target',10000,6000,4000);
Scope::assertBalances($totals,$paid,'target',10000,6000,1000);
reject(fn()=>Scope::assertBalances($totals,$paid,'target',10000,6000,4001));
reject(fn()=>Scope::assertBalances($totals,$paid,'old1',10000,6000,1000));
reject(fn()=>Scope::assertBalances($totals,array_replace($paid,['old2'=>1000,'target'=>2000]),'target',10000,6000,1000));
reject(fn()=>Scope::assertBalances($totals,$paid,'target',10001,6000,1000));
reject(fn()=>Scope::assertBalances($totals,$paid,'target',10000,5900,1000));
reject(fn()=>Scope::assertBalances($totals,$paid+['foreign'=>1],'target',10000,6000,1000));
reject(fn()=>Scope::assertBalances($totals,$paid,'target',10000,6000,0));
function u(int $n):string{return sprintf('%08d-1111-2222-3333-444444444444',$n);}
function m(int $n,string $type,?int $origin,?int $dest,string $amount):array{
    return ['UUID_MOVEMENT'=>u($n),'ID'=>$n,'MOVEMENT_TYPE'=>$type,'ID_INSC_ORIGEN'=>$origin,'ID_INSC_DESTI'=>$dest,'IMPORT'=>$amount,
        'CURRENCY'=>'EUR','UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,
        'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null,'REVERSES_UUID_MOVEMENT'=>null];
}
function e(int $to,int $from,string $amount):array{
    return ['UUID_MOVEMENT'=>u($to),'UUID_SOURCE_MOVEMENT'=>u($from),'RELATION_TYPE'=>'CONSUMES','IMPORT'=>$amount];
}
$a=array_replace(m(1,'EXTERNAL_ALLOCATION',null,101,'30.00'),['UUID_PAYMENT'=>u(11),'UUID_FACTURA'=>u(21),'ID_FACTURA_LINIA'=>201]);
$b=array_replace(m(2,'EXTERNAL_ALLOCATION',null,101,'30.00'),['UUID_PAYMENT'=>u(12),'UUID_FACTURA'=>u(22),'ID_FACTURA_LINIA'=>202]);
$t=m(3,'INTERNAL_TRANSFER',101,102,'20.00');$back=m(4,'INTERNAL_TRANSFER',102,101,'20.00');
$g=['roots'=>[u(1)=>$a,u(2)=>$b],'transfers'=>[u(3)=>$t,u(4)=>$back],
    'edges'=>[e(3,1,'20.00'),e(4,3,'20.00')],'reversals'=>[],'refunds'=>[]];
if(Graph::originalPaid($g,[101=>'60.00'])!==[101=>'60.00'])throw new RuntimeException('Closed transfer graph not conserved');
$x=$g;unset($x['transfers'][u(4)],$x['edges'][1]);reject(fn()=>Graph::originalPaid($x,[101=>'60.00']));
$x=$g;$x['edges'][1]['UUID_SOURCE_MOVEMENT']=u(99);reject(fn()=>Graph::originalPaid($x,[101=>'60.00']));
$x=$g;$x['transfers'][u(4)]['DESTINATION_UUID_FACTURA']=u(21);reject(fn()=>Graph::originalPaid($x,[101=>'60.00']));
echo "FAC044 prior multi-invoice balances and closed transfer graph: OK\n";
