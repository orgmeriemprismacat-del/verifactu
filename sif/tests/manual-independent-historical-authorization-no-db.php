<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/ManualInvoiceDraftPreview.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentHistoricalAuthorization as Authorization;
use Prisma\Sif\Service\ManualIndependentHistoricalTpvService as Historical;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

function expect(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function rejects(callable $fn,string $label):void {try{$fn();}catch(SifException|InvalidArgumentException){return;}throw new RuntimeException($label);}
$p=['ds_order'=>'000012345678','recipient_nif'=>'12345678Z','operation_reference'=>'HIST-TEST',
    'amount'=>'100.00','movement_date'=>'2025-01-01 10:00:00','merchant_code'=>'123456789','terminal'=>'001',
    'bank_reference'=>'BANK-TEST','bank_hash'=>str_repeat('b',64),'commercial_hash'=>str_repeat('c',64),
    'verified_at'=>'2025-01-02 10:00:00','bank_settled'=>true,'commercial_confirmed'=>true,
    'no_original_document'=>true,'service_completed'=>true,'service_date'=>'2025-01-01'];
Authorization::validate($p);
expect(Authorization::orderKey('000012345678')===Authorization::orderKey('12345678'),'numeric aliases share authorization');
expect(Authorization::orderKey('1234aB')===Authorization::orderKey('1234AB'),'case aliases share authorization');
expect(in_array('12345678',Authorization::aliases($p['ds_order']),true),'legacy unpadded order included');
expect(in_array('000012345678',Authorization::aliases($p['ds_order']),true),'original order included');
foreach([['no_original_document'=>false],['commercial_confirmed'=>false],['bank_settled'=>false],['amount'=>'0.00'],
    ['amount'=>'0100.00'],['invoice_uuid'=>'123'],['service_completed'=>false],['service_date'=>'2025-02-31'],
    ['bank_hash'=>'test'],['operation_reference'=>'<bad>'],['verified_at'=>'2024-12-31 00:00:00']] as $change)
    rejects(fn()=>Authorization::validate(array_replace($p,$change)),json_encode($change));
Authorization::validate(array_replace($p,['service_completed'=>false,'service_date'=>'']));
$row=['PROOF_JSON'=>json_encode($p,JSON_THROW_ON_ERROR),'PROOF_SHA256'=>(new PayloadIdempotencyValidator())->calculateHash($p),
    'DS_ORDER'=>$p['ds_order'],'ORDER_KEY'=>Authorization::orderKey($p['ds_order']),'BANK_REFERENCE'=>$p['bank_reference'],'COMMERCIAL_EVIDENCE_SHA256'=>$p['commercial_hash']];
expect(Authorization::proof($row)===$p,'immutable proof roundtrip');
rejects(fn()=>Authorization::proof(array_replace($row,['PROOF_SHA256'=>str_repeat('0',64)])),'tampered proof');
rejects(fn()=>Historical::validate($p),'old historical path requires original UUID');
$receipt=Historical::receiptPayload($p);
expect($receipt['source_channel']==='RECONCILIATION'&&$receipt['method']==='REDSYS'&&$receipt['ds_order']===$p['ds_order']&&$receipt['movement_date']===$p['movement_date'],'canonical source and original receipt');
$draft=['billing'=>['name'=>'Test','nif'=>'12345678Z','address'=>'Test 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','id_type'=>'NIF','id_country'=>''],
    'contact'=>['name'=>'Test','surname'=>'Test','email'=>'test@example.invalid'],'entity_id'=>1,
    'operation'=>['kind'=>'INDEPENDENT','reference'=>$p['operation_reference'],'date'=>$p['service_date'],'completed'=>true],
    'lines'=>[['concept'=>'Test','detail'=>'','quantity'=>'1.00','unit_price'=>'100.00','tax'=>'EXEMPT_E1']],
    'receipt'=>['mode'=>'TPV_HISTORICAL','bank'=>'','reference'=>$p['ds_order'],'date'=>'','amount'=>'','notes'=>''],
    'send_preference'=>'GESTIO'];
$preview=ManualInvoiceDraftPreview::build(['action'=>'PREVIEW','draft'=>$draft]);
expect($preview['receipt']['reference']===$p['ds_order']&&$preview['totals']['total']===$p['amount']&&!$preview['can_issue_invoice']&&!$preview['money_registered'],'local preview preserves order and never registers money');
foreach(['bank'=>'BBVA','reference'=>'invalid','date'=>'2025-01-01','amount'=>'100.00','notes'=>'test'] as $key=>$value){
    $bad=$draft;$bad['receipt'][$key]=$value;rejects(fn()=>ManualInvoiceDraftPreview::build(['action'=>'PREVIEW','draft'=>$bad]),'reject client payment data '.$key);
}
echo "Independent historical TPV authorization and local preview: PASS\n";
