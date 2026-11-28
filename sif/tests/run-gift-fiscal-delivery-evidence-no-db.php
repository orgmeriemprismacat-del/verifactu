<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GiftFiscalDeliveryEvidenceReader as Reader;

function expectedConflict(callable $run, string $label): void {
    try { $run(); }
    catch (SifException $error) {
        if ($error->getCode() !== 409) throw $error;
        echo "PASS: $label\n";
        return;
    }
    throw new RuntimeException("Expected conflict: $label");
}
$billing = [
    'name'=>'Fiscal de prova','nif'=>'TEST123','address'=>'Carrer de prova 1',
    'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES',
    'email'=>'fiscal@example.invalid',
];
Reader::assertBilling($billing, array_reverse($billing, true));
echo "PASS: same confirmed billing despite JSON order\n";
foreach (array_keys($billing) as $field) {
    $changed = $billing;
    $changed[$field] .= 'X';
    expectedConflict(fn()=>Reader::assertBilling($billing,$changed), "modified $field");
}
$changed = $billing;
unset($changed['email']);
expectedConflict(fn()=>Reader::assertBilling($billing,$changed),'missing fiscal email');
expectedConflict(fn()=>Reader::assertBilling($billing,$billing+['id_type'=>'04']),'identification type changed');
$invoice = '11111111-1111-4111-8111-111111111111';
$row = ['UUID_FACTURA'=>$invoice,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'120.00'];
Reader::assertAllocations([$row], $invoice, 12000);
Reader::assertAllocations([array_replace($row,['IMPORT_ASSIGNAT'=>'30.00']),array_replace($row,['IMPORT_ASSIGNAT'=>'90.00'])], $invoice, 12000);
echo "PASS: exact CHARGE allocation, including split lines\n";
expectedConflict(fn()=>Reader::assertAllocations([], $invoice,12000),'missing allocation');
expectedConflict(fn()=>Reader::assertAllocations([$row,$row], $invoice,12000),'duplicate full allocation');
expectedConflict(fn()=>Reader::assertAllocations([array_replace($row,['UUID_FACTURA'=>'foreign'])],$invoice,12000),'foreign invoice');
expectedConflict(fn()=>Reader::assertAllocations([array_replace($row,['TIPUS_ASSIGNACIO'=>'CREDIT'])],$invoice,12000),'foreign allocation type');
expectedConflict(fn()=>Reader::assertAllocations([array_replace($row,['IMPORT_ASSIGNAT'=>'119.99'])],$invoice,12000),'underpayment');
expectedConflict(fn()=>Reader::assertAllocations([array_replace($row,['IMPORT_ASSIGNAT'=>'120.01'])],$invoice,12000),'overpayment');
expectedConflict(fn()=>Reader::assertAllocations([array_replace($row,['IMPORT_ASSIGNAT'=>120.0])],$invoice,12000),'float amount');
