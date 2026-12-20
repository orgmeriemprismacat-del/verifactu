<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalReservedTransferDecision as Decision;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Partition;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalReservedTransferDecisionTest
{
    private const CASE_ID='00000000-0000-4000-8000-000000000001';
    private const A='00000000-0000-4000-8000-000000000002';
    private const B='00000000-0000-4000-8000-000000000003';
    private const C='00000000-0000-4000-8000-000000000004';
    private const MOVE='00000000-0000-4000-8000-000000000005';

    private static function event(array $selected=[self::A=>2000],int $amount=2000,int $destination=18,?string $digest=null):array
    {
        $p=Projection::plan('TRANSFER',[['movement_uuid'=>self::MOVE,'origin'=>17,'destination'=>$destination,'cents'=>$amount]],
            [17=>['idpag'=>11,'before_cents'=>10000],$destination=>['idpag'=>12,'before_cents'=>0]]);
        return Decision::allocation(self::CASE_ID,2,'actor',str_repeat('a',64),'approved:1',17,18,
            [self::A=>3000,self::B=>1000],$selected,$p,$digest);
    }

    public function testPartialTransferPreservesExactOutstandingLots():void
    {
        $e=self::event();
        Assert::same([self::A=>1000,self::B=>1000],$e['remaining']);
        Assert::same(2000,$e['transferred_cents']);
        Assert::same($e,Decision::decode(json_decode(json_encode($e,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR)));
    }

    public function testCompleteTransferLeavesNoPendingLot():void
    {
        $e=self::event([self::B=>1000,self::A=>3000],4000);
        Assert::same([],$e['remaining']);
        Assert::same(4000,$e['transferred_cents']);
    }

    public function testLotOutsideOwnReservationAndExcessRejected():void
    {
        Assert::throws(\DomainException::class,fn()=>self::event([self::C=>2000]));
        Assert::throws(\DomainException::class,fn()=>self::event([self::B=>2000]));
        Assert::throws(\DomainException::class,fn()=>self::event([self::A=>0]));
    }

    public function testProjectionMustMatchDestinationAndExactAmount():void
    {
        Assert::throws(\DomainException::class,fn()=>self::event([self::A=>1000]));
        Assert::throws(\DomainException::class,fn()=>self::event([self::A=>2000],2000,19));
    }

    public function testStoredEventKeyOrderingAndTampering():void
    {
        $original=self::event();$reordered=array_reverse($original,true);
        $reordered['before']=array_reverse($original['before'],true);
        Assert::same($original,Decision::decode($reordered));
        foreach (['remaining','selected','approval_ref','command_sha256','prior_version','projection','sha256','actor_id'] as $field) {
            $broken=$original;unset($broken[$field]);
            Assert::throws(\DomainException::class,fn()=>Decision::decode($broken));
        }
        $broken=$original;$broken['remaining'][self::A]++;
        Assert::throws(\DomainException::class,fn()=>Decision::decode($broken));
    }

    public function testForeignHoldSurvivesTransferAndSiblingLotCannotBeConsumed():void
    {
        $gross=[self::A=>6000,self::B=>1000];$held=[self::A=>5000,self::B=>1000];
        $own=[self::A=>3000,self::B=>1000];$selected=[self::A=>2000];
        Partition::assertTransferReservationPostcondition($gross,$held,$own,$selected,
            [self::A=>4000,self::B=>1000],[self::A=>3000,self::B=>1000],[self::A=>1000,self::B=>1000]);
        Assert::throws(\DomainException::class,fn()=>Partition::assertTransferReservationPostcondition($gross,$held,$own,$selected,
            [self::A=>4000,self::B=>1000],[self::A=>1000,self::B=>1000],[self::A=>1000,self::B=>1000]));
    }

    public function testReservedBatchChildIdentityIsUnambiguous():void
    {
        $key='FAC044|TRANSFER|'.self::CASE_ID.'|2';
        $payload=['idempotency_key'=>$key,'amount'=>'40.00','order'=>1,'id_insc_origin'=>17,'id_insc_destination'=>18,
            'currency'=>'EUR','uuid_operation'=>null,'correlation_id'=>'test','notes'=>null];
        $children=Guard::batchChildren($payload,[self::A=>3000,self::B=>1000],[self::B=>self::B,self::A=>self::A]);
        Assert::same([$key,$key.'|CHILD|1'],array_keys($children));
        Assert::same($children,Guard::batchChildren($payload,[self::B=>1000,self::A=>3000],[self::A=>self::A,self::B=>self::B]));
        Assert::throws(\DomainException::class,fn()=>Guard::batchChildren(array_replace($payload,['idempotency_key'=>$key.'|CHILD|1']),
            [self::A=>3000,self::B=>1000],[self::A=>self::A,self::B=>self::B]));
    }
    /** Real PDO SQLite rows and SQL CAS, with a dialect-only adapter.
     * Ledger + PREPARE are seeded as post-effect inputs, not executed here.
     * SQLite cannot prove InnoDB lock order or cross-connection atomicity. */
    public function testOwnReservationCasAndProjectionReplayOnPersistedRows():void
    {
        $db=new ReservedTransferSqlite();
        $previous=getenv('SIF_ENV');putenv('SIF_ENV=development');
        try {
            $db->exec("CREATE TABLE enrollment_payment_flow_lock(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,PRIMARY KEY(SOURCE_TYPE,SOURCE_ID));
                CREATE TABLE commercial_operation(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_OPERATION TEXT,PRICE_SNAPSHOT_JSON TEXT);
                CREATE TABLE discount_validation(UUID_OPERATION TEXT,DISCOUNT_TYPE TEXT);
                CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,version INTEGER,state TEXT,requested_cents INTEGER,
                    authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER,display_json TEXT);
                CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_decide INTEGER);
                CREATE TABLE pending_refund_lot(case_id TEXT,enrollment_id INTEGER,lot_uuid TEXT,reserved_cents INTEGER,
                    PRIMARY KEY(case_id,enrollment_id,lot_uuid));
                CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,actor_id TEXT,actor_name TEXT,action_name TEXT,
                    reason TEXT,allocation_json TEXT,PRIMARY KEY(case_id,version));
                CREATE TABLE enrollment_fund_movement(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,MOVEMENT_TYPE TEXT,
                    ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,IMPORT TEXT,CURRENCY TEXT,REVERSES_UUID_MOVEMENT TEXT);
                CREATE TABLE enrollment_fund_movement_provenance(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,
                    UUID_SOURCE_MOVEMENT TEXT,IMPORT TEXT,RELATION_TYPE TEXT);
                CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,
                    CORRELATION_ID TEXT,ACTION TEXT,RESULT TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)");
            $digest=str_repeat('c',64);
            $event=self::event(digest:$digest);$plan=$event['projection'];$foreign=self::C;
            $db->prepare("INSERT INTO pending_refund_case VALUES(?,2,'DECISION_REQUIRED',4000,0,0,4000,?)")
                ->execute([self::CASE_ID,json_encode(['enrollment_ids'=>[17],'resolution'=>'DECISION_PENDING'],JSON_THROW_ON_ERROR)]);
            $db->prepare("INSERT INTO pending_refund_access VALUES(?,'actor',1)")->execute([self::CASE_ID]);
            foreach ([[self::CASE_ID,self::A,3000],[self::CASE_ID,self::B,1000],[$foreign,self::A,2000]] as [$case,$lot,$n]) {
                $db->prepare('INSERT INTO pending_refund_lot VALUES(?,17,?,?)')->execute([$case,$lot,$n]);
            }
            foreach ([[self::A,'EXTERNAL_ALLOCATION',null,17,'90.00'],[self::B,'EXTERNAL_ALLOCATION',null,17,'10.00'],
                [self::MOVE,'INTERNAL_TRANSFER',17,18,'20.00']] as $movement) {
                $db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,CURRENCY)
                    VALUES(?,?,?,?,?,'EUR')")->execute($movement);
            }
            $db->prepare("INSERT INTO enrollment_fund_movement_provenance(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,IMPORT,RELATION_TYPE)
                VALUES(?,?,'20.00','CONSUMES')")->execute([self::MOVE,self::A]);
            foreach ($plan['rows'] as $i=>$row) $db->prepare("INSERT INTO sif_audit_event
                (UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,AFTER_HASH,CHANGESET_JSON)
                VALUES(?,'TRANSITIONAL_FUND_PROJECTION',?,?,'FUND_PROJECTION_PREPARED','PENDING',?,?)")
                ->execute([sprintf('00000000-0000-4000-8000-%012d',80+$i),(string)$row['enrollment_id'],$plan['operation'],
                    $plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
            $db->beginTransaction();
            $queue=new \Prisma\Sif\Service\PendingRefundCases($db);
            Assert::throws(\DomainException::class,fn()=>$queue->lockedOwnTransferReservation(self::CASE_ID,2,'stranger',17));
            Assert::throws(\DomainException::class,fn()=>$queue->lockedOwnTransferReservation(self::CASE_ID,2,'actor',18));
            $scope=$queue->lockedOwnTransferReservation(self::CASE_ID,2,'actor',17);
            Assert::same([self::A=>3000,self::B=>1000],$scope['own']);
            $key='FAC044|TRANSFER|'.self::CASE_ID.'|2';
            Assert::throws(\DomainException::class,fn()=>$queue->assertReservedTransferProjection($key,$plan));
            $queue->consumeOwnTransferReservation($scope,$event,[self::A=>9000,self::B=>1000],
                [self::A=>5000,self::B=>1000],'Actor');
            Assert::same([self::A=>1000,self::B=>1000],$queue->lockedOwnTransferReservation(self::CASE_ID,3,'actor',17)['own']);
            Assert::same([self::A=>3000,self::B=>1000],$queue->reservations(17));
            $replay=$queue->ownTransferReplay(self::CASE_ID,2,'actor',str_repeat('a',64));
            Assert::same(['event'=>$event,'acknowledged'=>false],$replay);
            Assert::throws(\DomainException::class,fn()=>$queue->ownTransferReplay(self::CASE_ID,2,'actor',str_repeat('b',64)));
            $queue->assertReservedTransferProjection($key,$plan);
            $command=['case_id'=>self::CASE_ID,'version'=>2,'origin'=>17,'destination'=>18,'digest'=>$digest];
            $pending=['status'=>'PROJECTION_PENDING','amount'=>2000,'remaining'=>2000];
            Assert::same($pending,$queue->ownTransferStatus($command,'actor'));
            Assert::same(['status'=>'UNVERIFIED'],$queue->ownTransferStatus($command,'stranger'));
            foreach (['version'=>1,'destination'=>19,'digest'=>str_repeat('d',64)] as $field=>$value) {
                Assert::same(['status'=>'UNVERIFIED'],$queue->ownTransferStatus(array_replace($command,[$field=>$value]),'actor'));
            }
            $db->exec("UPDATE pending_refund_access SET can_decide=0");
            Assert::same(['status'=>'UNVERIFIED'],$queue->ownTransferStatus($command,'actor'));
            $db->exec("UPDATE pending_refund_access SET can_decide=1");
            foreach ($plan['rows'] as $i=>$row) $db->prepare("INSERT INTO sif_audit_event
                (UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON)
                VALUES(?,'TRANSITIONAL_FUND_PROJECTION',?,?,'FUND_PROJECTION_ACK','APPLIED',?,?,?)")
                ->execute([sprintf('00000000-0000-4000-8000-%012d',90+$i),(string)$row['enrollment_id'],$plan['operation'],
                    sprintf('00000000-0000-4000-8000-%012d',80+$i),$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
            Assert::same(array_replace($pending,['status'=>'ACKNOWLEDGED']),$queue->ownTransferStatus($command,'actor'));
            $db->exec("UPDATE enrollment_fund_movement_provenance SET IMPORT='19.99'");
            Assert::throws(\DomainException::class,fn()=>$queue->assertReservedTransferProjection($key,$plan));
            $db->rollBack();
            Assert::same(4000,(int)$db->query("SELECT reserved_cents FROM pending_refund_case")->fetchColumn());
            Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM pending_refund_event")->fetchColumn());
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            putenv($previous===false?'SIF_ENV':'SIF_ENV='.$previous);
        }
    }

}


final class ReservedTransferSqlite extends \PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:',null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
        $this->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
    }
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE NOWAIT',' FOR UPDATE','INSERT IGNORE'],
            ['','','INSERT OR IGNORE'],$query),$options);
    }
}
