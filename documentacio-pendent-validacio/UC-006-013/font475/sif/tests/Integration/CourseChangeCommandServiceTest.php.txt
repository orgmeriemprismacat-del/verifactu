<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CourseChangeCommandService;
use Prisma\Sif\Service\CourseChangeEconomicExecutionService;
use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Service\CourseChangeFundReconciliationService;
use Prisma\Sif\Service\CourseChangeImpactClassifier;
use Prisma\Sif\Service\CourseChangePreviewService;
use Prisma\Sif\Service\CourseChangeTargetInvoiceBindingService;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CourseChangeCommandServiceTest
{
    public function testCourseChangeMigrationsPreserveLegacySchemaAndCreateOrchestrator(): void
    {
        $db = TestDatabase::fresh();

        Assert::same(
            'course_change_event_legacy_20260915',
            (string) $db->query(
                "SHOW TABLES LIKE 'course_change_event_legacy_20260915'"
            )->fetchColumn()
        );
        Assert::same(
            'course_change_event',
            (string) $db->query(
                "SHOW TABLES LIKE 'course_change_event'"
            )->fetchColumn()
        );

        Assert::same(
            true,
            is_array(
                $db->query(
                    "SHOW COLUMNS FROM course_change_event LIKE 'UUID_EVENT'"
                )->fetch(\PDO::FETCH_ASSOC)
            )
        );
        Assert::same(
            true,
            is_array(
                $db->query(
                    "SHOW COLUMNS FROM course_change_event_legacy_20260915
                     LIKE 'UUID_CHANGE'"
                )->fetch(\PDO::FETCH_ASSOC)
            )
        );

        $check = $db->query(
            "SELECT CHECK_CLAUSE
             FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND CONSTRAINT_NAME = 'chk_course_change_status'
             LIMIT 1"
        )->fetchColumn();

        Assert::same(true, is_string($check));
        Assert::same(
            true,
            str_contains((string) $check, 'ECONOMIC_PENDING')
        );
    }

    public function testConfirmRejectsAuthenticatedActorWithoutWriteRole(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = [
            'actor_id' => 'readonly-operator',
            'roles' => ['CONSULTA'],
        ];
        $input = $this->input(
            42,
            'A',
            'B',
            '100.00',
            '100.00',
            '0.00'
        );

        $preview = $service->preview($actor, $input);
        Assert::same(true, $preview['ok']);

        Assert::throws(
            SifException::class,
            static function () use (
                $service,
                $actor,
                $input,
                $preview
            ): void {
                $service->confirm(
                    $actor,
                    array_merge($input, [
                        'idempotency_key' =>
                            'UC071-UNAUTHORIZED-CONFIRM',
                        'expected_preview_fingerprint' =>
                            $preview['preview_fingerprint'],
                        'reason' =>
                            'Intent sense rol d’escriptura',
                    ])
                );
            },
            403
        );

        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM course_change_event'
            )->fetchColumn()
        );
    }

    public function testLegacyPaidAmountWithoutSifProvenanceCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $preview = $service->preview($actor, $input);
        Assert::same(false, $preview['can_confirm']);
        Assert::same(
            'REVIEW_REQUIRED',
            $preview['source_funds']['provenance']
        );
        Assert::same(
            '40.00',
            $preview['source_funds']['required_reallocation']
        );
        Assert::same('0.00', $preview['source_funds']['ledger_available']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $input, $preview): void {
                $service->confirm($actor, array_merge($input, [
                    'idempotency_key' => 'UC071-TEST-NO-PROVENANCE',
                    'expected_preview_fingerprint' =>
                        $preview['preview_fingerprint'],
                    'reason' => 'Canvi amb import legacy sense origen SIF',
                ]));
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM course_change_event')
                ->fetchColumn()
        );
    }

    public function testFingerprintCoversHolderAndSourceFunds(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '40.00', 'BASE');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $first = $service->preview($actor, $input);

        $holderChanged = $service->preview(
            $actor,
            array_merge($input, ['holder_name' => 'Titular Diferent'])
        );
        Assert::same(
            false,
            hash_equals(
                $first['preview_fingerprint'],
                $holderChanged['preview_fingerprint']
            )
        );

        $this->seedLegacyEnrollmentFunds($db, 42, '10.00', 'DRIFT');
        $fundsChanged = $service->preview($actor, $input);
        Assert::same(
            false,
            hash_equals(
                $first['preview_fingerprint'],
                $fundsChanged['preview_fingerprint']
            )
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $input, $first): void {
                $service->confirm($actor, array_merge($input, [
                    'idempotency_key' => 'UC071-FINGERPRINT-FUNDS',
                    'expected_preview_fingerprint' =>
                        $first['preview_fingerprint'],
                    'reason' => 'Confirmació amb preview obsolet',
                ]));
            },
            409
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM course_change_event')
                ->fetchColumn()
        );
    }

    public function testLedgerPaidMismatchBlocksBeforeCourseChangeEvent(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '50.00', 'MISMATCH');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $preview = $service->preview($actor, $input);
        Assert::same(false, $preview['can_confirm']);
        Assert::same(
            'LEDGER_PAYMENT_MISMATCH',
            $preview['source_funds']['provenance']
        );
        Assert::same(
            '40.00',
            $preview['source_funds']['expected_source_funds']
        );
        Assert::same('50.00', $preview['source_funds']['ledger_available']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $input, $preview): void {
                $service->confirm($actor, array_merge($input, [
                    'idempotency_key' => 'UC071-LEDGER-MISMATCH',
                    'expected_preview_fingerprint' =>
                        $preview['preview_fingerprint'],
                    'reason' => 'Ledger i import pagat no coincideixen',
                ]));
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM course_change_event')
                ->fetchColumn()
        );
    }

    public function testEconomicRequiresPersistedTargetReservationAndRejectsRetarget(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '40.00');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');
        $preview = $service->preview($actor, $input);
        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-REQUIRE-RESERVED-TARGET',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Verify immutable target reservation',
        ]));
        Assert::same('ECONOMIC_PENDING', $confirmed['status']);
        Assert::same(null, $confirmed['target_enrollment_id']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                ]);
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'"
            )->fetchColumn()
        );
        Assert::same(
            '40.00',
            (new EnrollmentFundMovementRepository(new UuidGenerator()))
                ->availableAmountForInscription($db, 42)
        );

        foreach ([
            [
                'source_enrollment_id' => 41,
                'target_course' => 'B',
                'projection_status' => 'INACTIVE',
            ],
            [
                'source_enrollment_id' => 42,
                'target_course' => 'ANOTHER',
                'projection_status' => 'INACTIVE',
            ],
            [
                'source_enrollment_id' => 42,
                'target_course' => 'B',
                'projection_status' => 'ACTIVE',
            ],
        ] as $bad) {
            Assert::throws(
                SifException::class,
                static function () use ($service, $actor, $confirmed, $bad): void {
                    $service->reserveTarget($actor, array_merge([
                        'uuid_event' => $confirmed['uuid_event'],
                        'target_enrollment_id' => 99,
                    ], $bad));
                },
                409
            );
        }

        $first = $this->reserveForTest($service, $actor, $confirmed);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(99, $first['target_enrollment_id']);
        $second = $this->reserveForTest($service, $actor, $confirmed);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM course_change_phase_event
                 WHERE PHASE = 'ACADEMIC' AND RESULT = 'RESERVED'"
            )->fetchColumn()
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->reserveTarget($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 100,
                    'source_enrollment_id' => 42,
                    'target_course' => 'B',
                    'projection_status' => 'INACTIVE',
                ]);
            },
            409
        );
        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 100,
                ]);
            },
            409
        );
        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);
        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same('0.00', $economic['remaining_source_funds']);
    }

    public function testTwoPendingEventsCannotReserveTheSameTargetEnrollment(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $events = [];
        foreach ([10, 11] as $sourceId) {
            $input = $this->input(
                $sourceId, 'A', 'B', '50.00', '50.00', '0.00'
            );
            $preview = $service->preview($actor, $input);
            $events[$sourceId] = $service->confirm(
                $actor,
                array_merge($input, [
                    'idempotency_key' => 'UC071-DUP-TARGET-' . $sourceId,
                    'expected_preview_fingerprint' =>
                        $preview['preview_fingerprint'],
                    'reason' => 'Test competing target reservations',
                ])
            );
            Assert::same('ACADEMIC_PENDING', $events[$sourceId]['status']);
        }

        $first = $this->reserveForTest(
            $service, $actor, $events[10], 99
        );
        Assert::same(99, $first['target_enrollment_id']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $events): void {
                $service->reserveTarget($actor, [
                    'uuid_event' => $events[11]['uuid_event'],
                    'target_enrollment_id' => 99,
                    'source_enrollment_id' => 11,
                    'target_course' => 'B',
                    'projection_status' => 'INACTIVE',
                ]);
            },
            409
        );
        Assert::same(
            null,
            $service->status($actor, [
                'uuid_event' => $events[11]['uuid_event'],
            ])['target_enrollment_id']
        );
    }

    public function testAcademicWithoutFundsAlsoRequiresPriorTargetReservation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(10, 'A', 'B', '50.00', '50.00', '0.00');
        $preview = $service->preview($actor, $input);
        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-ACADEMIC-TARGET-REQUIRED',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Reject academic finalization without target reservation',
        ]));
        Assert::same('ACADEMIC_PENDING', $confirmed['status']);
        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeAcademic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 20,
                    'academic_result' => ['moodle' => 'OK'],
                ]);
            },
            409
        );
        $this->reserveForTest($service, $actor, $confirmed, 20);
        $result = $service->completeAcademic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 20,
            'academic_result' => ['moodle' => 'OK'],
        ]);
        Assert::same('COMPLETED', $result['status']);
        Assert::same(20, $result['target_enrollment_id']);
    }

    public function testEconomicCompleteRejectsLedgerDriftAfterConfirmation(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '40.00', 'BASE');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $preview = $service->preview($actor, $input);
        Assert::same(true, $preview['can_confirm']);
        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-LEDGER-DRIFT',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi abans de drift concurrent',
        ]));
        Assert::same('ECONOMIC_PENDING', $confirmed['status']);
        $this->reserveForTest($service, $actor, $confirmed);

        $this->seedLegacyEnrollmentFunds($db, 42, '10.00', 'DRIFT');

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                ]);
            },
            409
        );

        Assert::same(
            'ECONOMIC_PENDING',
            (string) $db->query(
                "SELECT STATUS FROM course_change_event LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE =
                    'COURSE_CHANGE_ECONOMIC_EXECUTION'"
            )->fetchColumn()
        );
    }

    public function testEconomicCompleteReallocatesFundsBeforeAcademic(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '40.00');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $preview = $service->preview($actor, $input);
        Assert::same('NONE', $preview['invoice_resolution']);
        Assert::same(true, $preview['can_confirm']);
        Assert::same(
            'ENROLLMENT_LEDGER',
            $preview['source_funds']['provenance']
        );
        Assert::same(
            '40.00',
            $preview['source_funds']['ledger_available']
        );

        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-ECONOMIC-COMPLETE',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi amb fons llegats atribuïts',
        ]));
        Assert::same('ECONOMIC_PENDING', $confirmed['status']);
        $this->reserveForTest($service, $actor, $confirmed);
        Assert::matchesRegularExpression(
            '/^UC071\|[0-9a-f]{40}$/',
            (string) $confirmed['correlation_id']
        );

        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);

        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same(
            $confirmed['correlation_id'],
            $economic['correlation_id']
        );
        Assert::same('0.00', $economic['remaining_source_funds']);
        Assert::same(
            1,
            count(
                $economic['executions']
                    ['REALLOCATE_COLLECTED_FUNDS']['provenance']
            )
        );
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $economic['executions']
                ['REALLOCATE_COLLECTED_FUNDS']['provenance'][0]
                ['SOURCE_MOVEMENT_TYPE']
        );
        Assert::same(
            '40.00',
            (string) $economic['executions']
                ['REALLOCATE_COLLECTED_FUNDS']['provenance'][0]['IMPORT']
        );
        Assert::same(
            true,
            trim((string) $economic['executions']
                ['REALLOCATE_COLLECTED_FUNDS']['provenance'][0]
                ['SOURCE_UUID_PAYMENT']) !== ''
        );
        Assert::matchesRegularExpression(
            '/^[0-9a-f-]{36}$/',
            (string) $economic['uuid_operational_event']
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'COURSE_CHANGE_ECONOMIC_EXECUTION'
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND SOURCE_ID = '42'
                   AND STATUS = 'COMPLETED'
                   AND REASON_CODE = 'UC006_COURSE_CHANGE'"
            )->fetchColumn()
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('0.00', $funds->availableAmountForInscription($db, 42));
        Assert::same('40.00', $funds->availableAmountForInscription($db, 99));

        // A retry after money has moved must reuse the committed event,
        // not re-preview the now-empty source ledger.
        $confirmRetry = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-ECONOMIC-COMPLETE',
            'expected_preview_fingerprint' =>
                $preview['preview_fingerprint'],
            'reason' => 'Canvi amb fons llegats atribuïts',
        ]));
        Assert::same(true, $confirmRetry['idempotency_reused']);
        Assert::same($confirmed['uuid_event'], $confirmRetry['uuid_event']);
        Assert::same('ACADEMIC_PENDING', $confirmRetry['status']);
        Assert::same(99, $confirmRetry['target_enrollment_id']);
        Assert::same(
            (string) $preview['preview_fingerprint'],
            $confirmRetry['preview_fingerprint']
        );
        Assert::same('A', $confirmRetry['source_course']);
        Assert::same('B', $confirmRetry['target_course']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $input, $preview): void {
                $service->confirm($actor, array_merge($input, [
                    'idempotency_key' => 'UC071-TEST-ECONOMIC-COMPLETE',
                    'expected_preview_fingerprint' =>
                        $preview['preview_fingerprint'],
                    'reason' => 'Canvi amb fons llegats atribuïts',
                    'management_fee' => '1.00',
                ]));
            },
            409
        );
        Assert::same('0.00', $funds->availableAmountForInscription($db, 42));
        Assert::same('40.00', $funds->availableAmountForInscription($db, 99));

        $movementStatuses = [];
        foreach ($economic['movements'] as $movement) {
            $movementStatuses[(string) $movement['MOVEMENT_TYPE']] =
                (string) $movement['STATUS'];
        }
        Assert::same(
            'COMMITTED',
            $movementStatuses['REALLOCATE_COLLECTED_FUNDS']
        );
        Assert::same('COMMITTED', $movementStatuses['RECEIVABLE']);

        $retry = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same('ACADEMIC_PENDING', $retry['status']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'COURSE_CHANGE_ECONOMIC_EXECUTION'"
            )->fetchColumn()
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 100,
                ]);
            },
            409
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeAcademic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 100,
                    'academic_result' => ['moodle' => 'OK'],
                ]);
            },
            409
        );

        $academic = $service->completeAcademic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
            'academic_result' => ['moodle' => 'OK'],
        ]);
        Assert::same('COMPLETED', $academic['status']);
        Assert::same(false, $academic['idempotency_reused']);

        $academicRetry = $service->completeAcademic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
            'academic_result' => ['moodle' => 'OK'],
        ]);
        Assert::same('COMPLETED', $academicRetry['status']);
        Assert::same(true, $academicRetry['idempotency_reused']);

        $retryAfterCompletion = $service->confirm($actor, array_merge(
            $input,
            [
                'idempotency_key' => 'UC071-TEST-ECONOMIC-COMPLETE',
                'expected_preview_fingerprint' =>
                    $preview['preview_fingerprint'],
                'reason' => 'Canvi amb fons llegats atribuïts',
            ]
        ));
        Assert::same(true, $retryAfterCompletion['idempotency_reused']);
        Assert::same('COMPLETED', $retryAfterCompletion['status']);
        Assert::same($confirmed['uuid_event'], $retryAfterCompletion['uuid_event']);
        $statusByUuid = $service->status($actor, [
            'uuid_event' => $confirmed['uuid_event'],
        ]);
        Assert::same(
            (string) $preview['preview_fingerprint'],
            $statusByUuid['preview_fingerprint']
        );
        Assert::same('B', $statusByUuid['target_course']);
        Assert::same(42, $statusByUuid['source_enrollment_id']);
        Assert::same(99, $statusByUuid['target_enrollment_id']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeAcademic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 100,
                    'academic_result' => ['moodle' => 'OK'],
                ]);
            },
            409
        );
    }

    public function testLedgerBackedExcessCreatesCreditWithoutSifInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 42, '100.00');

        $service = $this->service($db);
        $actor = $this->actor();
        $input = array_merge(
            $this->input(42, 'A', 'B', '100.00', '80.00', '100.00'),
            ['excess_resolution' => 'CREDIT']
        );

        $preview = $service->preview($actor, $input);
        Assert::same('NONE', $preview['invoice_resolution']);
        Assert::same('ENROLLMENT_LEDGER', $preview['source_funds']['provenance']);
        Assert::same(true, $preview['can_confirm']);

        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-LEDGER-CREDIT-EXCESS',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi amb excés convertit en saldo',
        ]));
        Assert::same('ECONOMIC_PENDING', $confirmed['status']);
        $this->reserveForTest($service, $actor, $confirmed);

        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);
        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same('0.00', $economic['remaining_source_funds']);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('0.00', $funds->availableAmountForInscription($db, 42));
        Assert::same('80.00', $funds->availableAmountForInscription($db, 99));

        $credit = $db->query(
            "SELECT HOLDER_NIF_CIF, HOLDER_NOM_RAO, IMPORT_ORIGINAL,
                    IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID
             FROM credit_balance LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('12345678Z', (string) $credit['HOLDER_NIF_CIF']);
        Assert::same('Client Test', (string) $credit['HOLDER_NOM_RAO']);
        Assert::same('20.00', (string) $credit['IMPORT_ORIGINAL']);
        Assert::same('20.00', (string) $credit['IMPORT_DISPONIBLE']);
        Assert::same('COURSE_CHANGE', (string) $credit['SOURCE_TYPE']);
        Assert::same(42, (int) $credit['SOURCE_ID']);
    }

    public function testCourseChangeRejectsRedsysRefundWithoutAuthoritativeProviderEvidence(): void
    {
        $db = TestDatabase::fresh();
        [$service, $actor, $confirmed] =
            $this->prepareInvoiceBackedRefundCourseChange($db);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                    'refund' => [
                        'confirmed' => true,
                        'method' => 'REDSYS',
                        'reference' => 'REDSYS-REFUND-NOT-VERIFIED',
                        'movement_date' => '2026-10-08 15:00:00',
                    ],
                ]);
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_transaction
                 WHERE TIPUS_MOVIMENT = 'REFUND'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE IN (
                    'EXTERNAL_ALLOCATION',
                    'INTERNAL_TRANSFER',
                    'REFUND_EXIT'
                 )"
            )->fetchColumn()
        );
        Assert::same(
            'ECONOMIC_PENDING',
            (string) $db->query(
                "SELECT STATUS FROM course_change_event LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(
            2,
            (int) $db->query(
                "SELECT COUNT(*) FROM course_change_economic_movement
                 WHERE STATUS = 'PLANNED'"
            )->fetchColumn()
        );
    }

    public function testCourseChangeBankRefundRequiresBankIdentity(): void
    {
        $db = TestDatabase::fresh();
        [$service, $actor, $confirmed] =
            $this->prepareInvoiceBackedRefundCourseChange($db);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                    'refund' => [
                        'confirmed' => true,
                        'method' => 'TRANSFERENCIA',
                        'reference' => 'BANK-REFUND-NO-BANK',
                        'movement_date' => '2026-10-08 15:05:00',
                    ],
                ]);
            },
            422
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_transaction
                 WHERE TIPUS_MOVIMENT = 'REFUND'"
            )->fetchColumn()
        );
        Assert::same(
            'ECONOMIC_PENDING',
            (string) $db->query(
                "SELECT STATUS FROM course_change_event LIMIT 1"
            )->fetchColumn()
        );
    }

    public function testCourseChangeBankRefundPersistsEvidenceClaimAndExactProvenance(): void
    {
        $db = TestDatabase::fresh();
        [$service, $actor, $confirmed] =
            $this->prepareInvoiceBackedRefundCourseChange($db);

        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
            'refund' => [
                'confirmed' => true,
                'method' => 'TRANSFERENCIA',
                'reference' => 'BANK-REFUND-UC071-001',
                'movement_date' => '2026-10-08 15:10:00',
                'bank' => 'Banc de prova',
            ],
        ]);

        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same('0.00', $economic['remaining_source_funds']);
        Assert::same(
            'BANK_REFERENCE_OPERATOR_CONFIRMED',
            (string) $economic['executions']
                ['REFUND_EXCESS']['refund_evidence']['verification_mode']
        );
        Assert::same(
            false,
            (bool) $economic['executions']
                ['REFUND_EXCESS']['refund_evidence']['provider_verified']
        );

        $refund = $db->query(
            "SELECT UUID_PAYMENT, METODE, IMPORT, REFERENCIA_BANCARIA,
                    BANK_NAME, ESTAT
             FROM payment_transaction
             WHERE TIPUS_MOVIMENT = 'REFUND'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('TRANSFERENCIA', (string) $refund['METODE']);
        Assert::same('20.00', (string) $refund['IMPORT']);
        Assert::same(
            'BANK-REFUND-UC071-001',
            (string) $refund['REFERENCIA_BANCARIA']
        );
        Assert::same('Banc de prova', (string) $refund['BANK_NAME']);
        Assert::same('CONFIRMED', (string) $refund['ESTAT']);

        Assert::same(
            (string) $refund['UUID_PAYMENT'],
            (string) $db->query(
                "SELECT UUID_PAYMENT
                 FROM payment_external_receipt_claim
                 WHERE RECEIPT_KEY =
                    'BANK_REF|BANK-REFUND-UC071-001'"
            )->fetchColumn()
        );

        $exit = $db->query(
            "SELECT UUID_MOVEMENT, IMPORT
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REFUND_EXIT'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('20.00', (string) $exit['IMPORT']);

        $provenance = $db->query(
            "SELECT p.IMPORT, src.MOVEMENT_TYPE,
                    src.UUID_PAYMENT
             FROM enrollment_fund_movement_provenance p
             JOIN enrollment_fund_movement src
               ON src.UUID_MOVEMENT = p.UUID_SOURCE_MOVEMENT
             WHERE p.UUID_MOVEMENT = " . $db->quote(
                (string) $exit['UUID_MOVEMENT']
            ) . "
             ORDER BY p.ORDRE"
        )->fetchAll(\PDO::FETCH_ASSOC);

        Assert::same(1, count($provenance));
        Assert::same('20.00', (string) $provenance[0]['IMPORT']);
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $provenance[0]['MOVEMENT_TYPE']
        );
        Assert::same(
            true,
            trim((string) $provenance[0]['UUID_PAYMENT']) !== ''
        );

        $funds = new EnrollmentFundMovementRepository(
            new UuidGenerator()
        );
        Assert::same(
            '0.00',
            $funds->availableAmountForInscription($db, 42)
        );
        Assert::same(
            '80.00',
            $funds->availableAmountForInscription($db, 99)
        );
    }

    public function testSameIdempotencyKeyCannotChangeExcessResolution(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 51, '100.00');
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(51, 'A', 'B', '100.00', '80.00', '100.00');
        $preview = $service->preview($actor, $input);

        $base = array_merge($input, [
            'idempotency_key' => 'UC071-TEST-EXCESS-DECISION',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi amb excés',
        ]);

        $service->confirm($actor, array_merge($base, [
            'excess_resolution' => 'CREDIT',
        ]));

        Assert::throws(SifException::class, static function () use ($service, $actor, $base): void {
            $service->confirm($actor, array_merge($base, [
                'excess_resolution' => 'REFUND',
            ]));
        }, 409);
    }

    public function testSecondChangeIsBlockedWhileFirstEventIsPending(): void
    {
        $db = TestDatabase::fresh();
        $this->seedLegacyEnrollmentFunds($db, 61, '40.00');
        $service = $this->service($db);
        $actor = $this->actor();

        $firstInput = $this->input(61, 'A', 'B', '100.00', '120.00', '40.00');
        $firstPreview = $service->preview($actor, $firstInput);
        $first = $service->confirm($actor, array_merge($firstInput, [
            'idempotency_key' => 'UC071-TEST-PENDING-A-B',
            'expected_preview_fingerprint' => $firstPreview['preview_fingerprint'],
            'reason' => 'Primer canvi pendent',
        ]));
        Assert::same('ECONOMIC_PENDING', $first['status']);

        $secondInput = $this->input(61, 'A', 'C', '100.00', '130.00', '40.00');
        $secondPreview = $service->preview($actor, $secondInput);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $secondInput, $secondPreview): void {
                $service->confirm($actor, array_merge($secondInput, [
                    'idempotency_key' => 'UC071-TEST-PENDING-A-C',
                    'expected_preview_fingerprint' => $secondPreview['preview_fingerprint'],
                    'reason' => 'Segon canvi solapat',
                ]));
            },
            409
        );
    }

    public function testSharedInvoicePaymentRequiresAttributedLedgerBeforeConfirm(): void
    {
        $db = TestDatabase::fresh();
        $this->insertSharedInvoice($db, 42, 77);

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(
            42,
            'A',
            'B',
            '60.00',
            '80.00',
            '100.00'
        );

        $preview = $service->preview($actor, $input);
        Assert::same('ONE', $preview['invoice_resolution']);
        Assert::same(false, $preview['can_confirm']);
        Assert::same(
            'SIF_INVOICE_ATTRIBUTION_REVIEW',
            $preview['source_funds']['provenance']
        );
        Assert::same(
            false,
            $preview['source_funds']['invoice_directly_attributable']
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $input, $preview): void {
                $service->confirm($actor, array_merge($input, [
                    'idempotency_key' => 'UC071-SHARED-INVOICE-REVIEW',
                    'expected_preview_fingerprint' =>
                        $preview['preview_fingerprint'],
                    'reason' =>
                        'Factura compartida sense atribució econòmica per inscripció',
                ]));
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM course_change_event')
                ->fetchColumn()
        );
    }

    public function testFiscalCompletionRejectsRectificationWithoutUc005TerminalEvidence(): void
    {
        $db = TestDatabase::fresh();
        $this->insertInvoice($db, 42);

        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(
            42,
            'A',
            'B',
            '100.00',
            '100.00',
            '100.00'
        );

        $preview = $service->preview($actor, $input);
        $confirmed = $service->confirm(
            $actor,
            array_merge($input, [
                'idempotency_key' =>
                    'UC071-TEST-FISCAL-NO-UC005-TERMINAL',
                'expected_preview_fingerprint' =>
                    $preview['preview_fingerprint'],
                'reason' =>
                    'Canvi amb rectificacio sense terminal UC-005',
            ])
        );
        Assert::same('FISCAL_PENDING', $confirmed['status']);

        $this->insertFiscalEvidence($db, '100.00', false);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeFiscal($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'classification_event_uuid' =>
                        '11111111-1111-4111-8111-111111111111',
                    'rectification_invoice_uuid' =>
                        '22222222-2222-4222-8222-222222222222',
                    'replacement_invoice_uuid' =>
                        '33333333-3333-4333-8333-333333333333',
                ]);
            },
            409
        );

        Assert::same(
            'FISCAL_PENDING',
            (string) $db->query(
                'SELECT STATUS FROM course_change_event LIMIT 1'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM course_change_fiscal_effect'
            )->fetchColumn()
        );
    }

    public function testIssuedInvoiceBlocksAcademicUntilFiscalEvidence(): void
    {
        $db = TestDatabase::fresh();
        $this->insertInvoice($db, 42);
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '100.00', '100.00');

        $preview = $service->preview($actor, $input);
        Assert::same('RECTIFY_AND_REISSUE', $preview['impact']['fiscal_decision']);

        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-FISCAL',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi de prestació',
        ]));
        Assert::same('FISCAL_PENDING', $confirmed['status']);

        Assert::throws(SifException::class, static function () use ($service, $actor, $confirmed): void {
            $service->completeAcademic($actor, [
                'uuid_event' => $confirmed['uuid_event'],
                'target_enrollment_id' => 99,
                'academic_result' => ['moodle' => 'OK'],
            ]);
        }, 409);

        Assert::throws(SifException::class, static function () use ($service, $actor, $confirmed): void {
            $service->completeFiscal($actor, [
                'uuid_event' => $confirmed['uuid_event'],
                'classification_event_uuid' => '11111111-1111-4111-8111-111111111111',
                'rectification_invoice_uuid' => '22222222-2222-4222-8222-222222222222',
                'replacement_invoice_uuid' => '33333333-3333-4333-8333-333333333333',
            ]);
        }, 409);

        $this->insertFiscalEvidence($db);

        $fiscal = $service->completeFiscal($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'classification_event_uuid' => '11111111-1111-4111-8111-111111111111',
            'rectification_invoice_uuid' => '22222222-2222-4222-8222-222222222222',
            'replacement_invoice_uuid' => '33333333-3333-4333-8333-333333333333',
        ]);
        Assert::same('ECONOMIC_PENDING', $fiscal['status']);
        Assert::same('ECONOMIC', $fiscal['next_phase']);

        $fiscalRetry = $service->completeFiscal($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'classification_event_uuid' =>
                '11111111-1111-4111-8111-111111111111',
            'rectification_invoice_uuid' =>
                '22222222-2222-4222-8222-222222222222',
            'replacement_invoice_uuid' =>
                '33333333-3333-4333-8333-333333333333',
        ]);
        Assert::same('ECONOMIC_PENDING', $fiscalRetry['status']);
        Assert::same(true, $fiscalRetry['idempotency_reused']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeFiscal($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'classification_event_uuid' =>
                        '11111111-1111-4111-8111-111111111111',
                    'rectification_invoice_uuid' =>
                        '22222222-2222-4222-8222-222222222222',
                    'replacement_invoice_uuid' =>
                        '44444444-4444-4444-8444-444444444444',
                ]);
            },
            409
        );

        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(*) FROM course_change_fiscal_effect'
            )->fetchColumn()
        );

        $this->reserveForTest($service, $actor, $confirmed);

        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);
        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same(
            '100.00',
            (string) $economic['reconciliation']['available_funds']
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('0.00', $funds->availableAmountForInscription($db, 42));
        Assert::same('100.00', $funds->availableAmountForInscription($db, 99));
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                   AND ID_INSC_DESTI = 42"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
                   AND ID_INSC_ORIGEN = 42
                   AND ID_INSC_DESTI = 99"
            )->fetchColumn()
        );
    }

    public function testPreviewUsesFiscalBillingPartyForAvailableCredit(): void
    {
        $db = TestDatabase::fresh();
        $this->insertInvoice($db, 42);

        $db->prepare(
            "UPDATE factura
             SET BILLING_NOM_RAO = ?, BILLING_NIF_CIF = ?
             WHERE UUID_FACTURA =
                '00000000-0000-4000-8000-000000000071'"
        )->execute([
            'Empresa Client SL',
            'B12345678',
        ]);

        $credits = $this->creditService($db);
        $studentCredit = $credits->createCredit([
            'idempotency_key' => 'UC071-BALANCE-STUDENT',
            'holder_type' => 'STUDENT',
            'holder_name' => 'Client Test',
            'holder_nif_cif' => '12345678Z',
            'amount' => '30.00',
            'source_type' => 'TEST',
            'source_id' => 1,
        ]);
        $companyCredit = $credits->createCredit([
            'idempotency_key' => 'UC071-BALANCE-COMPANY',
            'holder_type' => 'BILLING_PARTY',
            'holder_name' => 'Empresa Client SL',
            'holder_nif_cif' => 'B12345678',
            'amount' => '20.00',
            'source_type' => 'TEST',
            'source_id' => 2,
        ]);

        $preview = $this->service($db)->preview(
            $this->actor(),
            $this->input(
                42,
                'A',
                'B',
                '100.00',
                '120.00',
                '100.00'
            )
        );

        Assert::same('SIF_BILLING_PARTY', $preview['balance']['holder_source']);
        Assert::same('20.00', $preview['balance']['available']);
        Assert::same(
            [$companyCredit['uuid_credit']],
            array_values(array_map(
                static fn (array $row): string =>
                    (string) $row['UUID_CREDIT'],
                $preview['balance']['credits']
            ))
        );
        Assert::same(
            false,
            in_array(
                $studentCredit['uuid_credit'],
                array_map(
                    static fn (array $row): string =>
                        (string) $row['UUID_CREDIT'],
                    $preview['balance']['credits']
                ),
                true
            )
        );
    }

    public function testCreditCompensationBindsReplacementInvoiceToTarget(): void
    {
        $db = TestDatabase::fresh();
        $this->insertInvoice($db, 42);
        $this->seedLegacyEnrollmentFunds($db, 88, '20.00');

        $credit = $this->creditService($db)->createCredit([
            'idempotency_key' => 'UC071-CREDIT-COMP-20',
            'holder_type' => 'STUDENT',
            'holder_name' => 'Client Test',
            'holder_nif_cif' => '12345678Z',
            'amount' => '20.00',
            'source_type' => 'COURSE_CHANGE_TEST',
            'source_id' => 88,
            'source_enrollment_id' => 88,
            'correlation_id' => 'UC071|TEST|CREDIT|88',
        ]);

        $service = $this->service($db);
        $actor = $this->actor();
        $input = array_merge(
            $this->input(42, 'A', 'B', '100.00', '120.00', '100.00'),
            [
                'compensation_amount' => '20.00',
                'uuid_credit' => $credit['uuid_credit'],
            ]
        );

        $preview = $service->preview($actor, $input);
        Assert::same('ONE', $preview['invoice_resolution']);
        Assert::same('20.00', $preview['balance']['available']);
        Assert::same(true, $preview['can_confirm']);

        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-CREDIT-COMP-CHANGE',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi amb diferència compensada amb saldo',
        ]));
        Assert::same('FISCAL_PENDING', $confirmed['status']);

        $this->insertFiscalEvidence($db, '120.00');

        $fiscal = $service->completeFiscal($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'classification_event_uuid' =>
                '11111111-1111-4111-8111-111111111111',
            'rectification_invoice_uuid' =>
                '22222222-2222-4222-8222-222222222222',
            'replacement_invoice_uuid' =>
                '33333333-3333-4333-8333-333333333333',
        ]);
        Assert::same('ECONOMIC_PENDING', $fiscal['status']);

        $this->reserveForTest($service, $actor, $confirmed);

        $this->insertAlternativeTargetInvoice($db, '120.00');

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeEconomic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                    'target_invoice_uuid' =>
                        '44444444-4444-4444-8444-444444444444',
                ]);
            },
            409
        );

        Assert::same(
            'ECONOMIC_PENDING',
            (string) $db->query(
                "SELECT STATUS FROM course_change_event
                 WHERE UUID_EVENT = " . $db->quote(
                    (string) $confirmed['uuid_event']
                )
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM fact_rels
                 WHERE UUID_FACTURA =
                    '44444444-4444-4444-8444-444444444444'
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND SOURCE_ID = 99"
            )->fetchColumn()
        );

        $economic = $service->completeEconomic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
        ]);

        Assert::same('ACADEMIC_PENDING', $economic['status']);
        Assert::same('0.00', $economic['remaining_source_funds']);
        Assert::same(
            'COURSE_CHANGE_FUNDS',
            (string) $db->query(
                "SELECT ECONOMIC_IMPACT
                 FROM operational_event
                 WHERE OPERATION_TYPE =
                    'COURSE_CHANGE_ECONOMIC_EXECUTION'
                 LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(
            '33333333-3333-4333-8333-333333333333',
            $economic['executions']['APPLY_CREDIT']['target_invoice_binding']
                ['uuid_factura']
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('0.00', $funds->availableAmountForInscription($db, 42));
        Assert::same('120.00', $funds->availableAmountForInscription($db, 99));
        Assert::same(
            '0.00',
            (string) $db->query(
                "SELECT IMPORT_DISPONIBLE FROM credit_balance
                 WHERE UUID_CREDIT = " . $db->quote(
                    (string) $credit['uuid_credit']
                )
            )->fetchColumn()
        );
        Assert::same(
            'USED',
            (string) $db->query(
                "SELECT ESTAT FROM credit_balance
                 WHERE UUID_CREDIT = " . $db->quote(
                    (string) $credit['uuid_credit']
                )
            )->fetchColumn()
        );

        $relation = $db->query(
            "SELECT fr.SOURCE_ID, fr.RELATION_TYPE, fr.ID_FACTURA_LINIA,
                    fl.SOURCE_TYPE, fl.SOURCE_ID AS LINE_SOURCE_ID,
                    fl.TOTAL
             FROM fact_rels fr
             JOIN factura_linia fl ON fl.ID = fr.ID_FACTURA_LINIA
             WHERE fr.UUID_FACTURA =
                '33333333-3333-4333-8333-333333333333'
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.SOURCE_ID = 99"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same(99, (int) $relation['SOURCE_ID']);
        Assert::same(
            'COURSE_CHANGE_TARGET',
            (string) $relation['RELATION_TYPE']
        );
        Assert::same('COURSE_CHANGE', (string) $relation['SOURCE_TYPE']);
        Assert::same(42, (int) $relation['LINE_SOURCE_ID']);
        Assert::same('120.00', (string) $relation['TOTAL']);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
                   AND ID_INSC_DESTI = 99
                   AND UUID_FACTURA =
                    '33333333-3333-4333-8333-333333333333'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM operational_event
                 WHERE OPERATION_TYPE =
                    'COURSE_CHANGE_TARGET_INVOICE_BINDING'
                   AND SOURCE_ID = '99'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM fact_rels_context frc
                 JOIN fact_rels fr ON fr.ID = frc.FACT_RELS_ID
                 WHERE fr.UUID_FACTURA =
                    '33333333-3333-4333-8333-333333333333'
                   AND fr.SOURCE_ID = 99
                   AND frc.RELATION_REASON =
                    'COURSE_CHANGE_TARGET'"
            )->fetchColumn()
        );

        $nextPreview = $service->preview(
            $actor,
            $this->input(99, 'B', 'C', '120.00', '130.00', '120.00')
        );
        Assert::same('ONE', $nextPreview['invoice_resolution']);
        Assert::same(
            '33333333-3333-4333-8333-333333333333',
            $nextPreview['invoice']['uuid_factura']
        );
        Assert::same(
            'ENROLLMENT_LEDGER_COURSE_CHANGE_TARGET',
            $nextPreview['paid_amount_source']
        );
        Assert::same('120.00', $nextPreview['impact']['paid_amount']);
        Assert::same(
            '20.00',
            $nextPreview['invoice']['payment_allocation_amount']
        );
        Assert::same(
            '120.00',
            $nextPreview['invoice']['ledger_paid_amount']
        );
        Assert::same(
            'ENROLLMENT_LEDGER',
            $nextPreview['source_funds']['provenance']
        );
        Assert::same(true, $nextPreview['can_confirm']);
        Assert::same(
            true,
            $nextPreview['successive_change']['is_successive']
        );
    }

    public function testSuccessiveChangeLinksPreviousCompletedEvent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();

        $firstInput = $this->input(10, 'A', 'B', '50.00', '50.00', '0.00');
        $firstPreview = $service->preview($actor, $firstInput);
        $first = $service->confirm($actor, array_merge($firstInput, [
            'idempotency_key' => 'UC071-TEST-A-B',
            'expected_preview_fingerprint' => $firstPreview['preview_fingerprint'],
            'reason' => 'A a B',
        ]));
        $this->reserveForTest($service, $actor, $first, 20, 'B');
        $service->completeAcademic($actor, [
            'uuid_event' => $first['uuid_event'],
            'target_enrollment_id' => 20,
            'academic_result' => ['moodle' => 'OK'],
        ]);

        $secondInput = $this->input(20, 'B', 'C', '50.00', '60.00', '0.00');
        $secondPreview = $service->preview($actor, $secondInput);
        $second = $service->confirm($actor, array_merge($secondInput, [
            'idempotency_key' => 'UC071-TEST-B-C',
            'expected_preview_fingerprint' => $secondPreview['preview_fingerprint'],
            'reason' => 'B a C',
        ]));

        Assert::same($first['uuid_event'], $second['parent_uuid_event']);
    }

    private function reserveForTest(
        CourseChangeCommandService $service,
        array $actor,
        array $event,
        int $targetId = 99,
        string $targetCourse = 'B'
    ): array {
        return $service->reserveTarget($actor, [
            'uuid_event' => (string) $event['uuid_event'],
            'target_enrollment_id' => $targetId,
            'source_enrollment_id' => (int) $event['source_enrollment_id'],
            'target_course' => $targetCourse,
            'projection_status' => 'INACTIVE',
        ]);
    }

    private function service(\PDO $db): CourseChangeCommandService
    {
        $events = new CourseChangeRepository(new UuidGenerator());
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        $transactions = new TransactionRunner($db);
        $payments = new PaymentService(
            $transactions,
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            )
        );
        $refunds = new ManualRefundService(
            new ManualPaymentInvoiceRepository(),
            new ManualRefundPayloadBuilder(),
            $payments,
            $funds
        );
        $credits = new CreditBalanceService(
            $transactions,
            new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(),
            new CreditBalancePayloadBuilder(),
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            ),
            new PayloadIdempotencyValidator(),
            $funds
        );

        return new CourseChangeCommandService(
            $db,
            new CourseChangePreviewService(
                $db,
                new InvoiceReadRepository(),
                new CourseChangeImpactClassifier(),
                $funds
            ),
            new CourseChangeEconomicPlanner(),
            $events,
            new NotificationOutboxRepository(new UuidGenerator()),
            ['GESTIO'],
            new CourseChangeEconomicExecutionService(
                $db,
                $events,
                $funds,
                $refunds,
                $credits,
                new OperationalEventRepository(new UuidGenerator()),
                new CourseChangeFundReconciliationService(
                    $db,
                    new InvoiceReadRepository(),
                    $funds
                ),
                new CourseChangeTargetInvoiceBindingService(
                    $db,
                    new OperationalEventRepository(new UuidGenerator())
                )
            )
        );
    }

    private function creditService(\PDO $db): CreditBalanceService
    {
        return new CreditBalanceService(
            new TransactionRunner($db),
            new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(),
            new CreditBalancePayloadBuilder(),
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            ),
            new PayloadIdempotencyValidator(),
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
    }

    private function actor(): array
    {
        return ['actor_id' => 'operator-1', 'roles' => ['GESTIO']];
    }

    private function input(
        int $id,
        string $source,
        string $target,
        string $original,
        string $targetAmount,
        string $paid
    ): array {
        return [
            'source_enrollment_id' => $id,
            'source_course' => $source,
            'target_course' => $target,
            'original_amount' => $original,
            'standard_target_amount' => $targetAmount,
            'proposed_target_amount' => $targetAmount,
            'paid_amount' => $paid,
            'management_fee' => '0.00',
            'holder_nif_cif' => '12345678Z',
            'holder_name' => 'Client Test',
            'discounts' => [],
        ];
    }

    private function prepareInvoiceBackedRefundCourseChange(
        \PDO $db
    ): array {
        $this->insertInvoice($db, 42);

        $service = $this->service($db);
        $actor = $this->actor();
        $input = array_merge(
            $this->input(
                42,
                'A',
                'B',
                '100.00',
                '80.00',
                '100.00'
            ),
            ['excess_resolution' => 'REFUND']
        );

        $preview = $service->preview($actor, $input);
        Assert::same(
            'RECTIFY_AND_REISSUE',
            $preview['impact']['fiscal_decision']
        );
        Assert::same(
            'EXCESS_TO_RESOLVE',
            $preview['impact']['economic_decision']
        );
        Assert::same('20.00', $preview['impact']['excess_amount']);

        $confirmed = $service->confirm(
            $actor,
            array_merge($input, [
                'idempotency_key' =>
                    'UC071-TEST-REFUND-EXCESS',
                'expected_preview_fingerprint' =>
                    $preview['preview_fingerprint'],
                'reason' =>
                    'Canvi amb excés pendent de retorn',
            ])
        );
        Assert::same('FISCAL_PENDING', $confirmed['status']);

        $this->insertFiscalEvidence($db, '80.00');

        $fiscal = $service->completeFiscal($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'classification_event_uuid' =>
                '11111111-1111-4111-8111-111111111111',
            'rectification_invoice_uuid' =>
                '22222222-2222-4222-8222-222222222222',
            'replacement_invoice_uuid' =>
                '33333333-3333-4333-8333-333333333333',
        ]);
        Assert::same('ECONOMIC_PENDING', $fiscal['status']);

        $this->reserveForTest($service, $actor, $confirmed);

        return [$service, $actor, $confirmed];
    }

    private function seedLegacyEnrollmentFunds(
        \PDO $db,
        int $idInsc,
        string $amount,
        string $suffix = 'BASE'
    ): void {
        $payload = Fixtures::invoicePayload([
            'idempotency_key' =>
                'UC071-LEGACY-FUNDS-INVOICE-' . $idInsc . '-' . $suffix,
            'totals' => [
                'import_base' => $amount,
                'discount' => '0.00',
                'taxable_base' => $amount,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $amount,
            ],
            'lines' => [[
                'concept' => 'Fons llegats',
                'detail' => 'Atribució econòmica prèvia al canvi',
                'quantity' => '1.00',
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'discount_amount' => '0.00',
                'taxable_base' => $amount,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $amount,
                'source_type' => 'LEGACY_FUNDS',
                'source_id' => 9001,
            ]],
            'relations' => [[
                'source_type' => 'LEGACY_FUNDS',
                'source_id' => 9001,
                'factura_relacionada' => 9001,
                'visible_alumne' => 0,
            ]],
            'payment' => [
                'idempotency_key' =>
                    'UC071-LEGACY-FUNDS-PAYMENT-' . $idInsc . '-' . $suffix,
                'movement_type' => 'CHARGE',
                'method' => 'TRANSFERENCIA',
                'source_channel' => 'TEST',
                'amount' => $amount,
                'movement_date' => '2026-10-08 08:00:00',
            ],
        ]);
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        $lineId = (int) $db->query(
            "SELECT ID FROM factura_linia
             WHERE UUID_FACTURA = " . $db->quote(
                (string) $issued['uuid_factura']
            ) . " LIMIT 1"
        )->fetchColumn();

        (new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->insertOrReuseExternalAllocation(
                $db,
                [
                    'idempotency_key' =>
                        'UC071|LEGACY-FUNDS|INSC:' . $idInsc
                        . '|RUN:' . $suffix,
                    'order' => 1,
                    'uuid_payment' => (string) $issued['uuid_payment'],
                    'uuid_factura' => (string) $issued['uuid_factura'],
                    'invoice_line_id' => $lineId,
                    'id_insc' => $idInsc,
                    'amount' => $amount,
                    'correlation_id' =>
                        'UC071|LEGACY-FUNDS|' . $idInsc
                        . '|' . $suffix,
                ]
            );
    }

    private function insertInvoice(\PDO $db, int $idInsc): void
    {
        $uuid = '00000000-0000-4000-8000-000000000071';
        $db->prepare(
            'INSERT INTO factura (
                UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT, NUM_SEQ, NUM_VISIBLE,
                TIPUS_FACTURA, DATA_EMISSIO, ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT,
                BILLING_NOM_RAO, BILLING_NIF_CIF, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_CHANNEL, CREATED_BY
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid, 'UC071-FISCAL-INVOICE', 'A', 2026, 71, 'A2026/000071',
            'F1', '2026-10-04 10:00:00', 'PAID', 'ISSUED', 'PENDING',
            'Client Test', '12345678Z', '100.00', '100.00', '100.00',
            'TEST', 'test',
        ]);

        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT, PREU_UNITARI,
                IMPORT_BASE, BASE_IMPOSABLE, TOTAL, SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid, 'Curs A', '100.00', '100.00', '100.00', '100.00',
            'INSCRIPCIO', $idInsc,
        ]);
        $lineId = (int) $db->lastInsertId();

        $db->prepare(
            'INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, ID_FACTURA_LINIA
             ) VALUES (?, ?, ?, ?, ?)'
        )->execute([$uuid, 'INSCRIPCIO', $idInsc, 'ORIGIN', $lineId]);

        $paymentUuid = '10000000-0000-4000-8000-000000000071';
        $db->prepare(
            'INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                IMPORT, DATA_MOVIMENT, PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $paymentUuid, 'UC071-FISCAL-PAYMENT', 'CHARGE', 'TRANSFERENCIA',
            'TEST', '100.00', '2026-10-04 10:01:00', str_repeat('7', 64), 'CONFIRMED',
        ]);
        $db->prepare(
            'INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             ) VALUES (?, ?, ?, ?)'
        )->execute([$paymentUuid, $uuid, '100.00', 'INVOICE_PAYMENT']);
    }

    private function insertSharedInvoice(
        \PDO $db,
        int $sourceEnrollmentId,
        int $otherEnrollmentId
    ): void {
        $uuid = '00000000-0000-4000-8000-000000000072';
        $db->prepare(
            'INSERT INTO factura (
                UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT, NUM_SEQ,
                NUM_VISIBLE, TIPUS_FACTURA, DATA_EMISSIO, ESTAT_COBRAMENT,
                ESTAT_FACTURA, ESTAT_AEAT, BILLING_NOM_RAO, BILLING_NIF_CIF,
                IMPORT_BASE, BASE_IMPOSABLE, TOTAL, SOURCE_CHANNEL, CREATED_BY
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            'UC071-SHARED-INVOICE',
            'A',
            2026,
            72,
            'A2026/000072',
            'F1',
            '2026-10-04 11:00:00',
            'PAID',
            'ISSUED',
            'PENDING',
            'Client Test',
            '12345678Z',
            '100.00',
            '100.00',
            '100.00',
            'TEST',
            'test',
        ]);

        foreach ([
            [1, $sourceEnrollmentId, '60.00'],
            [2, $otherEnrollmentId, '40.00'],
        ] as [$order, $idInsc, $amount]) {
            $db->prepare(
                'INSERT INTO factura_linia (
                    UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT, PREU_UNITARI,
                    IMPORT_BASE, BASE_IMPOSABLE, TOTAL, SOURCE_TYPE, SOURCE_ID
                 ) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuid,
                $order,
                'Curs compartit ' . $order,
                $amount,
                $amount,
                $amount,
                $amount,
                'INSCRIPCIO',
                $idInsc,
            ]);
            $lineId = (int) $db->lastInsertId();
            $db->prepare(
                'INSERT INTO fact_rels (
                    UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                    RELATION_TYPE, ID_FACTURA_LINIA
                 ) VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $uuid,
                'INSCRIPCIO',
                $idInsc,
                'ORIGIN',
                $lineId,
            ]);
        }

        $paymentUuid = '10000000-0000-4000-8000-000000000072';
        $db->prepare(
            'INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE,
                SOURCE_CHANNEL, IMPORT, DATA_MOVIMENT, PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $paymentUuid,
            'UC071-SHARED-PAYMENT',
            'CHARGE',
            'TRANSFERENCIA',
            'TEST',
            '100.00',
            '2026-10-04 11:01:00',
            str_repeat('8', 64),
            'CONFIRMED',
        ]);
        $db->prepare(
            'INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             ) VALUES (?, ?, ?, ?)'
        )->execute([
            $paymentUuid,
            $uuid,
            '100.00',
            'INVOICE_PAYMENT',
        ]);
    }

    private function insertAlternativeTargetInvoice(
        \PDO $db,
        string $total
    ): void {
        $db->prepare(
            'INSERT INTO factura (
                UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT,
                NUM_SEQ, NUM_VISIBLE, TIPUS_FACTURA, DATA_EMISSIO,
                ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT,
                BILLING_NOM_RAO, BILLING_NIF_CIF,
                IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_CHANNEL, CREATED_BY
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '44444444-4444-4444-8444-444444444444',
            'UC071-ALTERNATIVE-TARGET',
            'A',
            2026,
            74,
            'A2026/000074',
            'F1',
            '2026-10-04 10:03:00',
            'PENDING',
            'ISSUED',
            'PENDING',
            'Client Test',
            '12345678Z',
            $total,
            $total,
            $total,
            'TEST',
            'test',
        ]);

        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '44444444-4444-4444-8444-444444444444',
            'Factura alternativa no autoritzada',
            $total,
            $total,
            $total,
            $total,
            'COURSE_CHANGE',
            42,
        ]);
    }

    private function insertFiscalEvidence(
        \PDO $db,
        string $replacementTotal = '100.00',
        bool $withUc005TerminalEvidence = true
    ): void {

        $original = '00000000-0000-4000-8000-000000000071';
        foreach ([
            ['22222222-2222-4222-8222-222222222222', 72, 'R1'],
            ['33333333-3333-4333-8333-333333333333', 73, 'F1'],
        ] as [$uuid, $seq, $type]) {
            $invoiceTotal = $type === 'F1'
                ? $replacementTotal
                : '100.00';
            $db->prepare(
                'INSERT INTO factura (
                    UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT, NUM_SEQ, NUM_VISIBLE,
                    TIPUS_FACTURA, DATA_EMISSIO, ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT,
                    BILLING_NOM_RAO, BILLING_NIF_CIF, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                    SOURCE_CHANNEL, CREATED_BY
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuid,
                'UC071-EVIDENCE-' . $seq,
                $type === 'F1' ? 'A' : 'R',
                2026,
                $seq,
                ($type === 'F1' ? 'A' : 'R') . '2026/' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
                $type,
                '2026-10-04 10:02:00',
                'PENDING',
                'ISSUED',
                'PENDING',
                'Client Test',
                '12345678Z',
                $invoiceTotal,
                $invoiceTotal,
                $invoiceTotal,
                'TEST',
                'test',
            ]);
        }

        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '33333333-3333-4333-8333-333333333333',
            'Curs reemès pel canvi',
            $replacementTotal,
            $replacementTotal,
            $replacementTotal,
            $replacementTotal,
            'COURSE_CHANGE',
            42,
        ]);

        $db->prepare(
            'INSERT INTO factura_rectificacio (
                UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA,
                MOTIU, MODE_RECTIFICACIO, DETAILS
             ) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            '22222222-2222-4222-8222-222222222222',
            $original,
            'COURSE_CHANGE',
            'DIFERENCIES',
            'UC-071 test',
        ]);

        $db->prepare(
            'INSERT INTO sif_audit_event (
                UUID_EVENT, REQUEST_ID, CORRELATION_ID, ACTION, RESULT,
                RESOURCE_TYPE, RESOURCE_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL,
                ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, REASON_CODE,
                CHANGESET_JSON, OCCURRED_AT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            'req-uc071-test',
            'corr-uc071-test',
            'FISCAL_CORRECTION_CLASSIFIED',
            'SUCCEEDED',
            'FACTURA',
            $original,
            'TEST',
            'INTERNAL_API',
            'INTERNAL_USER',
            'operator-1',
            'GESTIO',
            'COURSE_CHANGE',
            json_encode([
                'classification' => [
                    'decision' => 'RECTIFICATION',
                    'source_uc' => 'UC-74',
                    'reason_code' => 'COURSE_CHANGE',
                    'policy_version' => 'UC074-V1',
                    'invoice_type' => 'R1',
                    'rectification_mode' => 'DIFERENCIES',
                ],
                'correction_fingerprint' => str_repeat('a', 64),
            ]),
            '2026-10-04 10:01:00.000000',
        ]);

        if (!$withUc005TerminalEvidence) {
            return;
        }

        $db->prepare(
            'INSERT INTO operational_event (
                UUID_OPERATIONAL_EVENT, OPERATION_TYPE,
                SOURCE_TYPE, SOURCE_ID, UUID_FACTURA,
                FISCAL_IMPACT, ECONOMIC_IMPACT, STATUS,
                REASON_CODE, ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE,
                SOURCE_CHANNEL, CORRELATION_ID, OCCURRED_AT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '55555555-5555-4555-8555-555555555555',
            'RECTIFICATION',
            'FACTURA',
            $original,
            '22222222-2222-4222-8222-222222222222',
            'RECTIFICATION',
            'ADJUSTMENT',
            'COMMITTED',
            'COURSE_CHANGE',
            'INTERNAL_USER',
            'operator-1',
            'GESTIO',
            'INTERNAL_API',
            'corr-uc071-test',
            '2026-10-04 10:02:30.000000',
        ]);

        $db->prepare(
            'INSERT INTO sif_audit_event (
                UUID_EVENT, REQUEST_ID, CORRELATION_ID,
                ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                SOURCE_ENVIRONMENT, SOURCE_CHANNEL,
                ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, REASON_CODE,
                CHANGESET_JSON, OCCURRED_AT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            '66666666-6666-4666-8666-666666666666',
            'req-uc005-test',
            'corr-uc071-test',
            'RECTIFICATION_CONFIRM',
            'SUCCEEDED',
            'FACTURA',
            '22222222-2222-4222-8222-222222222222',
            'TEST',
            'INTERNAL_API',
            'INTERNAL_USER',
            'operator-1',
            'GESTIO',
            'COURSE_CHANGE',
            json_encode([
                'classification' => [
                    'decision' => 'RECTIFICATION',
                    'source_uc' => 'UC-74',
                    'reason_code' => 'COURSE_CHANGE',
                    'policy_version' => 'UC074-V1',
                    'invoice_type' => 'R1',
                    'rectification_mode' => 'DIFERENCIES',
                    'correction_fingerprint' =>
                        str_repeat('a', 64),
                    'decision_event_uuid' =>
                        '11111111-1111-4111-8111-111111111111',
                ],
                'fingerprint' => str_repeat('b', 64),
                'idempotency_reused' => false,
            ]),
            '2026-10-04 10:03:00.000000',
        ]);
    }

}
