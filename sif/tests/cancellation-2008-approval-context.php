<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\EnrollmentCancellationApprovalContext;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;

function check(bool $valid):void {if (!$valid) throw new RuntimeException('Cancellation context contract failed');}

$a=['enrollment_id'=>5,'invoices'=>[['uuid_factura'=>'original','total'=>'90.00'],['uuid_factura'=>'rectifying','total'=>'-20.00']]];
$b=['invoices'=>[['total'=>'90.00','uuid_factura'=>'original'],['total'=>'-20.00','uuid_factura'=>'rectifying']],'enrollment_id'=>5];
check(EnrollmentCancellationPreviewService::sameSnapshot($a,$b));
check(!EnrollmentCancellationPreviewService::sameSnapshot($a,['enrollment_id'=>'5']+$b));
check(!EnrollmentCancellationPreviewService::sameSnapshot($a,['invoices'=>array_reverse($b['invoices'])]+$b));
check(!EnrollmentCancellationPreviewService::sameSnapshot($a,['invoices'=>[['uuid_factura'=>'original','total'=>90],$b['invoices'][1]]]+$b));

$request='CANCEL-'.str_repeat('a',32);
$draft=['source'=>['enrollment_id'=>5,'idpag'=>12,'state'=>'1','price_cents'=>12000,'payment_cents'=>9000],
    'input_hash'=>str_repeat('a',64),'source_hash'=>str_repeat('b',64),
    'intent'=>['choice'=>'REFUND_PARTIAL','paid'=>9000,'refund'=>2000,'keep'=>7000,'hold'=>0,'reason'=>'Baixa',
        'skip'=>false,'notices'=>['tutor_hash'=>null],'notes'=>'PRIVATE-NOTES','mail'=>['student'=>'PRIVATE-MAIL']]];
$docs=['invoices'=>[['uuid_factura'=>'original','total'=>'120.00','net_paid'=>'90.00','customer'=>'PRIVATE-NAME',
    'rectifications'=>[['UUID_FACTURA_RECTIFICADA'=>'original','UUID_FACTURA_RECTIFICATIVA'=>'rectifying',
        'MODE_RECTIFICACIO'=>'DIFERENCIES','note'=>'PRIVATE-FISCAL']]]]];
$scopes=['lot-b'=>['lot_uuid'=>'lot-b','remaining_cents'=>4000,'verified'=>true,'secret'=>'PRIVATE-RECEIPT'],
    'lot-a'=>['lot_uuid'=>'lot-a','remaining_cents'=>5000,'owner_key'=>str_repeat('d',64)]];
$packet=EnrollmentCancellationApprovalContext::packet($request,'qa',5,$draft,$docs,str_repeat('c',64),$scopes,['lot-z','lot-y']);
check($packet['status']==='INDEPENDENT_APPROVAL_REQUIRED');
check(count($packet['context'])===10 && $packet['context']['idpag']===12);
check($packet['draft_decision']['refund']===2000 && $packet['draft_decision']['keep']===7000
    && $packet['draft_decision']['snapshot_hash']===str_repeat('c',64));
check(array_keys($packet['candidate_receipt_scopes'])===['lot-a','lot-b'] && $packet['unresolved_lots']===['lot-y','lot-z']);
check(!array_key_exists('verified',$packet['candidate_receipt_scopes']['lot-b']));
foreach (['approved','grants','parts','signature'] as $field) check(!array_key_exists($field,$packet));
check(!str_contains(json_encode($packet,JSON_THROW_ON_ERROR),'PRIVATE-'));
check($packet['requires_no_funds_attestation']===false);
$draft['source']['payment_cents']=0;
$draft['intent']=array_replace($draft['intent'],['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0]);
$zero=EnrollmentCancellationApprovalContext::packet($request,'qa',5,$draft,$docs,str_repeat('e',64),[],[]);
check($zero['requires_no_funds_attestation']===true && $zero['candidate_receipt_scopes']===[] && !isset($zero['no_funds']));
echo "OK cancellation context projection, snapshot ordering and independent approval boundary\n";
