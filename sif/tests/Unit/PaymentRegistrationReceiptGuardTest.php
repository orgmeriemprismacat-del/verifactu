<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentRegistrationReceiptGuard;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentRegistrationReceiptGuardTest
{
    public function testManualAndTransferWithoutReceiptIdentityAreRejected(): void
    {
        $guard = new PaymentRegistrationReceiptGuard();
        foreach (['MANUAL', 'TRANSFERENCIA'] as $method) {
            Assert::throws(
                SifException::class,
                fn () => $guard->assertPresent(['method' => $method]),
                422
            );
            Assert::throws(
                SifException::class,
                fn () => $guard->assertPresent([
                    'method' => $method,
                    'reference' => ' ',
                    'provider_ref' => [],
                    'ds_order' => 1001,
                ]),
                422
            );
        }
    }

    public function testBankProviderAndOrderIdentityEachAuthorizeTheContract(): void
    {
        $guard = new PaymentRegistrationReceiptGuard();
        foreach (['reference', 'provider_ref', 'ds_order'] as $field) {
            $guard->assertPresent([
                'method' => 'MANUAL',
                $field => 'economic-receipt-01',
            ]);
            $guard->assertPresent([
                'method' => 'TRANSFERENCIA',
                $field => 'economic-receipt-02',
            ]);
        }
    }

    public function testOtherMovementMethodsAreHandledByDedicatedRoutePolicy(): void
    {
        (new PaymentRegistrationReceiptGuard())->assertPresent(['method' => 'REDSYS']);
    }
}
