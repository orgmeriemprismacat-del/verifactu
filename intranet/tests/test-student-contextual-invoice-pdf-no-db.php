<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__).'/app/IntranetEnrollmentEconomicHistory.php';
require_once dirname(__DIR__).'/app/Uc007InvoiceEntryPageTag.php';
$source=static fn(int $id):array=>['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$id];
$invoice=static fn(string $uuid,int $id,array $docs):array=>[
    'ok'=>true,'invoice'=>['uuid_factura'=>$uuid,'num_visible'=>'TEST','estat_factura'=>'ISSUED',
        'is_rectificative'=>false,'is_rectified_original'=>false,'is_historical'=>false],
    'lines'=>[$source($id)],'relations'=>[$source($id)],'resolved_relations'=>[],'documents'=>$docs,
];
$pdf=['ID'=>11,'TIPUS'=>'PDF','ESTAT'=>'READY'];
$response=['ok'=>true,'read_only'=>true,'projection'=>'FULL',
    'person'=>['anchor_enrollment_id'=>42,'enrollment_ids'=>[42,43]],
    'enrollments'=>[['ID'=>42,'DNI'=>'TEST']],
    'invoices'=>[
        $invoice('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',42,[
            $pdf,$pdf,['ID'=>12,'TIPUS'=>'XML','ESTAT'=>'READY'],
            ['ID'=>13,'TIPUS'=>'PDF','ESTAT'=>'PENDING'],['ID'=>14,'TIPUS'=>[],'ESTAT'=>'READY'],
            ['ID'=>2147483648,'TIPUS'=>'PDF','ESTAT'=>'READY'],
            ['ID'=>15,'TIPUS'=>'PDF','ESTAT'=>'READY','UUID_FACTURA'=>'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb']]),
        $invoice('bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',43,[['ID'=>99,'TIPUS'=>'PDF','ESTAT'=>'READY']]),
    ],
    'fund_movements'=>[],'payments'=>[],'payment_allocations'=>[],'invoice_outstanding'=>[],
    'pending_review'=>['payment_actions'=>[],'reconciliation_items'=>[]]];
$result=IntranetEnrollmentEconomicHistory::project($response,42,'TEST');
if (count($result['documents'])!==1 || $result['documents'][0]['pdf_ids']!==[11])
    throw new RuntimeException('Unexpected contextual PDF scope');
$partial=$response;
unset($partial['fund_movements'],$partial['payment_allocations'],$partial['pending_review']);
$documents=IntranetEnrollmentEconomicHistory::project($partial,42,'TEST',true);
if ($documents['coverage']!=='SELECTED_DOCUMENTS'||$documents['documents'][0]['pdf_ids']!==[11]
    ||$documents['documents'][0]['pending']!==null||$documents['payments']!==[]||$documents['movements']!==[])
    throw new RuntimeException('Unexpected invoice-only projection');
try {
    IntranetEnrollmentEconomicHistory::project($partial,42,'TEST');
    throw new LogicException('Incomplete full history accepted');
} catch (UnexpectedValueException) {}
if (Uc007InvoiceEntryPageTag::pageReady() || Uc007InvoiceEntryPageTag::documentReady())
    throw new RuntimeException('Test must not run with an approved release channel');
echo "CONTEXTUAL_INVOICE_PDF: exact linked document, PDF-only metadata, absent channel stays closed PASS\n";
