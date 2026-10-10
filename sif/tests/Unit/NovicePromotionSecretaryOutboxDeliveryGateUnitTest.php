<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\NoviceSecretaryOutboxDeliveryGate;
use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionSecretaryOutboxDeliveryGateUnitTest
{
    public function testDetectsCanonicalUc111NoticeKeyOrTemplate(): void
    {
        $gate = new NoviceSecretaryOutboxDeliveryGate();
        Assert::same(true, $gate->applies([
            'IDEMPOTENCY_KEY' => 'NOTIFY|UC111|DECISION|12345678-1234-1234-1234-1234567890ab|ALUMNE',
            'TEMPLATE_CODE' => 'NOVICE_DECISION_VALIDATED_ALUMNE',
        ]));
        Assert::same(true, $gate->applies([
            'IDEMPOTENCY_KEY' => 'OTHER|KEY',
            'TEMPLATE_CODE' => 'NOVICE_DECISION_REJECTED_SECRETARIA',
        ]));
        Assert::same(true, $gate->applies([
            'IDEMPOTENCY_KEY' => 'NOTIFY|UC111|DECISION|CORRUPT',
            'TEMPLATE_CODE' => 'MALFORMED',
        ]));
        Assert::same(true, $gate->applies([
            'IDEMPOTENCY_KEY' => 'NOTIFY|DISGUISED|KEY',
            'TEMPLATE_CODE' => 'GENERIC_TEST',
            'CORRELATION_ID' => 'NOVICE|DECISION|12345678-1234-1234-1234-1234567890ab',
        ]));
    }

    public function testOtherNoticesDoNotBecomeBlockedByJournalGate(): void
    {
        $gate = new NoviceSecretaryOutboxDeliveryGate();
        Assert::same(false, $gate->applies([
            'IDEMPOTENCY_KEY' => 'NOTIFY|USOC|REVIEW',
            'TEMPLATE_CODE' => 'USOC_VALIDATION',
        ]));
        Assert::same(false, $gate->applies([
            'IDEMPOTENCY_KEY' => 'NOTIFY|NOVICE|CODE',
            'TEMPLATE_CODE' => 'NOVICE_PROMO_CODE',
        ]));
        Assert::same(false, $gate->applies([]));
    }
}
