<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class GroupSchoolPayerTakeoverPolicyTest
{
    public function testOnlyRemainingSchoolDebtIsTransferredInEnrollmentOrder(): void
    {
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare(
            $this->snapshot(), $this->authority()
        );
        Assert::same('160.00', $result['total_outstanding']);
        Assert::same('40.00', $result['historic_confirmed_charges']);
        Assert::same([101, 102], array_column($result['participants'], 'id_insc'));
        Assert::same(['60.00', '100.00'], array_column($result['participants'], 'outstanding'));
        Assert::same('PENDING_ATOMIC_EXECUTION', $result['status']);
    }

    public function testHistoricalPersonInvoiceNeedsFiscalReview(): void
    {
        $snap = $this->snapshot();
        $snap['enrollments'][0]['fiscal_state'] = 'ISSUED_PERSON';
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare($snap, $this->authority());
        Assert::same(true, $result['requires_fiscal_review']);
        Assert::same('PENDING_FISCAL_REVIEW', $result['status']);
    }

    public function testUnknownExistingInvoiceRecipientCannotAutomaticallyBeSchoolInvoice(): void
    {
        $snap = $this->snapshot();
        $snap['enrollments'][0]['fiscal_state'] = 'ISSUED_EXISTING';
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare($snap, $this->authority());
        Assert::same('PENDING_FISCAL_REVIEW', $result['status']);
    }

    public function testPreservedFiscalRecipientIsDifferentFromNewPayer(): void
    {
        $snap = $this->snapshot();
        $snap['enrollments'][0]['fiscal_state'] = 'ISSUED_PERSON';
        $authorization = $this->authority();
        $authorization['tax_recipient_resolution'] = 'PRESERVE_ORIGINAL';
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare($snap, $authorization);
        Assert::same(false, $result['requires_fiscal_review']);
    }

    public function testDuplicateScopeAndUnreconciledLifecycleFailClosed(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $snap = $this->snapshot();
        $snap['enrollments'][0]['id_insc'] = 101;
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
        $snap = $this->snapshot();
        $snap['enrollments'][0]['lifecycle_state'] = 'REVIEW';
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
    }

    public function testPendingCallbackAndUnlockedLinkRejectAllChanges(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $snap = $this->snapshot();
        $snap['pending_callback_count'] = 1;
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
        $snap = $this->snapshot();
        $snap['enrollments'][0]['link_state'] = 'ACTIVE';
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
    }

    public function testNoOutstandingAndOverFundedAreRejected(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $snap = $this->snapshot();
        foreach ($snap['enrollments'] as &$item) {
            $item['effective_funding'] = $item['effective_obligation'];
        }
        unset($item);
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
        $snap = $this->snapshot();
        $snap['enrollments'][0]['effective_funding'] = '110.00';
        Assert::throws(SifException::class, fn () => $policy->prepare($snap, $this->authority()), 409);
    }

    public function testInvalidAuthorityOrAmountCannotPrepareTakeover(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $a = $this->authority();
        $a['scope'] = 'FIRST_PERSON_ONLY';
        Assert::throws(SifException::class, fn () => $policy->prepare($this->snapshot(), $a), 422);
        $s = $this->snapshot();
        $s['enrollments'][0]['effective_obligation'] = '100.999';
        Assert::throws(SifException::class, fn () => $policy->prepare($s, $this->authority()), 422);
    }

    public function testReplayedDecisionMustMatchEntireFrozenFamily(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $a = $policy->prepare($this->snapshot(), $this->authority());
        $b = $policy->prepare($this->snapshot(), $this->authority());
        $policy->assertSameSnapshot($a, $b);
        $changed = $this->snapshot();
        $changed['enrollments'][1]['effective_funding'] = '0.01';
        $c = $policy->prepare($changed, $this->authority());
        Assert::throws(SifException::class, fn () => $policy->assertSameSnapshot($a, $c), 409);
    }


    public function testVerifiedCreditMayReduceSchoolDebtWithoutRewritingOldCharges(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['enrollments'][0]['effective_funding'] = '20.00';
        // Funding has been reconciled from a legitimate credit or transfer,
        // even when the original school takeover receipt had no CHARGE.
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare(
            $snapshot, $this->authority()
        );
        Assert::same('140.00', $result['total_outstanding']);
        Assert::same('40.00', $result['historic_confirmed_charges']);
    }

    public function testFiscalReviewChoiceNeverBecomesDirectPaymentAuthorization(): void
    {
        $decision = $this->authority();
        $decision['tax_recipient_resolution'] = 'SCHOOL_AFTER_FISCAL_REVIEW';
        $result = (new GroupSchoolPayerTakeoverPolicy())->prepare($this->snapshot(), $decision);
        Assert::same('PENDING_FISCAL_REVIEW', $result['status']);
    }

    public function testReceiptReplacementWithSameAmountInvalidatesFamilyFingerprint(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $saved = $policy->prepare($this->snapshot(), $this->authority());
        $changed = $this->snapshot();
        // A 40 EUR receipt can be replaced by another 40 EUR receipt:
        // identical cents are NOT proof of immutable receipt identity.
        $changed['family_identity_hash'] = str_repeat('c', 64);
        $fresh = $policy->prepare($changed, $this->authority());
        Assert::same($saved['total_outstanding'], $fresh['total_outstanding']);
        Assert::throws(SifException::class, fn () =>
            $policy->assertSameSnapshot($saved, $fresh), 409);
    }

    public function testUntrustedOrMissingFamilyIdentityCannotBeConfirmed(): void
    {
        $policy = new GroupSchoolPayerTakeoverPolicy();
        $missing = $this->snapshot();
        unset($missing['family_identity_hash']);
        Assert::throws(SifException::class, fn () =>
            $policy->prepare($missing, $this->authority()), 409);
        $invalid = $this->snapshot();
        $invalid['family_identity_hash'] = str_repeat('z', 64);
        Assert::throws(SifException::class, fn () =>
            $policy->prepare($invalid, $this->authority()), 409);
    }

    private function snapshot(): array
    {
        return [
            'uuid_operation' => '11111111-1111-4111-8111-111111111111',
            'family_identity_hash' => str_repeat('b', 64),
            'source_type' => 'GRUP',
            'idpag' => 940,
            'currency' => 'EUR',
            'scope_locked' => true,
            'full_family_reconciled' => true,
            'link_intents_locked' => true,
            'pending_callback_count' => 0,
            'review_item_count' => 0,
            'enrollments' => [
                ['id_insc' => 102, 'effective_obligation' => '100.00',
                    'effective_funding' => '0.00', 'historic_confirmed_charges' => '0.00',
                    'fiscal_state' => 'NOT_ISSUED', 'lifecycle_state' => 'RECONCILED',
                    'fund_ownership_state' => 'RECONCILED', 'link_state' => 'NONE'],
                ['id_insc' => 101, 'effective_obligation' => '100.00',
                    'effective_funding' => '40.00', 'historic_confirmed_charges' => '40.00',
                    'fiscal_state' => 'NOT_ISSUED', 'lifecycle_state' => 'RECONCILED',
                    'fund_ownership_state' => 'RECONCILED', 'link_state' => 'REVOCABLE_LOCKED'],
            ],
        ];
    }

    private function authority(): array
    {
        return [
            'school_party_ref' => 'ESCOLA-12',
            'authorized_actor' => 'finance-test',
            'authorization_ref' => 'DECISION-TEST-1',
            'scope' => 'ALL_UNPAID',
            'evidence_sha256' => str_repeat('a', 64),
            'decision_version' => 1,
            'tax_recipient_resolution' => 'SCHOOL_NEW',
        ];
    }
}
