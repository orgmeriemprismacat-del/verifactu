<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalCorrectionDecisionGuardTest
{
    public function testPreservesOriginalSourceBindingAndRejectsMalformedFingerprints(): void
    {
        $classification = [
            'decision' => 'RECTIFICATION', 'source_uc' => 'UC-74',
            'reason_code' => 'AMOUNT_DECREASE', 'policy_version' => '2026-10',
            'invoice_type' => 'R1', 'rectification_mode' => 'DIFERENCIES',
            'source_fingerprint' => str_repeat('A', 64),
        ];
        $guard = new FiscalCorrectionDecisionGuard();
        Assert::same(str_repeat('a', 64), $guard->assertRectification(
            $classification, ['mode' => 'DIFERENCIES']
        )['source_fingerprint']);
        foreach ([null, '', 'invalid', str_repeat('a', 63), str_repeat('a', 65),
            str_repeat('g', 64), ['hash' => str_repeat('a', 64)]] as $invalid) {
            $changed = $classification;
            $changed['source_fingerprint'] = $invalid;
            Assert::throws(SifException::class, fn () => $guard->assertRectification(
                $changed, ['mode' => 'DIFERENCIES']
            ), 409);
        }
    }

    public function testAcceptsUc74RectificationWithMatchingMode(): void
    {
        $result = (new FiscalCorrectionDecisionGuard())->assertRectification([
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => 'AMOUNT_DECREASE',
            'policy_version' => '2026-10',
            'invoice_type' => 'R1',
            'rectification_mode' => 'DIFERENCIES',
        ], [
            'mode' => 'DIFERENCIES',
        ]);

        Assert::same('RECTIFICATION', $result['decision']);
        Assert::same('UC-74', $result['source_uc']);
        Assert::same('R1', $result['invoice_type']);
        Assert::same('DIFERENCIES', $result['rectification_mode']);
    }

    public function testRejectsR2AndR5EvenWithApprovedUc74Classification(): void
    {
        foreach (['R2', 'R5'] as $type) {
            Assert::throws(
                SifException::class,
                static fn () => (new FiscalCorrectionDecisionGuard())->assertRectification([
                    'decision' => 'RECTIFICATION',
                    'source_uc' => 'UC-74',
                    'reason_code' => 'APPROVED_REASON',
                    'policy_version' => '2026-10',
                    'invoice_type' => $type,
                    'rectification_mode' => 'DIFERENCIES',
                ], [
                    'mode' => 'DIFERENCIES',
                ]),
                422
            );
        }
    }

    public function testRejectsDecisionThatIsNotRectification(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new FiscalCorrectionDecisionGuard())->assertRectification([
                'decision' => 'SUBSANATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'AEAT_DATA_ONLY',
                'policy_version' => '2026-10',
                'rectification_mode' => 'DIFERENCIES',
            ], [
                'mode' => 'DIFERENCIES',
            ]);
        }, 409);
    }

    public function testRejectsUntrustedClassificationSource(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new FiscalCorrectionDecisionGuard())->assertRectification([
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UI',
                'reason_code' => 'AMOUNT_DECREASE',
                'policy_version' => '2026-10',
                'rectification_mode' => 'DIFERENCIES',
            ], [
                'mode' => 'DIFERENCIES',
            ]);
        }, 422);
    }

    public function testRejectsMissingRectificationInvoiceType(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new FiscalCorrectionDecisionGuard())->assertRectification([
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'AMOUNT_DECREASE',
                'policy_version' => '2026-10',
                'rectification_mode' => 'DIFERENCIES',
            ], [
                'mode' => 'DIFERENCIES',
            ]);
        }, 422);
    }

    public function testRejectsModeDifferentFromUc74Decision(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new FiscalCorrectionDecisionGuard())->assertRectification([
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'SERVICE_CHANGED',
                'policy_version' => '2026-10',
                'invoice_type' => 'R1',
                'rectification_mode' => 'SUBSTITUCIO',
            ], [
                'mode' => 'DIFERENCIES',
            ]);
        }, 409);
    }
}
