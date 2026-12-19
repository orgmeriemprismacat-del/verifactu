<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Domain/UuidGenerator.php';
require_once __DIR__.'/../src/Service/NotificationOutboxDeliveryService.php';
require_once __DIR__.'/../src/Service/CancellationQaWorker.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{CancellationQaWorker,NotificationOutboxDeliveryService};

function checkQaBatch(bool $ok):void { if (!$ok) throw new RuntimeException('Batch check failed'); }
$old=['SIF_ENV'=>getenv('SIF_ENV'),'INTRA_CANCELLATION_2008_QA'=>getenv('INTRA_CANCELLATION_2008_QA')];
putenv('SIF_ENV=development');putenv('INTRA_CANCELLATION_2008_QA=1');
try {
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE enrollment_cancellation_case (CORRELATION_ID TEXT, STATE TEXT);
        CREATE TABLE notification_outbox (UUID_NOTIFICATION TEXT, IDEMPOTENCY_KEY TEXT,TEMPLATE_CODE TEXT,
        TEMPLATE_VERSION TEXT,RECIPIENT_TYPE TEXT,RECIPIENT_HASH TEXT,PAYLOAD_JSON TEXT,STATUS TEXT,
        CORRELATION_ID TEXT,NEXT_ATTEMPT_AT TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT);
        INSERT INTO enrollment_cancellation_case VALUES ('CANCELLATION|CANCEL-fixture','COMPLETED'),
        ('CANCELLATION|CANCEL-pending','ACADEMIC_APPLIED')");
    $insert=$db->prepare('INSERT INTO notification_outbox VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $add=static function(int $n,string $template='INTRA_BAIXA_ALUMNE',string $status='PENDING',
        string $correlation='CANCELLATION|CANCEL-fixture',?string $next=null,?string $invoice=null) use($insert):void {
        $uuid=sprintf('00000000-0000-0000-0000-%012d',$n);
        $insert->execute([$uuid,'NOTIFY|ENROLLMENT_CANCELLATION|CANCEL-fixture|'.$n,$template,'v1',
            'SECRETARIA','hash','{}',$status,$correlation,$next,$invoice,null]);
    };
    $add(1);$add(2,'INTRA_BAIXA_TUTOR');$add(3,'OTHER_TEMPLATE');
    $add(4,'INTRA_BAIXA_ALUMNE','SENDING');$add(5,'INTRA_BAIXA_ALUMNE','PENDING','CANCELLATION|CANCEL-pending');
    $add(6,'INTRA_BAIXA_ALUMNE','PENDING','CANCELLATION|CANCEL-fixture','2099-01-01 00:00:00');
    $add(7,'INTRA_BAIXA_ALUMNE','PENDING','CANCELLATION|CANCEL-fixture',null,'invoice');
    $seen=[];
    $worker=new CancellationQaWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),
        static function(array $row) use (&$seen):array {
            $seen[]=$row['UUID_NOTIFICATION'];
            if (str_ends_with($row['UUID_NOTIFICATION'],'2')) throw new RuntimeException('synthetic stale context');
            return ['target'=>'RESGUARD','subject'=>'fixture','html'=>'fixture'];
        });
    checkQaBatch($worker->processPending($db,1)===['selected'=>1,'counts'=>['READY'=>1]]);
    $seen=[];
    checkQaBatch($worker->processPending($db,50)===['selected'=>2,'counts'=>['READY'=>1,'REVIEW_REQUIRED'=>1]]);
    checkQaBatch(count($seen)===2);
    checkQaBatch((int)$db->query("SELECT COUNT(*) FROM notification_outbox WHERE STATUS='PENDING'")->fetchColumn()===6);
    putenv('INTRA_CANCELLATION_2008_QA=0');
    try { $worker->processPending($db,1); throw new RuntimeException('Gate accepted'); } catch (LogicException) {}
    echo "OK cancellation QA batch (selection, limit, dry-run, stale context, gate)\n";
} finally {
    foreach ($old as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
