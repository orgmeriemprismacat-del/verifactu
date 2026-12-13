<?php
declare(strict_types=1);
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\EnrollmentCancellationFinalizeService;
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
                    RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, UUID_FACTURA, UUID_PAYMENT, STATUS, CORRELATION_ID)');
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
    $q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
    $q->execute(['CANCELLATION|'.$id]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)!==2+($skip?0:1)+($tutor?2:0))throw new LogicException('recipient count');
    foreach($rows as $item) {
        if($item['TEMPLATE_CODE']==='INTRA_BAIXA_TUTOR' && preg_match('/economic|reason|notes|amount/',$item['PAYLOAD_JSON']))throw new LogicException('privacy');
    }
}
echo "OK notifications and replay\n";
