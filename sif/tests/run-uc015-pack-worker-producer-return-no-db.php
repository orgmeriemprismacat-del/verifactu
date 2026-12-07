<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/SharedReceiptFiscalDocuments.php';
require dirname(__DIR__) . '/src/Service/PackReturnFiscalProjectionPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFiscalDocuments as Writer;
use Prisma\Sif\Service\PackReturnFiscalProjectionPolicy as Reader;

$A = '00000000-0000-4000-8000-000000000001';
$B = '00000000-0000-4000-8000-000000000002';
$C = '00000000-0000-4000-8000-000000000003';
$rows = [
    ['uuid_factura'=>$B, 'NUM_VISIBLE'=>'F1/101', 'ESTAT_FACTURA'=>'ISSUED',
        'ESTAT_COBRAMENT'=>'PARTIAL', 'ESTAT_AEAT'=>'PENDING'],
    ['uuid_factura'=>$C, 'NUM_VISIBLE'=>'F1/102', 'ESTAT_FACTURA'=>'ISSUED',
        'ESTAT_COBRAMENT'=>'PAID', 'ESTAT_AEAT'=>'ACCEPTED'],
];
$ledger = [
    ['UUID_FACTURA'=>$B, 'IMPORT_ASSIGNAT'=>'30.00', 'FISCAL_NUM_VISIBLE'=>'F1/101'],
    ['UUID_FACTURA'=>$C, 'IMPORT_ASSIGNAT'=>'50.00', 'FISCAL_NUM_VISIBLE'=>'F1/102'],
];
$settled = ['ok'=>true, 'uuid_payment'=>$A, 'new_invoice_uuid'=>null,
    'invoice_allocations'=>[
        ['uuid_factura'=>$B, 'amount'=>'30.00'],
        ['uuid_factura'=>$C, 'amount'=>'50.00'],
    ],
];
$checks = 0;
function yes(bool $test, string $case): void
{
    global $checks;
    if (!$test) throw new RuntimeException('UC015 PROJECTION FAILURE: ' . $case);
    ++$checks;
}
function refused(callable $fn, string $case): void
{
    global $checks;
    try { $fn(); }
    catch (SifException) { ++$checks; return; }
    throw new RuntimeException('UC015 PRODUCER ACCEPTED INVALID: ' . $case);
}
$multi = Writer::project($settled, '80.00', $rows);
yes($multi['status']==='PROCESSED', 'worker terminal status');
yes($multi['fiscal_document_count']===2 && $multi['fiscal_document_scope']==='MULTIPLE', 'multi F1');
yes($multi['num_visible']==='F1/101' && $multi['uuid_factura']===$B, 'existing F1 anchor');
yes(!isset($multi['fiscal_status']), 'multi F1 has no misleading single fiscal status');
yes(Reader::matches($multi, $ledger), 'real writer to reader, two existing invoices');
yes(Reader::matches($multi, [$ledger[1], $ledger[0]]), 'ledger query order irrelevant');
$created = Writer::project(array_replace($settled,['new_invoice_uuid'=>$C]), '80.00', $rows);
yes($created['uuid_factura']===$C && $created['num_visible']==='F1/102', 'new F1 anchor priority');
yes(Reader::matches($created, $ledger), 'real writer to reader with new F1 anchor');
$single = Writer::project(array_replace($settled, [
    'invoice_allocations'=>[['uuid_factura'=>$B, 'amount'=>'80.00']],
    'new_invoice_uuid'=>$B,
]), '80.00', [$rows[0]]);
$singleLedger = [['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','FISCAL_NUM_VISIBLE'=>'F1/101']];
yes($single['fiscal_document_scope']==='SINGLE', 'single F1 scope');
yes($single['fiscal_status']===$single['fiscal_documents'][0]['status'], 'single F1 identical status snapshot');
yes(Reader::matches($single, $singleLedger), 'real writer to reader one F1');
yes(!Reader::matches(array_replace($multi,['status'=>'INCIDENT']), $ledger), 'fake queue termination');
yes(!Reader::matches(array_replace($multi,['num_visible'=>'F1/102']), $ledger), 'wrong scalar anchor despite valid F1 list');
yes(!Reader::matches(array_replace($multi,['fiscal_status'=>$rows[0]]), $ledger), 'multi F1 rejects scalar fiscal status');
yes(!Reader::matches(array_replace($single,['fiscal_status'=>['invoice'=>'ISSUED','payment'=>'PARTIAL','aeat'=>'ACCEPTED']]),$singleLedger), 'single worker status must match its own F1');
yes(!Reader::matches($created, [array_replace($ledger[0], ['FISCAL_NUM_VISIBLE'=>'F1/FOREIGN']),$ledger[1]]), 'immutable SIF visible number');
yes(Reader::matches($single, [array_replace($singleLedger[0], ['CURRENT_PAYMENT_STATUS'=>'PAID', 'CURRENT_AEAT_STATUS'=>'ACCEPTED'])]), 'later payment or AEAT progress not frozen forever');
refused(static fn()=>Writer::project($settled,'79.99',$rows),'underallocated receipt');
refused(static fn()=>Writer::project($settled,'80.00',[$rows[0]]),'missing issued invoice');
refused(static fn()=>Writer::project($settled,'80.00',[$rows[0],$rows[0]]),'duplicated fiscal row');
refused(static fn()=>Writer::project(array_replace($settled,['new_invoice_uuid'=>$A]),'80.00',$rows),'unallocated new invoice');
refused(static fn()=>Writer::project($settled,'80.00',[array_replace($rows[0],['ESTAT_FACTURA'=>'RECTIFIED']),$rows[1]]),'not issued F1');
refused(static fn()=>Writer::project(array_replace($settled,['invoice_allocations'=>[
    ['uuid_factura'=>$B,'amount'=>'30.001'],['uuid_factura'=>$C,'amount'=>'49.999']
]]),'80.00',$rows),'overprecision rejected without floating point rounding');
echo "UC015 PACK real writer to return (pure): {$checks}/{$checks} PASS\n";
