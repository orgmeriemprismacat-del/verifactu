<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Service\AccountingReceiptOwnership as Owner;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Evidence;
use Prisma\Sif\Service\ReservedTransferProjection as Recovery;

final class AccountingReceiptOwnershipTest
{
    private const LOT='00000000-0000-4000-8000-000000000001';
    private const PAY='00000000-0000-4000-8000-000000000002';
    private const INVOICE='00000000-0000-4000-8000-000000000003';
    private const NOW='2026-12-20 10:00:00.000000';
    private static function data():array
    {
        $p=['UUID_PAYMENT'=>self::PAY,'METODE'=>'TRANSFERENCIA','SOURCE_CHANNEL'=>'INTRANET',
            'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IDPAG'=>'91','DS_ORDER'=>null,'IMPORT'=>'20.00',
            'REFERENCIA_BANCARIA'=>'synthetic-bank','DATA_MOVIMENT'=>'2026-12-01'];
        $m=['UUID_MOVEMENT'=>self::LOT,'UUID_PAYMENT'=>self::PAY,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
            'ID_INSC_DESTI'=>'17','CURRENCY'=>'EUR','IMPORT'=>'20.00','UUID_FACTURA'=>self::INVOICE,'ID_FACTURA_LINIA'=>'2'];
        return [$p,[$m],17,91];
    }
    private static function args():array
    {
        $c=Owner::coverage(...self::data());
        $r=['coverage_sha256'=>hash('sha256',json_encode($c,JSON_THROW_ON_ERROR)),'uuid_payment'=>self::PAY,
            'status'=>'APPROVED','verified_by'=>'test','proof_sha256'=>str_repeat('b',64),'owner_key'=>str_repeat('a',64),
            'verified_at'=>'2026-12-19 10:00:00.000000','valid_until'=>'2026-12-21 10:00:00.000000'];
        $root=['root_movement_uuid'=>self::LOT,'uuid_payment'=>self::PAY,'uuid_factura'=>self::INVOICE,
            'line_id'=>2,'root_enrollment_id'=>17,'remaining_cents'=>1200];
        return [$c,$r,self::LOT,$root,['enrollment_id'=>17,'idpag'=>91],self::NOW];
    }
    public function testBankOwnershipDoesNotGrantConsent():void
    {
        $args=self::args();$proof=Owner::attest(...$args);
        Assert::same(str_repeat('a',64),Evidence::verifiedOwner(self::LOT,$args[3],$args[4],null,$proof));
        Assert::same(null,Evidence::verifiedOwner(self::LOT,$args[3],$args[4],['enrollment_id'=>18,'idpag'=>92],$proof));
        Assert::same(false,str_contains(json_encode($proof),'synthetic-bank'));
    }
    public function testHistoricalScopeRequiresItsOwnCertificate():void
    {
        $d=self::data();$d[0]['SOURCE_CHANNEL']='MIGRACIO';$d[0]['METODE']='MANUAL';$d[0]['REFERENCIA_BANCARIA']=null;
        $a=self::args();$a[0]=Owner::coverage(...$d);
        Assert::throws(\DomainException::class,fn()=>Owner::attest(...$a));
        $a[1]['coverage_sha256']=hash('sha256',json_encode($a[0],JSON_THROW_ON_ERROR));
        Assert::same('ACCOUNTING_APPROVED',Owner::attest(...$a)['evidence_source']);
    }
    public function testMissingOrChangedEvidenceFailsClosed():void
    {
        foreach ([[1,'status','REVOKED'],[1,'valid_until',self::NOW],[1,'verified_at','2027-01-01 10:00:00.000000'],
            [1,'owner_key',''],[1,'uuid_payment',self::LOT],[3,'line_id',3],[4,'idpag',92],[3,'remaining_cents',2001]] as [$i,$k,$v]) {
            $a=self::args();$a[$i][$k]=$v;
            Assert::throws(\DomainException::class,fn()=>Owner::attest(...$a));
        }
    }
    public function testCannotUseUnallocatedOrReversedPaymentAsCharge():void
    {
        foreach (['ESTAT'=>'REVERSED','TIPUS_MOVIMENT'=>'REFUND','IMPORT'=>'20.01','DS_ORDER'=>'abc','REFERENCIA_BANCARIA'=>''] as $k=>$v) {
            $a=self::data();$a[0][$k]=$v;
            Assert::throws(\DomainException::class,fn()=>Owner::coverage(...$a));
        }
        $a=self::data();$a[1][]=$a[1][0];
        Assert::throws(\DomainException::class,fn()=>Owner::coverage(...$a));
    }
    public function testRecoveryRetriesOnlySameOperationAndRequiresExactAck():void
    {
        $op=str_repeat('a',64);$calls=[];
        $ack=['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>true];
        Assert::same($ack,Recovery::retry($op,static function($id) use (&$calls,$ack) {
            $calls[]=$id;
            if (count($calls)<4) throw new \RuntimeException('Projection outcome requires reconciliation; recover same durable intent');
            return $ack;
        }));
        Assert::same(array_fill(0,4,$op),$calls);
        Assert::same(null,Recovery::retry($op,fn()=>['status'=>'ACKNOWLEDGED','operation'=>str_repeat('b',64)]));
        Assert::same(null,Recovery::retry($op,fn()=>['status'=>'PENDING','operation'=>$op]));
    }
    public function testReviewDoesNotRepeatAndPrivateOperationIsNeverPublished():void
    {
        $op=str_repeat('a',64);$calls=0;
        try {
            Recovery::retry($op,static function()use(&$calls){++$calls;throw new \DomainException();});
            Assert::fail('Expected REVIEW');
        } catch (\DomainException) {Assert::same(1,$calls);}
        Assert::same(['status'=>'PROJECTION_PENDING'],Recovery::afterCommit(['env'=>'test'],
            ['operation'=>$op,'status'=>'PROJECTION_PENDING']));
    }

    public function testRecoveryLeavesOperationPendingAfterRepeatedDeadlocks(): void
    {
        $operation = str_repeat('a', 64);
        $attempts = [];
        $result = Recovery::retry($operation, static function (string $id) use (&$attempts): array {
            $attempts[] = $id;
            $deadlock = new \PDOException('Deadlock');
            $deadlock->errorInfo = ['40001', 1213];
            throw $deadlock;
        });
        Assert::same(null, $result);
        Assert::same(array_fill(0, 4, $operation), $attempts);
    }
}
