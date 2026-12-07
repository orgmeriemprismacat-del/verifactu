<?php
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{UsocFinancingCaseRepository,UsocLifecycleExecutionRepository,ManualPaymentInvoiceRepository,SifAuditEventRepository};
use Prisma\Sif\Service\{UsocCourseChangeExecutionPreparationService,UsocCourseChangePreviewService,UsocCourseChangeTargetResolver,UsocCourseChangeFundPlanService,UsocLifecyclePlanService,UsocLifecycleGuardService,UsocCourseChangeDestinationBindingService,UsocCourseChangeFiscalService,UsocCourseChangeServiceFactory,UsocCourseChangeLegacyHandoffService,FiscalCorrectionApprovalService,FiscalCorrectionDecisionGuard,FiscalRectificationTypeCompatibility,FiscalCorrectionSourceGuard,FiscalCorrectionSourceFingerprint,RectificationDecisionFingerprint,InternalFiscalCorrectionScopeResolver};
use Prisma\Sif\Tests\Support\{Assert,Fixtures,TestDatabase};

/** Current convention and approved UC-074/UC-005 commands, not the retired affiliate tariff. */
final class UsocCourseChangeExecutionServiceTest
{
    public function testExecutesApprovedDoubleInvoiceAndPayerScopedCompensationWithReplay(): void
    {
        [$db,$service,$input] = $this->fixture(true);
        $result = $service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input);
        Assert::same('COMPLETED',$result['state']);
        Assert::same('10.00',$result['student']['economic']['compensate_amount']);
        Assert::same('25.00',$result['entity']['economic']['compensate_amount']);
        Assert::same('55.00',$result['entity']['economic']['amount_due']);
        Assert::same('FINANCING_RECONCILED' === $result['case_status'],false);
        Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2,(int)$db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='INTERNAL_TRANSFER' AND SOURCE_UUID_FACTURA IS NOT NULL AND DESTINATION_UUID_FACTURA IS NOT NULL")->fetchColumn());
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement_provenance')->fetchColumn());
        $retry = $service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input);
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same($result['student']['target_invoice_uuid'],$retry['student']['target_invoice_uuid']);
        Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $target = $db->query("SELECT TOTAL, DESC_IMPORT FROM factura WHERE UUID_FACTURA=".$db->quote($result['student']['target_invoice_uuid']))->fetch(\PDO::FETCH_ASSOC);
        Assert::same('10.00',$target['TOTAL']);
        Assert::same('0.00',$target['DESC_IMPORT']);
        Assert::same(6,(int)$db->query("SELECT COUNT(*) FROM document_job WHERE DOCUMENT_TYPE = 'PDF'")->fetchColumn());
        $input['effective_at']='2026-10-26 11:00:00';
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),409);
    }

    public function testMissingFiscalApprovalLeavesInvoicesAndCheckpointUntouched(): void
    {
        [$db,$service,$input] = $this->fixture(false);
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),422);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $result=json_decode((string)$db->query("SELECT RESULT_JSON FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn(),true);
        Assert::same('LEGACY_COMPLETED',$result['phase']);
    }

    public function testInterruptedExecutionNeverRepeatsFiscalEffects(): void
    {
        [$db,$service,$input]=$this->fixture(false);
        $db->exec("UPDATE usoc_lifecycle_execution SET RESULT_JSON=JSON_SET(RESULT_JSON,'$.phase','FISCAL_EXECUTING') WHERE REQUEST_ID='current-change'");
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),409);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('REVIEW_REQUIRED',$db->query("SELECT STATE FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn());
    }

    public function testAnotherPayersApprovalCannotBeReused(): void
    {
        [$db,$service,$input]=$this->fixture(true);
        $input['fiscal_approvals']['entity']=$input['fiscal_approvals']['student'];
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),409);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testMissingEntityPostalDataFailsBeforeAnySourceRectification(): void
    {
        [$db,$service,$input]=$this->fixture(true);
        $db->exec("UPDATE factura SET BILLING_ADRECA=NULL WHERE IDEMPOTENCY_KEY='UC013|SOURCE|ENTITY'");
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),422);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testContractualQuoteCannotBeReplacedByAffiliateTariff(): void
    {
        [$db,$service,$input]=$this->fixture(true);
        $db->exec("UPDATE usoc_lifecycle_execution SET REQUEST_JSON=JSON_REMOVE(REQUEST_JSON,'$.target.contract_quote') WHERE REQUEST_ID='current-change'");
        Assert::throws(SifException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input),409);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPayerCannotBorrowAnotherPayersFunds(): void
    {
        [$db]=$this->fixture(false);
        $funds=new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator());
        $transfer=new \Prisma\Sif\Service\UsocCourseChangeFundTransferService($funds,new \Prisma\Sif\Repository\InvoiceReadRepository());
        $student=(string)$db->query("SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY='UC013|SOURCE|STUDENT'")->fetchColumn();
        $entity=(string)$db->query("SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY='UC013|SOURCE|ENTITY'")->fetchColumn();
        $payload=Fixtures::invoicePayload(['idempotency_key'=>'UC013|BORROW-TARGET','source_channel'=>'INTRANET']);
        $payload['lines'][0]['source_id']=89;$payload['relations'][0]['source_id']=89;
        $destination=IssueInvoiceTest::serviceFor($db)->issueInvoice($payload)['uuid_factura'];
        $db->beginTransaction();
        try {
            $transfer->reconcile($db,88,[$student,$entity],'fixture');
            Assert::throws(SifException::class,fn()=>$transfer->transfer($db,'UC013|BAD-BORROW',88,89,$student,$destination,'15.00','fixture'),409);
            $db->rollBack();
        } finally { if($db->inTransaction())$db->rollBack(); }
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='INTERNAL_TRANSFER'")->fetchColumn());
    }

    public function testSignedHttpExecutionAndReplayUseCanonicalFiscalService(): void
    {
        [$db,,$input]=$this->fixture(true);
        $this->withApi(true,function($client)use($db,$input):void {
            $proposal=$client->courseChangeFiscalProposal('operator',['ADMIN'],'current-change');
            Assert::same(200,$proposal['_http_status']);
            Assert::same('-10.00',$proposal['proposal']['payers']['student']['correction']['amount']);
            $denied=$client->executeCourseChange('other',['ADMIN'],'current-change',89,$input);
            Assert::same(403,$denied['_http_status']);
            $result=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,$input);
            Assert::same(200,$result['_http_status']);
            Assert::same('COMPLETED',$result['execution']['state']);
            $retry=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,$input);
            Assert::same(200,$retry['_http_status']);
            Assert::same(true,$retry['execution']['idempotency_reused']);
            Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        });
    }

    public function testRevokedDestinationQuoteBlocksSignedExecutionBeforeFiscalEffects(): void
    {
        [$db,,$input]=$this->fixture(true);
        $config=require dirname(__DIR__,2).'/config/sif.php';
        $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $web->exec('INSERT INTO usoc_enrollment_quote_revocation VALUES(1)');
        $this->withApi(true,function($client)use($db,$input):void{
            $result=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,$input);
            Assert::same(409,$result['_http_status']);
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same('REVIEW_REQUIRED',$db->query("SELECT STATE FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn());
        });
    }

    public function testManagementRoleCannotEnableDisabledFiscalExecution(): void
    {
        [$db,,$input]=$this->fixture(true);
        $this->withApi(false,function($client)use($db,$input):void{
            $academic=$client->authorizeCourseChangeAcademic('operator',['ADMIN'],'current-change');
            Assert::same(403,$academic['_http_status']);
            $result=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,$input);
            Assert::same(403,$result['_http_status']);
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        });
    }

    public function testSignedHumanApprovalsReplayRecoverAndExecuteTheExactUsocProposal(): void
    {
        [$db]=$this->fixture(false);
        $this->withApi(true,function($client)use($db):void{
            $status=$client->courseChangeExecutionStatus('operator',['ADMIN'],'current-change');
            Assert::same(true,$status['execution']['capabilities']['approve_fiscal']);
            Assert::same(true,$status['execution']['capabilities']['submit_fiscal_execution']);
            Assert::same(false,$status['execution']['can_execute']);
            $proposal=$client->courseChangeFiscalProposal('operator',['ADMIN'],'current-change')['proposal']; $events=[];
            foreach (['student','entity'] as $role) {
                $input=['request_id'=>'current-change','payer_role'=>$role,'approval_request_id'=>'human-'.$role,
                    'proposal_fingerprint'=>$proposal['payers'][$role]['proposal_fingerprint'],'invoice_type'=>'R4',
                    'legal_basis'=>'Synthetic human selected fiscal basis for this payer',
                    'business_facts'=>'Verified synthetic course change for independently identified payer'];
                $first=$client->courseChangeFiscalApproval('operator',['ADMIN'],$input);
                Assert::same(200,$first['_http_status']);
                $repeat=$client->courseChangeFiscalApproval('operator',['ADMIN'],$input);
                Assert::same(200,$repeat['_http_status']); Assert::same(true,$repeat['approval']['idempotency_reused']);
                Assert::same($first['approval']['decision_event_uuid'],$repeat['approval']['decision_event_uuid']);
                $recovered=$client->courseChangeFiscalApproval('operator',['ADMIN'],[
                    'request_id'=>'current-change','payer_role'=>$role,'approval_request_id'=>'human-'.$role],true);
                Assert::same(200,$recovered['_http_status']);
                Assert::same($first['approval']['decision_event_uuid'],$recovered['approval']['decision_event_uuid']);
                $events[$role]=$first['approval']['decision_event_uuid'];
            }
            Assert::same(2,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            $result=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,['effective_at'=>'2026-10-26 12:00:00','fiscal_approvals'=>$events]);
            Assert::same(200,$result['_http_status']); Assert::same('COMPLETED',$result['execution']['state']);
            Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            $status=$client->courseChangeExecutionStatus('operator',['ADMIN'],'current-change');
            Assert::same(false,$status['execution']['capabilities']['approve_fiscal']);
            Assert::same(false,$status['execution']['capabilities']['submit_fiscal_execution']);
        },['SIF_UC074_CLASSIFICATION_ENABLED'=>'1','SIF_UC074_CLASSIFICATION_WRITE_ROLES'=>'ADMIN']);
    }

    public function testApprovalNeedsItsOwnUc074GateAndOwnerBeforeAnyAuditWrite(): void
    {
        [$db]=$this->fixture(false);
        $this->withApi(true,function($client)use($db):void{
            $status=$client->courseChangeExecutionStatus('operator',['ADMIN'],'current-change');
            Assert::same(false,$status['execution']['capabilities']['approve_fiscal']);
            Assert::same(true,$status['execution']['capabilities']['submit_fiscal_execution']);
            $r=$client->courseChangeFiscalApproval('operator',['ADMIN'],['request_id'=>'current-change','payer_role'=>'student','approval_request_id'=>'denied']);
            Assert::same(403,$r['_http_status']);
            $r=$client->courseChangeFiscalApproval('other',['ADMIN'],['request_id'=>'current-change','payer_role'=>'student','approval_request_id'=>'denied']);
            Assert::same(403,$r['_http_status']);
            Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
        },['SIF_UC074_CLASSIFICATION_ENABLED'=>'0']);
    }

    public function testHumanApprovalRejectsClientPricingStaleProposalAndMissingClassification(): void
    {
        [$db]=$this->fixture(false);
        $this->withApi(true,function($client)use($db):void{
            $proposal=$client->courseChangeFiscalProposal('operator',['ADMIN'],'current-change')['proposal'];
            $input=['request_id'=>'current-change','payer_role'=>'student','approval_request_id'=>'invalid-human',
                'proposal_fingerprint'=>$proposal['payers']['student']['proposal_fingerprint'],'invoice_type'=>'R4',
                'legal_basis'=>'Synthetic explicit legal basis','business_facts'=>'Synthetic independently reviewed business facts'];
            foreach ([['amount'=>'-1.00'],['invoice_type'=>''],['proposal_fingerprint'=>str_repeat('0',64)]] as $bad) {
                $r=$client->courseChangeFiscalApproval('operator',['ADMIN'],array_replace($input,$bad));
                Assert::same(isset($bad['proposal_fingerprint'])?409:422,$r['_http_status']);
            }
            $missing=$client->courseChangeFiscalApproval('operator',['ADMIN'],['request_id'=>'current-change','payer_role'=>'entity','approval_request_id'=>'invalid-human'],true);
            Assert::same(null,$missing['approval']);
            Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        },['SIF_UC074_CLASSIFICATION_ENABLED'=>'1','SIF_UC074_CLASSIFICATION_WRITE_ROLES'=>'ADMIN']);
    }

    public function testUnissuedEntityUsesExplicitPostalRecipientAndOnlyStudentApproval(): void
    {
        [$db]=$this->fixture(false,false);
        $this->withApi(true,function($client)use($db):void{
            $proposal=$client->courseChangeFiscalProposal('operator',['ADMIN'],'current-change')['proposal'];
            Assert::same(false,$proposal['payers']['entity']['requires_uc74_approval']);
            $approved=$client->courseChangeFiscalApproval('operator',['ADMIN'],['request_id'=>'current-change','payer_role'=>'student',
                'approval_request_id'=>'student-without-old-entity','proposal_fingerprint'=>$proposal['payers']['student']['proposal_fingerprint'],
                'invoice_type'=>'R4','legal_basis'=>'Synthetic human selected fiscal justification','business_facts'=>'Synthetic independently verified change without issued entity source invoice']);
            Assert::same(200,$approved['_http_status']);
            $input=['effective_at'=>'2026-10-26 12:00:00','fiscal_approvals'=>['student'=>$approved['approval']['decision_event_uuid']],
                'entity_billing'=>['name'=>'USOC Test','nif'=>'G00000000','address'=>'Carrer Entitat 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'usoc@example.test']];
            $result=$client->executeCourseChange('operator',['ADMIN'],'current-change',89,$input);
            Assert::same(200,$result['_http_status']); Assert::same('COMPLETED',$result['execution']['state']);
            Assert::same(null,$result['execution']['entity']['source_invoice_uuid']);
            Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        },['SIF_UC074_CLASSIFICATION_ENABLED'=>'1','SIF_UC074_CLASSIFICATION_WRITE_ROLES'=>'ADMIN']);
    }

    public function testRecoveryDoesNotOfferStaleApprovalAfterSourceChanges(): void
    {
        [$db]=$this->fixture(false);
        $this->withApi(true,function($client)use($db):void{
            $proposal=$client->courseChangeFiscalProposal('operator',['ADMIN'],'current-change')['proposal'];
            $input=['request_id'=>'current-change','payer_role'=>'student','approval_request_id'=>'stale-reviewed-source',
                'proposal_fingerprint'=>$proposal['payers']['student']['proposal_fingerprint'],'invoice_type'=>'R4',
                'legal_basis'=>'Synthetic explicit legal justification','business_facts'=>'Synthetic facts reviewed before an external source modification'];
            Assert::same(200,$client->courseChangeFiscalApproval('operator',['ADMIN'],$input)['_http_status']);
            $db->prepare('UPDATE factura SET BILLING_EMAIL=? WHERE UUID_FACTURA=?')->execute(['changed@example.test',$proposal['payers']['student']['invoice_uuid']]);
            $recovered=$client->courseChangeFiscalApproval('operator',['ADMIN'],['request_id'=>'current-change','payer_role'=>'student','approval_request_id'=>'stale-reviewed-source'],true);
            Assert::same(200,$recovered['_http_status']); Assert::same(null,$recovered['approval']); Assert::same(true,$recovered['review_required']);
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        },['SIF_UC074_CLASSIFICATION_ENABLED'=>'1','SIF_UC074_CLASSIFICATION_WRITE_ROLES'=>'ADMIN']);
    }

    public function testNotificationRecipientIsServerResolvedAndOwned(): void
    {
        [$db]=$this->fixture(false);
        $web=new \PDO((string)getenv('SIF_LEGACY_DB_DSN'),(string)getenv('SIF_LEGACY_DB_USER'),(string)getenv('SIF_LEGACY_DB_PASSWORD'),[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
        $web->exec("ALTER TABLE inscripcions ADD CORREU VARCHAR(180) DEFAULT 'student@example.test'");
        $this->withApi(true,function($client)use($web):void{
            $result=$client->courseChangeNotificationRecipient('operator',['ADMIN'],'current-change');
            Assert::same(true,$result['ok']); Assert::same(hash('sha256','student@example.test'),$result['recipient']['recipient_hash']);
            Assert::same(false,str_contains(json_encode($result),'student@example.test'));
            $denied=$client->courseChangeNotificationRecipient('other',['ADMIN'],'current-change');Assert::same(403,$denied['_http_status']);
            $web->exec("UPDATE inscripcions SET CORREU='other@example.test' WHERE ID=(SELECT x.ID FROM (SELECT MAX(ID) AS ID FROM inscripcions) x)");
            $changed=$client->courseChangeNotificationRecipient('operator',['ADMIN'],'current-change');Assert::same(409,$changed['_http_status']);
        });
    }

    public function testCancellationStatusDistinguishesAbsenceFromWrongOperationAndOwner(): void
    {
        [$db]=$this->fixture(false);
        $this->withApi(true,function($client):void{
            $absent=$client->cancellationExecutionStatus('operator',['ADMIN'],'not-created-yet');
            Assert::same(true,$absent['ok']);Assert::same('NOT_FOUND',$absent['resolution']);Assert::same(null,$absent['execution']);
            Assert::same('not-created-yet',$absent['request_id']);
            $otherOperation=$client->cancellationExecutionStatus('operator',['ADMIN'],'current-change');Assert::same(409,$otherOperation['_http_status']);
            $otherActor=$client->cancellationExecutionStatus('another',['ADMIN'],'current-change');Assert::same(403,$otherActor['_http_status']);
        });
    }

    private function withApi(bool $enabled,callable $test,array $overrides=[]):void
    {
        require_once dirname(__DIR__,3).'/intranet/SifInternalUsocClient.php';
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        if($socket===false)throw new \RuntimeException($error);
        $address=stream_socket_get_name($socket,false);fclose($socket);
        $log=tempnam(sys_get_temp_dir(),'uc013-execution-http-');$server=null;$allow=getenv('SIF_INTERNAL_API_ALLOW_HTTP');
        try {
            $env=array_merge(getenv(),['SIF_INTERNAL_API_KEY_ID'=>'fixture-key','SIF_INTERNAL_API_SECRET'=>'fixture-synthetic-secret',
                'SIF_USOC_MANAGE_ROLES'=>'ADMIN','SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED'=>$enabled?'1':'0',
                'SIF_USOC_COURSE_CHANGE_WRITE_ROLES'=>'ADMIN','SIF_USOC_AEAT_EXEMPTION_REASON'=>'E1',
                'SIF_UC005_RECTIFICATION_ENABLED'=>'1','SIF_RECTIFICATION_WRITE_ROLES'=>'ADMIN','SIF_UC074_POLICY_VERSION'=>'UC074-TEST-2026-10'],$overrides);
            $server=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__,2).'/public'],[['pipe','r'],['file',$log,'a'],['file',$log,'a']],$pipes,null,$env);
            if(!is_resource($server))throw new \RuntimeException('Could not start signed execution fixture');fclose($pipes[0]);
            for($i=0;$i<100;++$i){$ready=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);if($ready!==false){fclose($ready);break;}usleep(20000);}
            putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
            $client=new \SifInternalUsocClient('http://'.$address.'/api/usoc/manage.php','/api/usoc/manage.php','fixture-key','fixture-synthetic-secret');
            $test($client);
        }finally{
            putenv($allow===false?'SIF_INTERNAL_API_ALLOW_HTTP':'SIF_INTERNAL_API_ALLOW_HTTP='.$allow);
            if(is_resource($server)){proc_terminate($server);proc_close($server);}unlink($log);
        }
    }

    private function fixture(bool $approve,bool $withEntity=true): array
    {
        $db=TestDatabase::fresh(); $cases=new UsocFinancingCaseRepository(new UuidGenerator());
        $uuids=[];
        foreach (['student'=>'10.00','entity'=>'70.00'] as $role=>$amount) {
            if ($role==='entity' && !$withEntity) continue;
            $payload=Fixtures::invoicePayload(['idempotency_key'=>'UC013|SOURCE|'.strtoupper($role),'source_channel'=>'INTRANET']);
            foreach (['import_base','taxable_base','total'] as $field) $payload['totals'][$field]=$amount;
            foreach (['unit_price','base','import_base','taxable_base','total'] as $field) $payload['lines'][0][$field]=$amount;
            $payload['lines'][0]['source_id']=88;
            $payload['relations']=[['source_type'=>'INSCRIPCIO','source_id'=>88,'idpag'=>188,'relation_type'=>$role==='student'?'ORIGIN':'USOC_ENTITY','visible_alumne'=>$role==='student'?1:0]];
            $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);$uuids[$role]=$invoice['uuid_factura'];
            RegisterPaymentTest::paymentServiceFor($db)->registerPayment(['idempotency_key'=>'UC013|PAY|'.$role,'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET','amount'=>$role==='student'?'10.00':'25.00','movement_date'=>'2026-10-26 09:00:00','allocations'=>[['allocation_type'=>'PAYMENT','uuid_factura'=>$invoice['uuid_factura'],'amount'=>$role==='student'?'10.00':'25.00']]]);
        }
        $cases->recordStudentInvoice($db,88,188,$uuids['student'],'10.00','70.00','source');
        if ($withEntity) $cases->recordEntityInvoice($db,88,188,$uuids['student'],$uuids['entity'],'10.00','70.00','source');
        $repo=new UsocLifecycleExecutionRepository(new UuidGenerator());
        $target=['year'=>'2027','month'=>'01','course'=>'DEST','title'=>'Destination course','kind'=>'COURSE','price_id'=>2,
            'target_standard_course_amount'=>'90.00','target_student_course_amount'=>'10.00','management_fee'=>'0.00',
            'contract_quote'=>['base_amount'=>'120.00','discount_amount'=>'30.00','contract_amount'=>'90.00','student_amount'=>'10.00','entity_amount'=>'80.00','contract_ref'=>'contract','approval_ref'=>'descomptes:7|approved']];
        (new UsocCourseChangeExecutionPreparationService(new UsocCourseChangePreviewService(new UsocLifecyclePlanService($cases,new UsocLifecycleGuardService($cases)),new UsocCourseChangeTargetResolver(),new UsocCourseChangeFundPlanService()),$repo))->prepare($db,88,188,'current-change','operator',['ADMIN'],$target);
        (new UsocCourseChangeDestinationBindingService($repo))->bind($db,'current-change',88,188,89,189,'SIF-USOC-CC:'.str_repeat('a',32),'10.00');
        // Seed the already-completed academic operation in an isolated WEB fixture;
        // handoff still runs the real SELECT/quote/identity verifier.
        $config=require dirname(__DIR__,2).'/config/sif.php';
        $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        if ($web->query('SELECT DATABASE()')->fetchColumn()!=='sif_legacy_test') throw new \RuntimeException('Dedicated WEB fixture required');
        foreach (['inscripcions','usoc_enrollment_contract_quote','usoc_enrollment_quote_revocation'] as $table) $web->exec('DROP TABLE IF EXISTS '.$table);
        $web->exec("CREATE TABLE inscripcions(ID BIGINT,IDPAG BIGINT,DNI VARCHAR(30),USOC_PAYMENT_MODEL VARCHAR(30),`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),A_PAGAR DECIMAL(12,2),PAGAMENT DECIMAL(12,2),TIPUS_DESC INT,VALID_DESC INT,`INSC CURS` VARCHAR(2),DATA_BAIXA DATETIME,OBSERVACIONS TEXT)");
        $web->exec("INSERT INTO inscripcions VALUES(88,188,'12345678Z','ENTITY_FINANCING',2026,'10','SOURCE',10,0,4,1,'C',NOW(),''),(89,189,'12345678Z','ENTITY_FINANCING',2027,'01','DEST',10,0,4,1,'0',NULL,'SIF-USOC-CC:".str_repeat('a',32)." SIF_USOC_CC_ACADEMIC_COMPLETE:".str_repeat('a',32)."')");
        $web->exec('CREATE TABLE usoc_enrollment_contract_quote(ID INT,ID_INSC BIGINT,IDPAG BIGINT,ID_PREU INT,COURSE_YEAR INT,COURSE_MONTH VARCHAR(16),COURSE_CODE VARCHAR(64),CONTRACT_REF VARCHAR(100),APPROVAL_REF VARCHAR(180),APPROVED_BY VARCHAR(100),APPROVED_AT DATETIME,VALID_UNTIL DATETIME NULL,BASE_AMOUNT DECIMAL(12,2),DISCOUNT_AMOUNT DECIMAL(12,2),CONTRACT_AMOUNT DECIMAL(12,2),STUDENT_AMOUNT DECIMAL(12,2),ENTITY_AMOUNT DECIMAL(12,2))');
        $web->exec('CREATE TABLE usoc_enrollment_quote_revocation(QUOTE_ID INT)');
        $web->exec("INSERT INTO usoc_enrollment_contract_quote VALUES(1,89,189,2,2027,'01','DEST','contract','descomptes:7|approved','operator','2020-01-01',NULL,120,30,90,10,80)");
        (new UsocCourseChangeLegacyHandoffService($repo))->confirm($db,$web,'current-change','operator');
        $config['usoc']['course_change_execution_enabled']=true;$config['usoc']['course_change_write_roles']=['ADMIN'];
        $config['usoc']['aeat_exemption_reason']='E1';$config['rectification']=['enabled'=>true,'write_roles'=>['ADMIN']];
        $config['fiscal_correction']['policy_version']='UC074-TEST-2026-10';
        $service=UsocCourseChangeServiceFactory::create($db,$config,true);
        $input=['effective_at'=>'2026-10-26 10:00:00','fiscal_approvals'=>[]];
        if ($approve) {
            $proposal=$service->fiscalProposal($db,'current-change','operator');
            $approvalService=new FiscalCorrectionApprovalService(new ManualPaymentInvoiceRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),new FiscalRectificationTypeCompatibility(),new FiscalCorrectionSourceGuard(),new FiscalCorrectionSourceFingerprint(),new RectificationDecisionFingerprint(),'test');
            foreach (['student','entity'] as $role) {
                if (!isset($uuids[$role])) continue;
                $actor=(new InternalFiscalCorrectionScopeResolver(['ADMIN']))->resolve(['actor_id'=>'operator','roles'=>['ADMIN'],'request_id'=>'UC074.current-change.'.$role]);
                $approved=$approvalService->approve($db,$actor,$uuids[$role],$proposal['payers'][$role]['correction'],[
                    'decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'CANVI_CURS','policy_version'=>'UC074-TEST-2026-10','invoice_type'=>'R4','rectification_mode'=>'DIFERENCIES'],
                    ['legal_basis'=>'Synthetic test-only human-selected basis','business_facts'=>'Verified course change fixture; each payer independently approved']);
                $input['fiscal_approvals'][$role]=$approved['decision_event_uuid'];
            }
        }
        return [$db,$service,$input];
    }
}
