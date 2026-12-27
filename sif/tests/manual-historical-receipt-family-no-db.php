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
$partial=$allocated;$partial[$a][0]['IMPORT_ASSIGNAT']='49.99';
// An exact, already-linked physical lot may have a missing allocation
// delta. This does not authorize an extra payment or change its pointer.
$partialFamily=F::reconcile($payments,$lots,$partial,[1=>'50.00',2=>'45.00'],$lines,$invoices);
$partialRoute=F::route($a,$partialFamily,$lines);
check($partialRoute['prior_delta']===[$i=>1,$j=>4500],'missing original cent remains an exact append-only delta');
reject(fn()=>H::plan('95.00',$partial[$a],$effective));
check(H::plan('95.00',$partial[$a],$effective,true)['append'][0]['amount_cents']===1,'only explicit extension terminal may append it');
$bad=$allocated;$bad[$a][0]['IMPORT_ASSIGNAT']='50.01';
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
$mixedPayment=array_replace($payment,['IMPORT'=>'60.00']);
$residual=\Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::buildHistorical($original,$scope,$mixedPayment,$j,'45.00');
$rp=json_decode($residual['operation']['PRICE_SNAPSHOT_JSON'],true);
check($rp['historical_original_amount']==='60.00'&&$rp['requested_amount']==='45.00','mixed course residual preserves original receipt identity and total');
reject(fn()=>\Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::buildHistorical($original,$scope,$mixedPayment,$j,'60.01'));
echo "PASS subsequent historical course receipt uses the frozen cumulative discount and no new CHARGE\n";

// PACK/GRUP mixed: two distinct original lots, 50 to existing F1, 45 to new F1.
$payments=[$a=>['IMPORT'=>'95.00']];
$lots=[$lot($u,$a,1,'50.00'),$lot($v,$a,2,'45.00')];
$line=[11=>['uuid_factura'=>$i,'id_insc'=>1,'net_cents'=>5000]];
$invoice=[$i=>['net_cents'=>5000,'issue_order'=>1]];
$r=F::reconcile($payments,$lots,[],[1=>'50.00',2=>'45.00'],$line,$invoice);
$mix=F::route($a,$r,$line);
check($mix['prior_complete']&&$mix['collection_before']==='0.00'&&$mix['collection_after_existing']==='50.00','mixed prior settlement exact');
check($mix['existing'][0]['uuid_movement']===$u&&$mix['uncovered'][0]['uuid_movement']===$v,'mixed original lots stay distinct');
check(!$mix['requires_split']&&!$mix['requires_enlargement']&&$mix['prior_delta']===[$i=>5000],'mixed can settle in one original command');
$effective=[array_replace($lots[0],['UUID_FACTURA'=>$i,'ID_FACTURA_LINIA'=>11]),
    array_replace($lots[1],['UUID_FACTURA'=>$j,'ID_FACTURA_LINIA'=>12])];
$plan=H::plan('95.00',[],$effective);
check(count($plan['append'])===2&&array_sum(array_column($plan['append'],'amount_cents'))===9500,'no duplicate CHARGE for mixed plan');
// One original lot spanning two F1s: immutable issue order, no guessing, read-only split.
$lots=[$lot($u,$a,1,'95.00')];
$lines=[12=>['uuid_factura'=>$j,'id_insc'=>1,'net_cents'=>4500],11=>['uuid_factura'=>$i,'id_insc'=>1,'net_cents'=>5000]];
$invoices=[$j=>['net_cents'=>4500,'issue_order'=>2],$i=>['net_cents'=>5000,'issue_order'=>1]];
$r=F::reconcile($payments,$lots,[],[1=>'95.00'],$lines,$invoices);
$split=F::route($a,$r,$lines);
check($split['requires_split']&&$split['existing'][0]['uuid_factura']===$i&&$split['existing'][1]['uuid_factura']===$j,'FIFO original fiscal order and split detection');
check($split['existing'][0]['amount']==='50.00'&&$split['existing'][1]['amount']==='45.00','split preserves amount');
check(F::assignExisting($a,$r,$lines)===$split['existing'],'exact split can be prepared');
$projected=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::project($lots,$split['existing']);
check(count($projected)===2&&$projected[0]['UUID_MOVEMENT']===$u&&$projected[1]['UUID_MOVEMENT']===$u,'no new economic UUID');
check(H::plan('95.00',[],$projected)['append'][1]['amount_cents']===4500,'split fiscal amounts');
check(F::reconcile($payments,$projected,[],[1=>'95.00'],$lines,$invoices)['used']===[11=>5000,12=>4500],'persisted fiscal projection preserves exact lots');
reject(fn()=>\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::project($lots,[$split['existing'][0]]));
reject(fn()=>F::reconcile($payments,[$projected[0]],[],[1=>'50.00'],$lines,$invoices));
// Original allocation already exists; extension needs a separate immutable fact.
$lots=[$lot($u,$a,1,'50.00',$i,11),$lot($v,$a,1,'45.00')];
$lines=[11=>['uuid_factura'=>$i,'id_insc'=>1,'net_cents'=>9500]];
$invoices=[$i=>['net_cents'=>9500,'issue_order'=>1]];
$r=F::reconcile($payments,$lots,[$a=>[['UUID_FACTURA'=>$i,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]],[1=>'95.00'],$lines,$invoices);
$ext=F::route($a,$r,$lines);
check($ext['requires_enlargement']&&$ext['prior_delta'][$i]===4500,'extension detected without rewriting allocation');
$extended=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::project($lots,F::assignExisting($a,$r,$lines));
$before=[['UUID_FACTURA'=>$i,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
$delta=H::plan('95.00',$before,$extended,true);
check($delta['append']=== [['uuid_factura'=>$i,'amount_cents'=>4500,'allocation_type'=>'INVOICE_PAYMENT']],'append only original missing delta');
$after=array_merge($before,[['UUID_FACTURA'=>$i,'IMPORT_ASSIGNAT'=>'45.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]);
check(H::allocations($after)===$delta['after'],'multiple append-only rows aggregate to the original fiscal allocation');
check(F::reconcile($payments,$extended,[$a=>$after],[1=>'95.00'],$lines,$invoices)['allocated'][$a][$i]===9500,'append-only allocation reconciles');
echo "PASS atomic whole-lot mixed routing, canonical fiscal FIFO, split and append-only extension\n";

// First course fiscal approval can be recovered when one original monetary
// receipt was materialized as multiple direct lots for the same enrollment.
$rows=[['UUID_MOVEMENT'=>$u,'ID_INSC_DESTI'=>1,'IMPORT'=>'50.00','ORIGINAL_RECEIPT'=>'95.00','PAYLOAD_HASH'=>str_repeat('a',64)],
       ['UUID_MOVEMENT'=>$v,'ID_INSC_DESTI'=>1,'IMPORT'=>'45.00','ORIGINAL_RECEIPT'=>'95.00','PAYLOAD_HASH'=>str_repeat('a',64)]];
$journal=['payment_hash'=>str_repeat('a',64),'original_lots'=>[
    ['uuid_movement'=>$u,'id_insc'=>1,'amount'=>'50.00'],['uuid_movement'=>$v,'id_insc'=>1,'amount'=>'45.00']]];
\Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand::assertOriginalCourseLots($rows,$journal,1,'95.00');
reject(fn()=>\Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand::assertOriginalCourseLots([$rows[0]],$journal,1,'95.00'));
reject(fn()=>\Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand::assertOriginalCourseLots([$rows[0],$rows[0]],$journal,1,'95.00'));
echo "PASS multiple direct lots recover first course fiscal approval without a synthetic receipt\n";
