<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFirstSettlementIntentGate;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptFirstSettlementIntentGateTest
{
    public function testValidatedFirstCallbackCanSettleWhileIntentStillPending(): void
    {
        (new SharedReceiptFirstSettlementIntentGate())->assertPending(['STATUS' => 'PENDING']);
    }

    public function testReviewedOrRevokedIntentCannotPostFirstCharge(): void
    {
        foreach (['REVIEW', 'REVOKED', 'CANCELLED', 'EXPIRED', 'FAILED'] as $status) {
            Assert::throws(
                SifException::class,
                fn () => (new SharedReceiptFirstSettlementIntentGate())
                    ->assertPending(['STATUS' => $status]),
                409
            );
        }
    }

    public function testIncompleteOrUnknownIntentNeverAuthorizesMoney(): void
    {
        foreach ([[], ['STATUS' => null], ['STATUS' => ''], ['STATUS' => 'PAID']] as $intent) {
            Assert::throws(
                SifException::class,
                fn () => (new SharedReceiptFirstSettlementIntentGate())->assertPending($intent),
                409
            );
        }
    }
}
