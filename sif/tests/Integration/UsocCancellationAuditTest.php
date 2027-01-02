<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockGuard;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentProcessPhaseAudit;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\PaymentApiHttpServer;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocCancellationAuditTest
{
    public function testPendingCardPreventsCancellationBeforeFirstPayerEffect(): void
    {
        [$db,$service,$input]=$this->fixture();
        $this->cardIntent($db);
        Assert::throws(SifException::class,fn()=> $service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context()),409);
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM usoc_lifecycle_execution WHERE OPERATION='CANCELLATION'")->fetchColumn());
        Assert::same(0,$this->refunds($db));
    }

    private function cardIntent(\PDO $db): void
    {
        (new \Prisma\Sif\Service\RedsysPaymentIntentService(
            new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new UuidGenerator()
        ))->create($db,[
            'ds_order'=>'980000000007','idpag'=>980,'source_type'=>'CURS','source_id'=>'880',
            'expected_amount'=>'50.00','currency'=>'EUR','terminal'=>'1',
            'snapshot'=>['inscription'=>['ID'=>880,'IDPAG'=>980,'ANY'=>2026,'MES'=>'10','CURS'=>'RET',
                'NOM'=>'Test','DNI'=>'00000000T','A_PAGAR'=>'50.00'],'course'=>['NOM_CURS'=>'Test'],
                'payment'=>['idpag'=>980,'amount'=>'50.00']],
        ]);
    }

    public function testAuditedCancellationAndReplayDoNotRepeatPayerEffects(): void
    {
        [$db,$service,$input] = $this->fixture();
        $first=$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context());
        Assert::same(false,$first['idempotency_reused']);
        $guard=new PaymentLinkSourceBlockGuard();
        Assert::throws(SifException::class,fn()=> $guard->assertCourseLinkUsable($db,880,980),409);
        $guard->assertCourseLinkUsable($db,881,980);
        Assert::throws(SifException::class,fn()=> $this->cardIntent($db),409);
        Assert::same(2,$this->refunds($db));
        Assert::same(2,(int)$db->query("SELECT COUNT(*) FROM payment_action_event WHERE ACTION='LINK_REFUND' AND RESULT='SUCCEEDED'")->fetchColumn());
        $second=$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context());
        Assert::same(true,$second['idempotency_reused']); Assert::same(2,$this->refunds($db));
        Assert::same('REUSED',$db->query('SELECT RESULT FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn());
        foreach ($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll(\PDO::FETCH_COLUMN) as $encoded) {
            $trace = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
            Assert::same('uc086-usoc-cancel', $trace['lifecycle_request_id']);
        }
        $this->pairs($db);
    }
    public function testRefundTerminalOutageRollsBackMoneyButPreservesEarlierFiscalCommit(): void
    {
        [$db,$service,$input]=$this->fixture();
        $this->fault($db,"NEW.ACTION='LINK_REFUND' AND NEW.RESULT='SUCCEEDED'",function()use($db,$service,$input):void{
            Assert::throws(\Throwable::class,fn()=>$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context()));
        });
        Assert::same(0,$this->refunds($db));
        Assert::same(true,(int)$db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn()>0);
        Assert::same('REVIEW_REQUIRED',$db->query('SELECT STATE FROM usoc_lifecycle_execution')->fetchColumn());
        $this->pairs($db);
    }
    public function testProcessTerminalOutageRecoversCompletedResultWithoutRepeatingRefunds(): void
    {
        [$db,$service,$input]=$this->fixture();
        $this->fault($db,"NEW.ACTION='CANCEL_OPERATION' AND NEW.RESULT='SUCCEEDED'",function()use($db,$service,$input):void{
            Assert::throws(\Throwable::class,fn()=>$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context()));
        });
        Assert::same(2,$this->refunds($db));
        Assert::same('COMPLETED',$db->query('SELECT STATE FROM usoc_lifecycle_execution')->fetchColumn());
        $result=$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context());
        Assert::same(true,$result['idempotency_reused']); Assert::same(2,$this->refunds($db));
        $this->pairs($db);
    }
    public function testRequestedOutageStopsBeforeAnyPayerOrLifecycleMutation(): void
    {
        [$db,$service,$input]=$this->fixture();
        $this->fault($db,"NEW.RESULT='REQUESTED'",function()use($db,$service,$input):void{
            Assert::throws(\Throwable::class,fn()=>$service->execute($db,880,980,'uc086-usoc-cancel','secretaria-test',['ADMIN'],$input,$this->context()));
        });
        Assert::same(0,$this->refunds($db));
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }
    public function testHttpDenialsAreAuditedWithoutEnablingCancellation(): void
    {
        $db=TestDatabase::fresh();
        PaymentApiHttpServer::run(function(PaymentApiHttpServer $http)use($db):void{
            [$status]=$http->post('/api/usoc/manage.php',['action'=>'execute_cancellation'],'SUPORT'); Assert::same(403,$status);
            [$status]=$http->post('/api/usoc/manage.php',['action'=>'execute_cancellation'],'ADMIN'); Assert::same(422,$status);
            $before=(int)$db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn(); Assert::same(4,$before);
            [$status]=$http->post('/api/usoc/manage.php',['action'=>'execute_cancellation'],'ADMIN',false); Assert::same(401,$status);
            Assert::same($before,(int)$db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
            $this->pairs($db);
        },['SIF_USOC_MANAGE_ROLES'=>'ADMIN','SIF_USOC_CANCELLATION_EXECUTION_ENABLED'=>'0']);
    }
    public function testIndependentAttemptCannotExecuteItsProcessTwice(): void
    {
        $db=TestDatabase::fresh();
        $attempt=(new PaymentActionGateway($db,new TransactionRunner($db),new PaymentActionEventRepository(new UuidGenerator())))->begin($this->context());
        $called=0; $operation=function()use(&$called):array{$called++;return [];};
        $phase=new PaymentProcessPhaseAudit();$phase->runStarted($db,$attempt,$operation);
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$phase->runStarted($db,$attempt,$operation),409);
        Assert::same(1,$called);
    }
    private function fixture():array
    {
        $factory=new UsocCancellationExecutionServiceTest();
        [$db,$student,$entity]=$factory->caseWithStudentPaidAndEntityPartiallyPaid();
        return [$db,$factory->service($db),$factory->approvedExecutionInput($db,$student,$entity,'uc086-usoc-cancel')];
    }
    private function context():array
    {
        return ['request_id'=>(new UuidGenerator())->generate(),'correlation_id'=>'uc086-usoc-cancel','action'=>'CANCEL_OPERATION',
            'source_environment'=>'TEST','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>'secretaria-test','actor_role'=>'ADMIN',
            'changeset'=>['scope'=>'USOC_CANCELLATION_PROCESS','execution_boundary'=>'INDEPENDENT_COMMITS']];
    }
    private function refunds(\PDO $db):int{return (int)$db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'")->fetchColumn();}
    private function pairs(\PDO $db):void
    {
        $requested=[];
        foreach($db->query('SELECT UUID_EVENT,ACTION,RESULT,CHANGESET_JSON FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC) as $row){
            if($row['RESULT']==='REQUESTED'){$requested[$row['UUID_EVENT']]=$row;continue;}
            $uuid=json_decode($row['CHANGESET_JSON'],true,512,JSON_THROW_ON_ERROR)['_uc086']['request_event_uuid'];
            Assert::same(true,isset($requested[$uuid]));Assert::same($requested[$uuid]['ACTION'],$row['ACTION']);unset($requested[$uuid]);
        }
        Assert::same([],$requested);
    }
    private function fault(\PDO $db,string $condition,callable $operation):void
    {
        $db->exec("CREATE TRIGGER uc086_usoc_cancel_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic USOC audit outage'; END IF; END");
        try{$operation();}finally{$db->exec('DROP TRIGGER uc086_usoc_cancel_fault');}
    }
}
