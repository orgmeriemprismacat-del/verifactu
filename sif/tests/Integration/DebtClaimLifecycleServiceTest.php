<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class DebtClaimLifecycleServiceTest
{
    public function testNoticeRequestIsDurablyIdempotentAndAmbiguousInFlightIsNotRepeated(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $input = [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '42',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-42-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
        ];

        $first = $service->prepareNotice($actor, $input);
        Assert::same(true, $first['allowed']);
        Assert::same(true, $first['should_execute']);
        Assert::same('PREPARED', $first['reason']);
        Assert::same('REQUESTED', $first['event']['result']);

        $retryBeforeCompletion = $service->prepareNotice($actor, $input);
        Assert::same(false, $retryBeforeCompletion['should_execute']);
        Assert::same(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $retryBeforeCompletion['reason']
        );
        Assert::same(
            $first['event']['uuid_event'],
            $retryBeforeCompletion['event']['uuid_event']
        );

        $retryWithNewRequestId = $service->prepareNotice($actor, array_merge(
            $input,
            ['idempotency_key' => 'UC012-NOTICE-42-FIRST-002']
        ));
        Assert::same(false, $retryWithNewRequestId['should_execute']);
        Assert::same(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $retryWithNewRequestId['reason']
        );
        Assert::same(
            $first['event']['uuid_event'],
            $retryWithNewRequestId['event']['uuid_event']
        );

        $completed = $service->completeNotice($actor, [
            'uuid_event' => $first['event']['uuid_event'],
            'accepted' => true,
            'result' => [
                'legacy_status' => 'OK',
                'smtp_mode' => 'LEGACY_DIRECT',
            ],
        ]);
        Assert::same('APPLIED', $completed['event']['result']);
        Assert::same('OPEN', $completed['case']['state']);

        $retryAfterCompletion = $service->prepareNotice($actor, $input);
        Assert::same(false, $retryAfterCompletion['should_execute']);
        Assert::same('ALREADY_STAGE_APPLIED', $retryAfterCompletion['reason']);

        $newIdAfterApplied = $service->prepareNotice($actor, array_merge(
            $input,
            ['idempotency_key' => 'UC012-NOTICE-42-FIRST-003']
        ));
        Assert::same(false, $newIdAfterApplied['should_execute']);
        Assert::same('ALREADY_STAGE_APPLIED', $newIdAfterApplied['reason']);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM debt_claim_event
                 WHERE IDEMPOTENCY_KEY='UC012-NOTICE-42-FIRST-001'"
            )->fetchColumn()
        );
    }

    public function testSameIdempotencyKeyWithDifferentPayloadConflicts(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '43',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-43-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
        ]);

        Assert::throws(
            SifException::class,
            fn () => $service->prepareNotice($actor, [
                'source_type' => 'LEGACY_INSCRIPTION',
                'source_id' => '43',
                'stage' => 'FINAL',
                'idempotency_key' => 'UC012-NOTICE-43-001',
                'reason_code' => 'FINAL_PAYMENT_CLAIM',
                'extension_active' => false,
            ])
        );
    }

    public function testFailedLegacyMutationMovesCaseToReviewAndPreventsAutomaticReplay(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $first = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '44',
            'stage' => 'FINAL',
            'idempotency_key' => 'UC012-NOTICE-44-FINAL-001',
            'reason_code' => 'FINAL_PAYMENT_CLAIM',
            'extension_active' => false,
        ]);

        $completed = $service->completeNotice($actor, [
            'uuid_event' => $first['event']['uuid_event'],
            'accepted' => false,
            'result' => [
                'legacy_status' => 'ERROR',
                'error_code' => 'LEGACY_MUTATION_FAILED',
            ],
        ]);
        Assert::same('FAILED', $completed['event']['result']);
        Assert::same('REVIEW_REQUIRED', $completed['case']['state']);

        $newAttempt = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '44',
            'stage' => 'FINAL',
            'idempotency_key' => 'UC012-NOTICE-44-FINAL-002',
            'reason_code' => 'FINAL_PAYMENT_CLAIM',
            'extension_active' => false,
        ]);
        Assert::same(false, $newAttempt['should_execute']);
        Assert::same('CASE_REVIEW_REQUIRED', $newAttempt['reason']);
    }

    public function testDefaulterNoticeIsBlockedBeforeThirtyDayWindow(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);

        $result = $service->prepareNotice($this->actor(), [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '45',
            'stage' => 'DEFAULTER',
            'idempotency_key' => 'UC012-NOTICE-45-DEFAULTER-001',
            'reason_code' => 'DEFAULTER_REPEAT',
            'last_notice_at' => (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->modify('-10 days')->format('Y-m-d H:i:s'),
            'extension_active' => false,
        ]);

        Assert::same(false, $result['allowed']);
        Assert::same(false, $result['should_execute']);
        Assert::same('REPEAT_WINDOW_NOT_REACHED', $result['reason']);
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM debt_claim_event')->fetchColumn()
        );
    }

    public function testPartialPaymentKeepsClaimOpenAndLinksPayment(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $notice = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '46',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-46-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
        ]);
        $service->completeNotice($actor, [
            'uuid_event' => $notice['event']['uuid_event'],
            'accepted' => true,
            'result' => ['legacy_status' => 'OK'],
        ]);

        $resolved = $service->resolveAfterPayment($actor, [
            'source_id' => '46',
            'uuid_payment' => '11111111-1111-4111-8111-111111111111',
            'uuid_factura' => '22222222-2222-4222-8222-222222222222',
            'outstanding_after' => '25.50',
        ]);

        Assert::same(true, $resolved['case_found']);
        Assert::same(false, $resolved['case_closed']);
        Assert::same('OPEN', $resolved['case']['state']);
        Assert::same('APPLIED', $resolved['event']['result']);

        $row = $db->query(
            "SELECT EVENT_TYPE, RESULT
             FROM debt_claim_event
             WHERE IDEMPOTENCY_KEY =
                'UC012|PAYMENT|11111111-1111-4111-8111-111111111111'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('PAYMENT_LINK', $row['EVENT_TYPE']);
        Assert::same('APPLIED', $row['RESULT']);
    }

    public function testFullPaymentClosesClaimAndPaymentReplayKeepsSameClosedCase(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $notice = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '47',
            'stage' => 'FINAL',
            'idempotency_key' => 'UC012-NOTICE-47-FINAL-001',
            'reason_code' => 'FINAL_PAYMENT_CLAIM',
            'extension_active' => false,
        ]);
        $service->completeNotice($actor, [
            'uuid_event' => $notice['event']['uuid_event'],
            'accepted' => true,
            'result' => ['legacy_status' => 'OK'],
        ]);

        $input = [
            'source_id' => '47',
            'uuid_payment' => '33333333-3333-4333-8333-333333333333',
            'uuid_factura' => '44444444-4444-4444-8444-444444444444',
            'outstanding_after' => '0.00',
        ];

        $closed = $service->resolveAfterPayment($actor, $input);
        Assert::same(true, $closed['case_closed']);
        Assert::same('CLOSED', $closed['case']['state']);

        $replay = $service->resolveAfterPayment($actor, $input);
        Assert::same(true, $replay['case_found']);
        Assert::same(true, $replay['case_closed']);
        Assert::same(
            $closed['case']['uuid_case'],
            $replay['case']['uuid_case']
        );
        Assert::same(
            $closed['event']['uuid_event'],
            $replay['event']['uuid_event']
        );
        Assert::same(true, $replay['event']['idempotency_reused']);

        $openKey = $db->query(
            "SELECT OPEN_CASE_KEY
             FROM debt_claim_case
             WHERE UUID_CASE = '"
            . $closed['case']['uuid_case']
            . "'"
        )->fetchColumn();
        Assert::same(false, $openKey !== null);
    }

    private function service(\PDO $db): DebtClaimLifecycleService
    {
        return new DebtClaimLifecycleService(
            $db,
            new DebtClaimCaseRepository(
                new UuidGenerator(),
                new PayloadIdempotencyValidator()
            ),
            new DebtClaimPolicy('UC012-TEST-V1', 30),
            ['GESTIO']
        );
    }

    private function actor(): array
    {
        return [
            'actor_id' => 'operator-uc012',
            'roles' => ['GESTIO'],
            'request_id' => '00000000-0000-4000-8000-000000000012',
            'source_channel' => 'INTERNAL_API',
        ];
    }
}
