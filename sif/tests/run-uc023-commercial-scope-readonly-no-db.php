<?php
declare(strict_types=1);

// Pure UC-002/023 SIF scope policy tests; no PDO, DDL, invoice, CHARGE or HTTP.
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023CommercialScopeReadModel;

$uuid='11111111-1111-4111-8111-111111111111';
$invoice='22222222-2222-4222-8222-222222222222';
$op=[
 'UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'CURS_PAYMENT',
 'SOURCE_ID'=>'ID_INSC:17|IDPAG:90|PAID_BEFORE:0','CURRENCY'=>'EUR',
 'NET_AMOUNT'=>'40.00','UUID_FACTURA'=>null,
 'PRICE_SNAPSHOT_JSON'=>json_encode([
   'source'=>'legacy_pending_balance','contract_total'=>'100.00',
   'paid_before'=>'0.00','requested_amount'=>'40.00'
 ],JSON_THROW_ON_ERROR),
];
$other=[array_intersect_key($op, array_flip(['UUID_OPERATION','SOURCE_TYPE','SOURCE_ID','UUID_FACTURA','CURRENCY']))];
$policy=Uc023CommercialScopeReadModel::class;
$first=$policy::validateSnapshot($op,'40.00',17,90,[],[],$other);
if ($first['invoice_already_issued'] !== false
 || $first['uuid_factura'] !== null
 || $first['requires_locked_revalidation'] !== true
 || $first['billing_snapshot_confirmed'] !== false
 || $first['payment_authorized'] !== false
 || $first['invoice_issuance_authorized'] !== false) {
    throw new RuntimeException('UC023 first-F1 observation must not authorize issuance');
}
$cover=[['UUID_FACTURA'=>$invoice,'COVERED_AMOUNT'=>'40.00','BILLING_NIF_CIF'=>'B00000000']];
$relation=[['UUID_FACTURA'=>$invoice,'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED',
 'TOTAL'=>'40.00','BILLING_NIF_CIF'=>'B00000000','RECTIFICATIONS'=>0]];
$existing=$policy::validateSnapshot($op,'40.00',17,90,$cover,$relation,$other);
if ($existing['invoice_already_issued'] !== true || $existing['uuid_factura'] !== $invoice
 || $existing['payment_authorized'] !== false) {
    throw new RuntimeException('UC023 existing-F1 candidate mismatch');
}
$reject=0;
$bad=[
 [$op,'41.00',17,90,[],[],$other],
 [$op,'40.00',18,90,[],[],$other],
 [$op,'40.00',17,90,$cover,[],$other],
 [$op,'40.00',17,90,[],$relation,$other],
 [$op,'40.00',17,90,[$cover[0],$cover[0]],$relation,$other],
 [$op,'40.00',17,90,$cover,[array_replace($relation[0],['ESTAT_FACTURA'=>'RECTIFIED'])],$other],
 [$op,'40.00',17,90,$cover,[array_replace($relation[0],['RECTIFICATIONS'=>1])],$other],
 [$op,'40.00',17,90,$cover,[array_replace($relation[0],['BILLING_NIF_CIF'=>'OTHER'])],$other],
 [$op,'40.00',17,90,$cover,$relation,[]],
 [$op,'40.00',17,90,[],[],[array_replace($other[0],['UUID_FACTURA'=>$invoice])]],
 [$op,'40.00',17,90,[],[],[array_replace($other[0],['CURRENCY'=>'USD'])]],
 [$op,'40.00',17,90,[],[],[array_replace($other[0],['SOURCE_ID'=>'ID_INSC:18|IDPAG:90|PAID_BEFORE:0'])]],
];
foreach ($bad as $case) {
    try {
        $policy::validateSnapshot(...$case);
        throw new RuntimeException('Unsafe UC023 commercial/fiscal scope accepted');
    } catch (\Prisma\Sif\Exception\SifException $expected) {
        ++$reject;
    }
}
if ($reject !== count($bad)) throw new RuntimeException('UC023 scope negatives incomplete');
echo 'UC023 frozen commercial observation pure: 2 positive, '.$reject.
     ' negative expected rejections PASS (no DB/HTTP; NOT E2E)',PHP_EOL;
