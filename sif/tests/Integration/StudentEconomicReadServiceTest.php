<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Service\StudentEconomicReadService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class StudentEconomicReadServiceTest
{
    public function testReadModelAggregatesPersonGraphIncludingInvoiceLessMovements(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollmentFixture($db);
        $fixture = $this->createEconomicFixture($db);

        $result = $this->service($db)->view(
            $this->actor('FULL'),
            42,
            $this->auditContext('economic-full')
        );

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['read_only']);
        Assert::same('DNI', $result['person']['identity_basis']);
        Assert::same([42, 43], $result['person']['enrollment_ids']);
        Assert::same(2, count($result['enrollments']));

        $invoiceUuids = array_map(
            static fn (array $view): string => (string) $view['invoice']['uuid_factura'],
            $result['invoices']
        );
        Assert::same(true, in_array($fixture['invoice_a'], $invoiceUuids, true));
        Assert::same(true, in_array($fixture['invoice_b'], $invoiceUuids, true));
        Assert::same(true, in_array($fixture['rectification'], $invoiceUuids, true));
        Assert::same(1, count($result['before_payment_invoices']));

        $paymentUuids = array_column($result['payments'], 'UUID_PAYMENT');
        Assert::same(true, in_array($fixture['invoice_less_payment'], $paymentUuids, true));
        Assert::same(true, in_array($fixture['pending_payment'], $paymentUuids, true));
        Assert::same(1, count($result['refunds']));
        Assert::same(1, count($result['compensations']));
        Assert::same(1, count($result['enrollment_transfers']));
        Assert::same(1, count($result['credit_balances']));

        Assert::same('30.00', $result['summary']['active_credit']);
        Assert::same('20.00', $result['summary']['used_credit']);
        Assert::same('90.00', $result['summary']['enrollment_fund_available']);
        Assert::same('120.00', $result['summary']['invoice_outstanding_total']);

        $balances = [];
        foreach ($result['fund_balances'] as $balance) {
            $balances[(int) $balance['id_insc']] = $balance;
        }
        Assert::same('40.00', $balances[42]['available_amount']);
        Assert::same('50.00', $balances[43]['available_amount']);
        Assert::same('OK', $balances[42]['integrity_status']);

        Assert::same(1, count($result['pending_review']['payment_transactions']));
        Assert::same($fixture['pending_payment'], $result['pending_review']['payment_transactions'][0]['UUID_PAYMENT']);
        Assert::same(1, count($result['pending_review']['payment_actions']));

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'STUDENT_ECONOMIC_VIEW'
                   AND RESOURCE_ID = 'INSC:42'"
            )->fetchColumn()
        );
        Assert::same(
            count($result['payments']),
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_action_event
                 WHERE ACTION = 'VIEW'
                   AND REASON_CODE = 'UC42_ECONOMIC_READ'"
            )->fetchColumn()
        );
    }

    public function testMinimalProjectionRedactsIdentityAndProviderDetails(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollmentFixture($db);
        $this->createEconomicFixture($db);

        $result = $this->service($db)->view(
            $this->actor('MINIMAL'),
            42,
            $this->auditContext('economic-minimal')
        );

        Assert::same('MINIMAL', $result['projection']);
        Assert::same(false, array_key_exists('DNI', $result['enrollments'][0]));
        Assert::same(false, array_key_exists('CORREU', $result['enrollments'][0]));
        Assert::same(false, array_key_exists('PROVIDER_REF', $result['payments'][0]));
        Assert::same(false, array_key_exists('HOLDER_NIF_CIF', $result['credit_balances'][0]));
        Assert::same(true, count($result['fact_rels']) >= 2);
        Assert::same(false, array_key_exists('IDPAG', $result['fact_rels'][0]));
        Assert::same(false, array_key_exists('DS_ORDER', $result['fact_rels'][0]));
        Assert::same(true, count($result['invoice_rectifications']) >= 1);
        Assert::same(false, array_key_exists('MOTIU', $result['invoice_rectifications'][0]));
        Assert::same(false, array_key_exists('DETAILS', $result['invoice_rectifications'][0]));
        Assert::same([], $result['invoice_outstanding']);
        Assert::same(null, $result['summary']['invoice_outstanding_total']);

        foreach ($result['invoices'] as $invoiceView) {
            Assert::same(false, array_key_exists('billing', $invoiceView['invoice']));
            Assert::same(false, array_key_exists('totals', $invoiceView['invoice']));
        }
    }

    public function testMissingEconomicScopeFailsClosedAndAuditsRejection(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollmentFixture($db);

        Assert::throws(
            SifException::class,
            fn () => $this->service($db)->view(
                [
                    'actor_id' => 'operator-test',
                    'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
                ],
                42,
                $this->auditContext('economic-denied')
            ),
            403
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'STUDENT_ECONOMIC_VIEW'"
            )->fetchColumn()
        );
        Assert::same(['REQUESTED', 'REJECTED'], $db->query(
            "SELECT RESULT FROM payment_action_event WHERE ACTION = 'SEARCH' ORDER BY ID"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testStrongDocumentIdentityDoesNotMergeSameEmailWithDifferentDocument(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollmentFixture($db);
        $db->prepare(
            'INSERT INTO inscripcions
             (ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            44,
            'Altra',
            'Persona',
            'person@example.test',
            '99999999R',
            '600000003',
            'Carrer 3',
            '08003',
            'Barcelona',
            'DOCENT',
            'GRAU',
        ]);

        $result = $this->service($db)->view(
            $this->actor('FULL'),
            42,
            $this->auditContext('economic-identity')
        );

        Assert::same([42, 43], $result['person']['enrollment_ids']);
    }

    public function testEmailAndNameDoNotAuthorizeEconomicExpansion(): void
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT NOT NULL PRIMARY KEY,
                NOM VARCHAR(100) NULL,
                COGNOMS VARCHAR(150) NULL,
                CORREU VARCHAR(190) NULL,
                DNI VARCHAR(30) NULL,
                TELEFON VARCHAR(30) NULL,
                ADRECA VARCHAR(255) NULL,
                Codi_Postal VARCHAR(20) NULL,
                Poblacio VARCHAR(120) NULL,
                PERFIL VARCHAR(120) NULL,
                Titulacio VARCHAR(180) NULL
            )'
        );
        $insert = $db->prepare(
            'INSERT INTO inscripcions
             (ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            50, 'Persona', 'Sense DNI', 'shared@example.test', '',
            '600000050', 'Carrer 50', '08050', 'Barcelona', 'DOCENT', 'GRAU',
        ]);
        $insert->execute([
            51, 'Persona', 'Sense DNI', 'shared@example.test', '',
            '600000051', 'Carrer 51', '08051', 'Barcelona', 'DOCENT', 'GRAU',
        ]);
        $insert->execute([
            52, 'Familiar', 'Diferent', 'shared@example.test', '',
            '600000052', 'Carrer 52', '08052', 'Barcelona', 'DOCENT', 'GRAU',
        ]);

        $result = $this->service($db)->view(
            $this->actor('FULL'),
            50,
            $this->auditContext('economic-email-name')
        );

        Assert::same('ENROLLMENT_ONLY', $result['person']['identity_basis']);
        Assert::same([50], $result['person']['enrollment_ids']);
    }


    public function testCreditOwnershipRequiresEnrollmentHolderAndProvenance(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyEnrollmentFixture($db);
        $economic = $this->createEconomicFixture($db);
        $insert = $db->prepare(
            "INSERT INTO credit_balance
             (UUID_CREDIT,HOLDER_TYPE,HOLDER_ID,HOLDER_NIF_CIF,HOLDER_NOM_RAO,
              IMPORT_ORIGINAL,IMPORT_DISPONIBLE,SOURCE_TYPE,SOURCE_ID,UUID_FACTURA_ORIGEN,ESTAT)
             VALUES (?,?,?,?,?,'99.00','99.00',?,?,?,'ACTIVE')"
        );
        // Same document, unrelated legacy person; same document and linked
        // origin but company/payer ownership; another enrollment's holder ID.
        $insert->execute(['bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','PERSON',null,'00000000T','Other', 'LEGACY',null,null]);
        $insert->execute(['cccccccc-cccc-4ccc-8ccc-cccccccccccc','ENTITY',null,'00000000T','Company', 'INSCRIPCIO',42,$economic['invoice_a']]);
        $insert->execute(['dddddddd-dddd-4ddd-8ddd-dddddddddddd','INSCRIPCIO',99,'00000000T','Other', 'INSCRIPCIO',42,$economic['invoice_a']]);
        $insert->execute(['eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee','PAYER',null,'00000000T','Gift buyer', 'INSCRIPCIO',42,$economic['invoice_a']]);
        $insert->execute(['ffffffff-ffff-4fff-8fff-ffffffffffff','INSCRIPCIO',42,'00000000T','Person', 'LEGACY',null,null]);

        foreach (['FULL', 'MINIMAL'] as $projection) {
            $result = $this->service($db)->view($this->actor($projection), 42,
                $this->auditContext('credit-ownership-' . $projection));
            Assert::same(['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'], array_column($result['credit_balances'], 'UUID_CREDIT'));
            Assert::same('30.00', $result['summary']['active_credit']);
            Assert::same($projection === 'FULL', $result['pending_review']['credit_attribution_requires_review']);
        }

        $actor = $this->actor('FULL');
        $actor['student_economic_scope'] = ['projection' => 'FULL', 'enrollments' => [42 => 'FULL', 43 => 'MINIMAL']];
        $result = $this->service($db)->view($actor, 42, $this->auditContext('credit-restricted'));
        Assert::same([42], $result['person']['enrollment_ids']);
        Assert::same(false, $result['pending_review']['credit_attribution_requires_review']);
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    private function service(\PDO $db): StudentEconomicReadService
    {
        $uuid = new UuidGenerator();

        return new StudentEconomicReadService(
            $db,
            $db,
            new StudentEconomicReadRepository(),
            new InvoiceQueryService(
                $db,
                new InvoiceReadRepository(),
                new ResolvedInvoiceVisibilityPolicy()
            ),
            new SifAuditEventRepository($uuid),
            new PaymentActionEventRepository($uuid)
        );
    }

    private function actor(string $projection): array
    {
        return [
            'actor_id' => 'operator-test',
            'student_economic_scope' => [
                'all' => true,
                'projection' => $projection,
            ],
            'student_economic_scope_role' => $projection === 'FULL' ? 'FACTURACIO' : 'SUPORT',
            'invoice_scope' => [
                'all' => true,
                'projection' => $projection,
            ],
        ];
    }

    private function auditContext(string $correlation): array
    {
        return [
            'request_id' => '11111111-1111-4111-8111-111111111111',
            'correlation_id' => $correlation,
            'source_environment' => 'TEST',
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
        ];
    }

    private function createLegacyEnrollmentFixture(\PDO $db): void
    {
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT NOT NULL PRIMARY KEY,
                NOM VARCHAR(100) NULL,
                COGNOMS VARCHAR(150) NULL,
                CORREU VARCHAR(190) NULL,
                DNI VARCHAR(30) NULL,
                TIPUS_DOCUMENT VARCHAR(30) NULL DEFAULT 'DNI',
                PAIS_EMISSOR_DOCUMENT CHAR(2) NULL DEFAULT 'ES',
                TELEFON VARCHAR(30) NULL,
                ADRECA VARCHAR(255) NULL,
                Codi_Postal VARCHAR(20) NULL,
                Poblacio VARCHAR(120) NULL,
                PERFIL VARCHAR(120) NULL,
                Titulacio VARCHAR(180) NULL
            )'
        );

        $insert = $db->prepare(
            'INSERT INTO inscripcions
             (ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            42,
            'Persona',
            'Prova',
            'person@example.test',
            '00000000T',
            '600000001',
            'Carrer 1',
            '08001',
            'Barcelona',
            'DOCENT',
            'GRAU',
        ]);
        $insert->execute([
            43,
            'Persona',
            'Prova',
            'person+old@example.test',
            '00000000T',
            '600000002',
            'Carrer 2',
            '08002',
            'Barcelona',
            'DOCENT',
            'GRAU',
        ]);
        $insert->execute([
            99,
            'No',
            'Relacionada',
            'other@example.test',
            '11111111H',
            '600000099',
            'Carrer 99',
            '08099',
            'Barcelona',
            'DOCENT',
            'GRAU',
        ]);
    }

    private function createEconomicFixture(\PDO $db): array
    {
        $invoiceService = IssueInvoiceTest::serviceFor($db);

        $invoiceA = $invoiceService->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'READMODEL|INVOICE|A',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 42,
                'factura_relacionada' => 420,
                'idpag' => 420,
                'ds_order' => 'READMODEL-A',
                'visible_alumne' => 1,
            ]],
            'lines' => [[
                'source_id' => 42,
            ]],
            'payment' => [
                'idempotency_key' => 'READMODEL|PAYMENT|A',
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => '120.00',
                'movement_date' => '2026-10-01 10:00:00',
                'ds_order' => 'READMODEL-A',
                'idpag' => 420,
            ],
        ]));

        $invoiceB = $invoiceService->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'READMODEL|INVOICE|B',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 43,
                'factura_relacionada' => 430,
                'idpag' => 430,
                'ds_order' => 'READMODEL-B',
                'visible_alumne' => 1,
            ]],
            'lines' => [[
                'source_id' => 43,
            ]],
        ]));
        $db->prepare(
            'UPDATE factura SET EMESA_ABANS_COBRAMENT = 1 WHERE UUID_FACTURA = ?'
        )->execute([$invoiceB['uuid_factura']]);

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            $invoiceService
        ))->issueByUuid($db, $invoiceA['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio read model',
        ]);

        $payments = new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );

        $refund = $payments->createPayment($db, [
            'idempotency_key' => 'READMODEL|REFUND|A',
            'movement_type' => 'REFUND',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '20.00',
            'movement_date' => '2026-10-02 10:00:00',
            'provider_ref' => 'REFUND-A',
            'allocations' => [[
                'uuid_factura' => $invoiceA['uuid_factura'],
                'amount' => '20.00',
                'allocation_type' => 'REFUND',
            ]],
        ]);

        $compensation = $payments->createPayment($db, [
            'idempotency_key' => 'READMODEL|COMPENSATION|B',
            'movement_type' => 'COMPENSATION',
            'method' => 'COMPENSACIO',
            'source_channel' => 'INTRANET',
            'amount' => '20.00',
            'movement_date' => '2026-10-02 11:00:00',
            'provider_ref' => 'credit-readmodel',
            'allocations' => [[
                'uuid_factura' => $invoiceB['uuid_factura'],
                'amount' => '20.00',
                'allocation_type' => 'CREDIT_COMPENSATION',
            ]],
        ]);

        $invoiceLess = $payments->createPayment($db, [
            'idempotency_key' => 'READMODEL|INVOICELESS',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '15.00',
            'movement_date' => '2026-10-02 12:00:00',
            'provider_ref' => 'INVOICELESS',
            'allocations' => [],
        ]);

        $pending = $payments->createPayment($db, [
            'idempotency_key' => 'READMODEL|PENDING',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '5.00',
            'movement_date' => '2026-10-02 13:00:00',
            'provider_ref' => 'PENDING',
            'allocations' => [],
        ]);
        $db->prepare(
            "UPDATE payment_transaction SET ESTAT = 'PENDING' WHERE UUID_PAYMENT = ?"
        )->execute([$pending['uuid_payment']]);

        $creditUuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $db->prepare(
            "INSERT INTO credit_balance (
                UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER, ESTAT
             ) VALUES (?, 'INSCRIPCIO', ?, ?, ?, '50.00', '30.00',
                       'INSCRIPCIO', ?, ?, NULL, NULL, 'ACTIVE')"
        )->execute([
            $creditUuid,
            42,
            '00000000T',
            'Persona Prova',
            42,
            $invoiceA['uuid_factura'],
        ]);

        $lineA = (int) $db->query(
            "SELECT ID FROM factura_linia
             WHERE UUID_FACTURA = " . $db->quote($invoiceA['uuid_factura']) . "
             ORDER BY ID LIMIT 1"
        )->fetchColumn();
        $lineB = (int) $db->query(
            "SELECT ID FROM factura_linia
             WHERE UUID_FACTURA = " . $db->quote($invoiceB['uuid_factura']) . "
             ORDER BY ID LIMIT 1"
        )->fetchColumn();

        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000001',
            'key' => 'READMODEL|FUND|CHARGE-A',
            'type' => 'EXTERNAL_ALLOCATION',
            'order' => 1,
            'payment' => $invoiceA['uuid_payment'],
            'invoice' => $invoiceA['uuid_factura'],
            'line' => $lineA,
            'origin' => null,
            'destination' => 42,
            'amount' => '120.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000002',
            'key' => 'READMODEL|FUND|REFUND-A',
            'type' => 'REFUND_EXIT',
            'order' => 2,
            'payment' => $refund['uuid_payment'],
            'invoice' => $invoiceA['uuid_factura'],
            'line' => null,
            'origin' => 42,
            'destination' => null,
            'amount' => '20.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000003',
            'key' => 'READMODEL|FUND|CREDIT-A',
            'type' => 'CREDIT_CREATE',
            'order' => 3,
            'payment' => null,
            'credit' => $creditUuid,
            'invoice' => $invoiceA['uuid_factura'],
            'line' => null,
            'origin' => 42,
            'destination' => null,
            'amount' => '50.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000004',
            'key' => 'READMODEL|FUND|TRANSFER',
            'type' => 'INTERNAL_TRANSFER',
            'order' => 4,
            'payment' => null,
            'invoice' => null,
            'line' => null,
            'origin' => 42,
            'destination' => 43,
            'amount' => '10.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000005',
            'key' => 'READMODEL|FUND|COMP-B',
            'type' => 'COMPENSATION_ALLOCATION',
            'order' => 1,
            'payment' => $compensation['uuid_payment'],
            'credit' => $creditUuid,
            'invoice' => $invoiceB['uuid_factura'],
            'line' => $lineB,
            'origin' => null,
            'destination' => 43,
            'amount' => '20.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000006',
            'key' => 'READMODEL|FUND|INVOICELESS',
            'type' => 'EXTERNAL_ALLOCATION',
            'order' => 2,
            'payment' => $invoiceLess['uuid_payment'],
            'invoice' => null,
            'line' => null,
            'origin' => null,
            'destination' => 43,
            'amount' => '15.00',
        ]);
        $this->insertFund($db, [
            'uuid' => '10000000-0000-4000-8000-000000000007',
            'key' => 'READMODEL|FUND|PENDING',
            'type' => 'EXTERNAL_ALLOCATION',
            'order' => 3,
            'payment' => $pending['uuid_payment'],
            'invoice' => null,
            'line' => null,
            'origin' => null,
            'destination' => 43,
            'amount' => '5.00',
        ]);

        (new PaymentActionEventRepository(new UuidGenerator()))->append($db, [
            'uuid_payment' => $pending['uuid_payment'],
            'request_id' => '22222222-2222-4222-8222-222222222222',
            'correlation_id' => 'pending-review',
            'action' => 'MARK_PENDING_REVIEW',
            'result' => 'QUEUED',
            'is_terminal' => true,
            'source_environment' => 'TEST',
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
            'actor_id' => 'operator-test',
            'actor_role' => 'FACTURACIO',
            'reason_code' => 'TEST_PENDING',
            'occurred_at' => '2026-10-02 13:01:00.000000',
        ]);

        return [
            'invoice_a' => $invoiceA['uuid_factura'],
            'invoice_b' => $invoiceB['uuid_factura'],
            'rectification' => $rectification['uuid_factura'],
            'invoice_less_payment' => $invoiceLess['uuid_payment'],
            'pending_payment' => $pending['uuid_payment'],
        ];
    }

    private function insertFund(\PDO $db, array $row): void
    {
        $db->prepare(
            'INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)'
        )->execute([
            $row['uuid'],
            $row['key'],
            $row['type'],
            $row['order'],
            $row['payment'] ?? null,
            $row['credit'] ?? null,
            $row['invoice'] ?? null,
            $row['line'] ?? null,
            $row['origin'] ?? null,
            $row['destination'] ?? null,
            $row['amount'],
            'EUR',
            'read-model-test',
            'student economic test fixture',
        ]);
    }
}
