<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocIntentSnapshotValidator;
use Prisma\Sif\Tests\Support\Assert;

final class UsocIntentSnapshotValidatorOfflineTest
{
    private function snapshot(): array
    {
        return [
            'inscription' => ['ID' => 501, 'IDPAG' => 800, 'ANY' => 2026,
                'MES' => '10', 'CURS' => 'U1', 'NOM' => 'Alumne',
                'DNI' => '12345678Z', 'TIPUS_DESC' => 4,
                'VALID_DESC' => 1, 'A_PAGAR' => '30.00'],
            'course' => ['NOM_CURS' => 'Curs USOC'],
            'payment' => ['idpag' => 800, 'amount' => '30.00'],
            'usoc' => ['tipus_desc' => 4, 'valid_desc' => 1,
                'student_amount' => '30.00', 'entity_amount' => '45.00'],
        ];
    }

    public function testAcceptsIndependentlyFrozenStudentAndEntityAmounts(): void
    {
        (new UsocIntentSnapshotValidator())->validate($this->snapshot(), 800, '501', '30.00');
    }

    public function testRejectsWrongSourceInscriptionOrPaymentIdentity(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        Assert::throws(SifException::class, fn () => $gate->validate($this->snapshot(), 800, '502', '30.00'), 409);
        $payload = $this->snapshot();
        $payload['payment']['idpag'] = 801;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 409);
    }

    public function testRequiresValidatedUsocOnBothRecords(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        $payload = $this->snapshot();
        $payload['inscription']['VALID_DESC'] = 0;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 409);
        $payload = $this->snapshot();
        $payload['usoc']['valid_desc'] = 0;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 409);
    }

    public function testRejectsZeroEntityAndFractionalCents(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        foreach (['0.00', '45.001'] as $bad) {
            $payload = $this->snapshot();
            $payload['usoc']['entity_amount'] = $bad;
            Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 422);
        }
    }

    public function testRejectsStudentAndLegacyAmountsDifferentFromIntent(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        $payload = $this->snapshot();
        $payload['usoc']['student_amount'] = '31.00';
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 409);
        $payload = $this->snapshot();
        $payload['inscription']['A_PAGAR'] = '31.00';
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '30.00'), 409);
    }
}
