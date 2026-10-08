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
