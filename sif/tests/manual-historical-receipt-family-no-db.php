<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualHistoricalReceiptFamily as F;
use Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand as H;
use Prisma\Sif\Exception\SifException;
function check(bool $c,string $message):void{if(!$c)throw new RuntimeException($message);}
function reject(callable $f):void{try{$f();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance');}
$a='10000000-0000-4000-8000-000000000001';$b='10000000-0000-4000-8000-000000000002';
$i='20000000-0000-4000-8000-000000000001';$j='20000000-0000-4000-8000-000000000002';
$u='30000000-0000-4000-8000-000000000001';$v='30000000-0000-4000-8000-000000000002';$w='30000000-0000-4000-8000-000000000003';
$lot=static fn($m,$p,$id,$n,$f=null,$l=null)=>['UUID_MOVEMENT'=>$m,'UUID_PAYMENT'=>$p,'ID_INSC_DESTI'=>$id,'IMPORT'=>$n,
    'UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$l,'ID_INSC_ORIGEN'=>null,'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,
    'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR'];
$payments=[$a=>['IMPORT'=>'50.00'],$b=>['IMPORT'=>'45.00']];
$lots=[$lot($u,$a,1,'50.00'),$lot($v,$b,1,'45.00')];
$r=F::reconcile($payments,$lots,[],[1=>'95.00'],[],[]);
check(count($r['unlinked'])===2&&$r['fiscal_total']==='0.00','two unlinked historical receipts conserved');
reject(fn()=>F::reconcile($payments,$lots,[],[1=>'94.99'],[],[]));
reject(fn()=>F::reconcile($payments,[$lots[0],array_replace($lots[1],['UUID_MOVEMENT'=>$u])],[],[1=>'95.00'],[],[]));
$lines=[11=>['uuid_factura'=>$i,'id_insc'=>1,'net_cents'=>5000],12=>['uuid_factura'=>$j,'id_insc'=>1,'net_cents'=>4500]];
$invoices=[$i=>['net_cents'=>5000,'issue_order'=>1],$j=>['net_cents'=>4500,'issue_order'=>2]];
$lots[0]=$lot($u,$a,1,'50.00',$i,11);
$allocated=[$a=>[['UUID_FACTURA'=>$i,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]];
$r=F::reconcile($payments,$lots,$allocated,[1=>'95.00'],$lines,$invoices);
$bind=F::assignExisting($b,$r,$lines);
check($bind===[['uuid_movement'=>$v,'id_insc'=>1,'amount'=>'45.00','uuid_factura'=>$j,'invoice_line_id'=>12]],'original second receipt fits one existing line');
reject(fn()=>F::assignExisting($b,$r,$lines+[13=>['uuid_factura'=>$i,'id_insc'=>1,'net_cents'=>4500]]));
reject(fn()=>F::assignExisting($b,$r,[12=>array_replace($lines[12],['net_cents'=>4499])]));
$payments=[$a=>['IMPORT'=>'95.00']];
$lots=[$lot($u,$a,1,'50.00',$i,11),$lot($w,$a,2,'45.00')];
$lines[12]['id_insc']=2;
$r=F::reconcile($payments,$lots,$allocated,[1=>'50.00',2=>'45.00'],$lines,$invoices);
$bind=F::assignExisting($a,$r,$lines);
$effective=[$lots[0],array_replace($lots[1],['UUID_FACTURA'=>$j,'ID_FACTURA_LINIA'=>12])];
$plan=H::plan('95.00',$allocated[$a],$effective);
check($bind[0]['uuid_factura']===$j&&count($plan['append'])===1&&$plan['append'][0]['uuid_factura']===$j,'partial receipt adds only absent allocation');
check($lots[1]['UUID_FACTURA']===null,'original lot remains untouched');
$bad=$allocated;$bad[$a][0]['IMPORT_ASSIGNAT']='49.99';
reject(fn()=>F::reconcile($payments,$lots,$bad,[1=>'50.00',2=>'45.00'],$lines,$invoices));
$intent=['UUID_INTENT'=>$u,'DS_ORDER'=>'000012345678','EXPECTED_AMOUNT'=>'95.00','CURRENCY'=>'EUR','STATUS'=>'VALIDATED'];
$tpv=[$a=>['IMPORT'=>'95.00','METODE'=>'REDSYS','DS_ORDER'=>$intent['DS_ORDER']]];
$job=['UUID_INTENT'=>$u,'UUID_FACTURA'=>$i,'UUID_PAYMENT'=>$a,'STATUS'=>'PROCESSED'];
F::validateTerminalIntent($intent,[$job],$tpv,$invoices);
reject(fn()=>F::validateTerminalIntent($intent,[array_replace($job,['STATUS'=>'QUEUED'])],$tpv,$invoices));
reject(fn()=>F::validateTerminalIntent($intent,[$job],[$a=>array_replace($tpv[$a],['IMPORT'=>'94.99'])],$invoices));
check(!H::enabled(['env'=>'development']),'terminal remains disabled');
echo "PASS multiple historical receipts, mixed assignment, existing F1 capacity, immutable lots and exact TPV terminal evidence\n";
$price=['source'=>'legacy_pending_balance','schema'=>'UC023_MANUAL_FIRST_V1','contract_total'=>'95.00',
    'contract_gross'=>'100.00','contract_discount'=>'5.00','paid_before'=>'0.00','requested_amount'=>'50.00','fractional'=>true,
    'discount_components'=>[['amount'=>'5.00','origin'=>'ALUMNE','text'=>'Descompte alumne']]];
$tax=['course_start_date'=>'2026-12-10','receipt_day'=>'2026-11-15','fiscal_classification'=>'ADVANCE'];
$row=['UUID_OPERATION'=>$i,'IDEMPOTENCY_KEY'=>'FIRST','OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'INTRANET',
    'SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>'ID_INSC:1|IDPAG:7|PAID_BEFORE:0','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'C1',
    'PRODUCT_EDITION'=>'2026/12','CLASSIFICATION'=>'BILLABLE','CLASSIFICATION_REASON'=>'INSTALLMENT_PAYMENT_DUE','CURRENCY'=>'EUR',
    'GROSS_AMOUNT'=>'50.00','DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>'50.00','PRICE_SNAPSHOT_JSON'=>json_encode($price),
    'TAX_SNAPSHOT_JSON'=>json_encode($tax)];
$original=['row'=>$row,'frozen'=>$price,'context'=>[],'billing'=>[],'fiscal'=>[],
    'coverage'=>[['uuid_factura'=>$i,'covered_amount'=>'50.00','allocated_before'=>'50.00','issue_order'=>1]]];
$scope=['kind'=>'CURS','idpag'=>7,'member_ids'=>[1],'net'=>'95.00','paid'=>'50.00'];
$payment=['UUID_PAYMENT'=>$b,'IMPORT'=>'45.00','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','DATA_MOVIMENT'=>'2026-12-11'];
$later=\Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::buildHistorical($original,$scope,$payment,$j);
$snapshot=json_decode($later['operation']['PRICE_SNAPSHOT_JSON'],true);
check($snapshot['historical_payment_uuid']===$b&&$snapshot['paid_before']==='50.00'&&$snapshot['requested_amount']==='45.00','later original receipt uses own immutable identity');
check($later['price']['gross']==='47.37'&&$later['price']['discount']==='2.37','remaining cumulative discount exactly closes contract');
check(!isset($later['payment']),'no synthetic new payment in proposal');
reject(fn()=>\Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::buildHistorical($original,$scope,array_replace($payment,['IMPORT'=>'45.01']),$j));
echo "PASS subsequent historical course receipt uses the frozen cumulative discount and no new CHARGE\n";
