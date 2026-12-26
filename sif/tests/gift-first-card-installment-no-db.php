<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\GiftFirstCardInstallment as First;
use Prisma\Sif\Service\GiftValidityPolicy as Gift;
use Prisma\Sif\Service\GiftCheckoutFiscalEvidence as Evidence;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(\Prisma\Sif\Exception\SifException|DomainException $e){return;}throw new RuntimeException('Expected rejection');}
$s=['gift'=>['ID'=>1,'IMPORT'=>'100.00'],'confirmed_billing'=>['name'=>'Test'],'declared_payer'=>['document'=>'X'],'confirmed_gift_scope'=>['amount'=>'100.00'],'billing_confirmed_at'=>'2026-12-01T10:00:00Z'];
check(First::freeze($s,null,false)===$s);
check(First::freeze($s,'100.00',false)===$s);
reject(fn()=>First::freeze($s,'30.00',false));
$partial=First::freeze($s,'30.00',true);
check(First::amount($partial)==='30.00'&&$partial['gift']['IMPORT']==='100.00');
check(Evidence::confirmationHash($partial)!==Evidence::confirmationHash($s));
reject(fn()=>First::freeze($s,'0.00',true));
reject(fn()=>First::freeze($s,'100.01',true));
reject(fn()=>First::freeze($s,'30.001',true));
reject(fn()=>First::amount($s+['gift_first_charge'=>'100.00']));
$a=['UUID_PAYMENT'=>'00000000-1111-2222-3333-444444444444','DATA_MOVIMENT'=>'2026-12-01 10:00:00','IMPORT'=>'30.00','IMPORT_ASSIGNAT'=>'30.00','REFERENCIA_BANCARIA'=>null,'METODE'=>'REDSYS','SOURCE_CHANNEL'=>'REDSYS','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','DS_ORDER'=>'1234A123','IDPAG'=>null,'ALLOCATION_COUNT'=>1,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
$v=[$a['UUID_PAYMENT']=>$a['DS_ORDER']];
$b=array_replace($a,['UUID_PAYMENT'=>'10000000-1111-2222-3333-444444444444','DATA_MOVIMENT'=>'2026-12-05 11:00:00','IMPORT'=>'70.00','IMPORT_ASSIGNAT'=>'70.00','REFERENCIA_BANCARIA'=>'B','METODE'=>'TRANSFERENCIA','SOURCE_CHANNEL'=>'INTRANET','DS_ORDER'=>null]);
$balance=Gift::manualInstallmentPlan('100.00',[$a],$v);
check($balance['pending']==='70.00'&&$balance['expires_at']===null);
$balance=Gift::manualInstallmentPlan('100.00',[$b,$a],$v);
check($balance['pending']==='0.00'&&$balance['expires_at']==='2027-12-05 10:00:00');
reject(fn()=>Gift::manualInstallmentPlan('100.00',[$a]));
echo "REGAL first installments: OK\n";
