<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolDebtReadModel;
use Prisma\Sif\Tests\Support\Assert;

final class GroupSchoolDebtReadModelTest
{
    public function testProjectsUnpaidByEnrollmentAndKeepsHistoricalCharges(): void
    {
        $r = (new GroupSchoolDebtReadModel())->project($this->snapshot());
        Assert::same('200.00', $r['obligation']);
        Assert::same('40.00', $r['historic_confirmed']);
        Assert::same('160.00', $r['outstanding']);
        Assert::same([101, 102], array_column($r['enrollments'], 'id_insc'));
        Assert::same('60.00', $r['enrollments'][0]['outstanding']);
        Assert::same('100.00', $r['enrollments'][1]['outstanding']);
        Assert::same('READ_ONLY_FISCAL_REVIEW_REQUIRED', $r['state']);
        foreach (['can_commit_takeover','can_start_redsys','can_issue_invoice',
            'can_issue_payment_link'] as $key) {
            Assert::same(false, $r[$key]);
        }
    }

    public function testDoesNotTreatCreditOrRefundAsOrdinaryConfirmedCharge(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][0]['effective_funding'] = '10.00';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
    }

    public function testReviewAndPendingCallbackCannotBeShownAsPayableDebt(): void
    {
        foreach (['pending_callback_count','review_item_count'] as $field) {
            $snapshot = $this->snapshot();
            $snapshot[$field] = 1;
            Assert::throws(SifException::class, fn () =>
                (new GroupSchoolDebtReadModel())->project($snapshot), 409
            );
        }
    }

    public function testDuplicateOrWrongFiscalIdentityRefused(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][1]['id_insc'] = $snapshot['enrollments'][0]['id_insc'];
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][0]['fiscal_state'] = 'NOT_ISSUED';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
    }

    public function testRejectsMalformedOriginalGroupOperation(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['uuid_operation'] = 'invalid';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
    }

    public function testPrecisionExtraAndOverfundingFailClosed(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][0]['effective_obligation'] = '100.001';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][0]['effective_funding'] = '100.01';
        Assert::throws(SifException::class, fn () =>
            (new GroupSchoolDebtReadModel())->project($snapshot), 409
        );
    }

    private function snapshot(): array
    {
        return [
            'uuid_operation' => '11111111-1111-4111-8111-111111111111',
            'idpag' => 940,
            'currency' => 'EUR',
            'source_type' => 'GRUP',
            'scope_locked' => true,
            'full_family_reconciled' => true,
            'link_intents_locked' => true,
            'pending_callback_count' => 0,
            'review_item_count' => 0,
            'family_identity_hash' => str_repeat('a', 64),
            'enrollments' => [
                [
                    'id_insc' => 102,
                    'effective_obligation' => '100.00',
                    'effective_funding' => '0.00',
                    'historic_confirmed_charges' => '0.00',
                    'lifecycle_state' => 'RECONCILED',
                    'fund_ownership_state' => 'RECONCILED',
                    'fiscal_state' => 'ISSUED_EXISTING',
                    'link_state' => 'REVOCABLE_LOCKED',
                ],
                [
                    'id_insc' => 101,
                    'effective_obligation' => '100.00',
                    'effective_funding' => '40.00',
                    'historic_confirmed_charges' => '40.00',
                    'lifecycle_state' => 'RECONCILED',
                    'fund_ownership_state' => 'RECONCILED',
                    'fiscal_state' => 'ISSUED_EXISTING',
                    'link_state' => 'REVOCABLE_LOCKED',
                ],
            ],
        ];
    }
}
