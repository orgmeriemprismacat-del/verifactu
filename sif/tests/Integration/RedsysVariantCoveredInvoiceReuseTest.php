<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysCoveredInvoicePaymentService;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPackInvoiceService;
use Prisma\Sif\Service\RedsysUsocInvoiceService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysVariantCoveredInvoiceReuseTest
{
    public function testPackReusesMatchingMultiOriginUc004Invoice(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $snapshot = $this->packSnapshot();

        $basePayload = (new LegacyPackInvoicePayloadBuilder())->build($snapshot);
        $uc004 = $this->issueUc004($db, $basePayload, 'PACK');

        $this->notification($notifications, $db, 'UC003PACKCOVER', 910, '210.00');

        $service = new RedsysPackInvoiceService(
            $notifications,
            new LegacyPackSnapshotRepository(),
            new LegacyPackInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            null,
            null,
            $this->coveredResolver($db)
        );

        $result = $service->issueFromIntentSnapshot(
            $db,
            'UC003PACKCOVER',
            $snapshot
        );

        Assert::same(true, $result['invoice_reused']);
        Assert::same(2, $result['covered_origin_count']);
        Assert::same($uc004['uuid_factura'], $result['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testGroupReusesMatchingMultiOriginUc004Invoice(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $snapshot = $this->groupSnapshot();

        $basePayload = (new LegacyGroupInvoicePayloadBuilder())->build($snapshot);
        $uc004 = $this->issueUc004($db, $basePayload, 'GROUP');

        $this->notification($notifications, $db, 'UC003GROUPCOVER', 950, '200.00');

        $service = new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            $this->coveredResolver($db)
        );

        $result = $service->issueFromIntentSnapshot(
            $db,
            'UC003GROUPCOVER',
            $snapshot
        );

        Assert::same(true, $result['invoice_reused']);
        Assert::same(2, $result['covered_origin_count']);
        Assert::same($uc004['uuid_factura'], $result['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testUsocReusesMatchingUc004StudentInvoice(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $snapshot = $this->usocSnapshot();

        $basePayload = (new LegacyUsocInvoicePayloadBuilder())
            ->buildStudentPayload($snapshot);
        $uc004 = $this->issueUc004($db, $basePayload, 'USOC');

        $this->notification($notifications, $db, 'UC003USOCCOVER', 980, '75.00');

        $service = new RedsysUsocInvoiceService(
            $notifications,
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            null,
            $this->coveredResolver($db)
        );

        $result = $service->issueFromIntentSnapshot(
            $db,
            'UC003USOCCOVER',
            $snapshot
        );

        Assert::same(true, $result['invoice_reused']);
        Assert::same(1, $result['covered_origin_count']);
        Assert::same($uc004['uuid_factura'], $result['uuid_factura']);
        Assert::same(
            $uc004['uuid_factura'],
            $result['entity_invoice_pending']['student_invoice_uuid']
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM usoc_financing_case'
        )->fetchColumn());
    }

    private function issueUc004(
        \PDO $db,
        array $payload,
        string $suffix
    ): array {
        $payload['idempotency_key'] =
            'INTRANET|FACTURA_ABANS_COBRAR|UC003:' . $suffix;
        $payload['relations'] = array_values(array_filter(
            $payload['relations'] ?? [],
            static fn (mixed $relation): bool =>
                is_array($relation)
                && strtoupper(trim((string) ($relation['source_type'] ?? '')))
                    === 'INSCRIPCIO'
        ));

        return (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment($payload);
    }

    private function coveredResolver(
        \PDO $db
    ): RedsysCoveredInvoicePaymentService {
        return new RedsysCoveredInvoicePaymentService(
            new InvoiceBeforePaymentCoverageRepository(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
    }

    private function notification(
        RedsysNotificationRepository $notifications,
        \PDO $db,
        string $order,
        int $idpag,
        string $amount
    ): void {
        $notifications->recordReceived(
            $db,
            $order,
            $idpag,
            $amount,
            '0000',
            true,
            ['source' => 'uc003-variant-covered-test'],
            'VALIDATED'
        );
    }

    private function packSnapshot(): array
    {
        return [
            'pack' => [
                'ID_PACK' => 77,
                'TITOL' => 'Benestar docent',
                'CODI' => 'BDOC',
            ],
            'payment' => [
                'idpag' => 910,
                'amount' => '210.00',
            ],
            'items' => [
                [
                    'ordinal' => 1,
                    'inscription' => $this->student(
                        501,
                        910,
                        'ABC',
                        '120.00',
                        'Alumna Pack',
                        '12345678Z',
                        'pack@example.test'
                    ) + [
                        'IMPORT_BASE' => '120.00',
                        'DESC_IMPORT' => '0.00',
                        'DESC_PCT' => '0.00',
                        'TOTAL' => '120.00',
                    ],
                    'course' => ['NOM_CURS' => 'Gestio emocional'],
                ],
                [
                    'ordinal' => 2,
                    'inscription' => $this->student(
                        502,
                        910,
                        'DEF',
                        '90.00',
                        'Alumna Pack',
                        '12345678Z',
                        'pack@example.test'
                    ) + [
                        'IMPORT_BASE' => '120.00',
                        'DESC_IMPORT' => '30.00',
                        'DESC_PCT' => '25.00',
                        'TOTAL' => '90.00',
                    ],
                    'course' => ['NOM_CURS' => 'Mindfulness a l aula'],
                ],
            ],
        ];
    }

    private function groupSnapshot(): array
    {
        return [
            'responsible' => [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
            ],
            'items' => [
                [
                    'inscription' => $this->student(
                        751,
                        950,
                        'COM',
                        '120.00',
                        'Anna Participant',
                        '11111111A'
                    ) + [
                        'IMPORT_BASE' => '120.00',
                        'DESC_IMPORT' => '0.00',
                    ],
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
                [
                    'inscription' => $this->student(
                        752,
                        950,
                        'COM',
                        '80.00',
                        'Biel Participant',
                        '22222222B'
                    ) + [
                        'IMPORT_BASE' => '100.00',
                        'DESC_IMPORT' => '20.00',
                    ],
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
            ],
        ];
    }

    private function usocSnapshot(): array
    {
        return [
            'inscription' => $this->student(
                880,
                980,
                'COM',
                '75.00',
                'Alumna USOC',
                '12345678Z'
            ) + [
                'TIPUS_DESC' => 4,
                'VALID_DESC' => 1,
            ],
            'course' => [
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
            'payment' => [
                'idpag' => 980,
                'amount' => '75.00',
            ],
            'usoc' => [
                'student_amount' => '75.00',
                'entity_amount' => '25.00',
                'base_amount' => '100.00',
                'discount_amount' => '25.00',
            ],
        ];
    }

    private function student(
        int $id,
        int $idpag,
        string $course,
        string $amount,
        string $fullName,
        string $nif,
        ?string $email = null
    ): array {
        [$name, $surname] = array_pad(
            explode(' ', $fullName, 2),
            2,
            'Test'
        );

        return [
            'ID' => $id,
            'ANY' => 2026,
            'MES' => '06',
            'CURS' => $course,
            'NOM' => $name,
            'COGNOMS' => $surname,
            'DNI' => $nif,
            'CORREU' => $email ?? strtolower($course) . $id . '@example.test',
            'ADRECA' => 'Carrer Test 1',
            'Codi_Postal' => '08001',
            'Poblacio' => 'Barcelona',
            'A_PAGAR' => $amount,
            'TOTAL' => $amount,
            'PAGAMENT' => 1,
            'IDPAG' => $idpag,
            'FACTURA_RELACIONADA' => 10000 + $id,
            'FRACCIO' => 0,
            'FRACCIONAT' => 0,
        ];
    }
}
