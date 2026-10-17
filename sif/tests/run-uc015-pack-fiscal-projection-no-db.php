<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/PackReturnFiscalProjectionPolicy.php';

use Prisma\Sif\Service\PackReturnFiscalProjectionPolicy as Policy;

$A = '00000000-0000-4000-8000-000000000001';
$B = '00000000-0000-4000-8000-000000000002';
$C = '00000000-0000-4000-8000-000000000003';
$actual = [
    ['UUID_FACTURA'=>$B, 'IMPORT_ASSIGNAT'=>'30.00'],
    ['UUID_FACTURA'=>$C, 'IMPORT_ASSIGNAT'=>'50.00'],
];
$rows = [
    ['uuid_factura'=>$B, 'amount'=>'30.00'],
    ['uuid_factura'=>$C, 'amount'=>'50.00'],
];
$docs = [
    ['uuid_factura'=>$B, 'num_visible'=>'F1/1', 'allocated_amount'=>'30.00',
        'status'=>['invoice'=>'ISSUED','payment'=>'PARTIAL','aeat'=>'PENDING']],
    ['uuid_factura'=>$C, 'num_visible'=>'F1/2', 'allocated_amount'=>'50.00',
        'status'=>['invoice'=>'ISSUED','payment'=>'PAID','aeat'=>'ACCEPTED']],
];
$job = ['ok'=>true, 'uuid_payment'=>$A, 'uuid_factura'=>$B,
    'new_invoice_uuid'=>null, 'invoice_allocations'=>$rows,
    'fiscal_documents'=>$docs, 'fiscal_document_count'=>2, 'fiscal_document_scope'=>'MULTIPLE'];
$count = 0;
function expect(bool $wanted, array $job, array $actual, string $label): void {
    global $count;
    $got = Policy::matches($job, $actual);
    if ($got !== $wanted) throw new RuntimeException("{$label}: wanted ".($wanted?'YES':'NO')." got ".($got?'YES':'NO'));
    ++$count;
}
expect(true, $job, $actual, 'full multi-F1 consistent');
expect(true, ['uuid_factura'=>$B], $actual, 'legacy result without projection');
expect(true, ['uuid_factura'=>$B,'invoice_allocations'=>$rows], $actual, 'intermediate allocation-only result');
expect(true, array_replace($job,['new_invoice_uuid'=>$B]), $actual, 'new F1 anchor');
expect(true, $job, [$actual[1], $actual[0]], 'DB allocation rows reordered');
expect(true, $job, [
    ['UUID_FACTURA'=>$B, 'IMPORT_ASSIGNAT'=>'15.00'],
    ['UUID_FACTURA'=>$B, 'IMPORT_ASSIGNAT'=>'15.00'],
    $actual[1],
], 'historic split allocations reconcile by invoice');
$single = ['uuid_factura'=>$B, 'new_invoice_uuid'=>null,
    'invoice_allocations'=>[['uuid_factura'=>$B,'amount'=>'80.00']],
    'fiscal_documents'=>[array_replace($docs[0],['allocated_amount'=>'80.00'])],
    'fiscal_document_count'=>1, 'fiscal_document_scope'=>'SINGLE'];
expect(true, $single, [['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00']], 'single F1 preissued');
foreach ([
    ['label'=>'wrong amount', 'patch'=>['invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>'30.01'], $rows[1]]]],
    ['label'=>'foreign invoice', 'patch'=>['invoice_allocations'=>[
        $rows[0],['uuid_factura'=>$A,'amount'=>'50.00']]]],
    ['label'=>'missing allocation', 'patch'=>['invoice_allocations'=>[$rows[0]]]],
    ['label'=>'wrong document amount', 'patch'=>['fiscal_documents'=>[
        $docs[0], array_replace($docs[1],['allocated_amount'=>'50.01'])]]],
    ['label'=>'wrong document invoice', 'patch'=>['fiscal_documents'=>[
        $docs[0], array_replace($docs[1],['uuid_factura'=>$A])]]],
    ['label'=>'missing fiscal document', 'patch'=>['fiscal_documents'=>[$docs[0]]]],
    ['label'=>'duplicate fiscal document', 'patch'=>['fiscal_documents'=>[$docs[0],$docs[0]]]],
    ['label'=>'wrong document count', 'patch'=>['fiscal_document_count'=>1]],
    ['label'=>'wrong fiscal scope', 'patch'=>['fiscal_document_scope'=>'SINGLE']],
    ['label'=>'wrong new-invoice anchor', 'patch'=>['new_invoice_uuid'=>$C]],
    ['label'=>'wrong existing anchor', 'patch'=>['uuid_factura'=>$C]],
    ['label'=>'array type amount', 'patch'=>['invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>['30.00']],$rows[1]]]],
    ['label'=>'float amount', 'patch'=>['invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>30.0],$rows[1]]]],
    ['label'=>'overprecision', 'patch'=>['invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>'30.001'],$rows[1]]]],
    ['label'=>'unsigned fiscal invoice', 'patch'=>['fiscal_documents'=>[
        array_replace($docs[0], ['status'=>['invoice'=>'RECTIFIED','payment'=>'PARTIAL','aeat'=>'PENDING']]), $docs[1]]]],
    ['label'=>'empty fiscal number', 'patch'=>['fiscal_documents'=>[
        array_replace($docs[0], ['num_visible'=>'']), $docs[1]]]],
    ['label'=>'invalid document status', 'patch'=>['fiscal_documents'=>[
        array_replace($docs[0], ['status'=>['invoice'=>'ISSUED','payment'=>null,'aeat'=>'PENDING']]), $docs[1]]]],
    ['label'=>'wrong fiscal documents type', 'patch'=>['fiscal_documents'=>'X']],
    ['label'=>'missing allocation list', 'patch'=>['invoice_allocations'=>null]],
    ['label'=>'unexpected extra fiscal rows', 'patch'=>['fiscal_documents'=>[$docs[0],$docs[1],$docs[1]]]],
    ['label'=>'null fiscal count', 'patch'=>['fiscal_document_count'=>null]],
    ['label'=>'wrong anchor type', 'patch'=>['uuid_factura'=>['x']]],
] as $case) {
    expect(false, array_replace($job,$case['patch']), $actual, $case['label']);
}
expect(false, array_diff_key($job, ['fiscal_document_scope'=>true]), $actual, 'partial document metadata');
expect(false, array_diff_key($job, ['fiscal_document_count'=>true]), $actual, 'missing fiscal count');
expect(false, array_diff_key($job, ['invoice_allocations'=>true]), $actual, 'missing allocation evidence');
expect(false, $job, [], 'no real allocations');
expect(false, $job, [array_replace($actual[0],['IMPORT_ASSIGNAT'=>'29.99']),$actual[1]], 'actual DB underallocation');
expect(false, $job, [array_replace($actual[0],['UUID_FACTURA'=>$A]),$actual[1]], 'actual DB foreign invoice');
expect(false, $job, [array_replace($actual[0],['IMPORT_ASSIGNAT'=>'30.001']),$actual[1]], 'DB precision failure');
expect(false, $job, [array_diff_key($actual[0],['UUID_FACTURA'=>true]),$actual[1]], 'DB foreign key missing');
expect(false, array_replace($job,['new_invoice_uuid'=>['x']]), $actual, 'new UUID invalid type');
expect(false, array_replace($job,['invoice_allocations'=>[$rows[0],$rows[0],$rows[1]]]), $actual, 'worker repeated allocation');
echo "UC015 PACK terminal fiscal projection: {$count}/{$count} PASS\n";
