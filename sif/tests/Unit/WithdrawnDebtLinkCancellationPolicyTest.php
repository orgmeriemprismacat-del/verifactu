<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\WithdrawnDebtLinkCancellationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class WithdrawnDebtLinkCancellationPolicyTest
{
    private function auth(string $state): array
    {
        return [
            'UUID_AUTH'=>'11111111-1111-4111-8111-111111111111',
            'IDPAG'=>950, 'STATE'=>$state,
            'UUID_INTENT'=>$state==='REDSYS_PENDING'
                ? '22222222-2222-4222-8222-222222222222' : null,
            'DS_ORDER'=>$state==='REDSYS_PENDING' ? '202610120001' : null,
        ];
    }

    private function intent(): array
    {
        return [
            'UUID_INTENT'=>'22222222-2222-4222-8222-222222222222',
            'DS_ORDER'=>'202610120001',
            'SOURCE_TYPE'=>'WITHDRAWN_COURSE_DEBT',
            'SOURCE_ID'=>'11111111-1111-4111-8111-111111111111',
            'IDPAG'=>950, 'STATUS'=>'PENDING',
        ];
    }

    public function testUnusedLinkIsRevocable(): void
    {
        WithdrawnDebtLinkCancellationPolicy::assertRevocable(
            $this->auth('LINK_ISSUED'),null,false,false);
    }

    public function testUnnotifiedPendingOrderIsRevocable(): void
    {
        WithdrawnDebtLinkCancellationPolicy::assertRevocable(
            $this->auth('REDSYS_PENDING'),$this->intent(),false,false);
    }

    public function testAnyBankOutcomePreventsCancellation(): void
    {
        foreach ([[true,false],[false,true],[true,true]] as [$notification,$payment]) {
            Assert::throws(SifException::class,fn()=>
                WithdrawnDebtLinkCancellationPolicy::assertRevocable(
                    $this->auth('REDSYS_PENDING'),$this->intent(),$notification,$payment),409);
        }
    }

    public function testChangedBankIdentityAndReviewAreRejected(): void
    {
        foreach (['SOURCE_TYPE'=>'CURS','STATUS'=>'REVIEW','IDPAG'=>951] as $field=>$value) {
            $intent=$this->intent();
            $intent[$field]=$value;
            Assert::throws(SifException::class,fn()=>
                WithdrawnDebtLinkCancellationPolicy::assertRevocable(
                    $this->auth('REDSYS_PENDING'),$intent,false,false),409);
        }
    }

    public function testSettledAndInconsistentStatesCannotBeCancelled(): void
    {
        foreach (['SETTLED','REVIEW_REQUIRED','PREPARED_NOT_PAYABLE','CANCELLED'] as $state) {
            Assert::throws(SifException::class,fn()=>
                WithdrawnDebtLinkCancellationPolicy::assertRevocable(
                    $this->auth($state),null,false,false),409);
        }
        $auth=$this->auth('LINK_ISSUED');
        $auth['DS_ORDER']='202610120001';
        Assert::throws(SifException::class,fn()=>
            WithdrawnDebtLinkCancellationPolicy::assertRevocable($auth,null,false,false),409);
    }
}
