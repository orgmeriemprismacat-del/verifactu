<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\StudentEconomicQueryService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class StudentEconomicQueryServiceTest
{
    public function testViewAggregatesFiscalFamilyPaymentsFundsCreditsAndIncidents(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC042|ECONOMIC|ORIGINAL',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
                'factura_relacionada' => 7001,
                'idpag' => 501,
                'ds_order' => 'UC042ECON001',
                'visible_alumne' => 1,
            ], [
                'source_type' => 'INSCRIPCIO',
                'source_id' => 999,
                'factura_relacionada' => 7001,
                'idpag' => 501,
                'ds_order' => 'UC042ECON001',
                'visible_alumne' => 1,
            ]],
            'payment' => [
                'idempotency_key' => 'UC042|PAYMENT|ALLOCATED',
                'movement_type' => 'CHARGE',
                'method' => 'TRANSFER',
                'source_channel' => 'INTRANET',
                'amount' => '50.00',
                'movement_date' => '2026-10-04 10:00:00',
                'provider_ref' => 'UC042-PAY-1',
            ],
        ]));

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $issued['uuid_factura'], [
            'amount' => '-20.00',
            'reason' => 'AJUST_UC042',
            'mode' => 'DIFERENCIES',
            'concept' => 'Ajust economic alumne',
        ]);

        $allocatedPaymentUuid = (string) $db->query(
            "SELECT UUID_PAYMENT FROM payment_transaction WHERE PROVIDER_REF = 'UC042-PAY-1' LIMIT 1"
        )->fetchColumn();

        $db->prepare(
            "INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, UUID_FACTURA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                IMPORT, CURRENCY, CORRELATION_ID
             ) VALUES (?, ?, 'EXTERNAL_ALLOCATION', 1, ?, ?, NULL, 10, 50.00, 'EUR', ?)"
        )->execute([
            '66666666-6666-4666-8666-666666666666',
            'UC042|FUND|ALLOCATED-GROUP',
            $allocatedPaymentUuid,
            $issued['uuid_factura'],
            'UC042:GROUP-ATTRIBUTION',
        ]);

        $db->prepare(
            "INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE,
                SOURCE_CHANNEL, IMPORT, DATA_MOVIMENT, PROVIDER_REF,
                PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, 'CHARGE', 'TRANSFER', 'INTRANET', 40.00, ?, ?, ?, 'CONFIRMED')"
        )->execute([
            '77777777-7777-4777-8777-777777777777',
            'UC042|PAYMENT|OTHER-PARTICIPANT',
            '2026-10-04 10:30:00',
            'UC042-PAY-OTHER',
            str_repeat('c', 64),
        ]);
        $db->prepare(
            "INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             ) VALUES (?, ?, 40.00, 'INVOICE_PAYMENT')"
        )->execute([
            '77777777-7777-4777-8777-777777777777',
            $issued['uuid_factura'],
        ]);

        $db->prepare(
            "INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE,
                SOURCE_CHANNEL, IMPORT, DATA_MOVIMENT, PROVIDER_REF,
                PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, 'CHARGE', 'TRANSFER', 'INTRANET', 15.00, ?, ?, ?, 'CONFIRMED')"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            'UC042|PAYMENT|NO-INVOICE',
            '2026-10-04 11:00:00',
            'UC042-PAY-2',
            str_repeat('a', 64),
        ]);

        $db->prepare(
            "INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, UUID_FACTURA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                IMPORT, CURRENCY, CORRELATION_ID
             ) VALUES (?, ?, 'EXTERNAL_ALLOCATION', 1, ?, NULL, NULL, 10, 15.00, 'EUR', ?)"
        )->execute([
            '22222222-2222-4222-8222-222222222222',
            'UC042|FUND|EXTERNAL',
            '11111111-1111-4111-8111-111111111111',
            'UC042:TEST',
        ]);

        $db->prepare(
            "INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, UUID_FACTURA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                IMPORT, CURRENCY, CORRELATION_ID
             ) VALUES (?, ?, 'INTERNAL_TRANSFER', 2, NULL, NULL, 10, 777, 5.00, 'EUR', ?)"
        )->execute([
            '33333333-3333-4333-8333-333333333333',
            'UC042|FUND|TRANSFER',
            'UC042:TEST',
        ]);

        $db->prepare(
            "INSERT INTO credit_balance (
                UUID_CREDIT, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH,
                HOLDER_TYPE, HOLDER_ID, HOLDER_NOM_RAO,
                IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                ESTAT
             ) VALUES (?, ?, ?, 'ALUMNE', 10, 'Alumne prova', 30.00, 25.00, 'INSCRIPCIO', 10, 'ACTIVE')"
        )->execute([
            '44444444-4444-4444-8444-444444444444',
            'UC042|CREDIT|1',
            str_repeat('b', 64),
        ]);

        $db->prepare(
            "INSERT INTO errors_verifactu (
                UUID_INCIDENT, SOURCE_TYPE, SOURCE_ID, TIPUS_INCIDENCIA,
                SEVERITY, CORRELATION_ID, REASON_CODE, ESTAT, DETAILS
             ) VALUES (?, 'INSCRIPCIO', '10', 'ECONOMIC_REVIEW', 'MEDIUM', ?, 'ECONOMIC_REVIEW', 'OPEN', 'test')"
        )->execute([
            '55555555-5555-4555-8555-555555555555',
            'UC042:INCIDENT',
        ]);

        $service = new StudentEconomicQueryService(
            $db,
            new StudentEconomicReadRepository(),
            new InvoiceQueryService(
                $db,
                new InvoiceReadRepository(),
                $this->allowAllPolicy()
            )
        );
        $result = $service->view(['actor_id' => 'operator-test'], [10]);

        Assert::same(true, $result['ok']);
        Assert::same([10], $result['enrollment_ids']);
        Assert::same(2, $result['summary']['invoice_count']);
        Assert::same('25.00', $result['summary']['saldo_disponible']);
        Assert::same(2, count($result['payments']));
        Assert::same(false, in_array(
            '77777777-7777-4777-8777-777777777777',
            array_column($result['payments'], 'uuid_payment'),
            true
        ));
        Assert::same(3, count($result['fund_movements']));
        Assert::same(1, count($result['credits']));
        Assert::same(1, count($result['incidents']));

        $invoiceUuids = array_map(
            static fn (array $entry): string => (string) $entry['invoice']['uuid_factura'],
            $result['invoices']
        );
        sort($invoiceUuids);
        $expected = [$issued['uuid_factura'], $rectification['uuid_factura']];
        sort($expected);
        Assert::same($expected, $invoiceUuids);

        $transfer = array_values(array_filter(
            $result['fund_movements'],
            static fn (array $row): bool => $row['movement_type'] === 'INTERNAL_TRANSFER'
        ))[0];
        Assert::same(10, $transfer['id_insc_origen']);
        Assert::same(null, $transfer['id_insc_desti']);
        Assert::same(false, $transfer['destination_in_scope']);

        foreach ($result['invoices'] as $entry) {
            Assert::same(false, array_key_exists('relations', $entry));
        }
    }

    public function testViewRejectsInvalidEnrollmentIds(): void
    {
        $db = TestDatabase::fresh();
        $service = new StudentEconomicQueryService(
            $db,
            new StudentEconomicReadRepository(),
            new InvoiceQueryService(
                $db,
                new InvoiceReadRepository(),
                $this->allowAllPolicy()
            )
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            static fn () => $service->view(['actor_id' => 'operator-test'], [])
        );
    }

    private function allowAllPolicy(): InvoiceVisibilityPolicyInterface
    {
        return new class implements InvoiceVisibilityPolicyInterface {
            public function canView(array $actor, array $invoice, array $relations): bool
            {
                return true;
            }

            public function project(array $actor, array $view): array
            {
                return $view;
            }
        };
    }
}
