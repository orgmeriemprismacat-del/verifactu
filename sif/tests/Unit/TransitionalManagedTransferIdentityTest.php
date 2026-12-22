<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Repository\EnrollmentFundMovementRepository as Repository;
use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;

final class TransitionalManagedTransferIdentityTest
{
    public function testEveryManagedChildAndAnchorRequireOwner():void
    {
        foreach ([
            ['FAC044|TRANSFER|case|1','ordinary'],
            ['fund|1986|batch|'.str_repeat('a',64).'|1','ordinary'],
            ['UC006|MULTISCOPE|group','ordinary'],
            ['ordinary','UC006|BATCH|'.str_repeat('b',64)],
        ] as [$key,$correlation]) {
            Assert::same(true,Repository::requiresManagedTransfer($key,$correlation));
        }
        Assert::same(false,Repository::requiresManagedTransfer('ordinary','UC006|TRANSFER|ordinary'));
    }

    public function testReplayCannotSubstituteCorrelationNotesOrOperation():void
    {
        $payload=['correlation_id'=>'UC006|TRANSFER|one','notes'=>null,'uuid_operation'=>'original'];
        $row=['CORRELATION_ID'=>$payload['correlation_id'],'NOTES'=>null,'UUID_OPERATION'=>'original'];
        Guard::assertPersistedTransferPayload($row,$payload);
        foreach (array_keys($row) as $field) {
            $changed=$row;$changed[$field]='different';
            Assert::throws(\DomainException::class,fn()=>Guard::assertPersistedTransferPayload($changed,$payload));
            unset($changed[$field]);
            Assert::throws(\DomainException::class,fn()=>Guard::assertPersistedTransferPayload($changed,$payload));
        }
    }
    public function testProjectionRejectsOrphanOrChangedBatchChild():void
    {
        $key='FAC044|TRANSFER|case|1';$correlation='UC006|BATCH|'.str_repeat('a',64);
        $anchor=['key'=>$key,'correlation'=>$correlation];
        $child=['key'=>'FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|1','correlation'=>$correlation];
        Projection::assertBatchAnchors([$anchor,$child]);
        Assert::throws(\DomainException::class,fn()=>Projection::assertBatchAnchors([$child]));
        $changed=$child;$changed['correlation']='UC006|BATCH|'.str_repeat('b',64);
        Assert::throws(\DomainException::class,fn()=>Projection::assertBatchAnchors([$anchor,$changed]));
        $changed=$anchor;$changed['key']='another';
        Assert::throws(\DomainException::class,fn()=>Projection::assertBatchAnchors([$changed,$child]));
    }
    public function testRealSqlBatchMembershipConservesFullEffectAndRejectsPartialReplay():void
    {
        $db=new ManagedTransferSqlite('sqlite::memory:');
        $db->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE enrollment_fund_movement (
            UUID_MOVEMENT TEXT PRIMARY KEY, IDEMPOTENCY_KEY TEXT UNIQUE, CORRELATION_ID TEXT,
            MOVEMENT_TYPE TEXT, REVERSES_UUID_MOVEMENT TEXT, ID_INSC_ORIGEN INTEGER,
            ID_INSC_DESTI INTEGER, IMPORT TEXT, CURRENCY TEXT, UUID_CREDIT TEXT,
            SOURCE_UUID_FACTURA TEXT, DESTINATION_UUID_FACTURA TEXT)');
        $key='FAC044|TRANSFER|case|1';$correlation='UC006|BATCH|'.str_repeat('a',64);
        $first='00000000-0000-4000-8000-000000000001';$second='00000000-0000-4000-8000-000000000002';
        $child='FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|1';
        $insert=$db->prepare("INSERT INTO enrollment_fund_movement VALUES
            (?,?,?,'INTERNAL_TRANSFER',NULL,17,18,?,'EUR',NULL,NULL,NULL)");
        $db->beginTransaction();
        $insert->execute([$first,$key,$correlation,'20.00']);
        $insert->execute([$second,$child,$correlation,'30.00']);
        // The real projector read runs its full membership SQL; SQLite only
        // strips MySQL's locking clause. This is not a concurrency test.
        $projector=new Projection();
        $reader=new \ReflectionMethod(Projection::class,'effects');
        $baseline=[17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1500]];
        $effects=$reader->invoke($projector,$db,'TRANSFER',[$first,$second],null);
        $plan=Projection::plan('TRANSFER',$effects,$baseline);
        Assert::same(6500,array_sum(array_column($plan['rows'],'after_cents')));
        Assert::same([0,6500],array_column($plan['rows'],'after_cents'));
        Assert::same([11,12],array_column($plan['rows'],'idpag'));
        Assert::same($plan,Projection::plan('TRANSFER',$reader->invoke($projector,$db,'TRANSFER',[$first,$second],null),$baseline));
        foreach ([[$first],[$second]] as $subset)
            Assert::throws(\DomainException::class,fn()=>$reader->invoke($projector,$db,'TRANSFER',$subset,null));
        $db->exec("UPDATE enrollment_fund_movement SET CORRELATION_ID='changed' WHERE UUID_MOVEMENT='$second'");
        Assert::throws(\DomainException::class,fn()=>$reader->invoke($projector,$db,'TRANSFER',[$first,$second],null));
        $db->rollBack();
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }
}

/** SQLite integration shim; no MySQL lock semantics are claimed. */
final class ManagedTransferSqlite extends \PDO
{
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}
