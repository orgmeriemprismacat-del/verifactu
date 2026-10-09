<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionSecretaryJournalPolicyTest
{
    public function testStagesAreStrictAndIdempotent(): void
    {
        $p = new NoviceSecretaryDecisionJournalPolicy();
        Assert::same(true, $p->shouldAdvance('REQUESTED', 'LEGACY_COMMITTED'));
        Assert::same(true, $p->shouldAdvance('LEGACY_COMMITTED', 'SIF_PROJECTED'));
        Assert::same(true, $p->shouldAdvance('SIF_PROJECTED', 'OUTBOX_QUEUED'));
        Assert::same(false, $p->shouldAdvance('REQUESTED', 'REQUESTED'));
        Assert::same(false, $p->shouldAdvance('SIF_PROJECTED', 'LEGACY_COMMITTED'));
        Assert::same(false, $p->shouldAdvance('OUTBOX_QUEUED', 'OUTBOX_QUEUED'));
    }

    public function testCannotSkipPhasesOrRecoverReviewRequiredWithoutApproval(): void
    {
        $p = new NoviceSecretaryDecisionJournalPolicy();
        Assert::throws(SifException::class, static fn () => $p->shouldAdvance('REQUESTED', 'SIF_PROJECTED'), 409);
        Assert::throws(SifException::class, static fn () => $p->shouldAdvance('LEGACY_COMMITTED', 'OUTBOX_QUEUED'), 409);
        Assert::throws(SifException::class, static fn () => $p->shouldAdvance('REVIEW_REQUIRED', 'LEGACY_COMMITTED'), 409);
        Assert::throws(SifException::class, static fn () => $p->shouldAdvance('BOGUS', 'LEGACY_COMMITTED'), 422);
    }

    public function testLegacyStatusesHaveSingleSifMeaning(): void
    {
        $p = new NoviceSecretaryDecisionJournalPolicy();
        Assert::same('VALIDATED', $p->statusForLegacy(1));
        Assert::same('REJECTED', $p->statusForLegacy(2));
        Assert::throws(SifException::class, static fn () => $p->statusForLegacy(0), 409);
        Assert::throws(SifException::class, static fn () => $p->statusForLegacy(3), 409);
    }
}
