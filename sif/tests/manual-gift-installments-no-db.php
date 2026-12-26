<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\GiftValidityPolicy as Gift;
use Prisma\Sif\Exception\SifException;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$a=['UUID_PAYMENT'=>'00000000-1111-2222-3333-444444444444','DATA_MOVIMENT'=>'2026-12-01 10:00:00','IMPORT'=>'30.00','IMPORT_ASSIGNAT'=>'30.00','REFERENCIA_BANCARIA'=>'A','METODE'=>'TRANSFERENCIA','SOURCE_CHANNEL'=>'INTRANET','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','DS_ORDER'=>null,'IDPAG'=>null,'ALLOCATION_COUNT'=>1,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
$b=array_replace($a,['UUID_PAYMENT'=>'10000000-1111-2222-3333-444444444444','DATA_MOVIMENT'=>'2026-12-05 11:00:00','IMPORT'=>'70.00','IMPORT_ASSIGNAT'=>'70.00','REFERENCIA_BANCARIA'=>'B']);
$partial=Gift::manualInstallmentPlan('100.00',[$a]);
check($partial['paid']==='30.00'&&$partial['pending']==='70.00'&&$partial['expires_at']===null);
$full=Gift::manualInstallmentPlan('100.00',[$b,$a]);
check($full['paid']==='100.00'&&$full['pending']==='0.00'&&$full['expires_at']==='2027-12-05 10:00:00');
reject(fn()=>Gift::manualInstallmentPlan('100.00',[$a,$a]));
reject(fn()=>Gift::manualInstallmentPlan('90.00',[$a,$b]));
reject(fn()=>Gift::manualInstallmentPlan('100.00',[$a,array_replace($b,['METODE'=>'REDSYS'])]));
reject(fn()=>Gift::manualInstallmentPlan('100.00',[$a,array_replace($b,['ALLOCATION_COUNT'=>2])]));
reject(fn()=>Gift::manualInstallmentPlan('100.00',[$a,array_replace($b,['IDPAG'=>701])]));
putenv('SIF_ENV=development');
$gift=['ID'=>7,'IMPORT'=>'100.00','CODI'=>'EXEMPLE','CCURS'=>'ABC','NOM_CURS'=>'Exemple','NOMC'=>'Persona Exemple','NIFC'=>'12345678Z'];
$billing=['name'=>'Persona Exemple','nif'=>'12345678Z','address'=>'Carrer de Prova 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'sample@example.org','id_type'=>'NIF'];
$input=['amount'=>'30.00','movement_date'=>'2026-12-01 10:00:00','method'=>'TRANSFERENCIA','reference'=>'A','bank'=>'BBVA','manual_billing_confirmation'=>['gift_id'=>7,'billing'=>$billing]];
$builder=new \Prisma\Sif\Service\ManualGiftInvoicePayloadBuilder();
reject(fn()=>$builder->buildFromSnapshot(['gift'=>$gift],$input));
$payload=$builder->buildFromSnapshot(['gift'=>$gift],$input,true);
check($payload['totals']['total']==='100.00'&&$payload['payment']['amount']==='30.00');
reject(fn()=>$builder->buildFromSnapshot(['gift'=>$gift],array_replace($input,['amount'=>'110.00']),true));
reject(fn()=>$builder->buildFromSnapshot(['gift'=>$gift],array_replace($input,['reference'=>'']),true));
echo "Gift completion date and original installment conservation: PASS\n";
