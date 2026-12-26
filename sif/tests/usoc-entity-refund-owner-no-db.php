<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\UsocEntityRefundOwner as Owner;
use Prisma\Sif\Exception\SifException;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function reject(callable $run):void{try{$run();}catch(SifException|InvalidArgumentException $e){return;}throw new RuntimeException('expected rejection');}
$charge=['UUID_PAYMENT'=>'charge-A','TIPUS_MOVIMENT'=>'CHARGE','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT',
    'ESTAT'=>'CONFIRMED','IDPAG'=>null,'ALLOCATION_COUNT'=>1,'FUND_COUNT'=>0,'IMPORT'=>'65.00','IMPORT_ASSIGNAT'=>'65.00'];
$refund=array_replace($charge,['UUID_PAYMENT'=>'refund-A','TIPUS_MOVIMENT'=>'REFUND',
    'TIPUS_ASSIGNACIO'=>'INVOICE_REFUND','IMPORT'=>'15.00','IMPORT_ASSIGNAT'=>'15.00']);
check(Owner::available(6500,[])===0);
check(Owner::available(6500,[$charge])===6500);
check(Owner::available(6500,[$charge,$refund])===5000);
foreach([['FUND_COUNT'=>1],['ALLOCATION_COUNT'=>2],['IMPORT_ASSIGNAT'=>'10.00'],
    ['ESTAT'=>'PENDING'],['IDPAG'=>123],['TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT'],['TIPUS_MOVIMENT'=>'COMPENSATION'],['TIPUS_ASSIGNACIO'=>'INVOICE_REFUND']]
    as $bad)reject(fn()=>Owner::available(6500,[array_replace($charge,$bad)]));
reject(fn()=>Owner::available(6500,[$charge,$charge]));
reject(fn()=>Owner::available(6000,[$charge]));
reject(fn()=>Owner::available(6500,[$refund]));
reject(fn()=>Owner::available(6500,[$charge,array_replace($refund,['IMPORT'=>'70.00','IMPORT_ASSIGNAT'=>'70.00'])]));
echo "USOC entity refund independent invoice account: PASS\n";
