<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\{UuidGenerator, HashCalculator, PaymentStatusCalculator, DecimalAmount};
use Prisma\Sif\Repository\{CommercialCourseInvoiceCoverageRepository, CommercialOperationRepository,
    FiscalSequenceRepository, InvoiceRepository, PaymentRepository, RedsysNotificationRepository,
    RedsysPaymentIntentRepository, RedsysCallbackQueueRepository, IncidentRepository,
    LegacyCourseSnapshotRepository, EnrollmentFundMovementRepository};
use Prisma\Sif\Service\{InvoiceService, InvoicePayloadValidator, PaymentService, PaymentPayloadValidator,
    CoursePaymentCommercialStager, CourseIntentSnapshotValidator, CourseEnrollmentFundAllocationService,
    RedsysCourseInvoiceService, RedsysCourseSettlementHandler, LegacyCourseInvoicePayloadBuilder,
    RedsysInvoicePayloadBuilder, RedsysSignatureValidator, RedsysCallbackService};
use Prisma\Sif\Tests\Support\{TestDatabase, Assert, Fixtures};

final class FailingAfterCommittedReceiptIssuer implements \Prisma\Sif\Service\RedsysCourseReceiptIssuer
{
    public function __construct(private \Prisma\Sif\Service\RedsysCourseReceiptIssuer $issuer) {}
    public function sourceType(): string {return 'CURS';}
    public function issueFromIntentSnapshot(\PDO $db,string $order,array $snapshot): array
    {return $this->issuer->issueFromIntentSnapshot($db,$order,$snapshot);}
    public function resumeReceiptSettlement(\PDO $db,string $order,array $snapshot,array $result): array
    {return $this->issuer->resumeReceiptSettlement($db,$order,$snapshot,$result);}
    public function issueReceiptSettlement(\PDO $db,string $order,array $snapshot,string $amount,array $allocations,callable $hook): array
    {
        $this->issuer->issueReceiptSettlement($db,$order,$snapshot,$amount,$allocations,$hook);
        throw new \RuntimeException('Injected failure after commit');
    }
}

