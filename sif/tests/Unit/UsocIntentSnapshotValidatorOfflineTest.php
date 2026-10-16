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
                'VALID_DESC' => 1, 'A_PAGAR' => '10.00',
                'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING'],
            'course' => ['NOM_CURS' => 'Curs USOC', 'ID_PREU' => 77],
            'payment' => ['idpag' => 800, 'amount' => '10.00'],
            'usoc_checkout_model' => 'ENTITY_FINANCING',
            'usoc' => ['tipus_desc' => 4, 'valid_desc' => 1,
                'price_id' => 77, 'contract_ref' => 'USOC-TEST-CONTRACT',
                'approval_ref' => 'USOC-APPROVAL-TEST',
                'base_amount' => '100.00', 'discount_amount' => '20.00',
                'contract_amount' => '80.00',
                'student_amount' => '10.00', 'entity_amount' => '70.00'],
        ];
    }

    public function testAcceptsIndependentlyFrozenStudentAndEntityAmounts(): void
    {
        (new UsocIntentSnapshotValidator())->validate($this->snapshot(), 800, '501', '10.00');
    }

    public function testRejectsWrongSourceInscriptionOrPaymentIdentity(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        Assert::throws(SifException::class, fn () => $gate->validate($this->snapshot(), 800, '502', '10.00'), 409);
        $payload = $this->snapshot();
        $payload['payment']['idpag'] = 801;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 409);
    }

    public function testRequiresValidatedUsocOnBothRecords(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        $payload = $this->snapshot();
        $payload['inscription']['VALID_DESC'] = 0;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 409);
        $payload = $this->snapshot();
        $payload['usoc']['valid_desc'] = 0;
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 409);
    }

    public function testRejectsZeroEntityAndFractionalCents(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        foreach (['0.00', '70.001'] as $bad) {
            $payload = $this->snapshot();
            $payload['usoc']['entity_amount'] = $bad;
            Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 422);
        }
    }

    public function testRejectsChangedContractOrAffiliateClassification(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        foreach ([
            ['discount_amount' => '19.00'],
            ['contract_amount' => '90.00'],
            ['entity_amount' => '90.00'],
            ['contract_ref' => ''],
            ['price_id' => 99],
        ] as $change) {
            $snapshot = $this->snapshot();
            $snapshot['usoc'] = array_replace($snapshot['usoc'], $change);
            Assert::throws(SifException::class,
                fn () => $gate->validateFrozenForEmission($snapshot), 409);
        }
        $affiliate = $this->snapshot();
        $affiliate['inscription']['USOC_PAYMENT_MODEL'] = 'AFFILIATE_DISCOUNT';
        Assert::throws(SifException::class,
            fn () => $gate->validateFrozenForEmission($affiliate), 409);
        $unclassified = $this->snapshot();
        unset($unclassified['usoc_checkout_model']);
        Assert::throws(SifException::class,
            fn () => $gate->validateFrozenForEmission($unclassified), 409);
        $gate->validateFrozenForEmission($this->snapshot());
    }

    public function testRejectsStudentAndLegacyAmountsDifferentFromIntent(): void
    {
        $gate = new UsocIntentSnapshotValidator();
        $payload = $this->snapshot();
        $payload['usoc']['student_amount'] = '11.00';
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 409);
        $payload = $this->snapshot();
        $payload['inscription']['A_PAGAR'] = '11.00';
        Assert::throws(SifException::class, fn () => $gate->validate($payload, 800, '501', '10.00'), 409);
    }
}
