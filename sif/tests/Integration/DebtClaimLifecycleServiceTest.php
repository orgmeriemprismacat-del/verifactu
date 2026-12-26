<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimNotificationService;
use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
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
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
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
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
        ]);

        Assert::throws(
            SifException::class,
            fn () => $service->prepareNotice($actor, [
                'source_type' => 'LEGACY_INSCRIPTION',
                'source_id' => '43',
                'stage' => 'COURSE_END',
                'idempotency_key' => 'UC012-NOTICE-43-001',
                'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
                'extension_active' => false,
                'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
                'course_end_claimed' => false,
                'enrollment_state' => '1',
                'pending_amount' => '50.00',
            ])
        );
    }

    public function testGenericNoticeCannotBypassFinalAcademicExecution(): void
    {
        $db=TestDatabase::fresh();
        $service=$this->service($db);
        Assert::throws(SifException::class,fn()=>$service->prepareNotice($this->actor(),[
            'source_type'=>'LEGACY_INSCRIPTION','source_id'=>'12345','stage'=>'FINAL',
            'idempotency_key'=>'UC012-FINAL-12345','course_end_at'=>'2020-01-01',
            'enrollment_state'=>'1','pending_amount'=>'50.00','extension_active'=>false,
        ]),409);
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM debt_claim_case WHERE SOURCE_ID='12345'")->fetchColumn());
    }

    public function testFailedLegacyMutationMovesCaseToReviewAndPreventsAutomaticReplay(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $first = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '44',
            'stage' => 'COURSE_END',
            'idempotency_key' => 'UC012-NOTICE-44-COURSE-END-001',
            'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
            'extension_active' => false,
            'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'course_end_claimed' => false,
            'enrollment_state' => '1',
            'pending_amount' => '50.00',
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
            'stage' => 'COURSE_END',
            'idempotency_key' => 'UC012-NOTICE-44-COURSE-END-002',
            'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
            'extension_active' => false,
            'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'course_end_claimed' => false,
            'enrollment_state' => '1',
            'pending_amount' => '50.00',
        ]);
        Assert::same(false, $newAttempt['should_execute']);
        Assert::same('CASE_REVIEW_REQUIRED', $newAttempt['reason']);
    }

    public function testLaterEligibleStageReplacesPrematureCaseStage(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $tooEarly = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '441',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-441-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
            'enrollment_at' => (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s'),
            'course_start_at' => (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s'),
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
        ]);

        Assert::same(false, $tooEarly['allowed']);
        Assert::same('FIRST_WINDOW_NOT_REACHED', $tooEarly['reason']);

        $final = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '441',
            'stage' => 'COURSE_END',
            'idempotency_key' => 'UC012-NOTICE-441-COURSE-END-001',
            'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
            'extension_active' => false,
            'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'course_end_claimed' => false,
            'enrollment_state' => '1',
            'pending_amount' => '50.00',
        ]);

        Assert::same(true, $final['allowed']);
        Assert::same(true, $final['should_execute']);
        Assert::same('COURSE_END', $final['case']['current_stage']);

        $row = $db->query(
            "SELECT CURRENT_STAGE, REASON_CODE, POLICY_VERSION
             FROM debt_claim_case
             WHERE SOURCE_TYPE = 'LEGACY_INSCRIPTION'
               AND SOURCE_ID = '441'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('COURSE_END', $row['CURRENT_STAGE']);
        Assert::same('COURSE_END_PAYMENT_CLAIM', $row['REASON_CODE']);
        Assert::same('UC012-TEST-V1', $row['POLICY_VERSION']);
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
            'enrollment_state' => 'M',
            'pending_amount' => '50.00',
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
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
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
            'stage' => 'COURSE_END',
            'idempotency_key' => 'UC012-NOTICE-47-COURSE-END-001',
            'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
            'extension_active' => false,
            'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'course_end_claimed' => false,
            'enrollment_state' => '1',
            'pending_amount' => '50.00',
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

        // Reusing a payment UUID must only acknowledge an equivalent fact.
        // A signed but inconsistent replay must not leak another case or
        // silently accept a different invoice or outstanding balance.
        foreach ([
            'other inscription' => ['source_id' => '48'],
            'other invoice' => [
                'uuid_factura' => '77777777-7777-4777-8777-777777777777',
            ],
            'different outstanding' => ['outstanding_after' => '0.01'],
        ] as $name => $mutations) {
            Assert::throws(
                SifException::class,
                static fn () => $service->resolveAfterPayment(
                    $actor,
                    array_replace($input, $mutations)
                ),
                409
            );
        }

        // A different textual decimal spelling with identical cents is
        // the same economic payload, not a new claim event.
        $equivalent = $service->resolveAfterPayment(
            $actor,
            array_replace($input, ['outstanding_after' => '0'])
        );
        Assert::same(
            $closed['event']['uuid_event'],
            $equivalent['event']['uuid_event']
        );
        Assert::same(true, $equivalent['event']['idempotency_reused']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM debt_claim_event WHERE EVENT_TYPE = 'PAYMENT_LINK'"
            )->fetchColumn()
        );



        // Repository defense-in-depth: a direct caller cannot reuse this
        // payment event for a different case even if its economic payload is
        // otherwise identical. The event remains owned by the original case.
        Assert::throws(
            SifException::class,
            static function () use ($db, $input, $actor): void {
                (new DebtClaimCaseRepository(
                    new UuidGenerator(),
                    new PayloadIdempotencyValidator()
                ))->recordPaymentLink(
                    $db,
                    'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    $input['uuid_payment'],
                    $input['uuid_factura'],
                    $actor['request_id'],
                    $actor['actor_id'],
                    'GESTIO',
                    'INTERNAL_API',
                    $input['outstanding_after'],
                    null,
                    (new \DateTimeImmutable(
                        'now',
                        new \DateTimeZone('Europe/Madrid')
                    ))->format('Y-m-d H:i:s.u')
                );
            },
            409
        );

        $openKey = $db->query(
            "SELECT OPEN_CASE_KEY
             FROM debt_claim_case
             WHERE UUID_CASE = '"
            . $closed['case']['uuid_case']
            . "'"
        )->fetchColumn();
        Assert::same(false, $openKey !== null);
    }

    public function testReusedVerifiedReceiptAfterLaterPaymentKeepsHistoricalEvent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $notice = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '57',
            'stage' => 'COURSE_END',
            'idempotency_key' => 'UC012-NOTICE-57-COURSE-END-001',
            'reason_code' => 'COURSE_END_PAYMENT_CLAIM',
            'extension_active' => false,
            'course_end_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'course_end_claimed' => false,
            'enrollment_state' => '1',
            'pending_amount' => '50.00',
        ]);
        $service->completeNotice($actor, [
            'uuid_event' => $notice['event']['uuid_event'],
            'accepted' => true,
            'result' => ['legacy_status' => 'OK'],
        ]);

        $first = [
            'source_id' => '57',
            'uuid_payment' => '77777777-7777-4777-8777-777777777777',
            'uuid_factura' => '99999999-9999-4999-8999-999999999999',
            'outstanding_after' => '25.50',
        ];
        $firstResult = $service->resolveAfterPayment($actor, $first);
        Assert::same(false, $firstResult['case_closed']);

        $later = [
            'source_id' => '57',
            'uuid_payment' => '88888888-8888-4888-8888-888888888888',
            'uuid_factura' => $first['uuid_factura'],
            'outstanding_after' => '0.00',
        ];
        $laterResult = $service->resolveAfterPayment($actor, $later);
        Assert::same(true, $laterResult['case_closed']);

        // Strict, unverified replay remains a 409 because the current
        // outstanding value differs from the historical economic fact.
        Assert::throws(
            SifException::class,
            static fn () => $service->resolveAfterPayment(
                $actor,
                array_replace($first, ['outstanding_after' => '0.00'])
            ),
            409
        );

        // A forged trusted flag embedded in the input payload cannot
        // enable the historic replay bypass for an ordinary caller.
        Assert::throws(
            SifException::class,
            static fn () => $service->resolveAfterPayment(
                $actor,
                array_replace($first, [
                    'outstanding_after' => '0.00',
                    'verified_existing_receipt' => true,
                ])
            ),
            409
        );

        // Only the signed UC-024 controller passes the trusted third
        // argument after verifying the original external receipt.
        $reused = $service->resolveAfterPayment(
            $actor,
            array_replace($first, ['outstanding_after' => '0.00']),
            true
        );
        Assert::same(true, $reused['case_closed']);
        Assert::same(true, $reused['event']['idempotency_reused']);
        Assert::same(
            $firstResult['event']['uuid_event'],
            $reused['event']['uuid_event']
        );
        Assert::same(
            $laterResult['case']['uuid_case'],
            $reused['case']['uuid_case']
        );

        foreach ([
            ['source_id' => '58'],
            ['uuid_factura' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
        ] as $mutatedIdentity) {
            Assert::throws(
                SifException::class,
                static fn () => $service->resolveAfterPayment(
                    $actor,
                    array_replace(
                        $first,
                        ['outstanding_after' => '0.00'],
                        $mutatedIdentity
                    ),
                    true
                ),
                409
            );
        }

        // No third PAYMENT_LINK may be created by replaying either receipt.
        Assert::same(
            2,
            (int) $db->query(
                "SELECT COUNT(*) FROM debt_claim_event
                 WHERE EVENT_TYPE = 'PAYMENT_LINK'"
            )->fetchColumn()
        );
    }

    public function testPreparedNoticeUsesScopedOutboxAndDeliveryIsAtMostOnce(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->serviceWithOutbox($db);
        $actor = $this->actor();
        $recipientHash = hash('sha256', 'INSC|48');

        $prepared = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '48',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-48-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
            'payer_type' => 'INDIVIDUAL',
            'payer_key_hash' => $recipientHash,
        ]);

        Assert::same(true, $prepared['should_execute']);
        Assert::same(
            'PENDING',
            $prepared['notification']['status']
        );

        $uuidNotification = $prepared['notification']['uuid_notification'];
        $row = $db->query(
            "SELECT TEMPLATE_CODE, RECIPIENT_TYPE, RECIPIENT_HASH,
                    PAYLOAD_JSON, STATUS
             FROM notification_outbox
             WHERE UUID_NOTIFICATION = '" . $uuidNotification . "'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('UC012_DEBT_CLAIM_FIRST', $row['TEMPLATE_CODE']);
        Assert::same('INDIVIDUAL', $row['RECIPIENT_TYPE']);
        Assert::same($recipientHash, $row['RECIPIENT_HASH']);
        Assert::same('PENDING', $row['STATUS']);
        Assert::same(
            false,
            str_contains((string) $row['PAYLOAD_JSON'], '@')
        );

        $safeRetry = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '48',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-48-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
            'payer_type' => 'INDIVIDUAL',
            'payer_key_hash' => $recipientHash,
        ]);
        Assert::same(true, $safeRetry['should_execute']);
        Assert::same('RESUME_PENDING_DELIVERY', $safeRetry['reason']);
        Assert::same(
            $uuidNotification,
            $safeRetry['notification']['uuid_notification']
        );

        $differentIntentWhilePending = $service->prepareNotice(
            $actor,
            [
                'source_type' => 'LEGACY_INSCRIPTION',
                'source_id' => '48',
                'stage' => 'FIRST',
                'idempotency_key' => 'UC012-NOTICE-48-FIRST-002',
                'reason_code' => 'FIRST_PAYMENT_CLAIM',
                'extension_active' => false,
                'enrollment_at' => '2020-01-01 00:00:00',
                'course_start_at' => '2020-01-01 00:00:00',
                'enrollment_state' => '1',
                'paid_amount' => '0.00',
                'pending_amount' => '50.00',
                'has_previous_claim' => false,
                'payer_type' => 'INDIVIDUAL',
                'payer_key_hash' => $recipientHash,
            ]
        );
        Assert::same(
            false,
            $differentIntentWhilePending['should_execute']
        );
        Assert::same(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $differentIntentWhilePending['reason']
        );

        $claim = $service->claimNotificationDelivery(
            $actor,
            $uuidNotification
        );
        Assert::same(true, $claim['should_send']);
        Assert::same('CLAIMED', $claim['reason']);

        $retryAfterClaim = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '48',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-48-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
            'payer_type' => 'INDIVIDUAL',
            'payer_key_hash' => $recipientHash,
        ]);
        Assert::same(false, $retryAfterClaim['should_execute']);
        Assert::same(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $retryAfterClaim['reason']
        );

        $secondClaim = $service->claimNotificationDelivery(
            $actor,
            $uuidNotification
        );
        Assert::same(false, $secondClaim['should_send']);
        Assert::same(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $secondClaim['reason']
        );

        $delivery = $service->completeNotificationDelivery($actor, [
            'uuid_notification' => $uuidNotification,
            'uuid_delivery_attempt' => $claim['uuid_delivery_attempt'],
            'accepted' => true,
        ]);
        Assert::same('SENT', $delivery['status']);

        $afterSent = $service->claimNotificationDelivery(
            $actor,
            $uuidNotification
        );
        Assert::same(false, $afterSent['should_send']);
        Assert::same('ALREADY_SENT', $afterSent['reason']);

        $service->completeNotice($actor, [
            'uuid_event' => $prepared['event']['uuid_event'],
            'accepted' => true,
            'result' => [
                'legacy_status' => 'OK',
                'uuid_notification' => $uuidNotification,
                'uuid_delivery_attempt' => $claim['uuid_delivery_attempt'],
            ],
        ]);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = '" . $uuidNotification . "'"
            )->fetchColumn()
        );
    }

    public function testFullPaymentBeforeDeliveryCancelsPendingClaimNotification(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->serviceWithOutbox($db);
        $actor = $this->actor();
        $recipientHash = hash('sha256', 'INSC|49');

        $prepared = $service->prepareNotice($actor, [
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => '49',
            'stage' => 'FIRST',
            'idempotency_key' => 'UC012-NOTICE-49-FIRST-001',
            'reason_code' => 'FIRST_PAYMENT_CLAIM',
            'extension_active' => false,
            'enrollment_at' => '2020-01-01 00:00:00',
            'course_start_at' => '2020-01-01 00:00:00',
            'enrollment_state' => '1',
            'paid_amount' => '0.00',
            'pending_amount' => '50.00',
            'has_previous_claim' => false,
            'payer_type' => 'INDIVIDUAL',
            'payer_key_hash' => $recipientHash,
        ]);

        $uuidNotification = $prepared['notification']['uuid_notification'];

        $payment = $service->resolveAfterPayment($actor, [
            'source_id' => '49',
            'uuid_payment' =>
                '55555555-5555-4555-8555-555555555555',
            'uuid_factura' =>
                '66666666-6666-4666-8666-666666666666',
            'outstanding_after' => '0.00',
        ]);
        Assert::same(true, $payment['case_closed']);

        $claim = $service->claimNotificationDelivery(
            $actor,
            $uuidNotification
        );
        Assert::same(false, $claim['should_send']);
        Assert::same('CANCELLED', $claim['status']);
        Assert::same('CASE_CLOSED', $claim['reason']);

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = '" . $uuidNotification . "'"
            )->fetchColumn()
        );

        $row = $db->query(
            "SELECT STATUS, CANCEL_REASON
             FROM notification_outbox
             WHERE UUID_NOTIFICATION = '" . $uuidNotification . "'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('CANCELLED', $row['STATUS']);
        Assert::same('CASE_CLOSED', $row['CANCEL_REASON']);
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

    private function serviceWithOutbox(
        \PDO $db
    ): DebtClaimLifecycleService {
        return new DebtClaimLifecycleService(
            $db,
            new DebtClaimCaseRepository(
                new UuidGenerator(),
                new PayloadIdempotencyValidator()
            ),
            new DebtClaimPolicy('UC012-TEST-V1', 30),
            ['GESTIO'],
            new DebtClaimNotificationService(
                new NotificationOutboxRepository(new UuidGenerator())
            ),
            new NotificationOutboxDeliveryService(new UuidGenerator())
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
