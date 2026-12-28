<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetEnrollmentInvoiceQuery.php';
$uuid='12345678-1234-4234-8234-123456789abc';
$row=['uuid_factura'=>$uuid,'num_visible'=>'R-1','tipus_factura'=>'R1','estat_factura'=>'HISTORICAL','is_historical'=>true,'totals'=>['total'=>'-1234.56'],
    'enrollment_documents'=>[
        ['UUID_FACTURA'=>$uuid,'TIPUS'=>'PDF','ESTAT'=>'ARCHIVED','ID'=>17],
        ['UUID_FACTURA'=>$uuid,'TIPUS'=>'XML','ESTAT'=>'READY','ID'=>18],
        ['UUID_FACTURA'=>'other','TIPUS'=>'PDF','ESTAT'=>'READY','ID'=>19],
    ]];
$response=['ok'=>true,'_http_status'=>200,'results'=>[$row],'has_more'=>true,'count'=>1];
$result=IntranetEnrollmentInvoiceQuery::project($response,42,20);
if ($result['documents'][0]['pdf_ids']!==[17] || !$result['documents'][0]['rectificative']
    || $result['documents'][0]['invoice_total']!=='-1234.56' || $result['documents'][0]['pdf_diagnostic']!=='READY'
    || !$result['documents'][0]['historical'] || $result['next_offset']!==21 || $result['offset']!==20)
    throw new RuntimeException('Invalid context projection');
unset($response['results'][0]['is_historical']); // MINIMAL cannot receive PDF IDs even with malformed upstream metadata.
$minimal=IntranetEnrollmentInvoiceQuery::project($response,42,0)['documents'][0];
if ($minimal['pdf_ids']!==[] || $minimal['invoice_total']!==null || $minimal['pdf_diagnostic']!=='LIMITED')
    throw new RuntimeException('Minimal projection acquired PDF');
$response['results']=[]; $response['count']=0;
try { IntranetEnrollmentInvoiceQuery::project($response,42,20); }
catch (RuntimeException $error) { if ($error->getCode()===502) { echo "UC007 contextual projection PASS\n"; exit(0); } throw $error; }
throw new RuntimeException('No-progress page accepted');
