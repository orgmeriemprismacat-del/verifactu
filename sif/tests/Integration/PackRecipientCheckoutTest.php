<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use PDO;
use Prisma\Sif\Domain\{UuidGenerator, HashCalculator};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{RedsysPaymentIntentRepository, RedsysNotificationRepository, LegacyPackSnapshotRepository, NotificationOutboxRepository, InvoiceRepository, FiscalSequenceRepository, CommercialOperationRepository};
use Prisma\Sif\Service\{RedsysPackPaymentIntentService, RedsysPaymentIntentService, PackBillingConfirmationPolicy, RedsysPackInvoiceService, LegacyPackInvoicePayloadBuilder, RedsysInvoicePayloadBuilder, PackPaymentNotificationService, PackRecipientSettlementScope, InvoicePayloadValidator, FiscalYearResolver};
use Prisma\Sif\Tests\Support\{Assert, TestDatabase};

/** Actual PACK intent -> signed-receipt worker -> invoice/funds/outbox, MySQL8. */
final class PackRecipientCheckoutTest
{
    private function run(callable $test): void
    {
        $flags = ['SIF_ENV'=>'test', 'SIF_SHARED_RECEIPT_ATOMIC_ENABLED'=>'1',
            'SIF_UC088_RECIPIENT_CHECKOUT_ENABLED'=>'1', 'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'=>'1'];
        $before=[];
        foreach($flags as $key=>$value){$before[$key]=getenv($key);putenv($key.'='.$value);}
        try{$test(TestDatabase::fresh());}
        finally{foreach($before as $key=>$value)putenv($value===false?$key:$key.'='.$value);}
    }

    private function input(PDO $db, string $order, string $amount, array $ids, string $nif='B12345678'): array
    {
        $snapshot=(new \ReflectionMethod(RedsysPackPaymentIntentServiceTest::class,'snapshot'))
            ->invoke(new RedsysPackPaymentIntentServiceTest());
        $snapshot['billing']['province']='Barcelona';
        $snapshot['uc088_selection']=$ids;
        $paid=(string)$db->query("SELECT COALESCE(SUM(IMPORT),0.00) FROM payment_transaction WHERE TIPUS_MOVIMENT='CHARGE'")->fetchColumn();
        $snapshot['legacy_paid_before']=$paid;
        $cents=(int)str_replace('.','',$paid);
        $pending=21000-$cents;
        $snapshot['legacy_pending_amount']=intdiv($pending,100).'.'.str_pad((string)($pending%100),2,'0',STR_PAD_LEFT);
        $scope=PackBillingConfirmationPolicy::scope($snapshot,910,77,$amount);
        $confirmation=['billing'=>array_replace($snapshot['billing'],['name'=>'Empresa '.$nif,'nif'=>$nif]),
            'payer'=>['name'=>'Maria Exemple','document'=>'12345678Z','source'=>'PAY_CHECKOUT_DECLARED'],
            'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'pack_scope'=>$scope,
            'recipient_payment_scope'=>['idpag'=>910,'pack_id'=>77,'recipient_key'=>'NIF:'.$nif,
                'receipt_amount'=>$amount,'inscription_ids'=>$ids,'snapshot_sha256'=>$scope['snapshot_sha256']]];
        return ['idpag'=>910,'source_type'=>'PACK','source_id'=>'77','expected_amount'=>$amount,
            'currency'=>'EUR','terminal'=>'1','ds_order'=>$order,'snapshot'=>$snapshot,
            'billing_confirmation'=>$confirmation,'created_by'=>'uc088-checkout-test'];
    }

