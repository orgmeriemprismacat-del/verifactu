<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class EnrollmentCancellationCaseRepositoryTest
{
    public function testReviewDecisionCanBeReplacedAndKeepsRevisionHistory(): void
    {
        $db = TestDatabase::fresh();
        $repo = new EnrollmentCancellationCaseRepository(
            new UuidGenerator()
        );

        $db->beginTransaction();
        $repo->begin(
            $db,
            'CANCEL-REVISION-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO'],
            [
                'enrollment_id' => 42,
                'reason_code' => 'ADMIN_CANCELLATION',
            ]
        );
        $repo->attachSnapshot(
            $db,
            'CANCEL-REVISION-1',
            [
                'enrollment_id' => 42,
                'invoice_count' => 1,
                'available_funds' => '0.00',
            ]
        );

        $pending = $repo->recordDecision(
            $db,
            'CANCEL-REVISION-1',
            [
                'economic_action' => 'NO_RETURN',
                'fiscal_action' => 'PENDING',
            ],
            [
                'can_apply_academic' => false,
            ],
            true,
            'UC-74 pendent'
        );
        Assert::same('REVIEW_REQUIRED', $pending['STATE']);

        $resolvedDecision = [
            'economic_action' => 'NO_RETURN',
            'fiscal_action' => 'NO_FISCAL_EFFECT',
            'classification_event_uuid' =>
                '00000000-0000-4000-8000-000000000074',
        ];
        $resolvedResult = [
            'can_apply_academic' => true,
        ];

        $resolved = $repo->recordDecision(
            $db,
            'CANCEL-REVISION-1',
            $resolvedDecision,
            $resolvedResult,
            false
        );
        Assert::same('ECONOMIC_FISCAL_APPLIED', $resolved['STATE']);

        // Same final replay is idempotent: it must not append a third revision.
        $repo->recordDecision(
            $db,
            'CANCEL-REVISION-1',
            $resolvedDecision,
            $resolvedResult,
            false
        );

        $count = (int) $db->query(
            "SELECT COUNT(*)
             FROM enrollment_cancellation_case_revision
             WHERE REQUEST_ID = 'CANCEL-REVISION-1'"
        )->fetchColumn();

        Assert::same(2, $count);

        $db->commit();
    }
}
