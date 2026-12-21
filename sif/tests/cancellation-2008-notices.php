<?php
declare(strict_types=1);
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\EnrollmentCancellationFinalizeService;
require_once __DIR__.'/../src/autoload.php';
foreach (['Domain/UuidGenerator','Exception/SifException','Database/TransactionRunner',
 'Repository/EnrollmentCancellationCaseRepository','Repository/AcademicEconomicStateEventRepository',
 'Repository/NotificationOutboxRepository','Service/EnrollmentCancellationFinalizeService'] as $name) {
    require_once __DIR__.'/../src/'.$name.'.php';
}
putenv('SIF_ENV=development');
$db=new class('sqlite::memory:') extends PDO {
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace([' FOR UPDATE','CURRENT_TIMESTAMP(6)'],['','CURRENT_TIMESTAMP'],$sql),$options);
    }
};
$db->exec('CREATE TABLE notification_outbox(UUID_NOTIFICATION, IDEMPOTENCY_KEY UNIQUE, TEMPLATE_CODE, TEMPLATE_VERSION,
                    RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, UUID_FACTURA, UUID_PAYMENT, STATUS, CORRELATION_ID, CANCEL_REASON)');
$db->exec('CREATE TABLE enrollment_cancellation_case(REQUEST_ID UNIQUE,ENROLLMENT_ID,STATE,ACTOR_ID,SNAPSHOT_JSON,DECISION_JSON,RESULT_JSON,COMPLETED_AT)');
$uuid=new UuidGenerator();
$service=new EnrollmentCancellationFinalizeService($db,new EnrollmentCancellationCaseRepository($uuid),
 new AcademicEconomicStateEventRepository($uuid),new NotificationOutboxRepository($uuid));
foreach([true,false] as $skip) foreach([true,false] as $tutor) {
    $id='TEST-'.(int)$skip.(int)$tutor;
    $db->prepare('INSERT INTO enrollment_cancellation_case VALUES(?,?,?,?,?,?,?,NULL)')->execute([
        $id,1,'ACADEMIC_APPLIED','admin','{"related_invoice_count":0,"available_funds":"0.00"}','{}',
        json_encode(['academic'=>['recipient_hash'=>hash('sha256','alumne@example.org')]])]);
    for($i=0;$i<2;$i++) {
        $service->communicate($id,'admin',$skip,['tutor_hash'=>$tutor?hash('sha256','tutor@example.org'):null]);
    }
    // Opposite preference on retry must not silently report success or create
    // a student message after suppression (nor claim an enqueued message was suppressed).
    try {
        $service->communicate($id,'admin',!$skip,['tutor_hash'=>$tutor?hash('sha256','tutor@example.org'):null]);
        throw new LogicException('Changed notification preference accepted');
    } catch (Prisma\Sif\Exception\SifException $error) {
        if ($error->getCode()!==409) throw $error;
    }
    $q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
    $q->execute(['CANCELLATION|'.$id]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)!==2+($skip?0:1)+($tutor?2:0))throw new LogicException('recipient count');
    $student=array_filter($rows,static fn(array $item):bool=>$item['TEMPLATE_CODE']==='ENROLLMENT_CANCELLATION_RESULT');
    if(count($student)!==($skip?0:1))throw new LogicException('Student suppression');
    foreach($rows as $item) {
        if($item['TEMPLATE_CODE']==='INTRA_BAIXA_TUTOR' && preg_match('/economic|reason|notes|amount/',$item['PAYLOAD_JSON']))throw new LogicException('privacy');
    }
}
// An inconsistent pre-existing student outbox row must not be hidden by
// reporting suppression. Simulate an interrupted/corrupt state in the fixture.
$db->exec("UPDATE enrollment_cancellation_case SET STATE='ACADEMIC_APPLIED' WHERE REQUEST_ID='TEST-00'");
try {
    $service->communicate('TEST-00','admin',true,['tutor_hash'=>null]);
    throw new LogicException('Existing student message reported as suppressed');
} catch (Prisma\Sif\Exception\SifException $error) {
    if ($error->getCode()!==409) throw $error;
}
if ($db->query("SELECT STATE FROM enrollment_cancellation_case WHERE REQUEST_ID='TEST-00'")->fetchColumn()!=='ACADEMIC_APPLIED') {
    throw new LogicException('Conflicting suppression mutated case');
}
if ((int)$db->query("SELECT COUNT(*) FROM notification_outbox WHERE CORRELATION_ID='CANCELLATION|TEST-00'")->fetchColumn()!==3) {
    throw new LogicException('Conflicting suppression mutated outbox');
}
$db->exec("UPDATE enrollment_cancellation_case SET STATE='COMPLETED' WHERE REQUEST_ID='TEST-00'");
echo "OK notifications, suppression and replay\n";
