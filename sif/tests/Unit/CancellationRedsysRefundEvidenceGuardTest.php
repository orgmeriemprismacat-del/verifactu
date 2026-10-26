<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CancellationRedsysRefundEvidenceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class CancellationRedsysRefundEvidenceGuardTest
{
    public function testOperatorClaimCannotAuthorizeRedsysRefund(): void
    {
        $error = Assert::throws(SifException::class, static function (): void {
            (new CancellationRedsysRefundEvidenceGuard())->assertExecutable([
                'return_amount' => '80.00',
                'refund_method' => 'REDSYS',
                'refund_confirmed' => true,
                'refund_reference' => 'OPERATOR-CLAIM-ONLY',
            ]);
        }, 409);
        Assert::same(true, str_contains($error->getMessage(), 'provider evidence'));
    }

    public function testPartialRedsysRefundIsAlsoBlocked(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new CancellationRedsysRefundEvidenceGuard())->assertExecutable([
                'return_amount' => '0.01',
                'credit_amount' => '9.99',
                'refund_method' => 'REDSYS',
            ]);
        }, 409);
    }

    public function testNonRedsysAndPendingDecisionsRemainUnchanged(): void
    {
        $guard = new CancellationRedsysRefundEvidenceGuard();
        foreach (['TRANSFERENCIA', 'MANUAL', null] as $method) {
            $guard->assertExecutable([
                'return_amount' => '80.00',
                'refund_method' => $method,
            ]);
        }
        $guard->assertExecutable([
            'return_amount' => '0.00',
            'refund_method' => 'REDSYS',
            'economic_action' => 'PENDING',
        ]);
    }

    public function testExecutionBoundaryCallsGuardBeforeFundReconciliationAndRefund(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/EnrollmentCancellationExecutionService.php'
        );
        Assert::same(true, is_string($source));
        $guard = strpos($source, '->assertExecutable($decision)');
        $reconcile = strpos($source, '$this->fundReconciliation->reconcile(');
        $register = strpos($source, '$this->refunds->registerByUuid(');
        Assert::same(true, $guard !== false
            && $reconcile !== false
            && $register !== false
            && $guard < $reconcile
            && $reconcile < $register);
    }
}
