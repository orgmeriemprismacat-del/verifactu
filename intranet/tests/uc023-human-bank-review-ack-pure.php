<?php
declare(strict_types=1);

// Pure ACK decoder only; never opens a session, SIF connection, SMTP or DB.
require dirname(__DIR__) . '/PassarPagamentsUc023ConsumerAdapter.php';

$good = [
  '_http_status'=>200,'ok'=>true,
  'uuid_review'=>'22222222-2222-4222-8222-222222222222',
  'idempotency_reused'=>false,
  'creates_payment'=>false,'creates_invoice'=>false,
  'bank_receipt_verified_by_provider'=>false,
];
if (!PassarPagamentsUc023ConsumerAdapter::confirmedReviewAck($good)) {
    throw new RuntimeException('Confirmed bank review wrongly rejected');
}
$good['idempotency_reused']=true;
if (!PassarPagamentsUc023ConsumerAdapter::confirmedReviewAck($good)) {
    throw new RuntimeException('Exact SIF replay wrongly rejected');
}
$bad = [
  ['_http_status'=>503], ['_http_status'=>502],['_http_status'=>409],
  ['_http_status'=>'200'], ['ok'=>false],['uuid_review'=>'not-uuid'],
  ['uuid_review'=>null], ['creates_payment'=>true],
  ['creates_invoice'=>true],['bank_receipt_verified_by_provider'=>true],
  ['idempotency_reused'=>null],['idempotency_reused'=>'false'],
];
$rejected=0;
foreach ($bad as $change) {
    $candidate=array_replace($good,$change);
    if (PassarPagamentsUc023ConsumerAdapter::confirmedReviewAck($candidate)) {
        throw new RuntimeException('Contradictory UC023 bank-review ACK accepted');
    }
    ++$rejected;
}
echo 'UC023 typed bank-review ACK: 2 positive / '.$rejected.
     ' rejected (pure; no SIF/HTTP/DB)'.PHP_EOL;
