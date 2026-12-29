<?php
declare(strict_types=1);
foreach(['Exception/SifException','Service/ManualLinkedSettlementPolicy','Service/Uc023ManualCommercialSnapshotProducer',
    'Service/InvoiceOperationDate','Service/CourseCommercialReceiptScope','Service/Uc023FirstManualSettlementDispatcher',
    'Service/ConfirmedReceiptInvoiceRoutingPolicy','Service/CourseInstallmentDiscountAllocator',
    'Service/CourseInstallmentDiscountComponentsAllocator','Service/ManualFirstFractionFiscalDraftBuilder'] as $name)
    require_once __DIR__.'/../src/'.$name.'.php';
use Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer as P;
use Prisma\Sif\Service\Uc023FirstManualSettlementDispatcher as D;
use Prisma\Sif\Service\ManualFirstFractionFiscalDraftBuilder as B;
use Prisma\Sif\Exception\SifException;
function check(bool $c,string $why):void{if(!$c)throw new RuntimeException($why);}
function denied(callable $fn):void{try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected commercial source accepted');}
$uuid='a7663007-0c54-4f4e-9e97-e62132473a05';
$s=['kind'=>'CURS','idpag'=>12,'member_ids'=>[31],'net'=>'95.00','paid'=>'0.00'];
$r=['mode'=>'TRANSFER','reference'=>'test','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'95.00'];
$c=['inscription'=>['ID'=>'31','IDPAG'=>12,'ANY'=>'2026','MES'=>'2','CURS'=>'C1','A_PAGAR'=>'95.00','PAGAMENT'=>'0.00',
    'INSC CURS'=>'0','FACTURA_RELACIONADA'=>null,'FRACCIONAT'=>'0','TIPUS_DESC'=>'0','VALID_DESC'=>'1'],
    'course'=>['NOM_CURS'=>'Curs de prova','DATAI'=>'2026-02-01','DATAF'=>'2026-03-01'],
    'qualification'=>'NOT_DOCUMENTARY','promotion_snapshot_present'=>false];
$op=P::build($c,$s,$r,$uuid);
$draft=function(array $o,array $receipt)use($uuid):array{
    $f=['uuid_operation'=>$uuid,'billing'=>['nif'=>'TEST'],'inscription_id'=>31,'idpag'=>12,'receipt_amount'=>$receipt['amount']];
    return (new B())->build(D::scopeFromFrozenOperation($o,$f,31,12,$receipt['amount']),[
        'status'=>'CONFIRMED','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA','reference'=>$receipt['reference'],
        'movement_date'=>$receipt['date'],'bank'=>$receipt['bank'],'amount'=>$receipt['amount']]);
};
check($op['IDEMPOTENCY_KEY']==='UC014|CURS_PAYMENT|ID_INSC:31|IDPAG:12|PAID_BEFORE:0','same PAY identity');
check($op['SOURCE_CHANNEL']==='INTRANET'&&$op['UUID_INTENT']===null,'no PAY intent');
check($draft($op,$r)['lines']===[['source_type'=>'INSCRIPCIO','source_id'=>31,'total'=>'95.00']],'undiscounted line');
$tax=json_decode($op['TAX_SNAPSHOT_JSON'],true);
check($tax['fiscal_classification']==='ADVANCE'&&$tax['exemption_reason']==='E1','advance E1');
P::assertReceiptTiming($tax,'2026-01-02 16:30:00');
denied(fn()=>P::assertReceiptTiming($tax,'2026-01-03'));
foreach(['2026-02-01','2026-03-02'] as $day){
    $date=array_replace($r,['date'=>$day]);$tax2=json_decode(P::build($c,$s,$date,$uuid)['TAX_SNAPSHOT_JSON'],true);
    check($tax2['fiscal_classification']==='POST_SERVICE','nonadvance timing');
    P::assertReceiptTiming($tax2,$day);
}
$changed=$op;$contents=json_decode($op['PRICE_SNAPSHOT_JSON'],true);krsort($contents);
$changed['PRICE_SNAPSHOT_JSON']=json_encode($contents);$changed['UUID_FACTURA']=$uuid;$changed['STATUS']='INVOICED';
check(P::immutableDigest($op)===P::immutableDigest($changed),'stable MySQL key ordering and mutable links');
$contents['contract_gross']='96.00';$changed['PRICE_SNAPSHOT_JSON']=json_encode($contents);
check(P::immutableDigest($op)!==P::immutableDigest($changed),'price mutation invalidates digest');
foreach(['TIPUS_DESC'=>'1','VALID_DESC'=>'2','FRACCIONAT'=>'','PAGAMENT'=>'1.00','FACTURA_RELACIONADA'=>'42','INSC CURS'=>'9'] as $k=>$v){
    $bad=$c;$bad['inscription'][$k]=$v;denied(fn()=>P::build($bad,$s,$r,$uuid));
}
foreach(['qualification'=>'DOCUMENTARY','promotion_snapshot_present'=>true] as $k=>$v){
    $bad=$c;$bad[$k]=$v;denied(fn()=>P::build($bad,$s,$r,$uuid));
}
foreach(['date'=>'2026-02-30','amount'=>'96.00','bank'=>'UNKNOWN'] as $k=>$v)
    denied(fn()=>P::build($c,$s,array_replace($r,[$k=>$v]),$uuid));
$bad=$c;$bad['course']['DATAF']='2026-01-02';denied(fn()=>P::build($bad,$s,$r,$uuid));
denied(fn()=>P::build($c,$s,array_replace($r,['amount'=>'40.00']),$uuid));
$discounted=$c;$discounted['inscription']=array_replace($c['inscription'],['A_PAGAR'=>'80.00','FRACCIONAT'=>'1','TIPUS_DESC'=>'11']);
$s80=array_replace($s,['net'=>'80.00']);$r40=array_replace($r,['amount'=>'40.00']);
$discounted['discount']=['origin'=>'PROMOCIO_TEMPORAL','base'=>'100.00','amount'=>'20.00'];
$o=P::build($discounted,$s80,$r40,$uuid);$d=$draft($o,$r40);
check($d['lines'][0]['total']==='50.00'&&$d['lines'][1]['total']==='-10.00'&&$d['totals']['total']==='40.00','partial base and discount exact');
$stack=$discounted;$stack['promotion_snapshot_present']=true;
$stack['discount']['components']=[['origin'=>'PROMOCIO_TEMPORAL','amount'=>'12.00'],['origin'=>'CODI_PROMO','amount'=>'8.00']];
$d=$draft(P::build($stack,$s80,$r40,$uuid),$r40);
check(count($d['lines'])===3&&$d['lines'][1]['total']==='-6.00'&&$d['lines'][2]['total']==='-4.00','stacked frozen discounts');
$bad=$stack;$bad['discount']['components'][1]['amount']='9.00';denied(fn()=>P::build($bad,$s80,$r40,$uuid));
$promo=$discounted;$promo['inscription']['TIPUS_DESC']='0';$promo['promotion_snapshot_present']=true;$promo['discount']['origin']='CODI_PROMO';
check($draft(P::build($promo,$s80,$r40,$uuid),$r40)['lines'][1]['discount_origin']==='CODI_PROMO','frozen code discount');
$usoc=$discounted;$usoc['inscription']['TIPUS_DESC']='4';$usoc['discount']['origin']='AFILIACIO_USOC';
denied(fn()=>P::build($usoc,$s80,$r40,$uuid));
$r80=array_replace($r,['amount'=>'80.00']);
check($draft(P::build($usoc,$s80,$r80,$uuid),$r80)['lines'][1]['discount_origin']==='AFILIACIO_USOC','full affiliate receipt');
// Approved documentary decision: same split for full and fractional receipt.
$doc=$c;$doc['inscription']=array_replace($c['inscription'],['A_PAGAR'=>'80.00','TIPUS_DESC'=>'5','FRACCIONAT'=>'1']);
$doc['qualification']='UC116_VERIFIED';
$doc['verified_documentary_price']=['gross'=>'100.00','discount'=>'20.00','net'=>'80.00','proof_sha256'=>str_repeat('a',64),'enrollment_id'=>31,'idpag'=>12];
foreach(['UC116_VERIFIED','UC020B_VERIFIED'] as $qualified){
    $doc['qualification']=$qualified;
    $full=$draft(P::build($doc,$s80,$r80,$uuid),$r80);
    check($full['lines'][0]['total']==='100.00'&&$full['lines'][1]['total']==='-20.00'
        &&$full['lines'][1]['discount_origin']==='DESCOMPTE'&&$full['totals']['total']==='80.00','approved neutral documentary lines');
    $half=$draft(P::build($doc,$s80,$r40,$uuid),$r40);
    check($half['lines'][0]['total']==='50.00'&&$half['lines'][1]['total']==='-10.00','approved documentary fraction');
}
$bad=$doc;unset($bad['verified_documentary_price']['proof_sha256']);denied(fn()=>P::build($bad,$s80,$r80,$uuid));
$bad=$doc;$bad['verified_documentary_price']['net']='79.00';denied(fn()=>P::build($bad,$s80,$r80,$uuid));
$bad=$doc;$bad['inscription']['VALID_DESC']='0';denied(fn()=>P::build($bad,$s80,$r80,$uuid));
$bad=$doc;$bad['qualification']='NOT_DOCUMENTARY';denied(fn()=>P::build($bad,$s80,$r80,$uuid));
$bad=$doc;$bad['promotion_snapshot_present']=true;denied(fn()=>P::build($bad,$s80,$r80,$uuid));
$ap=$doc;unset($ap['verified_documentary_price']);$ap['qualification']='NOT_DOCUMENTARY';$ap['inscription']['TIPUS_DESC']='1';
$ap['verified_ap_price']=['gross_amount'=>'100.00','discount_amount'=>'20.00','net_amount'=>'80.00','price_rule_version'=>'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'];
check($draft(P::build($ap,$s80,$r80,$uuid),$r80)['lines'][1]['discount_origin']==='ALUMNE_PRISMA','verified AP tariff split');
echo "PASS UC023 frozen commercial source, fiscal timing, canonical invoice lines and immutable digest\n";
