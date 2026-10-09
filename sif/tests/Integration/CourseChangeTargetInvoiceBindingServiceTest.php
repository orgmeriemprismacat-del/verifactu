<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\CourseChangeTargetInvoiceBindingService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CourseChangeTargetInvoiceBindingServiceTest
{
    public function testUnlinkedInvoiceCannotBeChosenWithoutVerifiedFiscalReplacement(): void
    {
        $db = TestDatabase::fresh();
        $uuidFactura = '88888888-8888-4888-8888-888888888888';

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
            $uuidFactura, 'UC071-BIND-UNLINKED', 'A', 2026, 888,
            'A2026/000888', 'F1', '2026-10-09 09:00:00',
            'PENDING', 'ISSUED', 'PENDING', 'Empresa Test',
            'B12345678', '120.00', '120.00', '120.00',
            'TEST', 'test',
        ]);
        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidFactura, 'Unrelated course change', '120.00',
            '120.00', '120.00', '120.00', 'COURSE_CHANGE', 42,
        ]);

        $service = new CourseChangeTargetInvoiceBindingService(
            $db, new OperationalEventRepository(new UuidGenerator())
        );
        $bind = static function () use ($service, $uuidFactura): array {
            return $service->bind(
                'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                99, $uuidFactura, '120.00', 'B12345678',
                'operator-1', 'GESTIO', 'UC071|BIND|UNLINKED'
            );
        };

        // Matching holder, amount, and ISSUED are not sufficient authority.
        Assert::throws(
            SifException::class,
            static function () use ($bind): void {
                $bind();
            },
            409
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM fact_rels
                 WHERE UUID_FACTURA = '88888888-8888-4888-8888-888888888888'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'COURSE_CHANGE_TARGET_INVOICE_BINDING'"
            )->fetchColumn()
        );

        // Even a nominal fiscal row is not enough: require VERIFIED and
        // this event's exact replacement invoice UUID.
        $this->seedFiscalEffect($db, $uuidFactura);
        Assert::throws(
            SifException::class,
            static function () use ($bind): void {
                $bind();
            },
            409
        );
        $db->exec(
            "UPDATE course_change_fiscal_effect SET STATUS = 'VERIFIED',
             UUID_FACTURA_REEMESA = UUID_FACTURA_ORIGINAL
             WHERE UUID_EVENT = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'"
        );
        Assert::throws(
            SifException::class,
            static function () use ($bind): void {
                $bind();
            },
            409
        );
        $stmt = $db->prepare(
            'UPDATE course_change_fiscal_effect
             SET UUID_FACTURA_REEMESA = ? WHERE UUID_EVENT = ?'
        );
        $stmt->execute([
            $uuidFactura, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ]);

        $created = $bind();
        Assert::same(false, $created['idempotency_reused']);
        Assert::same(99, $created['target_enrollment_id']);
        Assert::same(true, $bind()['idempotency_reused']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM fact_rels
                 WHERE UUID_FACTURA = '88888888-8888-4888-8888-888888888888'
                   AND SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = 99"
            )->fetchColumn()
        );
    }

    public function testExistingDirectEnrollmentInvoiceNeedsNoFiscalEffect(): void
    {
        $db = TestDatabase::fresh();
        $uuidFactura = '99999999-9999-4999-8999-999999999999';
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
            $uuidFactura, 'UC071-BIND-DIRECT', 'A', 2026, 889,
            'A2026/000889', 'F1', '2026-10-09 09:01:00',
            'PENDING', 'ISSUED', 'PENDING', 'Empresa Test',
            'B12345678', '120.00', '120.00', '120.00',
            'TEST', 'test',
        ]);
        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidFactura, 'Course for target enrollment', '120.00',
            '120.00', '120.00', '120.00', 'INSCRIPCIO', 99,
        ]);

        $service = new CourseChangeTargetInvoiceBindingService(
            $db, new OperationalEventRepository(new UuidGenerator())
        );
        $result = $service->bind(
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            99, $uuidFactura, '120.00', 'B12345678',
            'operator-1', 'GESTIO', 'UC071|BIND|DIRECT'
        );
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(null, $result['fact_rels_id']);
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM fact_rels
                 WHERE UUID_FACTURA = '99999999-9999-4999-8999-999999999999'"
            )->fetchColumn()
        );
    }

    /**
     * Seed a persisted fiscal effect without invoking UC-005/074 execution.
     * The binder must validate STATUS and replacement equality itself;
     * production authorization still belongs to completeFiscal().
     */
    private function seedFiscalEffect(\PDO $db, string $replacementUuid): void
    {
        foreach ([
            ['11111111-1111-4111-8111-111111111181', 'A', 188, 'F1'],
            ['22222222-2222-4222-8222-222222222282', 'R', 288, 'R1'],
        ] as [$uuid, $serie, $number, $type]) {
            $stmt = $db->prepare(
                'INSERT INTO factura (
                    UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT,
                    NUM_SEQ, NUM_VISIBLE, TIPUS_FACTURA, DATA_EMISSIO,
                    ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT,
                    BILLING_NOM_RAO, BILLING_NIF_CIF,
                    IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                    SOURCE_CHANNEL, CREATED_BY
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $uuid, 'UC071-BIND-SEED-' . $number, $serie, 2026,
                $number, $serie . '2026/' . sprintf('%06d', $number),
                $type, '2026-10-09 09:02:00',
                'PENDING', 'ISSUED', 'PENDING', 'Empresa Test',
                'B12345678', '120.00', '120.00', '120.00',
                'TEST', 'test',
            ]);
        }

        $db->prepare(
            'INSERT INTO course_change_event (
                UUID_EVENT, IDEMPOTENCY_KEY,
                SOURCE_ENROLLMENT_ID, TARGET_ENROLLMENT_ID,
                SOURCE_COURSE, TARGET_COURSE, PREVIEW_FINGERPRINT,
                PREVIEW_JSON, DECISION_JSON, ECONOMIC_ACTION,
                FISCAL_ACTION, STATUS, ACTOR_ID, ACTOR_ROLE,
                CORRELATION_ID, REASON
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'UC071-BIND-EVENT', 42, 99,
            'Course A', 'Course B', str_repeat('a', 64),
            '{}', '{}', 'APPLY_CREDIT', 'RECTIFY_AND_REISSUE',
            'ECONOMIC_PENDING', 'operator-1', 'GESTIO',
            'UC071|BIND|UNLINKED', 'Fiscal attribution regression test',
        ]);
        $db->prepare(
            'INSERT INTO course_change_fiscal_effect (
                UUID_EVENT, CLASSIFICATION_EVENT_UUID,
                UUID_FACTURA_ORIGINAL, UUID_FACTURA_RECTIFICATIVA,
                UUID_FACTURA_REEMESA, STATUS
             ) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            '11111111-1111-4111-8111-111111111181',
            '22222222-2222-4222-8222-222222222282',
            $replacementUuid, 'PENDING',
        ]);
    }

    public function testRejectsExistingTargetRelationThatOnlyCoversPartialInvoice(): void
    {
        $db = TestDatabase::fresh();
        $uuidFactura = '77777777-7777-4777-8777-777777777777';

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
            $uuidFactura,
            'UC071-BIND-PARTIAL-INVOICE',
            'A',
            2026,
            777,
            'A2026/000777',
            'F1',
            '2026-10-08 17:00:00',
            'PENDING',
            'ISSUED',
            'PENDING',
            'Empresa Test',
            'B12345678',
            '120.00',
            '120.00',
            '120.00',
            'TEST',
            'test',
        ]);

        $lineIds = [];
        foreach ([1, 2] as $order) {
            $db->prepare(
                'INSERT INTO factura_linia (
                    UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                    PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                    SOURCE_TYPE, SOURCE_ID
                 ) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuidFactura,
                $order,
                'Part ' . $order,
                '60.00',
                '60.00',
                '60.00',
                '60.00',
                $order === 1 ? 'COURSE_CHANGE' : 'OTHER',
                $order === 1 ? 42 : 900,
            ]);
            $lineIds[] = (int) $db->lastInsertId();
        }

        $db->prepare(
            "INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                RELATION_TYPE, ID_FACTURA_LINIA, VISIBLE_ALUMNE
             ) VALUES (?, 'INSCRIPCIO', 99, 'COURSE_CHANGE_TARGET', ?, 1)"
        )->execute([$uuidFactura, $lineIds[0]]);

        $service = new CourseChangeTargetInvoiceBindingService(
            $db,
            new OperationalEventRepository(new UuidGenerator())
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $uuidFactura): void {
                $service->bind(
                    'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    99,
                    $uuidFactura,
                    '120.00',
                    'B12345678',
                    'operator-1',
                    'GESTIO',
                    'UC071|BIND|PARTIAL'
                );
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE =
                    'COURSE_CHANGE_TARGET_INVOICE_BINDING'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM fact_rels_context'
            )->fetchColumn()
        );
    }
}
