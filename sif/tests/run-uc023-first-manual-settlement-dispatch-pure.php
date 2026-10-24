<?php
declare(strict_types=1);

// Pure SIF commercial/fiscal mapping checks. NO PDO, MySQL, HTTP, DDL,
// invoice service, human-bank reviewer, payment transaction or AEAT.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023FirstManualSettlementDispatcher;

$uuid='11111111-1111-4111-8111-111111111111';
$fiscal=[
  'origin'=>'SIF_FROZEN_APPROVED',
  'approval_source'=>'SIF_VERIFIED_INTRANET_FISCAL',
  'uuid_operation'=>$uuid,
  'inscription_id'=>17,'idpag'=>90,'receipt_amount'=>'40.00',
  'billing'=>['nif'=>'B00000000'],
];
$operation=[
  'UUID_OPERATION'=>$uuid,
  'SOURCE_TYPE'=>'CURS_PAYMENT',
  'SOURCE_ID'=>'ID_INSC:17|IDPAG:90|PAID_BEFORE:0',
  'CURRENCY'=>'EUR',
  'NET_AMOUNT'=>'40.00',
  'PRICE_SNAPSHOT_JSON'=>json_encode([
    'source'=>'legacy_pending_balance',
    'contract_gross'=>'40.00','contract_discount'=>'0.00',
    'contract_total'=>'40.00','paid_before'=>'0.00',
    'requested_amount'=>'40.00','discount_components'=>[]
  ], JSON_THROW_ON_ERROR),
  'TAX_SNAPSHOT_JSON'=>json_encode([
    'fiscal_timing'=>'ON_RECEIPT',
    'fiscal_classification'=>'ADVANCE',
    'iva_regim'=>'EXEMPT','exemption_reason'=>'E1',
    'legal_basis'=>'LIVA_20_UNO_9'
  ],JSON_THROW_ON_ERROR),
];
$real=Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation(
    $operation,$fiscal,17,90,'40.00'
);
if (($real['contract_total']??null)!=='40.00'
    ||($real['paid_before']??null)!=='0.00'
    ||($real['fiscal_classification']??null)!=='ADVANCE'
    ||($real['billing_nif']??null)!=='B00000000'
    ||($real['uuid_operation']??null)!==$uuid) {
    throw new RuntimeException('SIF commercial settlement did not preserve frozen values');
}
$bad=[
 [array_replace($operation,['CURRENCY'=>'USD']),$fiscal],
 [array_replace($operation,['SOURCE_TYPE'=>'CURS']),$fiscal],
 [array_replace($operation,['PRICE_SNAPSHOT_JSON'=>'{}']),$fiscal],
 [array_replace($operation,['TAX_SNAPSHOT_JSON'=>'{}']),$fiscal],
 [array_replace($operation,['TAX_SNAPSHOT_JSON'=>'invalid']),$fiscal],
 [array_replace($operation,['TAX_SNAPSHOT_JSON'=>json_encode([
   'fiscal_timing'=>'ON_RECEIPT','fiscal_classification'=>'GUESS',
   'iva_regim'=>'EXEMPT','exemption_reason'=>'E1','legal_basis'=>'LIVA_20_UNO_9'
 ])]),$fiscal],
 [array_replace($operation,['PRICE_SNAPSHOT_JSON'=>json_encode([
   'source'=>'legacy_pending_balance','contract_gross'=>'100.00',
   'contract_discount'=>'60.00','contract_total'=>'40.00',
   'paid_before'=>'0.00','requested_amount'=>'40.00'
 ])]),$fiscal],
 [$operation,array_replace($fiscal,['receipt_amount'=>'40.01'])],
 [$operation,array_replace($fiscal,['idpag'=>91])],
 [$operation,array_replace($fiscal,['billing'=>['nif'=>'']])],
];
$count=0;
foreach($bad as [$op,$snap]) {
    try {
        Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation(
            $op,$snap,17,90,'40.00'
        );
        throw new RuntimeException('Unsupported first-F1 source was accepted');
    } catch (\Prisma\Sif\Exception\SifException $expected) {
        ++$count;
    }
}
echo "UC023 first-F1 source mapping: one valid, {$count} unsafe rejected (NO DB)\n";
