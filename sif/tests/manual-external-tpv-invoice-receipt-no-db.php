<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt as E;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\GiftValidityPolicy;
use Prisma\Sif\Service\GiftInvoiceLinkScope;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance: '.$label);}
$f='11111111-1111-4111-8111-111111111111';
$p=['invoice_uuid'=>$f,'ds_order'=>'000012345678','recipient_nif'=>'12345678Z','operation_reference'=>$f,
    'amount'=>'60.00','movement_date'=>'2025-01-01 10:00:00','merchant_code'=>'123456789','terminal'=>'001',
    'bank_reference'=>'BANK-TEST','bank_hash'=>str_repeat('b',64),'commercial_hash'=>str_repeat('c',64),
    'verified_at'=>'2025-01-02 10:00:00','bank_settled'=>true,'commercial_confirmed'=>true,'payer_type'=>'PERSON','payer_hash'=>str_repeat('a',64),'split'=>['M:1'=>1000,'E:2'=>5000]];
E::validate($p);
foreach([['amount'=>'0.00'],['amount'=>'060.00'],['bank_settled'=>false],['commercial_confirmed'=>false],['payer_hash'=>'not hashed'],['payer_type'=>'UNKNOWN'],['split'=>['M:1'=>6001]],['split'=>['M:1'=>-1]],['split'=>['M:0'=>6000]],['split'=>['M:1'=>'6000']],['notification_id'=>1],['invoice_uuid'=>'bad']] as $c)reject(fn()=>E::validate(array_replace($p,$c)),json_encode($c));
$pending=['M:1'=>6000,'E:2'=>4000];
check(E::split($pending,[],10000)===['E:2'=>4000,'M:1'=>6000],'complete exact partition');
check(E::split($pending,['M:1'=>2000],2000)===['M:1'=>2000],'partial receipt from explicit payer');
check(E::split($pending,['E:2'=>4000,'M:1'=>2000],6000)===['E:2'=>4000,'M:1'=>2000],'mixed documented split');
foreach([[[],6000],[['M:1'=>6001],6001],[['M:9'=>1000],1000],[['M:1'=>1000],2000],[[],0]] as [$split,$amount])reject(fn()=>E::split($pending,$split,$amount),'invalid split');
reject(fn()=>PaymentService::assertNotCustodyKey(E::PREFIX.'N:12345678'),'public replay key');
$gift=['uuid_factura'=>$f,'kind'=>GiftInvoiceLinkScope::KIND,'gift_id'=>1,'uuid_operation'=>'22222222-2222-4222-8222-222222222222','gift_code_hash'=>str_repeat('a',64),'gift_total'=>'60.00','gift_receipt_ids'=>[],'pending_cents'=>6000,'members'=>[]];
reject(fn()=>GiftInvoiceLinkScope::plan($gift),'existing signed link does not admit new full unpaid gift');
check(GiftInvoiceLinkScope::plan($gift,true)[0]['amount']==='60.00','bank-reviewed unpaid gift');
$r=['UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333','DATA_MOVIMENT'=>'2025-01-01 10:00:00','IMPORT'=>'60.00','METODE'=>'REDSYS','SOURCE_CHANNEL'=>'RECONCILIATION','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','DS_ORDER'=>'000012345678','REFERENCIA_BANCARIA'=>'BANK-TEST','IDPAG'=>null,'IMPORT_ASSIGNAT'=>'60.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','ALLOCATION_COUNT'=>1];
reject(fn()=>GiftValidityPolicy::manualInstallmentPlan('60.00',[$r],[$r['UUID_PAYMENT']=>$r['DS_ORDER']]),'signed-map cannot authorize external bank receipt');
check(GiftValidityPolicy::manualInstallmentPlan('60.00',[$r],[],[$r['UUID_PAYMENT']=>$r['DS_ORDER']])['pending']==='0.00','external proof completes gift balance');
echo "PASS external specialist receipt: validation, exact payer splits, reserved keys, gift evidence\n";
