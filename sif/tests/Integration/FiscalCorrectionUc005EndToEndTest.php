<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionClassifier;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalCorrectionUc005EndToEndTest
{
    public function testAuthorizedUc74DecisionFeedsUc005PreviewAndAtomicConfirm(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|UC005|E2E|ORIGINAL',
            ])
        );

        $correction = [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial curs',
        ];
        $approval = [
            'reason_code' => 'AMOUNT_DECREASE',
            'invoice_type' => 'R1',
            'rectification_mode' => 'DIFERENCIES',
        ];

        $decision = $this->classifier($db)->approveRectification(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1'),
            $original['uuid_factura'],
            $correction,
            $approval,
            ['correlation_id' => 'uc074-uc005-e2e']
        );

        Assert::same(true, $decision['ok']);
        Assert::same(false, $decision['idempotency_reused']);

        $classification = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(),
            null,
            'DEC-AEAT-CORR-2026-10-04',
            'TEST',
            true
        ))->resolve(
            $db,
            $decision['decision_event_uuid'],
            $original['uuid_factura'],
            $correction
        );

        Assert::same(
            $decision['decision_event_uuid'],
            $classification['decision_event_uuid']
        );
        Assert::same('R1', $classification['invoice_type']);
        Assert::same(
            $decision['source_fingerprint'],
            $classification['source_fingerprint']
        );

        $commands = $this->commands($db);
        $preview = $commands->preview(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2'),
            $original['uuid_factura'],
            $correction,
            $classification,
            ['correlation_id' => 'uc074-uc005-e2e']
        );

        Assert::same(true, $preview['ok']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/', $preview['fingerprint']);
        Assert::same(
            $decision['decision_event_uuid'],
            $preview['classification']['decision_event_uuid']
        );

        $confirmed = $commands->confirm(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3'),
            $original['uuid_factura'],
            $correction,
            $classification,
            $preview['fingerprint'],
            ['correlation_id' => 'uc074-uc005-e2e']
        );

        Assert::same(true, $confirmed['ok']);
        Assert::same(false, $confirmed['idempotency_reused']);
        Assert::same(
            $decision['decision_event_uuid'],
            $confirmed['classification']['decision_event_uuid']
        );

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                   AND RESULT = 'SUCCEEDED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'FISCAL_CORRECTION_CLASSIFICATION'
                   AND STATUS = 'APPROVED'
                   AND FISCAL_IMPACT = 'RECTIFICATION'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'RECTIFICATION'
                   AND STATUS = 'COMMITTED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'RECTIFICATION_CONFIRM'
                   AND RESULT = 'SUCCEEDED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')
                ->fetchColumn()
        );
        Assert::same(
            'RECTIFIED',
            (string) $db->query(
                "SELECT ESTAT_FACTURA FROM factura WHERE TIPUS_SERIE = 'A' LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R'"
            )->fetchColumn()
        );
        Assert::same(
            3,
            (int) $db->query(
                "SELECT COUNT(*) FROM document_job WHERE STATUS = 'PENDING'
                 AND GENERATOR_VERSION = 'uc005-e2e-documents-v1'"
            )->fetchColumn()
        );
        Assert::same(
            'PDF,QR,XML',
            (string) $db->query(
                "SELECT GROUP_CONCAT(DOCUMENT_TYPE ORDER BY DOCUMENT_TYPE SEPARATOR ',')
                 FROM document_job WHERE GENERATOR_VERSION = 'uc005-e2e-documents-v1'"
            )->fetchColumn()
        );

        $confirmJson = (string) $db->query(
            "SELECT CHANGESET_JSON
             FROM sif_audit_event
             WHERE ACTION = 'RECTIFICATION_CONFIRM'
               AND RESULT = 'SUCCEEDED'
             ORDER BY ID DESC
             LIMIT 1"
        )->fetchColumn();
        $confirmChangeset = json_decode(
            $confirmJson,
            true,
            64,
            JSON_THROW_ON_ERROR
        );
        Assert::same(
            $decision['decision_event_uuid'],
            $confirmChangeset['classification']['decision_event_uuid']
        );
        Assert::same(
            $decision['source_fingerprint'],
            $confirmChangeset['classification']['source_fingerprint']
        );
    }

    public function testSubstitutionPersistsCorrectedBillingWithoutMutatingOriginal(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|UC005|SUBSTITUTION-BILLING',
            ])
        );

        $correction = [
            'amount' => '120.00',
            'reason' => 'CANVI_RECEPTOR',
            'mode' => 'SUBSTITUCIO',
            'concept' => 'Rectificacio amb receptor corregit',
            'billing' => [
                'name' => 'Empresa Corregida, SL',
                'nif' => 'B12345678',
                'address' => 'Carrer Nou 25',
                'cp' => '08002',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'facturacio@example.test',
            ],
        ];

        $decision = $this->classifier($db)->approveRectification(
            $this->actor('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1'),
            $original['uuid_factura'],
            $correction,
            [
                'reason_code' => 'RECIPIENT_CORRECTION',
                'invoice_type' => 'R4',
                'rectification_mode' => 'SUBSTITUCIO',
            ],
            ['correlation_id' => 'uc074-uc005-substitution-billing']
        );

        $classification = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(),
            null,
            'DEC-AEAT-CORR-2026-10-04',
            'TEST',
            true
        ))->resolve(
            $db,
            $decision['decision_event_uuid'],
            $original['uuid_factura'],
            $correction
        );

        $commands = $this->commands($db);
        $preview = $commands->preview(
            $this->actor('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2'),
            $original['uuid_factura'],
            $correction,
            $classification,
            ['correlation_id' => 'uc074-uc005-substitution-billing']
        );

        Assert::same('Empresa Corregida, SL', $preview['billing']['name']);
        Assert::same('B12345678', $preview['billing']['nif']);
        Assert::same('SUBSTITUCIO', $preview['classification']['rectification_mode']);

        $confirmed = $commands->confirm(
            $this->actor('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3'),
            $original['uuid_factura'],
            $correction,
            $classification,
            $preview['fingerprint'],
            ['correlation_id' => 'uc074-uc005-substitution-billing']
        );

        Assert::same(true, $confirmed['ok']);

        $originalBilling = $db->prepare(
            'SELECT BILLING_NOM_RAO, BILLING_NIF_CIF
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $originalBilling->execute([$original['uuid_factura']]);
        $originalRow = $originalBilling->fetch(\PDO::FETCH_ASSOC);
        Assert::same('Client Exemple', $originalRow['BILLING_NOM_RAO']);
        Assert::same('12345678Z', $originalRow['BILLING_NIF_CIF']);

        $rectified = $db->query(
            "SELECT UUID_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF,
                    BILLING_ADRECA, BILLING_CP, BILLING_POBLACIO,
                    BILLING_PROVINCIA, BILLING_PAIS, BILLING_EMAIL
             FROM factura
             WHERE TIPUS_SERIE = 'R'
             ORDER BY ID DESC
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('Empresa Corregida, SL', $rectified['BILLING_NOM_RAO']);
        Assert::same('B12345678', $rectified['BILLING_NIF_CIF']);
        Assert::same('Carrer Nou 25', $rectified['BILLING_ADRECA']);
        Assert::same('08002', $rectified['BILLING_CP']);
        Assert::same('Barcelona', $rectified['BILLING_POBLACIO']);
        Assert::same('Barcelona', $rectified['BILLING_PROVINCIA']);
        Assert::same('ES', $rectified['BILLING_PAIS']);
        Assert::same('facturacio@example.test', $rectified['BILLING_EMAIL']);

        $record = $db->prepare(
            "SELECT PAYLOAD_JSON
             FROM factura_registres
             WHERE UUID_FACTURA = ?
               AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY FISCAL_ORDER DESC
             LIMIT 1"
        );
        $record->execute([$rectified['UUID_FACTURA']]);
        $payload = json_decode(
            (string) $record->fetchColumn(),
            true,
            128,
            JSON_THROW_ON_ERROR
        );
        $aeatRecord = $payload['aeat']['record'] ?? [];

        Assert::same('R4', $aeatRecord['TipoFactura']);
        Assert::same('S', $aeatRecord['TipoRectificativa']);
        Assert::same('120.00', $aeatRecord['ImporteTotal']);
        Assert::same('120.00', $aeatRecord['ImporteRectificacion']['BaseRectificada']);
        Assert::same('0.00', $aeatRecord['ImporteRectificacion']['CuotaRectificada']);
    }

    public function testConfirmRollsBackWhenAeatStateChangesAfterPreview(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|UC005|AEAT-RACE',
            ])
        );

        $correction = [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ];
        $decision = $this->classifier($db)->approveRectification(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa6'),
            $original['uuid_factura'],
            $correction,
            [
                'reason_code' => 'AMOUNT_DECREASE',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ]
        );

        $classification = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(),
            null,
            'DEC-AEAT-CORR-2026-10-04',
            'TEST',
            true
        ))->resolve(
            $db,
            $decision['decision_event_uuid'],
            $original['uuid_factura'],
            $correction
        );

        $commands = $this->commands($db);
        $preview = $commands->preview(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa7'),
            $original['uuid_factura'],
            $correction,
            $classification
        );

        $db->prepare(
            "UPDATE factura SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);
        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED'
             WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => $commands->confirm(
                $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa8'),
                $original['uuid_factura'],
                $correction,
                $classification,
                $preview['fingerprint']
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')
                ->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query("SELECT COUNT(*) FROM document_job
                WHERE GENERATOR_VERSION = 'uc005-e2e-documents-v1'")
                ->fetchColumn()
        );
    }

    public function testUc005RejectsDecisionWhenApprovedOriginalSourceWasMutated(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|UC005|SOURCE-STALE',
            ])
        );

        $correction = [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ];
        $decision = $this->classifier($db)->approveRectification(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa4'),
            $original['uuid_factura'],
            $correction,
            [
                'reason_code' => 'AMOUNT_DECREASE',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ]
        );

        $db->prepare(
            'UPDATE factura SET BILLING_NOM_RAO = ? WHERE UUID_FACTURA = ?'
        )->execute([
            'Mutacio posterior a aprovacio',
            $original['uuid_factura'],
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new FiscalCorrectionDecisionResolver(
                new FiscalCorrectionDecisionRepository(),
                new FiscalCorrectionDecisionGuard(),
                null,
                'DEC-AEAT-CORR-2026-10-04',
                'TEST',
                true
            ))->resolve(
                $db,
                $decision['decision_event_uuid'],
                $original['uuid_factura'],
                $correction
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R'"
            )->fetchColumn()
        );
    }

    public function testUc005RejectsDecisionWhenAeatBecomesRejectedAfterApproval(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|UC005|AEAT-REJECTED-AFTER-APPROVAL',
            ])
        );

        $correction = [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ];
        $decision = $this->classifier($db)->approveRectification(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa5'),
            $original['uuid_factura'],
            $correction,
            [
                'reason_code' => 'AMOUNT_DECREASE',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ]
        );

        $db->prepare(
            "UPDATE factura SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);
        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED'
             WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => (new FiscalCorrectionDecisionResolver(
                new FiscalCorrectionDecisionRepository(),
                new FiscalCorrectionDecisionGuard(),
                null,
                'DEC-AEAT-CORR-2026-10-04',
                'TEST',
                true
            ))->resolve(
                $db,
                $decision['decision_event_uuid'],
                $original['uuid_factura'],
                $correction
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R'"
            )->fetchColumn()
        );
    }

    private function classifier(\PDO $db): FiscalCorrectionClassifier
    {
        return new FiscalCorrectionClassifier(
            $db,
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalCorrectionDecisionRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(),
            new ManualRectificationPayloadBuilder(),
            new RectificationDecisionFingerprint(),
            'test',
            'DEC-AEAT-CORR-2026-10-04'
        );
    }

    private function commands(\PDO $db): RectificationCommandService
    {
        $invoices = new ManualPaymentInvoiceRepository();
        $builder = new ManualRectificationPayloadBuilder();

        return new RectificationCommandService(
            $db,
            $invoices,
            $builder,
            new ManualRectificationService(
                $invoices,
                new RectificationRepository(),
                $builder,
                IssueInvoiceTest::serviceFor($db)
            ),
            new FiscalCorrectionDecisionGuard(),
            new PayloadIdempotencyValidator(),
            new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()),
            'test',
            null, // Existing service API: optional AeatRectificationMapper
            new DocumentJobRepository(new UuidGenerator()),
            'uc005-e2e-documents-v1',
            true // The UC-005 production boundary requires a source fingerprint
        );
    }

    private function actor(string $requestId): array
    {
        return [
            'actor_id' => 'responsable-fiscal',
            'roles' => ['FACTURACIO'],
            'request_id' => $requestId,
            'source_channel' => 'INTERNAL_API',
            'fiscal_correction_role' => 'FACTURACIO',
            'fiscal_correction_scope' => [
                'approve_rectification' => true,
            ],
            'rectification_role' => 'FACTURACIO',
            'rectification_scope' => [
                'preview' => true,
                'issue' => true,
            ],
        ];
    }
}
