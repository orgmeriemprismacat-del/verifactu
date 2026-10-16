<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/PackReturnReceiptStatusPolicy.php';

use Prisma\Sif\Service\PackReturnReceiptStatusPolicy as Policy;

$A = '00000000-0000-4000-8000-000000000001';
$B = '00000000-0000-4000-8000-000000000002';
$C = '00000000-0000-4000-8000-000000000003';
$intent = ['IDPAG' => 950, 'SOURCE_ID' => '17', 'SOURCE_TYPE' => 'PACK',
    'EXPECTED_AMOUNT' => '80.00', 'CURRENCY' => 'EUR', 'TERMINAL' => '1', 'STATUS' => 'PENDING'];
$notification = ['STATUS' => 'VALIDATED', 'SIGNATURE_VALID' => 1, 'IDPAG' => 950,
    'IMPORT' => '80.00', 'CURRENCY_CODE' => 'EUR', 'TERMINAL' => '1'];
$job = ['STATUS' => 'PROCESSED', 'UUID_PAYMENT' => $A, 'UUID_FACTURA' => $B];
$charge = [['UUID_PAYMENT' => $A, 'IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED']];
$allocation = [
    ['UUID_FACTURA' => $B, 'IMPORT_ASSIGNAT' => '30.00', 'ESTAT_FACTURA' => 'ISSUED'],
    ['UUID_FACTURA' => $C, 'IMPORT_ASSIGNAT' => '50.00', 'ESTAT_FACTURA' => 'ISSUED'],
];
$funds = [
    ['UUID_FACTURA'=>$B,'IMPORT'=>'30.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>701,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'701'],
    ['UUID_FACTURA'=>$C,'IMPORT'=>'50.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>702,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'702'],
];
$count = 0;
function checkStatus(string $expected, array $intent, ?array $notification, ?array $job,
    array $charges = [], array $allocations = [], ?array $fundRows = null): void
{
    global $count, $funds;
    $got = Policy::classify($intent, $notification, $job, $charges, $allocations, $fundRows ?? $funds);
    if ($got['status'] !== $expected) {
        throw new RuntimeException("Expected {$expected} got {$got['status']} for case " . ($count + 1));
    }
    if ($expected !== 'CONFIRMED' && ($got['uuid_payment'] !== null || $got['invoice_count'] !== 0)) {
        throw new RuntimeException('Unverified fiscal identifiers leaked');
    }
    ++$count;
}
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation);
$yes = Policy::classify($intent, $notification, $job, $charge, $allocation, $funds);
if ($yes['invoice_count'] !== 2 || $yes['uuid_payment'] !== $A) throw new RuntimeException('Multi invoice coverage');
++$count;
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>'ISSUED']],
    [['UUID_FACTURA'=>$B,'IMPORT'=>'80.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>701,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'701']]);
checkStatus('PENDING', $intent, null, null);
checkStatus('PROCESSING', $intent, $notification, null);
foreach (['QUEUED', 'RETRY', 'PROCESSING'] as $state) {
    checkStatus('PROCESSING', $intent, $notification, array_replace($job, ['STATUS' => $state]));
}
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['STATUS' => 'INCIDENT']));
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'REVIEW']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'CANCELLED']), $notification, $job, $charge, $allocation);
checkStatus('CANCELLED', array_replace($intent, ['STATUS' => 'CANCELLED']), null, null);
checkStatus('REJECTED', $intent, array_replace($notification, ['STATUS' => 'ERROR']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'REVIEW']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['SIGNATURE_VALID' => 0]), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['IDPAG' => 951]), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['IMPORT' => '79.99']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['CURRENCY_CODE' => 'USD']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['TERMINAL' => '2']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, [$charge[0], $charge[0]], $allocation);
checkStatus('REVIEW', $intent, $notification, $job, $charge, []);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'79.99','ESTAT_FACTURA'=>'ISSUED']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.01','ESTAT_FACTURA'=>'ISSUED']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.001','ESTAT_FACTURA'=>'ISSUED']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>'RECTIFIED']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>null]]);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_PAYMENT'=>$C]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_FACTURA'=>$A]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_PAYMENT'=>'bad']), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['STATUS'=>'WTF']), $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SOURCE_TYPE'=>'CURS']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['CURRENCY'=>'USD']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['EXPECTED_AMOUNT'=>'80.001']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT'=>'2001-01-01 00:00:00']), null, null);
checkStatus('REVIEW', array_replace($intent, ['SOURCE_ID'=>'not-a-pack']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['IDPAG'=>0]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, []);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [$funds[0]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['IMPORT'=>'30.01']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['SOURCE_ID'=>'999']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['CURRENCY'=>'USD']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['UUID_FACTURA'=>$A]), $funds[1]]);
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation, [$funds[1], $funds[0]]);
echo "UC015 PACK return SIF pure: {$count}/{$count} PASS\n";
