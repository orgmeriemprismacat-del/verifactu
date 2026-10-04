<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\StudentEconomyReadRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\StudentEconomyQueryService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class StudentEconomyQueryServiceTest
{
    public function testViewBuildsCanonicalCrossEnrollmentEconomyWithoutMutatingState(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollments($db);

        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC042|ECONOMY|ORIGINAL',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 42,
                    'factura_relacionada' => 7001,
                    'idpag' => 9001,
                    'ds_order' => 'UC042ECON0001',
                    'visible_alumne' => 1,
                ]],
                'payment' => [
                    'idempotency_key' => 'UC042|ECONOMY|PAYMENT',
                    'movement_type' => 'CHARGE',
                    'method' => 'REDSYS',
                    'source_channel' => 'REDSYS',
                    'amount' => '120.00',
                    'movement_date' => '2026-10-04 18:00:00',
                    'provider_ref' => 'UC042-PAYMENT-1',
                ],
            ])
        );

        (new DocumentRepository())->registerDocument(
            $db,
            $original['uuid_factura'],
            'PDF',
            '/private/invoices/uc042.pdf',
            '%PDF-1.4 uc042'
        );

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial UC-042',
        ]);

        $paymentUuid = (string) $db->query(
            "SELECT UUID_PAYMENT
             FROM payment_transaction
             WHERE PROVIDER_REF = 'UC042-PAYMENT-1'
             LIMIT 1"
        )->fetchColumn();
        $lineId = (int) $db->query(
            "SELECT ID
             FROM factura_linia
             WHERE UUID_FACTURA = " . $db->quote($original['uuid_factura']) . "
             ORDER BY ID ASC
             LIMIT 1"
        )->fetchColumn();

        $movementUuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $movement = $db->prepare(
            "INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                UUID_OPERATION, CORRELATION_ID, NOTES
             ) VALUES (?, ?, 'EXTERNAL_ALLOCATION', 1, ?, NULL, ?, ?, NULL, 42, '120.00', 'EUR', NULL, ?, ?)"
        );
        $movement->execute([
            $movementUuid,
            'UC042|FUND|1',
            $paymentUuid,
            $original['uuid_factura'],
            $lineId,
            'UC042-CORRELATION-1',
            'Atribucio canònica a la inscripció',
        ]);

        $creditUuid = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $credit = $db->prepare(
            "INSERT INTO credit_balance (
                UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, ESTAT
             ) VALUES (?, 'STUDENT', 10, '00000000T', 'Meriem Prova',
                       '40.00', '40.00', 'BAIXA', 42, ?, ?, 'ACTIVE')"
        );
        $credit->execute([
            $creditUuid,
            $original['uuid_factura'],
            $rectification['uuid_factura'],
        ]);

        $incident = $db->prepare(
            "INSERT INTO errors_verifactu (
                UUID_INCIDENT, UUID_FACTURA, RESOURCE_TYPE, RESOURCE_ID,
                TIPUS_INCIDENCIA, SEVERITY, ESTAT, DETAILS
             ) VALUES (?, ?, 'INSCRIPCIO', '42', 'UC042_TEST', 'MEDIUM', 'OPEN', ?)"
        );
        $incident->execute([
            'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            $original['uuid_factura'],
            'Incidència relacionada amb la prova del read model',
        ]);

        $before = $this->stateCounts($db);
        $result = $this->service($db, ['SIF_ADMIN'])->view(
            [
                'actor_id' => 'uc042-operator',
                'roles' => ['SIF_ADMIN'],
            ],
            42
        );
        $after = $this->stateCounts($db);

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['read_only']);
        Assert::same('UC042-SIF-ECONOMY-V1', $result['read_model_version']);
        Assert::same([43, 42], array_column($result['enrollments'], 'id'));
        Assert::same('80.00', $result['summary']['invoiced_net']);
        Assert::same('120.00', $result['summary']['collected_net']);
        Assert::same('0.00', $result['summary']['pending']);
        Assert::same('40.00', $result['summary']['credit_available']);
        Assert::same(2, $result['summary']['invoice_count']);
        Assert::same(1, $result['summary']['rectification_count']);
        Assert::same(1, count($result['payments']));
        Assert::same(false, array_key_exists('idpag', $result['payments'][0]));
        Assert::same(1, count($result['fund_movements']));
        Assert::same(1, count($result['credits']));
        Assert::same(1, count($result['incidents']));
        Assert::same($before, $after);

        $byUuid = [];
        foreach ($result['invoices'] as $invoice) {
            $byUuid[$invoice['uuid_factura']] = $invoice;
        }

        Assert::same(true, isset($byUuid[$original['uuid_factura']]));
        Assert::same(true, isset($byUuid[$rectification['uuid_factura']]));
        Assert::same([42], $byUuid[$original['uuid_factura']]['enrollment_ids']);
        Assert::same([42], $byUuid[$rectification['uuid_factura']]['enrollment_ids']);
        Assert::same(1, count($byUuid[$original['uuid_factura']]['rectifications']));
        Assert::same(1, count($byUuid[$rectification['uuid_factura']]['rectifications']));
        Assert::same(1, count($byUuid[$original['uuid_factura']]['documents']));
        Assert::same('PDF', $byUuid[$original['uuid_factura']]['documents'][0]['type']);
        Assert::same(true, is_array($byUuid[$original['uuid_factura']]['qr']));
        Assert::stringContainsString(
            'numserie=' . rawurlencode($original['num_visible']),
            $byUuid[$original['uuid_factura']]['qr']['url']
        );

        Assert::same(
            ['A_PAGAR', 'PAGAMENT', 'IDPAG', 'FACTURA_RELACIONADA', 'DATA PAG', 'forma_pagament'],
            $result['canonical_sources']['legacy_enrollment_fields_are_not_economic_truth']
        );
    }

    public function testReadRolesFailClosed(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollments($db);

        Assert::throws(
            SifException::class,
            fn () => $this->service($db, [])->view(
                ['actor_id' => 'uc042-operator', 'roles' => ['SIF_ADMIN']],
                42
            ),
            403
        );

        Assert::throws(
            SifException::class,
            fn () => $this->service($db, ['SIF_ADMIN'])->view(
                ['actor_id' => 'uc042-operator', 'roles' => ['SECRETARIA']],
                42
            ),
            403
        );
    }

    private function service(\PDO $db, array $roles): StudentEconomyQueryService
    {
        return new StudentEconomyQueryService(
            $db,
            $db,
            new StudentEconomyReadRepository(),
            new AeatInvoiceQrUrlBuilder(
                'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR',
                '0.5.0'
            ),
            'G00000000',
            $roles
        );
    }

    private function createLegacyEnrollments(\PDO $db): void
    {
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT NOT NULL PRIMARY KEY,
                NOM VARCHAR(100) NULL,
                COGNOMS VARCHAR(150) NULL,
                DNI VARCHAR(30) NULL,
                CORREU VARCHAR(190) NULL,
                TIPUS_INSC VARCHAR(30) NULL,
                ANY INT NULL,
                MES VARCHAR(30) NULL,
                CURS VARCHAR(180) NULL,
                Grup VARCHAR(120) NULL,
                DATA_INSC DATETIME NULL,
                `INSC CURS` VARCHAR(30) NULL,
                DATA_BAIXA DATETIME NULL,
                MOTIU_BAIXA VARCHAR(255) NULL
            )'
        );

        $insert = $db->prepare(
            'INSERT INTO inscripcions (
                ID, NOM, COGNOMS, DNI, CORREU, TIPUS_INSC, ANY, MES, CURS,
                Grup, DATA_INSC, `INSC CURS`, DATA_BAIXA, MOTIU_BAIXA
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL)'
        );

        $insert->execute([
            42,
            'Meriem',
            'Prova',
            '00000000T',
            'uc042@example.test',
            'CURS',
            2026,
            '10',
            'Curs A',
            'A',
            '2026-10-01 10:00:00',
            'SI',
        ]);
        $insert->execute([
            43,
            'Meriem',
            'Prova',
            '00000000T',
            'uc042@example.test',
            'CURS',
            2026,
            '11',
            'Curs B',
            'B',
            '2026-10-02 10:00:00',
            'SI',
        ]);
    }

    private function stateCounts(\PDO $db): array
    {
        $tables = [
            'factura',
            'factura_linia',
            'factura_registres',
            'factura_rectificacio',
            'payment_transaction',
            'payment_allocation',
            'enrollment_fund_movement',
            'credit_balance',
            'factura_documents',
            'errors_verifactu',
        ];

        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = (int) $db->query(
                "SELECT COUNT(*) FROM {$table}"
            )->fetchColumn();
        }

        return $counts;
    }
}
