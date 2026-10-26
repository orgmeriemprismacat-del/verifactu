<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\{Assert,TestDatabase,Fixtures,UsocCheckoutWebFixture};
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{UsocCourseChangeIdempotency,NotificationOutboxDeliveryService,NotificationMailComposer,NotificationMailTransportInterface,PrivatePaymentNotificationWorker};
use Prisma\Sif\Repository\{UsocFinancingCaseRepository,UsocLifecycleExecutionRepository,NotificationOutboxRepository};

final class UsocCourseChangeNoticeTest
{
    public function testCompletedChangeSendsOnceWithoutFiscalAttachments(): void
    {
        [$db,$web,$uuid]=$this->fixture();
        $transport=new UsocChangeNoticeFakeTransport(); $worker=$this->worker($transport);
        $dry=$worker->processOne($db,$web,$uuid,'',false); Assert::same(0,$transport->calls);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        $result=$worker->processOne($db,$web,$uuid,'',true);
        Assert::same('SENT',$result['status']); Assert::same(1,$transport->calls);
        Assert::same('alumna@example.test',$transport->message['to']); Assert::same([],$transport->message['attachments']);
        Assert::stringContainsString('CURS-B',$transport->message['text']);
        $worker->processOne($db,$web,$uuid,'',true); Assert::same(1,$transport->calls);
    }
    public function testIncompleteUnboundOrChangedRecipientNeverSends(): void
    {
        foreach (["UPDATE usoc_lifecycle_execution SET STATE='REQUESTED'",
            "UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.target_enrollment_id',999)",
            "UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.usoc',false)",
            "UPDATE notification_outbox SET RECIPIENT_HASH=REPEAT('a',64)",
            "UPDATE usoc_lifecycle_execution SET RESULT_JSON=JSON_REMOVE(RESULT_JSON,'$.notifications')"] as $sql) {
            [$db,$web,$uuid]=$this->fixture();$db->exec($sql);
            $transport=new UsocChangeNoticeFakeTransport();$result=$this->worker($transport)->processOne($db,$web,$uuid,'',true);
            Assert::same(0,$transport->calls); Assert::same(false,$result['sent']);
        }
        [$db,$web,$uuid]=$this->fixture();$web->exec("UPDATE inscripcions SET CORREU='changed@example.test' WHERE ID=1880");
        $transport=new UsocChangeNoticeFakeTransport();$this->worker($transport)->processOne($db,$web,$uuid,'',true); Assert::same(0,$transport->calls);
    }
    public function testAmbiguousTransportRemainsSendingWithoutRetry(): void
    {
        [$db,$web,$uuid]=$this->fixture();$transport=new UsocChangeNoticeFakeTransport();$transport->fail=true;
        $worker=$this->worker($transport);$worker->processOne($db,$web,$uuid,'',true);$worker->processOne($db,$web,$uuid,'',true);
        Assert::same(1,$transport->calls); Assert::same('SENDING',$db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
    }
    public function testGenericCourseChangeRemainsOutsideUsocConsumer(): void
    {
        [$db,$web,$uuid]=$this->fixture();$db->exec("UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.usoc',false)");
        $transport=new UsocChangeNoticeFakeTransport();$worker=$this->worker($transport);
        Assert::same([],$worker->runBatch($db,$web,'',25,true));
        Assert::same('UNSUPPORTED_TEMPLATE_REVIEW',$worker->processOne($db,$web,$uuid,'',true)['status']);
        Assert::same('PENDING',$db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }
    public function testRecipientDriftAfterClaimBlocksTransport(): void
    {
        [$db,$web,$uuid]=$this->fixture();$database=$web->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/^sif_test_[a-z0-9_]+$/D',$database)) throw new \RuntimeException('Unsafe synthetic WEB');
        $db->exec("CREATE TRIGGER usoc_notice_change_contact AFTER INSERT ON notification_delivery_attempt FOR EACH ROW UPDATE `".$database."`.inscripcions SET CORREU='changed@example.test' WHERE ID=1880");
        $transport=new UsocChangeNoticeFakeTransport();
        try {$result=$this->worker($transport)->processOne($db,$web,$uuid,'',true);}
        finally {$db->exec('DROP TRIGGER usoc_notice_change_contact');}
        Assert::same(0,$transport->calls);Assert::same('FAILED_PRE_SEND',$result['status']);
    }

    private function worker($transport): PrivatePaymentNotificationWorker
    { return new PrivatePaymentNotificationWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),new NotificationMailComposer(),$transport); }
    private function fixture(): array
    {
        $db=TestDatabase::fresh();$web=UsocCheckoutWebFixture::create($db);
        $web->exec("UPDATE inscripcions SET `INSC CURS`='C' WHERE ID=880");
        $web->exec("INSERT INTO inscripcions(ID,IDPAG,CORREU,`INSC CURS`) VALUES(1880,1980,'alumna@example.test','0')");
        $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        (new UsocFinancingCaseRepository(new UuidGenerator()))->recordStudentInvoice($db,880,980,$invoice['uuid_factura'],'10.00','90.00','notice');
        $repo=new UsocLifecycleExecutionRepository(new UuidGenerator());$request='change-notice-test';
        $db->beginTransaction();$repo->begin($db,$request,'notice',880,980,'COURSE_CHANGE','operator',['ADMIN'],['target'=>['course'=>'CURS-B']],[]);
        $notice=(new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db,[
            'idempotency_key'=>(new UsocCourseChangeIdempotency())->key($request,'student','NOTIFY').'|N:1',
            'template_code'=>'COURSE_CHANGE_CONFIRMED','template_version'=>'UC071-V1','recipient_type'=>'STUDENT',
            'recipient_hash'=>hash('sha256','alumna@example.test'),'correlation_id'=>$request,
            'payload'=>['request_id'=>$request,'source_enrollment_id'=>880,'target_enrollment_id'=>1880,'target_course'=>'CURS-B','usoc'=>true]]);
        $repo->complete($db,$request,['state'=>'COMPLETED','target_id_insc'=>1880,'target_idpag'=>1980,'legacy_handoff_completed'=>true,'notifications'=>[$notice]]);$db->commit();
        return [$db,$web,$notice['uuid_notification']];
    }
}
final class UsocChangeNoticeFakeTransport implements NotificationMailTransportInterface
{
    public int $calls=0; public array $message=[];public bool $fail=false;
    public function send(array $message,string $messageKey): string {++$this->calls;$this->message=$message;if($this->fail)throw new \RuntimeException('Synthetic timeout');return 'synthetic-ref';}
}
