<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\PaymentApiHttpServer;
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionTraceRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\PaymentPayloadValidator;

final class PaymentClosureAuditTest
{
    public function testRemainingAuthenticatedReadDenialsHaveExactPairs(): void
    {
        $db=TestDatabase::fresh();
        PaymentApiHttpServer::run(function(PaymentApiHttpServer $http)use($db):void{
            foreach(['cancellation_execution_status','cancellation_recovery_inspection'] as $action){
                [$status]=$http->post('/api/usoc/manage.php',['action'=>$action],'SUPORT');Assert::same(403,$status);
                [$status]=$http->post('/api/usoc/manage.php',['action'=>$action],'FACTURACIO');Assert::same(422,$status);
            }
            [$status]=$http->post('/api/payments/shared-receipt-preview.php',[],'SUPORT');Assert::same(403,$status);
            [$status]=$http->post('/api/payments/shared-receipt-preview.php','{bad');Assert::same(422,$status);
            $this->pairs($db,6);
        },['SIF_USOC_MANAGE_ROLES'=>'FACTURACIO']);
    }
    public function testCliReportPreservesBytesAndExitCodeAfterTerminal(): void
    {
        $db=TestDatabase::fresh();[$exit,$out]=$this->cli();
        Assert::same(2,$exit);Assert::same("{\"ok\":true,\"private\":\"sensitive-report\"}\n",$out);
        $this->pairs($db,1);
        Assert::same(false,str_contains(json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll()),'sensitive-report'));
    }
    public function testCliReportIsNotReleasedWithoutDurableTerminal(): void
    {
        $db=TestDatabase::fresh();
        $db->exec("CREATE TRIGGER uc086_close_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.RESULT='SUCCEEDED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic report outage'; END IF; END");
        try{[$exit,$out]=$this->cli();Assert::same(1,$exit);Assert::same('',$out);$this->pairs($db,1);}finally{$db->exec('DROP TRIGGER uc086_close_fault');}
    }
    public function testCliRequestedOutagePreventsReading(): void
    {
        $db=TestDatabase::fresh();
        $db->exec("CREATE TRIGGER uc086_close_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.RESULT='REQUESTED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic report outage'; END IF; END");
        try {
            [$exit, $out] = $this->cli();
            Assert::same(1, $exit);
            Assert::same('', $out);
            // The real command catches connection/audit exceptions and prints
            // JSON errors; even that output must stay behind the barrier.
            [$exit, $out] = $this->process([PHP_BINARY, 'sif/scripts/inspect-redsys-callback-queue.php', '--ds-order=999999']);
            Assert::same(1, $exit);
            Assert::same('', $out);
        } finally { $db->exec('DROP TRIGGER uc086_close_fault'); }
    }
    public function testCompoundInvoiceHttpDenialAndValidationAreAudited(): void
    {
        $db = TestDatabase::fresh();
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db): void {
            [$status] = $http->post('/api/factures/issue.php', ['payment' => []], 'SUPORT');
            Assert::same(403, $status);
            [$status] = $http->post('/api/factures/issue.php', ['payment' => []]);
            Assert::same(422, $status);
            $this->pairs($db, 2);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        }, ['SIF_INVOICE_ISSUE_WRITE_ROLES' => 'FACTURACIO']);
    }

    public function testInvoicePaymentAndAuditCommitTogetherAndReplay(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->invoiceService($db);
        $first = $service->issueInvoice($this->invoicePayload());
        $second = $service->issueInvoice($this->invoicePayload());
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $this->pairs($db, 2);
    }

    public function testInvoicePaymentAuditFailureRollsBackFiscalAndMoneyGraph(): void
    {
        $db = TestDatabase::fresh();
        $db->exec("CREATE TRIGGER uc086_close_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.RESULT='SUCCEEDED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic invoice audit outage'; END IF; END");
        try {
            Assert::throws(\PDOException::class, fn () => $this->invoiceService($db)->issueInvoice($this->invoicePayload()));
            foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'payment_transaction', 'payment_allocation', 'fiscal_sequence'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
            $this->pairs($db, 1);
        } finally { $db->exec('DROP TRIGGER uc086_close_fault'); }
    }

    public function testRealQueueInspectionCliProducesAuditedJson(): void
    {
        $db = TestDatabase::fresh();
        [$exit, $out] = $this->process([PHP_BINARY, 'sif/scripts/inspect-redsys-callback-queue.php', '--ds-order=999999']);
        Assert::same(0, $exit);
        $report = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        Assert::same(true, $report['read_only']);
        Assert::same(0, $report['count']);
        $this->pairs($db, 1);
    }

    public function testInstallmentExactPairsCoverSuccessReuseDenialValidationAndFailure(): void
    {
        foreach (['testRegistersWithAuthenticatedActorAsAuthoritativeUser',
            'testRejectsActorWithoutInstallmentRoleAndAuditsDenial',
            'testRequiresExactlyOneInvoiceIdentifierAndAuditsRejection'] as $method) {
            (new InternalInstallmentPaymentGatewayTest())->$method();
            $this->assertCompleteInstallmentRequests(TestDatabase::connect());
        }
        $db = TestDatabase::fresh();
        $audit = new \Prisma\Sif\Service\InstallmentPaymentAuditTrail(
            new PaymentActionEventRepository(new UuidGenerator()),
            new \Prisma\Sif\Repository\OperationalEventRepository(new UuidGenerator()),
            new \Prisma\Sif\Repository\SifAuditEventRepository(new UuidGenerator()), 'test');
        $context = $audit->context(['request_id' => (new UuidGenerator())->generate(),
            'actor_id' => 'synthetic-installment', 'roles' => ['FACTURACIO']], []);
        $context = $audit->requested($db, $context);
        $audit->failed($db, $context, new \RuntimeException('private exception'));
        $this->assertCompleteInstallmentRequests($db);
    }

    private function assertCompleteInstallmentRequests(\PDO $db): void
    {
        $requests = $db->query("SELECT * FROM payment_action_event WHERE RESULT='REQUESTED'")->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(true, count($requests) > 0);
        foreach ($requests as $request) {
            Assert::same('COMPLETE', (new PaymentActionTraceRepository())->classify($db, $request));
        }
    }

    private function invoiceService(\PDO $db): InvoiceService
    {
        $config = require dirname(__DIR__, 2) . '/config/sif.php';
        return new InvoiceService(new TransactionRunner($db), new InvoicePayloadValidator(),
            new FiscalSequenceRepository(), new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(), new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
            paymentAuditGateway: new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())),
            paymentAuditContext: (new PaymentAuditContextFactory())->forCli($config, 'synthetic-invoice', 'CREATE', 'UC086_INVOICE_WITH_PAYMENT'));
    }

    private function invoicePayload(): array
    {
        return Fixtures::invoicePayload(['idempotency_key' => 'UC086|COMPOUND|INVOICE', 'source_channel' => 'INTRANET',
            'payment' => ['idempotency_key' => 'UC086|COMPOUND|PAYMENT', 'movement_type' => 'CHARGE',
                'method' => 'MANUAL', 'source_channel' => 'INTRANET', 'amount' => '120.00', 'movement_date' => '2026-10-26 00:00:00']]);
    }
    private function cli():array
    {
        $code='require "sif/tests/bootstrap.php"; $db=Prisma\\Sif\\Tests\\Support\\TestDatabase::connect(); $config=require "sif/config/sif.php"; Prisma\\Sif\\Service\\PaymentCliReportAudit::start($db,$config,"synthetic-report"); echo json_encode(["ok"=>true,"private"=>"sensitive-report"]),"\\n"; exit(2);';
        return $this->process([PHP_BINARY, '-r', $code]);
    }
    private function process(array $command): array
    {
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,3));
        if(!is_resource($process))throw new \RuntimeException('CLI failed to start');
        fclose($pipes[0]);$out=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($process),$out];
    }
    private function pairs(\PDO $db,int $expected):void
    {
        $requests=[];$count=0;
        foreach($db->query('SELECT UUID_EVENT,RESULT,CHANGESET_JSON FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC) as $row){
            if($row['RESULT']==='REQUESTED'){$requests[$row['UUID_EVENT']]=true;continue;}
            $uuid=json_decode($row['CHANGESET_JSON'],true,512,JSON_THROW_ON_ERROR)['_uc086']['request_event_uuid'];
            Assert::same(true,isset($requests[$uuid]));unset($requests[$uuid]);$count++;
        }
        Assert::same([],$requests);Assert::same($expected,$count);
    }
}
