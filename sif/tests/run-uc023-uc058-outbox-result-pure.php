<?php
declare(strict_types=1);

// Pure output contract: no PDO, MySQL, SMTP, notification INSERT or CHARGE.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023PostcommitManualNoticeRuntime;

$uuid='11111111-1111-4111-8111-111111111111';
$good=[
    ['uuid_notification'=>$uuid,'status'=>'PENDING','idempotency_reused'=>false],
    ['uuid_notification'=>$uuid,'status'=>'PENDING','idempotency_reused'=>true],
    ['uuid_notification'=>$uuid,'status'=>'SENDING','idempotency_reused'=>true],
    ['uuid_notification'=>$uuid,'status'=>'SENT','idempotency_reused'=>true]
];
foreach($good as $row) {
    if (!Uc023PostcommitManualNoticeRuntime::confirmedQueueResult($row)) {
        throw new RuntimeException('Valid durable/reused outbox status was rejected');
    }
}
$bad=[
    ['status'=>'SENDING','idempotency_reused'=>false],
    ['status'=>'SENT','idempotency_reused'=>false],
    ['status'=>'FAILED','idempotency_reused'=>true],
    ['status'=>'CANCELLED','idempotency_reused'=>true],
    ['status'=>'PENDING','idempotency_reused'=>null],
    ['status'=>'PENDING','idempotency_reused'=>'false'],
    ['uuid_notification'=>'not-uuid','status'=>'PENDING','idempotency_reused'=>false],
    ['uuid_notification'=>null,'status'=>'PENDING','idempotency_reused'=>false]
];
foreach($bad as $row) {
    $row=['uuid_notification'=>$uuid,'status'=>'PENDING','idempotency_reused'=>false]+$row;
    // override defaults deliberately
    $row=array_replace(['uuid_notification'=>$uuid,'status'=>'PENDING','idempotency_reused'=>false],
        array_intersect_key($row,['status'=>true,'idempotency_reused'=>true,'uuid_notification'=>true]));
    if (Uc023PostcommitManualNoticeRuntime::confirmedQueueResult($row)) {
        throw new RuntimeException('Untrusted or contradictory queue result accepted');
    }
}
echo 'UC023/058 queued/reused typed outbox: 4 valid / '.count($bad).
    ' rejected, no DB or SMTP'.PHP_EOL;
