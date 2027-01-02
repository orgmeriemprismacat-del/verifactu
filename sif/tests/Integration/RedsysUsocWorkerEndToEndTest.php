<?php
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{LegacyCourseSnapshotRepository,LegacyUsocSnapshotRepository,LegacySyncRepository,RedsysPaymentIntentRepository,RedsysNotificationRepository,RedsysCallbackQueueRepository,IncidentRepository,NotificationOutboxRepository};
use Prisma\Sif\Service\{RedsysCoursePaymentIntentService,RedsysPaymentIntentService,RedsysDsOrderGenerator,LegacyUsocPriceSnapshotResolver,LegacyUsocInvoicePayloadBuilder,UsocCommercialStager,RedsysUsocInvoiceService,RedsysInvoicePayloadBuilder,RedsysCallbackWorker,RedsysCallbackDispatcher,RedsysLegacySyncingProcessor,LegacySyncService,CoursePaymentNotificationService};
use Prisma\Sif\Service\RedsysCallbackQueueClock;
use Prisma\Sif\Tests\Support\{CourseNotificationCliFixture,TestDatabase,Assert,UsocCheckoutWebFixture};

final class RedsysUsocWorkerEndToEndTest
{
    public function testConfirmedCheckoutSignedCallbackAndWorkerReplayProjectOnlyStudentTenEuros(): void
    {
        [$db,$web,$input,$intent]=$this->checkout();
        Assert::same('USOC_ALUMNE',$db->query('SELECT SOURCE_TYPE FROM redsys_payment_intent')->fetchColumn());
        $again=$this->checkoutService()->createForPayCheckout($db,$web,$input);
        Assert::same($intent['uuid_intent'],$again['uuid_intent']);
        $envelope=$this->signed();
        $first=$this->callback($db,$envelope); $duplicate=$this->callback($db,$envelope);
        Assert::same(200,$first[0]); Assert::same(200,$duplicate[0]);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $result=$this->worker($db,$web)->runOne($db,'usoc-worker',RedsysCallbackQueueClock::now($db));
        Assert::same(true,$result['ok']); Assert::same(true,$result['legacy_sync_executed']);
        Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same('0',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(null,$web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same('USOC_ALUMNE',$db->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.source_type')) FROM notification_outbox")->fetchColumn());
        Assert::same('PENDING_ENTITY_INVOICE',$db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn());
        $db->exec("UPDATE redsys_callback_queue SET STATUS='RETRY',AVAILABLE_AT=CURRENT_TIMESTAMP,PROCESSED_AT=NULL,LOCKED_AT=NULL,LOCKED_BY=NULL");
        $replay=$this->worker($db,$web)->runOne($db,'usoc-replay',RedsysCallbackQueueClock::now($db));
        Assert::same(true,$replay['ok']); Assert::same($result['uuid_factura'],$replay['uuid_factura']);
        Assert::same($result['uuid_payment'],$replay['uuid_payment']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testInvalidSignatureNeverCreatesTrustedEvidenceJobOrInvoice(): void
    {
        [$db,$web]=$this->checkout(); $request=$this->signed(); $request['Ds_Signature']=str_repeat('A',86);
        [$status]=$this->callback($db,$request);
        Assert::same(422,$status);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testContradictorySignedAmountIsQuarantinedWithoutFiscalEmission(): void
    {
        [$db,$web]=$this->checkout();
        [$status,$response]=$this->callback($db,$this->signed('1100'));
        Assert::same(200,$status); Assert::same('REVIEW',$response['status']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testWebFailureKeepsJobRetryableWithoutAnotherInvoiceOrPayment(): void
    {
        [$db,$web]=$this->checkout(); $this->callback($db,$this->signed());
        $web->exec("CREATE TRIGGER fail_projection BEFORE UPDATE ON inscripcions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic WEB outage'");
        try {
            $failed=$this->worker($db,$web)->runOne($db,'usoc-outage',RedsysCallbackQueueClock::now($db));
            Assert::same(false,$failed['ok']);
            Assert::same('RETRY',$db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
            Assert::same('0.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        } finally { $web->exec('DROP TRIGGER fail_projection'); }
        $db->exec('UPDATE redsys_callback_queue SET AVAILABLE_AT=CURRENT_TIMESTAMP');
        $result=$this->worker($db,$web)->runOne($db,'usoc-recovered',RedsysCallbackQueueClock::now($db));
        Assert::same(true,$result['ok']); Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testEntityReceiptsWithSameIdpagNeverInflateStudentWebProjection(): void
    {
        [$db,$web]=$this->checkout(); $this->callback($db,$this->signed());
        $worker=$this->worker($db,$web); $paid=$worker->runOne($db,'student',RedsysCallbackQueueClock::now($db));
        Assert::same(true,$paid['ok']);
        $cases=new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator());
        $entity=(new \Prisma\Sif\Service\UsocEntityInvoiceService(new LegacyUsocSnapshotRepository(),new LegacyUsocInvoicePayloadBuilder(),
            IssueInvoiceTest::serviceFor($db),new \Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository(),$cases))->issueEntityFromExplicitInput($db,$web,[
            'idpag'=>980,'id_insc'=>880,'student_amount'=>'10.00','amount'=>'90.00','student_invoice_uuid'=>$paid['uuid_factura'],
            'billing'=>['name'=>'USOC Test','nif'=>'G00000000','address'=>'Carrer Entitat 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'usoc@example.test']]);
        $payments=new \Prisma\Sif\Service\UsocEntityPaymentService($cases,new \Prisma\Sif\Service\ManualPaymentService(
            new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),new \Prisma\Sif\Service\ManualPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)),new \Prisma\Sif\Service\UsocCaseReconciler($cases));
        foreach (['30.00','60.00'] as $i=>$amount) {
            $final=$payments->registerByEntityInvoiceUuid($db,$entity['uuid_factura'],['amount'=>$amount,'movement_date'=>'2026-10-26 13:00:0'.$i,
                'reference'=>'ENTITY-CHECKOUT-'.$i,'method'=>'TRANSFERENCIA']);
        }
        Assert::same('FINANCING_RECONCILED',$final['usoc_case']['STATUS']);
        // Deliberately share IDPAG as in the legacy model. The projection must
        // select allocations of the STUDENT UUID, never SUM(IDPAG).
        $db->exec("UPDATE payment_transaction SET IDPAG=980 WHERE METODE='TRANSFERENCIA'");
        $db->exec("UPDATE redsys_callback_queue SET STATUS='RETRY',AVAILABLE_AT=CURRENT_TIMESTAMP,PROCESSED_AT=NULL,LOCKED_AT=NULL,LOCKED_BY=NULL");
        Assert::same(true,$worker->runOne($db,'after-entity',RedsysCallbackQueueClock::now($db))['ok']);
        Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(3,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        CourseNotificationCliFixture::prepareInvoice($db, $paid['uuid_factura']);
        $notice=$db->query('SELECT UUID_NOTIFICATION FROM notification_outbox')->fetchColumn();
        $sent=CourseNotificationCliFixture::run($notice);
        Assert::same(0,$sent['exit_code']); Assert::same('SENT',$sent['result']['status']);
        Assert::stringContainsString('quota d’alumne de 10,00 €',$sent['sent'][0]['text']);
        $snapshot=json_decode($db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
        $wrong=$paid; $wrong['uuid_factura']=$entity['uuid_factura'];
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>(new \Prisma\Sif\Service\UsocStudentLegacyPaymentSyncService())->sync($db,$web,'880000000001',$snapshot,$wrong),409);
    }

    public function testChangedFiscalRecipientDoesNotReuseOrCreateAnotherBankIntent(): void
    {
        [$db,$web,$input]=$this->checkout(); $input['billing_confirmation']['billing']['name']='Another recipient';
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$this->checkoutService()->createForPayCheckout($db,$web,$input),409);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testContradictionAfterQueuedReceiptStopsWorkerBeforeInvoice(): void
    {
        [$db,$web]=$this->checkout(); $this->callback($db,$this->signed()); $this->callback($db,$this->signed('1100'));
        $result=$this->worker($db,$web)->runOne($db,'quarantine',RedsysCallbackQueueClock::now($db));
        Assert::same(false,$result['ok']); Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('0.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
    }

    public function testProjectionCannotReactivateWithdrawnEnrollment(): void
    {
        $this->assertWithdrawalPreserved(false);
    }

    public function testCallbackArrivingAfterWithdrawalCannotReactivateEnrollment(): void
    {
        $this->assertWithdrawalPreserved(true);
    }

    private function assertWithdrawalPreserved(bool $withdrawBeforeCallback): void
    {
        [$db,$web]=$this->checkout();
        $withdraw = "UPDATE inscripcions SET `INSC CURS`='C' WHERE ID=880";
        if ($withdrawBeforeCallback) $web->exec($withdraw);
        [$status] = $this->callback($db,$this->signed());
        if (!$withdrawBeforeCallback) $web->exec($withdraw);
        Assert::same(200, $status);
        Assert::same('QUEUED', $db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
        $result=$this->worker($db,$web)->runOne($db,'withdrawn',RedsysCallbackQueueClock::now($db));
        Assert::same(false,$result['ok']); Assert::same('INCIDENT',$db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
        Assert::same('C',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same('0.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testCanonicalWorkerCliUsesUsocProjectionAndAcknowledgesOnlyAfterCommit(): void
    {
        [$db,$web]=$this->checkout(); $this->callback($db,$this->signed());
        $process=proc_open([PHP_BINARY,dirname(__DIR__,2).'/scripts/process-redsys-callback-queue.php',
            '--limit=1','--worker-id=usoc-cli-fixture','--ds-order=880000000001'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,getenv());
        if (!is_resource($process)) throw new \RuntimeException('Could not start canonical worker');
        $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        Assert::same(0,proc_close($process)); Assert::same('',$error);
        Assert::same('PROCESSED',$db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
        Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=880')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testStudentNoticeUsesConfirmedUsocOwnershipAndDescribesOnlyStudentShare(): void
    {
        [$db,$web,$row]=$this->notice();
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM course_payment_fiscal_link')->fetchColumn());
        $sent=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same(0,$sent['exit_code']); Assert::same('SENT',$sent['result']['status']);
        Assert::same(1,count($sent['sent'])); Assert::same(['qa@example.test'],$sent['sent'][0]['to']);
        Assert::same([$db->query("SELECT HASH_FITXER FROM factura_documents WHERE TIPUS='PDF' AND ESTAT='READY'")->fetchColumn()],$sent['sent'][0]['attachments']);
        foreach (['html','text'] as $format) {
            Assert::stringContainsString('quota d’alumne de 10,00 €',$sent['sent'][0][$format]);
            Assert::same(false,str_contains($sent['sent'][0][$format],'el curs constava com a pagat íntegrament'));
            Assert::stringContainsString('no acredita el pagament de la quota de l’entitat USOC',$sent['sent'][0][$format]);
        }
        $again=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION'],['SIF_NOTIFICATION_SMTP_ENABLED'=>'0']);
        Assert::same('ALREADY_SENT',$again['result']['reason']); Assert::same([],$again['sent']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('0',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=880')->fetchColumn());
    }

    public function testNoticeRejectsWrongStudentCaseAllocationIntentAndAmountBeforeClaim(): void
    {
        foreach ([
            "UPDATE usoc_financing_case SET STATUS='REVIEW_REQUIRED'",
            "UPDATE usoc_financing_case SET ENTITY_AMOUNT=91",
            "UPDATE payment_allocation SET IMPORT_ASSIGNAT=9",
            "UPDATE payment_transaction SET IMPORT=11",
            "UPDATE redsys_payment_intent SET SOURCE_TYPE='CURS'",
            "UPDATE redsys_payment_intent SET STATUS='REVIEW'",
            "UPDATE fact_rels SET VISIBLE_ALUMNE=0",
            "UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.contract_total','100.00')",
            "UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.course_code','OTHER')",
            "UPDATE notification_outbox SET PAYLOAD_JSON=JSON_SET(PAYLOAD_JSON,'$.source_type','CURS')",
        ] as $mutation) {
            [$db,$web,$row]=$this->notice(); $db->exec($mutation);
            $rejected=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
            Assert::same(1,$rejected['exit_code']); Assert::same([],$rejected['sent']);
            Assert::same('PENDING',$db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        }
    }

    public function testNoticeCannotUseEntityInvoiceEvenWithSameIdpag(): void
    {
        [$db,$web,$row]=$this->notice();
        $cases=new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator());
        $entity=(new \Prisma\Sif\Service\UsocEntityInvoiceService(new LegacyUsocSnapshotRepository(),new LegacyUsocInvoicePayloadBuilder(),
            IssueInvoiceTest::serviceFor($db),new \Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository(),$cases))->issueEntityFromExplicitInput($db,$web,[
            'idpag'=>980,'id_insc'=>880,'student_amount'=>'10.00','amount'=>'90.00','student_invoice_uuid'=>$row['UUID_FACTURA'],
            'billing'=>['name'=>'USOC Test','nif'=>'G00000000','address'=>'Carrer Entitat 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'usoc@example.test']]);
        $stmt=$db->prepare('UPDATE notification_outbox SET UUID_FACTURA=?'); $stmt->execute([$entity['uuid_factura']]);
        $rejected=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same(1,$rejected['exit_code']); Assert::same([],$rejected['sent']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testNoticeRechecksReceiptAfterClaimAndNeverSendsOnDrift(): void
    {
        [$db,$web,$row]=$this->notice();
        $db->exec("CREATE TRIGGER usoc_notice_drift AFTER INSERT ON notification_delivery_attempt FOR EACH ROW UPDATE payment_allocation SET IMPORT_ASSIGNAT=9");
        try { $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']); }
        finally { $db->exec('DROP TRIGGER usoc_notice_drift'); }
        Assert::same(1,$result['exit_code']); Assert::same([],$result['sent']);
        Assert::same('PRE_SEND_CONFLICT_REQUIRES_REVIEW',$result['result']['reason']);
        Assert::same('FAILED',$db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testNoticeChangedFiscalRecipientNeverClaimsAndDryRunNeverSends(): void
    {
        [$db,$web,$row]=$this->notice();
        $dry=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION'],['SIF_NOTIFICATION_SMTP_ENABLED'=>'0'],true);
        Assert::same(0,$dry['exit_code']); Assert::same('DRY_RUN_READY',$dry['result']['status']); Assert::same([],$dry['sent']);
        Assert::same(false,$dry['result']['transport_verified']);
        $process=proc_open([PHP_BINARY,dirname(__DIR__,2).'/scripts/process-course-notification-outbox.php',$row['UUID_NOTIFICATION'],'--dry-run'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,getenv());
        if (!is_resource($process)) throw new \RuntimeException('Could not start canonical notice dry-run');
        $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        Assert::same(0,proc_close($process)); Assert::same('',$error);
        Assert::same('DRY_RUN_READY',json_decode($output,true,512,JSON_THROW_ON_ERROR)['status']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        $db->prepare("UPDATE factura SET BILLING_EMAIL='changed@example.test' WHERE UUID_FACTURA=?")->execute([$row['UUID_FACTURA']]);
        $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same(1,$result['exit_code']); Assert::same([],$result['sent']);
        Assert::same('PENDING',$db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
    }

    public function testAcademicEmailChangePreservesFrozenBillingRecipient(): void
    {
        [$db,$web,$row]=$this->notice();
        $web->exec("UPDATE inscripcions SET CORREU='changed@example.test' WHERE ID=880");
        $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same('SENT',$result['result']['status']);
        Assert::same(1,count($result['sent']));
        Assert::same(['qa@example.test'],$result['sent'][0]['to']);
        Assert::stringContainsString('destinatari original previst: alumna@example.test',$result['sent'][0]['text']);
        Assert::same(false,str_contains($result['sent'][0]['text'],'changed@example.test'));
    }

    public function testCorruptPdfNeverClaimsOrSends(): void
    {
        [$db,$web,$row]=$this->notice();
        $db->prepare("UPDATE factura_documents SET HASH_FITXER=? WHERE UUID_FACTURA=? AND TIPUS='PDF'")
            ->execute([str_repeat('0',64),$row['UUID_FACTURA']]);
        $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same(1,$result['exit_code']);
        Assert::same([],$result['sent']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testNoticeCannotRedirectFrozenRecipientByChangingBothWebAndOutboxHash(): void
    {
        [$db,$web,$row]=$this->notice();
        $web->exec("UPDATE inscripcions SET CORREU='another@example.test' WHERE ID=880");
        $stmt=$db->prepare('UPDATE notification_outbox SET RECIPIENT_HASH=?'); $stmt->execute([hash('sha256','another@example.test')]);
        $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
        Assert::same(1,$result['exit_code']); Assert::same([],$result['sent']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testNoticeAmbiguousTransportDoesNotRetryOrDuplicate(): void
    {
        foreach (['throw','false'] as $mode) {
            [$db,$web,$row]=$this->notice();
            $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION'],['UC013_FAKE_SMTP_MODE'=>$mode]);
            Assert::same(2,$result['exit_code']); Assert::same(1,count($result['sent']));
            Assert::same('SENDING',$result['result']['status']);
            $again=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
            Assert::same([],$again['sent']); Assert::same('AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',$again['result']['reason']);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        }
    }

    public function testNoticeDeliveryRequiresIndependentSmtpOptInAndQaRecipient(): void
    {
        foreach ([['SIF_NOTIFICATION_SMTP_ENABLED'=>'0'],['SIF_DEV_SMTP_TEST_RECIPIENT'=>''],
                  ['SIF_ENV'=>'production','SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'0']] as $env) {
            [$db,$web,$row]=$this->notice();
            $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION'],$env);
            Assert::same(1,$result['exit_code']); Assert::same([],$result['sent']);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        }
    }

    public function testNoticeWaitsForRegistrationAndPdfWithoutClaim(): void
    {
        [$db,$web,$row]=$this->notice(false);
        foreach (['WAIT_AEAT','WAIT_PDF'] as $reason) {
            $result=CourseNotificationCliFixture::run($row['UUID_NOTIFICATION']);
            Assert::same('PENDING',$result['result']['status']);
            Assert::same($reason,$result['result']['reason']);
            Assert::same([],$result['sent']);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
            if ($reason==='WAIT_AEAT') $db->prepare("UPDATE factura SET ESTAT_AEAT='ACCEPTED' WHERE UUID_FACTURA=?")->execute([$row['UUID_FACTURA']]);
        }
    }

    private function notice(bool $ready = true): array
    {
        [$db,$web]=$this->checkout(); $this->callback($db,$this->signed());
        $paid=$this->worker($db,$web)->runOne($db,'notice-fixture',RedsysCallbackQueueClock::now($db));
        Assert::same(true,$paid['ok']);
        if ($ready) CourseNotificationCliFixture::prepareInvoice($db, $paid['uuid_factura']);
        return [$db,$web,$db->query('SELECT * FROM notification_outbox')->fetch(\PDO::FETCH_ASSOC)];
    }

    private function checkout(): array
    {
        $db=TestDatabase::fresh(); $web=UsocCheckoutWebFixture::create($db);
        $input=['idpag'=>980,'requested_amount'=>'10.00','terminal'=>'1','ds_order'=>'880000000001',
            'billing_confirmation'=>['billing'=>['name'=>'Alumna USOC','nif'=>'12345678Z','address'=>'Carrer Alumna 10',
                'cp'=>'08002','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'alumna@example.test'],
                'payer'=>['name'=>'Alumna USOC','document'=>'12345678Z','source'=>'PAY_CHECKOUT_DECLARED'],
                'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z')]];
        $intent=$this->checkoutService()->createForPayCheckout($db,$web,$input);
        return [$db,$web,$input,$intent];
    }
    private function checkoutService(): RedsysCoursePaymentIntentService
    {
        return new RedsysCoursePaymentIntentService(new LegacyCourseSnapshotRepository(),
            new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),new RedsysDsOrderGenerator(),
            usocPrices:new LegacyUsocPriceSnapshotResolver(),usocPayloads:new LegacyUsocInvoicePayloadBuilder(),usocCommercialStager:new UsocCommercialStager(new UuidGenerator()));
    }
    private function worker(\PDO $db,\PDO $web): RedsysCallbackWorker
    {
        $notifications=new RedsysNotificationRepository();
        $handler=new RedsysUsocInvoiceService($notifications,new LegacyUsocSnapshotRepository(),new LegacyUsocInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),IssueInvoiceTest::serviceFor($db));
        return new RedsysCallbackWorker(new RedsysCallbackQueueRepository(new UuidGenerator()),
            new RedsysLegacySyncingProcessor(new RedsysCallbackDispatcher([$handler]),$web,new LegacySyncService(new LegacySyncRepository()),
                courseNotifications:new CoursePaymentNotificationService(new NotificationOutboxRepository(new UuidGenerator()))),new IncidentRepository(),5);
    }
    private function signed(string $amount='1000'): array
    {
        $data=['Ds_Order'=>'880000000001','Ds_Amount'=>$amount,'Ds_Response'=>'0000','Ds_Currency'=>'978',
            'Ds_Terminal'=>'1','Ds_TransactionType'=>'0','Ds_MerchantCode'=>'999008881','Ds_Date'=>gmdate('d/m/Y'),'Ds_Hour'=>gmdate('H:i')];
        $parameters=base64_encode(json_encode($data,JSON_THROW_ON_ERROR));
        $derived=openssl_encrypt($data['Ds_Order'],'aes-128-cbc','0123456789abcdef',OPENSSL_RAW_DATA,str_repeat("\0",16));
        $signature=rtrim(strtr(base64_encode(hash_hmac('sha512',$parameters,base64_encode($derived),true)),'+/','-_'),'=');
        return ['Ds_SignatureVersion'=>'HMAC_SHA512_V2','Ds_MerchantParameters'=>$parameters,'Ds_Signature'=>$signature];
    }
    private function callback(\PDO $db,array $request): array
    {
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error); if ($socket===false) throw new \RuntimeException($error);
        $address=stream_socket_get_name($socket,false); fclose($socket);
        $log=tempnam(sys_get_temp_dir(),'uc013-bank-http-'); $server=null;
        try {
            $env=array_merge(getenv(),['SIF_REDSYS_MERCHANT_KEY'=>'0123456789abcdef','SIF_REDSYS_MERCHANT_CODE'=>'999008881']);
            $server=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__,2).'/public'],[['pipe','r'],['file',$log,'a'],['file',$log,'a']],$pipes,null,$env);
            if (!is_resource($server)) throw new \RuntimeException('Could not start callback fixture'); fclose($pipes[0]);
            for ($i=0;$i<100;++$i) { $ready=@stream_socket_client('tcp://'.$address,$errno,$error,0.1); if ($ready!==false) { fclose($ready); break; } usleep(20000); }
            $context=stream_context_create(['http'=>['method'=>'POST','header'=>'Content-Type: application/x-www-form-urlencoded','content'=>http_build_query($request),'ignore_errors'=>true,'timeout'=>10]]);
            $response=file_get_contents('http://'.$address.'/api/redsys/callback.php',false,$context);
            preg_match('/HTTP\/\S+\s+(\d+)/',$http_response_header[0] ?? '',$status);
            return [(int)($status[1] ?? 0),json_decode($response,true,512,JSON_THROW_ON_ERROR)];
        } finally { if (is_resource($server)) { proc_terminate($server); proc_close($server); } unlink($log); }
    }
}
