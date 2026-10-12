<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentIntentRevocationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentIntentRevocationPolicyTest
{
    private function request(): array
    {
        return [
            'uuid_intent' => '11111111-1111-4111-8111-111111111111',
            'source_type' => 'CURS', 'source_id' => '501', 'idpag' => 950,
            'reason_code' => 'WITHDRAWAL', 'actor_id' => 'INTRANET:OPERADOR-1',
        ];
    }

    private function intent(): array
    {
        return [
            'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
            'DS_ORDER' => '20261012001', 'SOURCE_TYPE' => 'CURS',
            'SOURCE_ID' => '501', 'IDPAG' => '950', 'STATUS' => 'PENDING',
        ];
    }

    public function testCanRevokePendingCourseLink(): void
    {
        Assert::same(false, PaymentIntentRevocationPolicy::assertRevocable(
            $this->intent(), null, 0, 0, $this->request()
        ));
    }

    public function testBlocksRevocationIfCallbackAlreadyExists(): void
    {
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $this->intent(), null, 1, 0, $this->request()
            ), 409);
    }

    public function testBlocksWrongEnrollmentOrPayerScope(): void
    {
        $input = $this->request();
        $input['source_id'] = '502';
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $this->intent(), null, 0, 0, $input
            ), 409);
    }

    public function testBlocksAlreadyReviewedIntent(): void
    {
        $intent = $this->intent();
        $intent['STATUS'] = 'REVIEW';
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $intent, null, 0, 0, $this->request()
            ), 409);
    }

    public function testSameCancellationCanBeReplayedWithoutNewMutation(): void
    {
        $intent = $this->intent();
        $intent['STATUS'] = 'CANCELLED';
        $prior = [
            'UUID_INTENT' => $intent['UUID_INTENT'],
            'DS_ORDER' => $intent['DS_ORDER'],
            'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '501',
            'IDPAG' => '950', 'REASON_CODE' => 'WITHDRAWAL',
            'ACTOR_ID' => 'INTRANET:OPERADOR-1',
        ];
        Assert::same(true, PaymentIntentRevocationPolicy::assertRevocable(
            $intent, $prior, 0, 0, $this->request()
        ));
        $differentActor = $this->request();
        $differentActor['actor_id'] = 'INTRANET:OPERADOR-2';
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $intent, $prior, 0, 0, $differentActor
            ), 409);
    }

    public function testExistingPaymentPreventsCancellation(): void
    {
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $this->intent(), null, 0, 1, $this->request()
            ), 409);
    }

    public function testRequiresValidatedReasonAndAuthenticatedActorId(): void
    {
        foreach ([['actor_id', ''], ['reason_code', 'arbitrary'], ['idpag', '950']] as [$key, $value]) {
            $request = $this->request();
            $request[$key] = $value;
            Assert::throws(SifException::class, fn () =>
                PaymentIntentRevocationPolicy::assertRequest($request), 422);
        }
    }

    public function testAuditRowCannotPreexistPendingIntent(): void
    {
        $prior = [
            'UUID_INTENT' => $this->intent()['UUID_INTENT'],
            'DS_ORDER' => '20261012001',
        ];
        Assert::throws(SifException::class, fn () =>
            PaymentIntentRevocationPolicy::assertRevocable(
                $this->intent(), $prior, 0, 0, $this->request()
            ), 409);
    }

}