    private function intents(): RedsysPackPaymentIntentService
    {
        return new RedsysPackPaymentIntentService(new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()));
    }

    private function worker(PDO $db): RedsysPackInvoiceService
    {
        $notifications=new RedsysNotificationRepository();
        return new RedsysPackInvoiceService($notifications,new LegacyPackSnapshotRepository(),
            new LegacyPackInvoicePayloadBuilder(),new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),new PackPaymentNotificationService(new NotificationOutboxRepository(new UuidGenerator())));
    }

    private function frozen(PDO $db, string $order): array
    {
        $q=$db->prepare('SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER=?');$q->execute([$order]);
        return json_decode($q->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
    }

    private function settle(PDO $db, array $input): array
    {
        $intent=$this->intents()->create($db,$input);
        $retry=$this->intents()->create($db,array_replace($input,['ds_order'=>'910099999999']));
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same($intent['ds_order'],$retry['ds_order']);
        (new RedsysNotificationRepository())->recordReceived($db,$intent['ds_order'],910,
            $input['expected_amount'],'0000',true,['source'=>'synthetic-local-bank-fixture','currency_code'=>'978','terminal'=>'1'],'VALIDATED');
        $worker=$this->worker($db);$frozen=$this->frozen($db,$intent['ds_order']);
        $first=$worker->issueFromIntentSnapshot($db,$intent['ds_order'],$frozen);
        $again=$worker->issueFromIntentSnapshot($db,$intent['ds_order'],$frozen);
        Assert::same($first['uuid_payment'],$again['uuid_payment']);
        Assert::same(true,$again['idempotency_reused']);
        return $first;
    }

    private function counts(PDO $db): array
    {
        $counts=[];
        foreach(['factura','factura_registres','fiscal_sequence','payment_transaction','payment_allocation',
            'enrollment_fund_movement','shared_receipt_fund_ownership','notification_outbox','fiscal_queue'] as $table){
            $counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        }
        return $counts;
    }

    public function testAlternatingRecipientsPartialBalancesAndReplays(): void
    {
        $this->run(function(PDO $db): void{
            foreach([['80.00',[501],'B12345678'],['50.00',[502],'B87654321'],
                ['40.00',[502],'B87654321'],['40.00',[501],'B12345678']] as $i=>[$amount,$ids,$nif]){
                $input=$this->input($db,'91000000000'.($i+1),$amount,$ids,$nif);
                $result=$this->settle($db,$input);
                $q=$db->prepare('SELECT DISTINCT f.BILLING_NIF_CIF FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.UUID_PAYMENT=?');$q->execute([$result['uuid_payment']]);
                Assert::same([$nif],$q->fetchAll(PDO::FETCH_COLUMN));
                $q=$db->prepare('SELECT DISTINCT ID_INSC_DESTI FROM enrollment_fund_movement WHERE UUID_PAYMENT=?');$q->execute([$result['uuid_payment']]);
                Assert::same($ids,array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)));
            }
            Assert::same(4,$this->counts($db)['payment_transaction']);
            Assert::same(4,$this->counts($db)['notification_outbox']);
            Assert::same('210.00',$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('210.00',$db->query('SELECT SUM(IMPORT) FROM enrollment_fund_movement')->fetchColumn());
            Assert::same('30.00',$db->query('SELECT SUM(DESC_IMPORT) FROM factura_linia WHERE TOTAL<0')->fetchColumn());
            Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$this->input($db,'910000000005','0.01',[501])),409);
        });
    }

    public function testOneReceiverCanCoverMultipleEnrollments(): void
    {
        $this->run(function(PDO $db): void{
            $this->settle($db,$this->input($db,'910000000011','150.00',[501,502]));
            $this->settle($db,$this->input($db,'910000000012','60.00',[502]));
            Assert::same(2,$this->counts($db)['factura']);
            Assert::same(3,$this->counts($db)['enrollment_fund_movement']);
            Assert::same('210.00',$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
        });
    }

    public function testChangedReceiverForeignSelectionAndOverpaymentAreRejected(): void
    {
        $this->run(function(PDO $db): void{
            $this->settle($db,$this->input($db,'910000000021','80.00',[501]));$before=$this->counts($db);
            foreach([['40.00',[501],'B87654321'],['50.00',[501],'B12345678'],
                ['10.00',[999],'B12345678'],['10.00',[501,501],'B12345678'],['20.00',[501,502],'B12345678']] as [$amount,$ids,$nif]){
                Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$this->input($db,'910000000022',$amount,$ids,$nif)));
                Assert::same($before,$this->counts($db));
            }
            foreach(['source_id'=>['77'],'idpag'=>['910'],'ds_order'=>['910000000022']] as $field=>$value){
                $bad=$this->input($db,'910000000022','40.00',[501]);$bad[$field]=$value;
                Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$bad));
            }
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        });
    }

    public function testPendingOrdersCannotChangeSelectionRecipientOrExpiry(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000031','40.00',[501]);$this->intents()->create($db,$input);
            foreach([[[502],'B12345678'],[[501],'B87654321']] as [$ids,$nif]){
                Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$this->input($db,'910000000032','40.00',$ids,$nif)),409);
            }
            $db->exec("UPDATE redsys_payment_intent SET EXPIRES_AT='2020-01-01 00:00:00'");
            Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$input),409);
            Assert::same(0,$this->counts($db)['payment_transaction']);
        });
    }

    public function testCallbackBeforeWorkerBlocksAnotherBankOrder(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000041','40.00',[501]);$this->intents()->create($db,$input);
            (new RedsysNotificationRepository())->recordReceived($db,'910000000041',910,'40.00','0000',true,[],'VALIDATED');
            Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$this->input($db,'910000000042','40.00',[502],'B87654321')),409);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        });
    }

    public function testUnsignedAndAlteredSnapshotsCannotSettle(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000051','40.00',[501]);$this->intents()->create($db,$input);
            $n=new RedsysNotificationRepository();$n->recordReceived($db,'910000000051',910,'40.00','0000',false,[],'RECEIVED');
            $snapshot=$this->frozen($db,'910000000051');$before=$this->counts($db);
            Assert::throws(SifException::class,fn()=>$this->worker($db)->issueFromIntentSnapshot($db,'910000000051',$snapshot),409);
            Assert::same($before,$this->counts($db));
            $db->exec("UPDATE redsys_notifications SET SIGNATURE_VALID=1, STATUS='VALIDATED'");
            $snapshot['uc088_scope']['inscription_ids']=[502];
            Assert::throws(SifException::class,fn()=>$this->worker($db)->issueFromIntentSnapshot($db,'910000000051',$snapshot),409);
            Assert::same($before,$this->counts($db));
        });
    }

    public function testStaleWebPaidProjectionFailsBeforeBank(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000061','40.00',[501]);
            $this->settle($db,$input);
            $stale=$this->input($db,'910000000062','40.00',[502],'B87654321');
            $stale['snapshot']=$input['snapshot'];
            $scope=PackBillingConfirmationPolicy::scope($stale['snapshot'],910,77,'40.00');
            $stale['billing_confirmation']['pack_scope']=$scope;
            $stale['billing_confirmation']['recipient_payment_scope']['snapshot_sha256']=$scope['snapshot_sha256'];
            Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$stale),409);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        });
    }

    private function preinvoice(PDO $db,array $snapshot,string $amount,array $lineAmounts): string
    {
        $db->beginTransaction();
        try{
            $operation=$snapshot['operation']['uuid'];$scope=new PackRecipientSettlementScope($snapshot);
            $frozen=$scope->lockCommercialCoverage($db,$operation,910);$net=[];
            foreach($frozen['lines'] as $line)if(isset($lineAmounts[$line['id_insc']]))$net[$line['uuid_line']]=$lineAmounts[$line['id_insc']];
            $built=$scope->buildInvoice($frozen,['uc088_new_net'=>$net,'new_invoice_amount'=>$amount]);
            $payload=(new InvoicePayloadValidator())->validate(['idempotency_key'=>'TEST|UC088|PREINVOICE',
                'series'=>'A','year'=>(new FiscalYearResolver())->resolveNewInvoiceYear(null),'type'=>'F1',
                'source_type'=>'PACK','source_channel'=>'REDSYS','created_by'=>'uc088-preinvoice-test',
                'billing'=>$snapshot['confirmed_billing'],'totals'=>$built['totals'],'lines'=>$built['lines'],
                'shared_net_line_links'=>$built['shared_net_line_links'],'uuid_operation'=>$operation,
                'relations'=>[['source_type'=>'PACK','source_id'=>77,'idpag'=>910,'visible_alumne'=>0]]]);
            $invoices=new InvoiceRepository(new UuidGenerator(),new HashCalculator());
            $sequence=(new FiscalSequenceRepository())->next($db,'A',$payload['year']);
            $created=$invoices->createInvoiceGraph($db,$payload,$sequence,$invoices->lockChainState($db),true);
            (new CommercialOperationRepository())->linkOrVerifyFiscalInvoice($db,$operation,$created['uuid_factura']);
            $db->commit();return $created['uuid_factura'];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public function testPreinvoiceAndNewCoverageShareOneRecipientAndCharge(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000071','150.00',[501,502]);$this->intents()->create($db,$input);
            $this->preinvoice($db,$this->frozen($db,$input['ds_order']),'100.00',[501=>'100.00']);
            $first=$this->settle($db,$input);
            Assert::same(2,$first['fiscal_document_count']);
            Assert::same(1,$this->counts($db)['payment_transaction']);
            Assert::same(2,$this->counts($db)['payment_allocation']);
            $this->settle($db,$this->input($db,'910000000072','60.00',[502]));
            Assert::same('210.00',$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
        });
    }

    public function testFullyPreinvoicedFamilyIsPaidWithoutNewInvoice(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000081','150.00',[501,502]);$this->intents()->create($db,$input);
            $this->preinvoice($db,$this->frozen($db,$input['ds_order']),'210.00',[501=>'120.00',502=>'90.00']);
            $this->settle($db,$input);
            $this->settle($db,$this->input($db,'910000000082','60.00',[502]));
            Assert::same(1,$this->counts($db)['factura']);
            Assert::same(2,$this->counts($db)['payment_transaction']);
            Assert::same('PAID',$db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
        });
    }

    public function testOutboxFailureRollsBackFiscalAndEconomicWrites(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000091','40.00',[501]);$this->intents()->create($db,$input);
            (new RedsysNotificationRepository())->recordReceived($db,$input['ds_order'],910,'40.00','0000',true,[],'VALIDATED');
            $db->exec("CREATE TRIGGER uc088_test_outbox_failure BEFORE INSERT ON notification_outbox FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC088 synthetic outbox failure'");
            $before=$this->counts($db);
            try{
                Assert::throws(\Throwable::class,fn()=>$this->worker($db)->issueFromIntentSnapshot($db,$input['ds_order'],$this->frozen($db,$input['ds_order'])));
                Assert::same($before,$this->counts($db));
            }finally{$db->exec('DROP TRIGGER IF EXISTS uc088_test_outbox_failure');}
            $this->worker($db)->issueFromIntentSnapshot($db,$input['ds_order'],$this->frozen($db,$input['ds_order']));
            Assert::same(1,$this->counts($db)['payment_transaction']);
        });
    }
    public function testPostcommitProjectionFailureCanRetryWithoutAnotherCharge(): void
    {
        $this->run(function(PDO $db): void{
            $first=$this->settle($db,$this->input($db,'910000000101','80.00',[501]));
            $this->settle($db,$this->input($db,'910000000102','50.00',[502],'B87654321'));
            $legacy=TestDatabase::connect();
            $legacy->exec("CREATE TEMPORARY TABLE inscripcions (ID INT PRIMARY KEY, IDPAG INT, TIPUS_INSC CHAR(1), A_PAGAR DECIMAL(12,2), PAGAMENT DECIMAL(12,2), `DATA PAG` VARCHAR(32), `INSC CURS` CHAR(1), CONSTRAINT uc088_projection_fail CHECK (ID<>502 OR PAGAMENT=0)) ENGINE=InnoDB");
            $legacy->exec("INSERT INTO inscripcions VALUES (501,910,'P',120,0,'','M'),(502,910,'P',90,0,'','M')");
            $projection=new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService();
            $before=$this->counts($db);
            Assert::throws(\Throwable::class,fn()=>$projection->sync($db,$legacy,$first['shared_receipt_sync']));
            Assert::same('0.00',$legacy->query('SELECT PAGAMENT FROM inscripcions WHERE ID=501')->fetchColumn());
            $legacy->exec('ALTER TABLE inscripcions DROP CHECK uc088_projection_fail');
            $replay=$this->worker($db)->issueFromIntentSnapshot($db,'910000000101',$this->frozen($db,'910000000101'));
            Assert::same(true,$replay['idempotency_reused']);
            $projection->sync($db,$legacy,$replay['shared_receipt_sync']);
            $projection->sync($db,$legacy,$replay['shared_receipt_sync']);
            Assert::same(['80.00','50.00'],$legacy->query('SELECT PAGAMENT FROM inscripcions ORDER BY ID')->fetchAll(PDO::FETCH_COLUMN));
            Assert::same($before,$this->counts($db));
        });
    }

    public function testConcurrentWorkersCommitExactlyOneCharge(): void
    {
        $this->run(function(PDO $db): void{
            $input=$this->input($db,'910000000111','40.00',[501]);$this->intents()->create($db,$input);
            (new RedsysNotificationRepository())->recordReceived($db,$input['ds_order'],910,'40.00','0000',true,[],'VALIDATED');
            $script=tempnam(sys_get_temp_dir(),'uc088-worker-');
            $code='<?php require '.var_export(dirname(__DIR__).'/bootstrap.php',true).'; '
                .'$fixture=new \\Prisma\\Sif\\Tests\\Integration\\PackRecipientCheckoutTest(); '
                .'$db=\\Prisma\\Sif\\Tests\\Support\\TestDatabase::connect(); '
                .'$worker=(new ReflectionMethod($fixture,"worker"))->invoke($fixture,$db); '
                .'$snapshot=(new ReflectionMethod($fixture,"frozen"))->invoke($fixture,$db,"910000000111"); '
                .'$result=$worker->issueFromIntentSnapshot($db,"910000000111",$snapshot); '
                .'echo json_encode([$result["uuid_payment"],$result["idempotency_reused"]],JSON_THROW_ON_ERROR);';
            file_put_contents($script,$code);$processes=[];
            try{
                for($i=0;$i<2;$i++){
                    $process=proc_open([PHP_BINARY,$script],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                    if(!is_resource($process))throw new \RuntimeException('Could not start concurrent worker');
                    fclose($pipes[0]);$processes[]=[$process,$pipes];
                }
                $results=[];
                foreach($processes as [$process,$pipes]){
                    $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
                    fclose($pipes[1]);fclose($pipes[2]);
                    Assert::same(0,proc_close($process),$error);$results[]=json_decode($output,true,64,JSON_THROW_ON_ERROR);
                }
                Assert::same($results[0][0],$results[1][0]);
                Assert::same(1,count(array_filter(array_column($results,1))));
                Assert::same(1,$this->counts($db)['payment_transaction']);
                Assert::same(1,$this->counts($db)['notification_outbox']);
            }finally{unlink($script);}
        });
    }

    public function testExpiredScopedOrderRetiresAndLateBankEvidenceBlocksSuccessor(): void
    {
        $this->run(function(PDO $db): void{
            $this->settle($db,$this->input($db,'910000000121','80.00',[501]));
            $this->settle($db,$this->input($db,'910000000122','50.00',[502],'B87654321'));
            $input=$this->input($db,'910000000123','40.00',[501]);$this->intents()->create($db,$input);
            $db->exec("UPDATE redsys_payment_intent SET EXPIRES_AT='2020-01-01 00:00:00' WHERE DS_ORDER='910000000123'");
            $proof=['ds_order'=>'910000000123','bank_verified_unpaid'=>true,'bank_final_closed'=>true,
                'evidence_sha256'=>hash('sha256','synthetic-uc088-unpaid-bank-proof'),
                'bank_reference'=>'synthetic-local-fixture','verified_at'=>gmdate('Y-m-d H:i:s')];
            $retirement=new \Prisma\Sif\Service\VerifiedSharedIntentRetirementService();
            Assert::same(true,$retirement->retire($db,$proof,'uc088-test',false)['eligible']);
            Assert::same(true,$retirement->retire($db,$proof,'uc088-test',true)['retired']);
            $next=$this->input($db,'910000000124','40.00',[501]);
            $successor=$this->intents()->create($db,$next);
            Assert::same('910000000124',$successor['ds_order']);
            $q=$db->prepare("INSERT INTO redsys_signed_callback_evidence (DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,SIGNATURE_VERSION,SIGNED_PAYLOAD_JSON) VALUES (?,?,40.00,'0000','HMAC_SHA256_V1','{}')");
            $q->execute(['910000000123',hash('sha256','synthetic-late-callback')]);
            Assert::throws(SifException::class,fn()=>$this->intents()->create($db,$next),409);
            Assert::same(2,$this->counts($db)['payment_transaction']);
        });
    }

    public function testReturnStatusConfirmsOnlyTheActualRecipientReceipt(): void
    {
        $this->run(function(PDO $db): void{
            $a=$this->settle($db,$this->input($db,'910000000131','120.00',[501]));
            $b=$this->settle($db,$this->input($db,'910000000132','90.00',[502],'B87654321'));
            $queue=new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new UuidGenerator());
            $notifications=new RedsysNotificationRepository();$intents=new RedsysPaymentIntentRepository();
            $status=new \Prisma\Sif\Service\RedsysPackPaymentStatusService($intents,$notifications,$queue);
            foreach(['910000000131'=>$a,'910000000132'=>$b] as $order=>$result){
                $intent=$intents->findByDsOrder($db,(string)$order);$notification=$notifications->findByDsOrder($db,(string)$order);
                $queue->enqueue($db,(int)$notification['ID'],$intent['UUID_INTENT']);
                $now=new \DateTimeImmutable();$claim=$queue->claimByDsOrder($db,(string)$order,'uc088-status-test',$now);
                $queue->markProcessed($db,(int)$claim['ID'],$result,$now,'uc088-status-test',(int)$claim['ATTEMPTS']);
                Assert::same('CONFIRMED',$status->status($db,(string)$order,910,$intent['UUID_INTENT'])['status']);
            }
            // Read-only confirmation must respect the selected subset too.
            $intent=$intents->findByDsOrder($db,'910000000131');
            $frozen=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            $frozen['uc088_scope']['inscription_ids']=[502];$frozen['uc088_selection']=[502];
            $q=$db->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?');
            $q->execute([json_encode($frozen,JSON_THROW_ON_ERROR),$intent['UUID_INTENT']]);
            Assert::same('REVIEW',$status->status($db,'910000000131',910,$intent['UUID_INTENT'])['status']);
        });
    }

    public function testSignedHttpEndpointEnforcesAuthenticationRoleAndReplay(): void
    {
        $this->run(function(PDO $db): void{
            $settings=['SIF_INTERNAL_API_KEY_ID'=>'uc088-local-test',
                'SIF_INTERNAL_API_SECRET'=>'uc088-synthetic-http-secret-not-a-real-credential',
                'SIF_REDSYS_INTENT_CREATE_ROLES'=>'PAY'];$before=[];
            foreach($settings as $key=>$value){$before[$key]=getenv($key);putenv($key.'='.$value);}
            $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$message);
            if($socket===false)throw new \RuntimeException('Could not reserve local HTTP test port');
            $address=stream_socket_get_name($socket,false);fclose($socket);
            $log=tempnam(sys_get_temp_dir(),'uc088-http-');$server=null;
            try{
                $server=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__,2).'/public'],
                    [0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes);
                if(!is_resource($server))throw new \RuntimeException('Could not start local HTTP test server');
                fclose($pipes[0]);$ready=false;
                for($i=0;$i<100;$i++){
                    $probe=@stream_socket_client('tcp://'.$address,$errno,$message,0.05);
                    if(is_resource($probe)){fclose($probe);$ready=true;break;}
                    usleep(10000);
                }
                Assert::same(true,$ready);
                $body=json_encode($this->input($db,'910000000141','40.00',[501]),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $path='/api/redsys/intents/create.php';
                $headers=function(string $roles,bool $valid=true)use($body,$path,$settings):array{
                    $time=(string)time();$request=(new UuidGenerator())->generate();
                    $canonical=implode("\n",['POST',$path,$time,$request,'uc088-http-actor',$roles,hash('sha256',$body)]);
                    return ['Content-Type: application/json','X-SIF-Key-Id: uc088-local-test',
                        'X-SIF-Timestamp: '.$time,'X-SIF-Request-Id: '.$request,'X-SIF-Actor-Id: uc088-http-actor',
                        'X-SIF-Actor-Roles: '.$roles,'X-SIF-Signature: '.($valid?hash_hmac('sha256',$canonical,$settings['SIF_INTERNAL_API_SECRET']):str_repeat('0',64))];
                };
                $post=function(array $headers)use($address,$path,$body):array{
                    $context=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),
                        'content'=>$body,'ignore_errors'=>true,'timeout'=>10]]);
                    $response=file_get_contents('http://'.$address.$path,false,$context);
                    preg_match('/^HTTP\/\S+ ([0-9]{3})/',$http_response_header[0]??'',$match);
                    return [(int)($match[1]??0),json_decode((string)$response,true,64,JSON_THROW_ON_ERROR)];
                };
                Assert::same(401,$post($headers('PAY',false))[0]);
                Assert::same(403,$post($headers('READ_ONLY'))[0]);
                Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                $signed=$headers('PAY');[$code,$result]=$post($signed);
                Assert::same(200,$code);Assert::same(true,$result['ok']);
                Assert::same('910000000141',$result['intent']['ds_order']);
                Assert::same(409,$post($signed)[0]);
                Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                Assert::same(0,$this->counts($db)['payment_transaction']);
            }finally{
                if(is_resource($server)){proc_terminate($server);proc_close($server);}
                unlink($log);
                foreach($before as $key=>$value)putenv($value===false?$key:$key.'='.$value);
            }
        });
    }

}