final class ReviewedCourseReceiptSettlementTest
{
    private function services(\PDO $db): array
    {
        $invoices = new InvoiceService(new TransactionRunner($db), new InvoicePayloadValidator(),
            new FiscalSequenceRepository(), new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(), new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()),
            courseInvoiceCoverage:new CommercialCourseInvoiceCoverageRepository());
        $funds = new CourseEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
        $issuer = new RedsysCourseInvoiceService(new RedsysNotificationRepository(),
            new LegacyCourseSnapshotRepository(), new LegacyCourseInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder(new RedsysNotificationRepository()), $invoices,
            fundAllocations:$funds);
        $payments = new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        return [$invoices, new RedsysCourseSettlementHandler($issuer,$payments,$funds,new RedsysNotificationRepository()), $payments, $issuer, $funds];
    }

    private function processQueue(\PDO $db,RedsysCourseSettlementHandler $handler,string $order,?\DateTimeImmutable $now=null): array
    {
        $worker=new \Prisma\Sif\Service\RedsysCallbackWorker(new RedsysCallbackQueueRepository(new UuidGenerator()),
            new \Prisma\Sif\Service\RedsysCallbackDispatcher([$handler]),new IncidentRepository(),3);
        $result=$worker->runOneForDsOrder($db,$order,'reviewed-655',$now??new \DateTimeImmutable('+1 minute'));
        if($result===null)throw new \RuntimeException('Queued signed receipt was not claimed');
        return $result;
    }

    private function context(string $start='2026-01-01'): array
    {
        return ['inscription'=>['ID'=>410,'IDPAG'=>700,'ANY'=>2026,'MES'=>'10','CURS'=>'DEMO',
            'NOM'=>'Client','COGNOMS'=>'Exemple','DNI'=>'12345678Z','A_PAGAR'=>'90.00',
            'ADRECA'=>'Carrer Sintetic 1','Codi_Postal'=>'08001','Poblacio'=>'Barcelona',
            'Provincia'=>'Barcelona','CORREU'=>'client@example.test'],
            'course'=>['NOM_CURS'=>'Curs de prova','DATAI'=>$start]];
    }

    private function receipt(\PDO $db,string $order,string $amount,string $prior,
        string $start='2026-01-01',?array $ap=null): array
    {
        $snapshot=$this->context($start);
        $db->beginTransaction();
        try {
            $stager=new CoursePaymentCommercialStager(new UuidGenerator());
            $operation=$ap ?? $stager->stage($db,$snapshot,700,$amount,$prior,'90.00',true,'test-655');
            $snapshot['operation']=['uuid'=>$operation['uuid_operation'],'line_uuid'=>$operation['uuid_operation_line']];
            $snapshot['payment']=['idpag'=>700,'amount'=>$amount,'paid_before'=>$prior,'contract_total'=>'90.00'];
            (new CourseIntentSnapshotValidator())->validate($snapshot,700,'410',$amount);
            $intent=(new UuidGenerator())->generate();
            $db->prepare('INSERT INTO redsys_payment_intent (UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,SOURCE_ID,
                EXPECTED_AMOUNT,CURRENCY,TERMINAL,SNAPSHOT_JSON,STATUS) VALUES (?,?,700,\'CURS\',\'410\',?,\'EUR\',\'1\',?,\'PENDING\')')
                ->execute([$intent,$order,$amount,json_encode($snapshot)]);
            if($ap===null) { $stager->attachIntent($db,$operation['uuid_operation'],$intent); }
            $db->commit();
        } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        $this->authorize($db,$order,$amount);
        return $snapshot;
    }

    private function authorize(\PDO $db,string $order,string $amount): void
    {
        $parameters=base64_encode(json_encode(['Ds_Order'=>$order,'Ds_Amount'=>(string)DecimalAmount::cents($amount),
            'Ds_Response'=>'0000','Ds_Currency'=>'978','Ds_Terminal'=>'1','Ds_MerchantCode'=>'999008881',
            'Ds_TransactionType'=>'0','Ds_Date'=>'10%2F10%2F2026','Ds_Hour'=>'14%3A30']));
        $key='test-key-655-1234';
        $derived=base64_encode(openssl_encrypt($order,'aes-128-cbc',substr($key,0,16),OPENSSL_RAW_DATA,str_repeat("\0",16)));
        $signature=rtrim(strtr(base64_encode(hash_hmac('sha512',$parameters,$derived,true)),'+/','-_'),'=');
        $signed=(new RedsysSignatureValidator($key,'999008881'))->decodeAndVerify([
            'Ds_SignatureVersion'=>'HMAC_SHA512_V2','Ds_MerchantParameters'=>$parameters,'Ds_Signature'=>$signature]);
        (new RedsysCallbackService(new RedsysPaymentIntentRepository(),new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator()),new IncidentRepository()))->receiveAuthorizedCallback($db,$signed);
    }

    public function testRealPrismaStudentCheckoutDiscountFiftyThenForty(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $db->exec('DROP TABLE IF EXISTS inscripcions');
        register_shutdown_function(static fn()=>$db->exec('DROP TABLE IF EXISTS inscripcions'));
        $db->exec('CREATE TABLE inscripcions (
            ID INT PRIMARY KEY, IDPAG INT, ANY INT, MES CHAR(2), CURS VARCHAR(20), DATA_INSC DATETIME,
            NOM VARCHAR(80), COGNOMS VARCHAR(80), DNI VARCHAR(20), A_PAGAR DECIMAL(12,2),
            PAGAMENT DECIMAL(12,2), OBSERVACIONS VARCHAR(255), GENERAT TINYINT DEFAULT 0,
            TIPUS_DESC INT DEFAULT 0, VALID_DESC INT DEFAULT 1, USOC_PAYMENT_MODEL VARCHAR(32),
            ENTITAT BIGINT, TIPUS_INSC VARCHAR(1), FACTURA_RELACIONADA BIGINT, `INSC CURS` VARCHAR(4) DEFAULT "1")');
        $db->exec("INSERT INTO inscripcions (ID,IDPAG,ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,DNI,A_PAGAR,PAGAMENT)
            VALUES (410,700,2026,'10','DEMO','2026-09-30 10:00:00','Client','Exemple','12345678Z',90,0),
            (100,600,2025,'09','OLD','2025-08-20 10:00:00','Client','Exemple','12345678Z',120,120)");
        $db->exec('UPDATE inscripcions SET TIPUS_DESC = 1 WHERE ID = 410');
        $checkout=new \Prisma\Sif\Service\PrismaStudentCourseCheckoutService(
            new \Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository(),
            new \Prisma\Sif\Domain\PrismaStudentDiscountPolicy(),
            new \Prisma\Sif\Service\RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),
            new UuidGenerator());
        $price=['gross_amount'=>'150.00','discount_amount'=>'60.00','net_amount'=>'90.00',
            'course_title'=>'Curs de prova','price_rule_version'=>'PRICE-655',
            'tax_snapshot'=>['regime'=>'EXEMPT','tax'=>'0.00']];
        foreach([['655000000011','50.00','0.00'],['655000000012','40.00','50.00']] as [$order,$amount,$prior]) {
            $checkout->stageAndCreateIntent($db,$db,410,'student:12345678Z',$price,
                ['ds_order'=>$order,'terminal'=>'1','expected_amount'=>$amount,'paid_before'=>$prior,
                'fractional'=>true,'course_start_date'=>'2026-10-11',
                'confirmed_billing'=>Fixtures::invoicePayload()['billing'],
                'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Client Exemple','document'=>'12345678Z'],
                'billing_confirmed_at'=>'2026-10-10T14:29:00Z']);
            $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
            $snapshot=json_decode($intent['SNAPSHOT_JSON'],true);
            $this->authorize($db,$order,$amount);
            $result=$this->processQueue($db,$handler,$order);
            Assert::same($result['uuid_payment'],$handler->issueFromIntentSnapshot($db,$order,$snapshot)['uuid_payment']);
        }
        Assert::same('90.00',(string)$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
        Assert::same('150.00',(string)$db->query("SELECT SUM(TOTAL) FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO'")->fetchColumn());
        Assert::same('60.00',(string)$db->query('SELECT SUM(DESC_IMPORT) FROM factura_linia')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testRealNormalCourseFiftyThenFortyAndDelayedCallbackReplay(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $one=$this->receipt($db,'655000000001','50.00','0.00','2026-10-11');
        $first=$this->processQueue($db,$handler,'655000000001');
        // Bank transaction was before course start, callback arrived later.
        Assert::same('ADVANCE',$first['fiscal_payment_type']);
        $two=$this->receipt($db,'655000000002','40.00','50.00','2026-10-11');
        $second=$this->processQueue($db,$handler,'655000000002');
        Assert::notSame($first['uuid_factura'],$second['uuid_factura']);
        Assert::same('90.00',(string)$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
        Assert::same('90.00',(string)$db->query('SELECT SUM(IMPORT) FROM enrollment_fund_movement')->fetchColumn());
        $replay=$handler->issueFromIntentSnapshot($db,'655000000001',$one);
        Assert::same($first['uuid_payment'],$replay['uuid_payment']);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('2026-10-10 14:30:00',(string)$db->query('SELECT MIN(DATA_MOVIMENT) FROM payment_transaction')->fetchColumn());
    }

    public function testCommercialCursObligationSupportsTwoReceipts(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $db->beginTransaction();
        $op=(new CoursePaymentCommercialStager(new UuidGenerator()))->stage($db,$this->context(),700,'90.00','0.00','90.00',false,'test-ap');
        // Contract model consumed by AP's callback: one full CURS obligation.
        $db->prepare("UPDATE commercial_operation SET SOURCE_TYPE='CURS', SOURCE_ID='410' WHERE UUID_OPERATION=?")
            ->execute([$op['uuid_operation']]);$db->commit();
        $one=$this->receipt($db,'655000000003','50.00','0.00',ap:$op);
        $a=$handler->issueFromIntentSnapshot($db,'655000000003',$one);
        $two=$this->receipt($db,'655000000004','40.00','50.00',ap:$op);
        $b=$handler->issueFromIntentSnapshot($db,'655000000004',$two);
        Assert::notSame($a['uuid_factura'],$b['uuid_factura']);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
    }

    private function preissued(\PDO $db, InvoiceService $invoices, PaymentService $payments, string $amount, string $key, string $paid='0.00'): string
    {
        $payload=Fixtures::invoicePayload(['idempotency_key'=>$key,
            'totals'=>['import_base'=>$amount,'taxable_base'=>$amount,'total'=>$amount],
            'lines'=>[['source_id'=>410,'unit_price'=>$amount,'base'=>$amount,'import_base'=>$amount,'taxable_base'=>$amount,'total'=>$amount]],
            'relations'=>[['source_id'=>410,'idpag'=>700,'ds_order'=>null]]]);
        $invoice=$invoices->issueInvoice($payload);
        if($paid!=='0.00') {
            $payment=$payments->registerPayment(['idempotency_key'=>'OLD|'.$key,'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA',
                'source_channel'=>'INTRANET','amount'=>$paid,'movement_date'=>'2026-10-01 10:00:00',
                'allocations'=>[['uuid_factura'=>$invoice['uuid_factura'],'amount'=>$paid,'allocation_type'=>'INVOICE_PAYMENT']]]);
            (new CourseEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())))
                ->allocate($db,'OLD-'.$key,['inscription'=>['ID'=>410],'payment'=>['amount'=>$paid]],$invoice+$payment);
        }
        return $invoice['uuid_factura'];
    }

    public function testMixedReceiptThirtyExistingTwentyNewReplaysExactly(): void
    {
        $db=TestDatabase::fresh();[$invoices,$handler,$payments]=$this->services($db);
        $old=$this->preissued($db,$invoices,$payments,'50.00','PRIOR','20.00');
        $snapshot=$this->receipt($db,'655000000005','50.00','20.00');
        // Explicit historical reconciliation, never an automatic backfill.
        $db->prepare('INSERT INTO commercial_course_invoice_coverage (UUID_FACTURA,UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,
            COVERED_AMOUNT,ISSUANCE_KEY,BILLING_NIF_CIF) VALUES (?, ?,\'CURS\',\'410\',\'50.00\',\'RECONCILED-PRIOR\',\'12345678Z\')')
            ->execute([$old,$snapshot['operation']['uuid']]);
        $result=$handler->issueFromIntentSnapshot($db,'655000000005',$snapshot);
        Assert::same(2,count($result['invoice_allocations']));
        Assert::same('20.00',(string)$db->query("SELECT TOTAL FROM factura WHERE UUID_FACTURA<>".$db->quote($old))->fetchColumn());
        Assert::same('50.00',(string)$db->query("SELECT IMPORT FROM payment_transaction WHERE DS_ORDER='655000000005'")->fetchColumn());
        Assert::same(2,(int)$db->query("SELECT COUNT(*) FROM course_payment_fiscal_allocation WHERE DS_ORDER='655000000005'")->fetchColumn());
        Assert::same('30.00',(string)$db->query(
            "SELECT IMPORT_ASSIGNAT FROM course_payment_fiscal_allocation
             WHERE DS_ORDER='655000000005' AND UUID_FACTURA=".$db->quote($old)
        )->fetchColumn());
        Assert::same('20.00',(string)$db->query(
            "SELECT IMPORT_ASSIGNAT FROM course_payment_fiscal_allocation
             WHERE DS_ORDER='655000000005' AND UUID_FACTURA<>".$db->quote($old)
        )->fetchColumn());
        Assert::same(2,(int)$db->query(
            "SELECT COUNT(*) FROM payment_allocation WHERE UUID_PAYMENT=".$db->quote($result['uuid_payment'])
        )->fetchColumn());
        Assert::same('30.00',(string)$db->query(
            "SELECT IMPORT_ASSIGNAT FROM payment_allocation
             WHERE UUID_PAYMENT=".$db->quote($result['uuid_payment'])." AND UUID_FACTURA=".$db->quote($old)
        )->fetchColumn());
        Assert::same('20.00',(string)$db->query(
            "SELECT IMPORT_ASSIGNAT FROM payment_allocation
             WHERE UUID_PAYMENT=".$db->quote($result['uuid_payment'])." AND UUID_FACTURA<>".$db->quote($old)
        )->fetchColumn());
        Assert::same('50.00',(string)$db->query(
            "SELECT SUM(IMPORT_ASSIGNAT) FROM payment_allocation
             WHERE UUID_PAYMENT=".$db->quote($result['uuid_payment'])
        )->fetchColumn());
        $again=$handler->issueFromIntentSnapshot($db,'655000000005',$snapshot);
        Assert::same($result['uuid_payment'],$again['uuid_payment']);
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('70.00',(string)$db->query('SELECT SUM(IMPORT) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testMixedReceiptAliasFailureThenReplayPreservesFiscalAndEconomicFacts(): void
    {
        $db=TestDatabase::fresh();[$invoices,$handler,$payments]=$this->services($db);
        $old=$this->preissued($db,$invoices,$payments,'50.00','UC002-MIXED','20.00');
        $snapshot=$this->receipt($db,'657000000001','50.00','20.00');
        $db->prepare("INSERT INTO commercial_course_invoice_coverage
            (UUID_FACTURA,UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,COVERED_AMOUNT,ISSUANCE_KEY,BILLING_NIF_CIF)
            VALUES (?,?,'CURS','410','50.00','UC002-RECONCILED','12345678Z')")
            ->execute([$old,$snapshot['operation']['uuid']]);
        $result=$handler->issueFromIntentSnapshot($db,'657000000001',$snapshot);
        $row=$db->query("SELECT * FROM payment_transaction WHERE DS_ORDER='657000000001'")->fetch(\PDO::FETCH_ASSOC);
        $allocations=$db->query("SELECT * FROM payment_allocation WHERE UUID_PAYMENT=".$db->quote($row['UUID_PAYMENT']))
            ->fetchAll(\PDO::FETCH_ASSOC);
        $payload=['idempotency_key'=>'UC002|MIXED|ALIAS','movement_type'=>$row['TIPUS_MOVIMENT'],
            'method'=>$row['METODE'],'source_channel'=>$row['SOURCE_CHANNEL'],'amount'=>$row['IMPORT'],
            'movement_date'=>$row['DATA_MOVIMENT'],'ds_order'=>$row['DS_ORDER'],'inscription_id'=>410,
            'provider_ref'=>$row['PROVIDER_REF'],'reference'=>'UC002-MIXED-BANK',
            'allocations'=>array_map(static fn(array $a):array=>[
                'uuid_factura'=>$a['UUID_FACTURA'],'amount'=>$a['IMPORT_ASSIGNAT'],
                'allocation_type'=>$a['TIPUS_ASSIGNACIO']],$allocations)];
        $tables=['factura','factura_registres','fiscal_sequence','fiscal_chain_state','payment_transaction',
            'payment_allocation','payment_external_receipt_claim','enrollment_fund_movement',
            'commercial_course_invoice_coverage','course_payment_fiscal_link','course_payment_fiscal_allocation'];
        $before=[];
        foreach($tables as $table) $before[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(\PDO::FETCH_ASSOC);
        $db->beginTransaction();
        try {
            Assert::throws(\RuntimeException::class,fn()=> $payments->registerPaymentInTransaction($db,$payload,
                static function():void {throw new \RuntimeException('Mixed alias audit aborted');}));
            $db->commit();
        } finally {if($db->inTransaction())$db->rollBack();}
        foreach($tables as $table) Assert::same($before[$table],$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(\PDO::FETCH_ASSOC));
        $retry=$payments->registerPayment($payload);
        Assert::same($result['uuid_payment'],$retry['uuid_payment']);
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same($retry['uuid_payment'],$payments->registerPayment($payload)['uuid_payment']);
        Assert::same($result['uuid_payment'],$handler->issueFromIntentSnapshot($db,'657000000001',$snapshot)['uuid_payment']);
        foreach(array_diff($tables,['payment_external_receipt_claim']) as $table)
            Assert::same($before[$table],$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(count($before['payment_external_receipt_claim'])+1,
            (int)$db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        $bad=$payload;$bad['idempotency_key']='UC002|MIXED|BAD';$bad['reference']='UC002-MIXED-UNVERIFIED';
        $bad['allocations'][0]['allocation_type']='INVOICE_PAYMENT';
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=> $payments->registerPayment($bad),409);
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM payment_external_receipt_claim
            WHERE RECEIPT_KEY='BANK_REFERENCE|UC002-MIXED-UNVERIFIED'")->fetchColumn());
    }

    public function testCollectionAcrossTwoExistingInvoicesCreatesOneReceipt(): void
    {
        $db=TestDatabase::fresh();[$invoices,$handler,$payments]=$this->services($db);
        $this->preissued($db,$invoices,$payments,'30.00','EXISTING-A');
        $this->preissued($db,$invoices,$payments,'60.00','EXISTING-B');
        $snapshot=$this->receipt($db,'655000000006','50.00','0.00');
        $result=$handler->issueFromIntentSnapshot($db,'655000000006',$snapshot);
        Assert::same('INVOICE_COLLECTION',$result['fiscal_payment_type']);
        Assert::same(2,count($result['invoice_allocations']));
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same($result['uuid_payment'],$handler->issueFromIntentSnapshot($db,'655000000006',$snapshot)['uuid_payment']);
    }

    public function testFailureInFundLedgerRollsBackInvoiceReceiptAndLinks(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000007','50.00','0.00');
        $db->exec("CREATE TRIGGER test_655_fund_failure BEFORE INSERT ON enrollment_fund_movement
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected ledger failure'");
        try { Assert::throws(\PDOException::class,fn()=> $handler->issueFromIntentSnapshot($db,'655000000007',$snapshot)); }
        finally { $db->exec('DROP TRIGGER test_655_fund_failure'); }
        foreach(['factura','payment_transaction','payment_allocation','commercial_course_invoice_coverage','course_payment_fiscal_link'] as $table) {
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
        }
        $retry=$handler->issueFromIntentSnapshot($db,'655000000007',$snapshot);
        Assert::same(true,$retry['ok']);
    }

    public function testMissingSignedDateBlocksNewIssuanceWithoutMutation(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000009','50.00','0.00');
        $db->exec("UPDATE redsys_notifications SET RAW_PAYLOAD_JSON=NULL WHERE DS_ORDER='655000000009'");
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn()=> $handler->issueFromIntentSnapshot($db,'655000000009',$snapshot),409);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testCorruptQueuedBillingSnapshotIsRejectedBeforeIssuance(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000010','50.00','0.00');
        $snapshot['inscription']['DNI']='00000000T';
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn()=> $handler->issueFromIntentSnapshot($db,'655000000010',$snapshot),409);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testFailureAfterCommitRecoversWithPersistedReceipt(): void
    {
        $db=TestDatabase::fresh();[, $handler,$payments,$issuer,$funds]=$this->services($db);
        $failing=new RedsysCourseSettlementHandler(new FailingAfterCommittedReceiptIssuer($issuer),
            $payments,$funds,new RedsysNotificationRepository());
        $snapshot=$this->receipt($db,'655000000017','50.00','0.00');
        Assert::same('RETRY',$this->processQueue($db,$failing,'655000000017')['status']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM course_payment_fiscal_allocation')->fetchColumn());
        $result=$this->processQueue($db,$handler,'655000000017',new \DateTimeImmutable('+30 minutes'));
        Assert::same(true,$result['idempotency_reused']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('50.00',(string)$db->query('SELECT SUM(IMPORT) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testMixedReceiptFundFailureRollsBackAllNewAssignments(): void
    {
        $db=TestDatabase::fresh();[$invoices,$handler,$payments]=$this->services($db);
        $old=$this->preissued($db,$invoices,$payments,'50.00','MIXED-FAILURE','20.00');
        $snapshot=$this->receipt($db,'655000000018','50.00','20.00');
        $db->prepare('INSERT INTO commercial_course_invoice_coverage (UUID_FACTURA,UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,
            COVERED_AMOUNT,ISSUANCE_KEY,BILLING_NIF_CIF) VALUES (?, ?,\'CURS\',\'410\',\'50.00\',\'RECONCILED-MIXED\',\'12345678Z\')')
            ->execute([$old,$snapshot['operation']['uuid']]);
        $db->exec("CREATE TRIGGER test_655_mixed_failure BEFORE INSERT ON enrollment_fund_movement
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected mixed ledger failure'");
        try{Assert::throws(\PDOException::class,fn()=> $handler->issueFromIntentSnapshot($db,'655000000018',$snapshot));}
        finally{$db->exec('DROP TRIGGER test_655_mixed_failure');}
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM course_payment_fiscal_allocation')->fetchColumn());
        Assert::same('20.00',(string)$db->query('SELECT SUM(IMPORT_ASSIGNAT) FROM payment_allocation')->fetchColumn());
        $result=$handler->issueFromIntentSnapshot($db,'655000000018',$snapshot);
        Assert::same(2,count($result['invoice_allocations']));
        Assert::same('70.00',(string)$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
    }

    public function testProviderEnvelopeHashMismatchBlocksNewIssuance(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000019','50.00','0.00');
        $db->exec("UPDATE redsys_notifications SET PAYLOAD_HASH=REPEAT('0',64) WHERE DS_ORDER='655000000019'");
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn()=> $handler->issueFromIntentSnapshot($db,'655000000019',$snapshot),409);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function settleConcurrent(string $order): array
    {
        $db=TestDatabase::connect();[, $handler]=$this->services($db);
        $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
        echo "READY\n";flush();
        return $handler->issueFromIntentSnapshot($db,$order,json_decode($intent['SNAPSHOT_JSON'],true));
    }

    private function concurrentReceipts(array $orders): array
    {
        $coordination=TestDatabase::connect();
        $lockName='SIF.CURS.'.substr(hash('sha256','410'),0,40);
        $lock=$coordination->prepare('SELECT GET_LOCK(?,10)');$lock->execute([$lockName]);
        Assert::same(1,(int)$lock->fetchColumn());
        $children=[];
        foreach($orders as $order) {
            $pipes=[];
            $process=proc_open([PHP_BINARY,__DIR__.'/../run-reviewed-course-receipts-mysql.php','--settle',$order],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new \RuntimeException('Could not start concurrent receipt process');
            fclose($pipes[0]);$children[]=[$process,$pipes];
        }
        // Both workers are connected and ready while the enrollment lock is held.
        try {
            foreach($children as [$process,$pipes]) {Assert::same("READY\n",fgets($pipes[1]));}
        } finally {
            $unlock=$coordination->prepare('SELECT RELEASE_LOCK(?)');$unlock->execute([$lockName]);
        }
        $results=[];
        foreach($children as [$process,$pipes]) {
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
            $result=json_decode($out,true);
            if(!is_array($result))throw new \RuntimeException('Concurrent worker output: '.$out.$err);
            $results[]=$result+['exit'=>$exit];
        }
        return $results;
    }

    public function testConcurrentDuplicateReceiptIsExactlyOnce(): void
    {
        $db=TestDatabase::fresh();
        $this->receipt($db,'655000000013','50.00','0.00');
        $results=$this->concurrentReceipts(['655000000013','655000000013']);
        Assert::same(0,$results[0]['exit']);Assert::same(0,$results[1]['exit']);
        Assert::same($results[0]['uuid_payment'],$results[1]['uuid_payment']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('50.00',(string)$db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
    }

    public function testConcurrentDifferentReceiptsCannotOverpayContract(): void
    {
        $db=TestDatabase::fresh();
        $first=$this->receipt($db,'655000000014','50.00','0.00');
        $this->receipt($db,'655000000015','50.00','0.00',ap:[
            'uuid_operation'=>$first['operation']['uuid'],
            'uuid_operation_line'=>$first['operation']['line_uuid']]);
        $results=$this->concurrentReceipts(['655000000014','655000000015']);
        $success=array_filter($results,static fn(array $r):bool=>$r['exit']===0);
        Assert::same(1,count($success));
        Assert::same('50.00',(string)$db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM course_payment_fiscal_allocation')->fetchColumn());
    }

    public function testTamperedFiscalAllocationReplayFailsWithoutMutation(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000016','50.00','0.00');
        $handler->issueFromIntentSnapshot($db,'655000000016',$snapshot);
        $db->exec("UPDATE course_payment_fiscal_allocation SET IMPORT_ASSIGNAT=49.99 WHERE DS_ORDER='655000000016'");
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn()=> $handler->issueFromIntentSnapshot($db,'655000000016',$snapshot),409);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testTamperedReplayCannotCreateAnotherReceipt(): void
    {
        $db=TestDatabase::fresh();[, $handler]=$this->services($db);
        $snapshot=$this->receipt($db,'655000000008','50.00','0.00');
        $handler->issueFromIntentSnapshot($db,'655000000008',$snapshot);
        $snapshot['payment']['amount']='49.99';
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn()=> $handler->issueFromIntentSnapshot($db,'655000000008',$snapshot),409);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }
}

