<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\CourseChangeCommandService;
use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Service\CourseChangeImpactClassifier;
use Prisma\Sif\Service\CourseChangePreviewService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CourseChangeCommandServiceTest
{
    public function testNoInvoiceFollowsEconomicBeforeAcademicThenCommunications(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '120.00', '40.00');

        $preview = $service->preview($actor, $input);
        Assert::same('40.00', $preview['impact']['paid_amount']);
        Assert::same('80.00', $preview['economic_plan']['amount_due']);

        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-NO-INVOICE',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi sol·licitat',
        ]));

        Assert::same('ACADEMIC_PENDING', $confirmed['status']);
        Assert::same(
            ['CONFIRMATION', 'EVENT', 'ECONOMIC', 'FISCAL'],
            array_column($confirmed['phases'], 'PHASE')
        );
        Assert::same('REALLOCATE_PARTIAL_AND_COLLECT_DIFFERENCE', $confirmed['economic_action']);

        $completed = $service->completeAcademic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
            'academic_result' => ['moodle' => 'OK'],
        ]);
        Assert::same('COMPLETED', $completed['status']);
        Assert::same(
            ['CONFIRMATION', 'EVENT', 'ECONOMIC', 'FISCAL', 'ACADEMIC', 'COMMUNICATIONS'],
            array_column($completed['phases'], 'PHASE')
        );

        $reused = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-NO-INVOICE',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi sol·licitat',
        ]));
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same('COMPLETED', $reused['status']);
        Assert::same(99, $reused['target_enrollment_id']);
    }

    public function testSameIdempotencyKeyCannotChangeExcessResolution(): void
    {
        $db = TestDatabase::fresh();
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
        $service = $this->service($db);
        $actor = $this->actor();

        $firstInput = $this->input(61, 'A', 'B', '100.00', '120.00', '40.00');
        $firstPreview = $service->preview($actor, $firstInput);
        $first = $service->confirm($actor, array_merge($firstInput, [
            'idempotency_key' => 'UC071-TEST-PENDING-A-B',
            'expected_preview_fingerprint' => $firstPreview['preview_fingerprint'],
            'reason' => 'Primer canvi pendent',
        ]));
        Assert::same('ACADEMIC_PENDING', $first['status']);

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
        Assert::same('ACADEMIC_PENDING', $fiscal['status']);
    }

    public function testAcademicCompletionRequiresReplacementInvoiceOriginForTargetEnrollment(): void
    {
        $db = TestDatabase::fresh();
        $this->insertInvoice($db, 42);
        $service = $this->service($db);
        $actor = $this->actor();
        $input = $this->input(42, 'A', 'B', '100.00', '100.00', '100.00');

        $preview = $service->preview($actor, $input);
        $confirmed = $service->confirm($actor, array_merge($input, [
            'idempotency_key' => 'UC071-TEST-TARGET-COVERAGE',
            'expected_preview_fingerprint' => $preview['preview_fingerprint'],
            'reason' => 'Canvi de prestació',
        ]));

        $this->insertFiscalEvidence($db);
        $service->completeFiscal($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'classification_event_uuid' => '11111111-1111-4111-8111-111111111111',
            'rectification_invoice_uuid' => '22222222-2222-4222-8222-222222222222',
            'replacement_invoice_uuid' => '33333333-3333-4333-8333-333333333333',
        ]);

        Assert::throws(
            SifException::class,
            static function () use ($service, $actor, $confirmed): void {
                $service->completeAcademic($actor, [
                    'uuid_event' => $confirmed['uuid_event'],
                    'target_enrollment_id' => 99,
                    'academic_result' => ['moodle' => 'OK'],
                ]);
            },
            409
        );

        $this->linkReplacementToEnrollment(
            $db,
            '33333333-3333-4333-8333-333333333333',
            99
        );

        $completed = $service->completeAcademic($actor, [
            'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99,
            'academic_result' => ['moodle' => 'OK'],
        ]);

        Assert::same('COMPLETED', $completed['status']);
        Assert::same(99, $completed['target_enrollment_id']);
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

    private function service(\PDO $db): CourseChangeCommandService
    {
        return new CourseChangeCommandService(
            $db,
            new CourseChangePreviewService(
                $db,
                new InvoiceReadRepository(),
                new CourseChangeImpactClassifier()
            ),
            new CourseChangeEconomicPlanner(),
            new CourseChangeRepository(new UuidGenerator()),
            new NotificationOutboxRepository(new UuidGenerator()),
            ['GESTIO']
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
            'discounts' => [],
        ];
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

    private function linkReplacementToEnrollment(
        \PDO $db,
        string $uuidFactura,
        int $idInsc
    ): void {
        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT, PREU_UNITARI,
                IMPORT_BASE, BASE_IMPOSABLE, TOTAL, SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidFactura,
            'Curs destí reemès',
            '100.00',
            '100.00',
            '100.00',
            '100.00',
            'INSCRIPCIO',
            $idInsc,
        ]);
        $lineId = (int) $db->lastInsertId();

        $db->prepare(
            'INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, ID_FACTURA_LINIA
             ) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $uuidFactura,
            'INSCRIPCIO',
            $idInsc,
            'ORIGIN',
            $lineId,
        ]);
    }

    private function insertFiscalEvidence(\PDO $db): void
    {
        $original = '00000000-0000-4000-8000-000000000071';
        foreach ([
            ['22222222-2222-4222-8222-222222222222', 72, 'R1'],
            ['33333333-3333-4333-8333-333333333333', 73, 'F1'],
        ] as [$uuid, $seq, $type]) {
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
                '100.00',
                '100.00',
                '100.00',
                'TEST',
                'test',
            ]);
        }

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
            json_encode(['classification' => [
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'COURSE_CHANGE',
                'policy_version' => 'UC074-V1',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ]]),
            '2026-10-04 10:01:00.000000',
        ]);
    }

}
