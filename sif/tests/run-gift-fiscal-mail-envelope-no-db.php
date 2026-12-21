<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\GiftCheckoutFiscalEvidence;
use Prisma\Sif\Service\GiftFiscalDeliveryPlanner;
use Prisma\Sif\Service\GiftFiscalDeliveryProducer;
use Prisma\Sif\Service\GiftFiscalInvoiceMailComposer;
use Prisma\Sif\Exception\SifException;

$invoice='00000000-0000-4000-8000-000000000001';
$proof=['invoice_uuid'=>$invoice,'payment_uuid'=>'00000000-0000-4000-8000-000000000002',
    'intent_uuid'=>'00000000-0000-4000-8000-000000000003',
    'buyer_hash'=>hash('sha256','buyer@example.test'),'fiscal_recipient_hash'=>hash('sha256','fiscal@example.test'),
    'confirmation_sha256'=>str_repeat('a',64),'alta_sha256'=>str_repeat('b',64),
    'evidence_policy'=>GiftCheckoutFiscalEvidence::POLICY,'delivery_scope'=>'SEPARATE_REQUIRED','send_allowed'=>false];
$pdf=['ID'=>42,'UUID_FACTURA'=>$invoice,'TIPUS'=>'PDF','ESTAT'=>'READY','HASH_FITXER'=>str_repeat('c',64)];
$message=GiftFiscalDeliveryPlanner::plan($proof,[],[$pdf])['message'];
$row=[];
foreach (['IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH',
    'UUID_FACTURA','UUID_PAYMENT','CORRELATION_ID'] as $field) $row[$field]=$message[strtolower($field)];
$row['PAYLOAD_JSON']=json_encode($message['payload'],JSON_THROW_ON_ERROR);
GiftFiscalInvoiceMailComposer::assertEnvelope($row,$message);
echo "PASS: exact committed envelope\n";
$reordered=$row;
$reordered['PAYLOAD_JSON']=json_encode(array_reverse($message['payload'],true),JSON_THROW_ON_ERROR);
GiftFiscalInvoiceMailComposer::assertEnvelope($reordered,$message);
echo "PASS: JSON object order irrelevant\n";
$assertDenied=static function(array $row,string $name) use($message): void {
    try { GiftFiscalInvoiceMailComposer::assertEnvelope($row,$message); }
    catch (SifException) { echo 'PASS: '.$name.PHP_EOL; return; }
    throw new RuntimeException('FAIL: '.$name);
};
foreach (['TEMPLATE_CODE'=>'GIFT_PAYMENT_CONFIRMED','RECIPIENT_HASH'=>$proof['buyer_hash'],
    'UUID_FACTURA'=>$proof['payment_uuid'],'UUID_PAYMENT'=>$invoice,'RECIPIENT_TYPE'=>'COMPRADOR',
    'CORRELATION_ID'=>'other','IDEMPOTENCY_KEY'=>'other','TEMPLATE_VERSION'=>'v2'] as $field=>$value) {
    $changed=$row; $changed[$field]=$value; $assertDenied($changed,$field);
}
foreach (['document_id'=>43,'document_sha256'=>str_repeat('d',64),'gift_code'=>'unexpected',
    'confirmation_sha256'=>str_repeat('f',64),'recipient_policy'=>'UC069','document_root'=>'/tmp'] as $field=>$value) {
    $changed=$row;
    $payload=$message['payload']; $payload[$field]=$value;
    $changed['PAYLOAD_JSON']=json_encode($payload,JSON_THROW_ON_ERROR);
    $assertDenied($changed,$field);
}
$changed=$row; $changed['PAYLOAD_JSON']='{'; $assertDenied($changed,'malformed JSON');
$old=getenv(GiftFiscalDeliveryProducer::POLICY_ENV);
try {
    putenv(GiftFiscalDeliveryProducer::POLICY_ENV);
    if (GiftFiscalDeliveryProducer::enabled()) throw new RuntimeException('FAIL: default policy is enabled');
    echo "PASS: default policy disabled\n";
} finally {
    putenv($old===false?GiftFiscalDeliveryProducer::POLICY_ENV:GiftFiscalDeliveryProducer::POLICY_ENV.'='.$old);
}
