<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacySharedEnrollmentEconomicVerifier;

function capture(string $type = 'GRUP'): array {
    $operation='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $payment='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $invoice='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $lot=static function(string $payment,int $line,int $id,string $amount) use ($invoice,$operation,$type):array {
        return ['uuid_payment'=>$payment,'uuid_factura'=>$invoice,'invoice_line_id'=>$line,
            'id_insc'=>$id,'amount'=>$amount,'movement_type'=>'EXTERNAL_ALLOCATION',
            'owner_evidence'=>'owner-'.$line,'owner_source_type'=>$type,
            'fiscal_source_type'=>'INSCRIPCIO','fiscal_source_id'=>$id,
            'line_operation'=>$operation,'link_type'=>'MATERIALISED_AS'];
    };
    $c=['scope_complete'=>true,'source_type'=>$type,'currency'=>'EUR','idpag'=>777,
        'uuid_operation'=>$operation,'required_uuid_payment'=>$payment,
        'commercial_lines'=>[['id_insc'=>103,'net_amount'=>'50.00'],
            ['id_insc'=>102,'net_amount'=>'70.00'],['id_insc'=>101,'net_amount'=>'80.00']],
        'web_inscriptions'=>[
            ['id'=>103,'idpag'=>777,'tipus_insc'=>$type==='GRUP'?'G':'P','a_pagar'=>'50.00','pagament'=>'0.00'],
            ['id'=>102,'idpag'=>777,'tipus_insc'=>$type==='GRUP'?'G':'P','a_pagar'=>'70.00','pagament'=>'30.00'],
            ['id'=>101,'idpag'=>777,'tipus_insc'=>$type==='GRUP'?'G':'P','a_pagar'=>'80.00','pagament'=>'80.00'] ],
        'allocations'=>[['uuid_payment'=>$payment,'uuid_factura'=>$invoice,'amount'=>'110.00',
            'receipt_amount'=>'110.00','global_allocated'=>'110.00',
            'status'=>'CONFIRMED','movement_type'=>'CHARGE']],
        'fund_lots'=>[$lot($payment,11,101,'80.00'),$lot($payment,12,102,'30.00')]];
    return $c;
}
function addSecond(array $source,string $amount='40.00'): array {
    $p='dddddddd-dddd-4ddd-8ddd-dddddddddddd';
    $invoice='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $source['allocations'][]=['uuid_payment'=>$p,'uuid_factura'=>$invoice,'amount'=>$amount,
        'receipt_amount'=>$amount,'global_allocated'=>$amount,'status'=>'CONFIRMED','movement_type'=>'CHARGE'];
    if($amount==='40.00') {
        $source['fund_lots'][]=['uuid_payment'=>$p,'uuid_factura'=>$invoice,'invoice_line_id'=>12,'id_insc'=>102,
            'amount'=>'40.00','movement_type'=>'EXTERNAL_ALLOCATION','owner_evidence'=>'second-payment-verified',
            'owner_source_type'=>$source['source_type'],'fiscal_source_type'=>'INSCRIPCIO',
            'fiscal_source_id'=>102,'line_operation'=>$source['uuid_operation'],'link_type'=>'MATERIALISED_AS'];
        $source['web_inscriptions'][1]['pagament']='70.00';
    } else {
        throw new RuntimeException('Unknown synthetic second payment amount');
    }
    return $source;
}
function verifyExpected(array $capture,string $code,string $status): array {
    $old=hash('sha256',serialize($capture));
    $out=(new LegacySharedEnrollmentEconomicVerifier())->inspect($capture);
    if(($out['code']??null)!==$code || ($out['status']??null)!==$status || $out['uc082_complete']!==false
        || $out['writes_any_database']!==false || $out['financially_verified_globally']!==false
        || $old!==hash('sha256',serialize($capture))) throw new RuntimeException('Unexpected result '.json_encode($out));
    return $out;
}
$tests=[
 'GRUP: 110 split into 80 and 30 in numeric ID order'=>function(){
    $o=verifyExpected(capture(),'UC082_SHARED_EXACT_ORDERED_MATCH','EVIDENCE_CONSISTENT');
    if($o['paid_total']!=='110.00'||array_column($o['enrollments'],'id_insc')!==[101,102,103]
      ||array_column($o['enrollments'],'sif_paid')!==['80.00','30.00','0.00'])throw new RuntimeException('Wrong ordered payment allocation');
 },
 'GRUP: second receipt continues outstanding member'=>function(){
    $o=verifyExpected(addSecond(capture()),'UC082_SHARED_EXACT_ORDERED_MATCH','EVIDENCE_CONSISTENT');
    if($o['paid_total']!=='150.00'||$o['reconciled_payments']!==2
      ||array_column($o['enrollments'],'sif_paid')!==['80.00','70.00','0.00'])throw new RuntimeException('Second receipt lost cumulative balances');
 },
 'PACK: same ordered allocation contract with pack-priced rows'=>fn()=>verifyExpected(capture('PACK'),'UC082_SHARED_EXACT_ORDERED_MATCH','EVIDENCE_CONSISTENT'),
 'incomplete source is never counted as verified'=>function(){ $x=capture();$x['scope_complete']=false;verifyExpected($x,'UC082_SHARED_SCOPE_INCOMPLETE','REVIEW_REQUIRED'); },
 'missing verified fund lot blocks reconciliation'=>function(){ $x=capture();array_pop($x['fund_lots']);verifyExpected($x,'UC082_SHARED_SIF_LEDGER_REVIEW_REQUIRED','REVIEW_REQUIRED'); },
 'confirmed receipt skipping earliest ID is rejected'=>function(){ $x=capture();$x['fund_lots'][0]['id_insc']=103;$x['fund_lots'][0]['fiscal_source_id']=103;$x['fund_lots'][0]['invoice_line_id']=13;$x['fund_lots'][0]['amount']='50.00';$x['fund_lots'][1]['id_insc']=101;$x['fund_lots'][1]['fiscal_source_id']=101;$x['fund_lots'][1]['invoice_line_id']=11;$x['fund_lots'][1]['amount']='60.00';verifyExpected($x,'UC082_SHARED_SIF_ORDERED_ATTRIBUTION_CONFLICT','REVIEW_REQUIRED'); },
 'WEB payment differing from verified funds is flagged'=>function(){ $x=capture();$x['web_inscriptions'][1]['pagament']='29.99';verifyExpected($x,'UC082_SHARED_WEB_PAYMENT_PROJECTION_CONFLICT','REVIEW_REQUIRED'); },
 'changed WEB A_PAGAR cannot replace commercial SIF price'=>function(){ $x=capture();$x['web_inscriptions'][1]['a_pagar']='69.99';verifyExpected($x,'UC082_SHARED_COMMERCIAL_AMOUNT_CONFLICT','REVIEW_REQUIRED'); },
 'foreign IDPAG is rejected'=>function(){ $x=capture();$x['web_inscriptions'][0]['idpag']=778;verifyExpected($x,'UC082_SHARED_WEB_SCOPE_CONFLICT','REVIEW_REQUIRED'); },
 'wrong enrolled source type is rejected'=>function(){ $x=capture();$x['web_inscriptions'][0]['tipus_insc']='N';verifyExpected($x,'UC082_SHARED_WEB_SCOPE_CONFLICT','REVIEW_REQUIRED'); },
 'duplicate enrolled ID cannot enter the trusted scope'=>function(){ $x=capture();$x['web_inscriptions'][0]=$x['web_inscriptions'][2];verifyExpected($x,'UC082_SHARED_WEB_SCOPE_CONFLICT','REVIEW_REQUIRED'); },
 'missing enrollment gives explicit review'=>function(){ $x=capture();array_pop($x['web_inscriptions']);verifyExpected($x,'UC082_SHARED_ENROLLMENTS_INCOMPLETE','REVIEW_REQUIRED'); },
 'floating amount does not enter exact cents'=>function(){ $x=capture();$x['web_inscriptions'][0]['a_pagar']=50.00;verifyExpected($x,'UC082_SHARED_INVALID_EXACT_AMOUNT','REVIEW_REQUIRED'); },
 'unconfirmed SIF charge cannot be reconciled'=>function(){ $x=capture();$x['allocations'][0]['status']='PENDING';verifyExpected($x,'UC082_SHARED_SIF_LEDGER_REVIEW_REQUIRED','REVIEW_REQUIRED'); },
 'wrong fund owner blocks reconciliation'=>function(){ $x=capture();$x['fund_lots'][0]['owner_source_type']='PACK';verifyExpected($x,'UC082_SHARED_SIF_LEDGER_REVIEW_REQUIRED','REVIEW_REQUIRED'); },
 'refund in shared family requires lifecycle review'=>function(){ $x=capture();$x['allocations'][0]['movement_type']='REFUND';verifyExpected($x,'UC082_SHARED_SIF_LEDGER_REVIEW_REQUIRED','REVIEW_REQUIRED'); },
 'unsupported currency cannot silently reconcile'=>function(){ $x=capture();$x['currency']='USD';verifyExpected($x,'UC082_SHARED_SCOPE_INVALID','REVIEW_REQUIRED'); },
 'unpaid WEB null projection can be zero'=>function(){ $x=capture();$x['web_inscriptions'][0]['pagament']=null;verifyExpected($x,'UC082_SHARED_EXACT_ORDERED_MATCH','EVIDENCE_CONSISTENT'); },
];
$pass=$fail=0;
foreach($tests as $name=>$test)try{$test();echo "PASS $name\n";++$pass;}catch(Throwable $e){echo "FAIL $name: {$e->getMessage()}\n";++$fail;}
echo "UC053_UC082_SHARED_ECONOMIC: $pass PASS / $fail FAIL; pure trusted-evidence contract, NO DATABASE or E2E\n";
exit($fail===0&&$pass===count($tests)?0:1);
