<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualHistoricalTpvHandoff as Ack;
use Prisma\Sif\Service\ManualWorkspaceTpvRecovery as Tpv;
use Prisma\Sif\Exception\SifException;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('assertion failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('expected rejection');}
$p='11111111-1111-4111-8111-111111111111';
$f1='22222222-2222-4222-8222-222222222222';
$f2='33333333-3333-4333-8333-333333333333';
$identity=['recipient_key'=>'NIF:12345678Z','name_sha256'=>str_repeat('a',64)];
$proof=['type'=>'CURS','order'=>'1234AB','member_ids'=>[5],'idpag'=>15,'uuid_payment'=>$p,
    'amount'=>'95.00','contract_total'=>'95.00','prior_allocated_cents'=>9500,'recipient_identity'=>$identity,'job_invoice'=>null];
$plan=[['uuid_factura'=>$f1,'amount_cents'=>2500,'allocation_type'=>'INVOICE_PAYMENT'],
    ['uuid_factura'=>$f2,'amount_cents'=>7000,'allocation_type'=>'INSTALLMENT_PAYMENT']];
$invoices=[$f1=>['net_cents'=>2500,'issue_order'=>1,'recipient'=>$identity],$f2=>['net_cents'=>7000,'issue_order'=>2,'recipient'=>$identity]];
$header=['DS_ORDER'=>'1234AB','ID_INSC'=>5,'IDPAG'=>15,'UUID_FACTURA'=>$f2,'UUID_PAYMENT'=>$p,
    'IMPORT'=>'95.00','TOTAL_CONTRACTE'=>'95.00','FISCAL_TYPE'=>'INSTALLMENT_INVOICE'];
$splits=[['UUID_FACTURA'=>$f1,'IMPORT_ASSIGNAT'=>'25.00','FISCAL_TYPE'=>'INVOICE_COLLECTION'],
    ['UUID_FACTURA'=>$f2,'IMPORT_ASSIGNAT'=>'70.00','FISCAL_TYPE'=>'INSTALLMENT_INVOICE']];
foreach(['INSTALLMENT_INVOICE','ADVANCE'] as $class){
    $h=array_replace($header,['FISCAL_TYPE'=>$class]);$s=$splits;$s[1]['FISCAL_TYPE']=$class;
    $result=Ack::acknowledgementResult($proof,$plan,$invoices,$h,$s);
    check($result['uuid_factura']===$f2&&$result['uuid_payment']===$p&&$result['fiscal_payment_type']===$class);
    check($result['completion_mode']===Ack::ACK_MODE&&$result['payment_registered']===false&&$result['invoice_created']===false);
    check($result['invoice_allocations'][0]['fiscal_type']==='INVOICE_COLLECTION');
}
reject(fn()=>Ack::acknowledgementResult($proof,[$plan[0]],$invoices,$header,$splits));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,$invoices,null,[]));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,$invoices,$header,[$splits[0]]));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,$invoices,array_replace($header,['UUID_PAYMENT'=>$f1]),$splits));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,$invoices,array_replace($header,['TOTAL_CONTRACTE'=>'96.00']),$splits));
reject(fn()=>Ack::acknowledgementResult(array_replace($proof,['job_invoice'=>$f1]),$plan,$invoices,$header,$splits));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,array_replace($invoices,[$f1=>array_replace($invoices[$f1],['recipient'=>['foreign']])]),$header,$splits));
reject(fn()=>Ack::acknowledgementResult($proof,$plan,array_replace($invoices,[$f1=>array_replace($invoices[$f1],['net_cents'=>2499])]),$header,$splits));
foreach(['PACK','GRUP'] as $kind){
    $pr=array_replace($proof,['type'=>$kind,'member_ids'=>[5,6]]);
    $r=Ack::acknowledgementResult($pr,$plan,$invoices,null,[]);
    check($r['uuid_factura']===$f1&&!isset($r['fiscal_payment_type'])&&count($r['invoice_allocations'])===2);
    $r=Ack::acknowledgementResult(array_replace($pr,['job_invoice'=>$f2]),$plan,$invoices,null,[]);
    check($r['uuid_factura']===$f2);
    reject(fn()=>Ack::acknowledgementResult($pr,$plan,$invoices,$header,$splits));
}
// A positive payment cannot be re-enqueued even when the ACK is missing.
// More than one row for an existing invoice can be a verified extension.
$receipt=['UUID_PAYMENT'=>$p,'DS_ORDER'=>'1234AB','METODE'=>'REDSYS','TIPUS_MOVIMENT'=>'CHARGE',
    'ESTAT'=>'CONFIRMED','IDPAG'=>15,'IMPORT'=>'95.00'];
$a=['UUID_FACTURA'=>$f1,'IMPORT_ASSIGNAT'=>'25.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','OWNED'=>1,'FISCAL_ALTA'=>1];
$b=array_replace($a,['IMPORT_ASSIGNAT'=>'70.00']);
$e=['amount'=>'95.00','idpag'=>15];
check(Tpv::receiptState($e,'1234AB','INCIDENT',[$receipt],[$a,$b],null)==='RECEIPT_WITH_FISCAL_RESULT');
check(Tpv::receiptState($e,'1234AB','QUEUED',[$receipt],[$a,$b],null)==='RECEIPT_WITH_FISCAL_RESULT');
check(Tpv::receiptState($e,'1234AB','RETRY',[$receipt],[$a,$b],null)==='RECEIPT_WITH_FISCAL_RESULT');
check(Tpv::receiptState($e,'1234AB','PROCESSING',[$receipt],[$a,$b],null)==='PROCESSING');
check(Tpv::receiptState($e,'1234AB','INCIDENT',[$receipt],[$a,array_replace($b,['TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT'])],null)==='REVIEW_REQUIRED');
check(Ack::TERMINAL_RELEASED===false&&Tpv::TERMINAL_RELEASED===false);
echo "PASS CURS PACK GRUP full receipt ACK preserves actual fiscal result, original classification and positive allocation conservation\n";
