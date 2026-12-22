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
}
