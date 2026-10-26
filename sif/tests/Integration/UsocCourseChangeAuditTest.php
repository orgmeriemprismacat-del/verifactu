<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\{Assert,TestDatabase,PaymentApiHttpServer};
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Repository\PaymentActionTraceRepository;

final class UsocCourseChangeAuditTest
{
    public function testCourseChangeAndReplayKeepExactPairsWithoutNewMoney(): void
    {
        [$db,$service,$input] = $this->fixture();
        $result = $service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context());
        Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3,$this->pairs($db));
        $retry = $service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context());
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same($result['student']['target_invoice_uuid'],$retry['student']['target_invoice_uuid']);
        Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(4,$this->pairs($db));
    }

    public function testCompensationTerminalFailureRollsBackMoneyAndPreservesFiscalCheckpoint(): void
    {
        [$db,$service,$input] = $this->fixture();
        $db->exec("CREATE TRIGGER uc086_change_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.ACTION='LINK_COMPENSATION' AND NEW.RESULT='SUCCEEDED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit outage'; END IF; END");
        try {
            Assert::throws(\PDOException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context()));
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='INTERNAL_TRANSFER'")->fetchColumn());
            Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same('REVIEW_REQUIRED',$db->query("SELECT STATE FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn());
            Assert::same(2,$this->pairs($db));
        } finally { $db->exec('DROP TRIGGER uc086_change_fault'); }
    }

    public function testProcessTerminalFailureKeepsCompletedEffectsAndReplayReusesThem(): void
    {
        [$db,$service,$input] = $this->fixture();
        $db->exec("CREATE TRIGGER uc086_change_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.ACTION='REALLOCATE' AND NEW.RESULT='SUCCEEDED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic process audit outage'; END IF; END");
        try {
            Assert::throws(\PDOException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context()));
            Assert::same('COMPLETED',$db->query("SELECT STATE FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn());
            Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        } finally { $db->exec('DROP TRIGGER uc086_change_fault'); }
        $retry=$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context());
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same(4,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(4,$this->pairs($db));
    }

    public function testRequestedFailureStopsBeforeFiscalOrMoneyEffects(): void
    {
        [$db,$service,$input] = $this->fixture();
        $db->exec("CREATE TRIGGER uc086_change_fault BEFORE INSERT ON payment_action_event FOR EACH ROW BEGIN IF NEW.RESULT='REQUESTED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic request audit outage'; END IF; END");
        try {
            Assert::throws(\PDOException::class,fn()=>$service->execute($db,88,188,'current-change','operator',['ADMIN'],89,$input,$this->context()));
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same('REQUESTED',$db->query("SELECT STATE FROM usoc_lifecycle_execution WHERE REQUEST_ID='current-change'")->fetchColumn());
        } finally { $db->exec('DROP TRIGGER uc086_change_fault'); }
    }

    public function testHttpCourseChangeDenialsAndCancellationNotFoundAreAudited(): void
    {
        $db=TestDatabase::fresh();
        PaymentApiHttpServer::run(function(PaymentApiHttpServer $http)use($db):void {
            foreach(['execute_course_change','course_change_execution_status','course_change_preview'] as $action) {
                [$status]=$http->post('/api/usoc/manage.php',['action'=>$action],'SUPORT');Assert::same(403,$status);
                [$status]=$http->post('/api/usoc/manage.php',['action'=>$action]);Assert::same(422,$status);
            }
            [$status,$result]=$http->post('/api/usoc/manage.php',['action'=>'cancellation_execution_status','request_id'=>'absent-request']);
            Assert::same(200,$status);Assert::same('NOT_FOUND',$result['resolution']);
            Assert::same(7,$this->pairs($db));
        },['SIF_USOC_MANAGE_ROLES'=>'FACTURACIO']);
    }

    private function fixture():array
    {
        return (new \ReflectionMethod(UsocCourseChangeExecutionServiceTest::class,'fixture'))
            ->invoke(new UsocCourseChangeExecutionServiceTest(),true);
    }
    private function context():array
    {
        return (new PaymentAuditContextFactory())->forCli(['env'=>'test'],'operator','REALLOCATE','UC086_USOC_COURSE_CHANGE');
    }
    private function pairs(\PDO $db):int
    {
        $requests=$db->query("SELECT * FROM payment_action_event WHERE RESULT='REQUESTED'")->fetchAll(\PDO::FETCH_ASSOC);
        foreach($requests as $request)Assert::same('COMPLETE',(new PaymentActionTraceRepository())->classify($db,$request));
        return count($requests);
    }
}
