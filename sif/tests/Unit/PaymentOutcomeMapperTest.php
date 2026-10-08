<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentOutcomeMapper;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentOutcomeMapperTest
{
    public function testMapsCreatedAndReusedSuccesses(): void
    {
        $mapper = new PaymentOutcomeMapper();

        Assert::same('CREATED', $mapper->success([
            'ok' => true,
            'idempotency_reused' => false,
        ]));
        Assert::same('REUSED', $mapper->success([
            'ok' => true,
            'idempotency_reused' => true,
        ]));
    }

    public function testMapsConflictAndRetryableFailure(): void
    {
        $mapper = new PaymentOutcomeMapper();

        Assert::same(
            'CONFLICT',
            $mapper->failure(SifException::conflict('duplicate'))
        );
        Assert::same(
            'PENDING_RETRY',
            $mapper->failure(SifException::unavailable('dependency unavailable'))
        );
    }

    public function testMapsValidationAuthorizationAndUnknownFailureToError(): void
    {
        $mapper = new PaymentOutcomeMapper();

        Assert::same(
            'ERROR',
            $mapper->failure(SifException::validation('invalid'))
        );
        Assert::same(
            'ERROR',
            $mapper->failure(SifException::forbidden('forbidden'))
        );
        Assert::same(
            'ERROR',
            $mapper->failure(new \RuntimeException('unexpected'))
        );
        $unexpected = new \RuntimeException('database secret detail');
        Assert::same(500, $mapper->status($unexpected));
        Assert::same('Internal server error', $mapper->publicMessage($unexpected));
        Assert::same(
            'invalid',
            $mapper->publicMessage(SifException::validation('invalid'))
        );
    }
}
