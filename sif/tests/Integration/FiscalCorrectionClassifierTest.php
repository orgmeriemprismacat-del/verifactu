<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionClassifier;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalCorrectionClassifierTest
{
    public function testAuthorizedHumanApprovalPersistsExecutableUc74Decision(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|RECTIFICATION',
        ]));

        $correction = $this->correction();
        $result = $this->classifier($db)->approveRectification(
            $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a001'),
            $issued['uuid_factura'],
            $correction,
            $this->approval(),
            ['correlation_id' => 'uc074-classify-rectification']
        );

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['decision_event_uuid']);
        Assert::same('RECTIFICATION', $result['classification']['decision']);
        Assert::same('UC-74', $result['classification']['source_uc']);
        Assert::same('DEC-AEAT-CORR-2026-10-04', $result['classification']['policy_version']);

        $event = $db->query(
            "SELECT ACTION, RESULT, RESOURCE_ID, ACTOR_TYPE, ACTOR_ROLE, REASON_CODE, CHANGESET_JSON
             FROM sif_audit_event
             WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('FISCAL_CORRECTION_CLASSIFIED', $event['ACTION']);
        Assert::same('SUCCEEDED', $event['RESULT']);
        Assert::same($issued['uuid_factura'], $event['RESOURCE_ID']);
        Assert::same('HUMAN', $event['ACTOR_TYPE']);
        Assert::same('FACTURACIO', $event['ACTOR_ROLE']);
        Assert::same('AMOUNT_DECREASE', $event['REASON_CODE']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'FISCAL_CORRECTION_CLASSIFICATION'
                   AND STATUS = 'APPROVED'
                   AND FISCAL_IMPACT = 'RECTIFICATION'"
            )->fetchColumn()
        );

        $changeset = json_decode(
            (string) $event['CHANGESET_JSON'],
            true,
            64,
            JSON_THROW_ON_ERROR
        );
        Assert::same('HUMAN_AUTHORIZED', $changeset['approval']['mode']);
        Assert::same(true, $changeset['approval']['validated_executable_for_uc005']);
        Assert::matchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            (string) ($changeset['source_fingerprint'] ?? '')
        );
        $expectedCorrection = $correction;
        $storedCorrection = $changeset['correction'];
        ksort($expectedCorrection, SORT_STRING);
        ksort($storedCorrection, SORT_STRING);
        Assert::same($expectedCorrection, $storedCorrection);

        $resolved = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard()
        ))->resolve(
            $db,
            $result['decision_event_uuid'],
            $issued['uuid_factura'],
            $correction
        );

        Assert::same('R1', $resolved['invoice_type']);
        Assert::same('DIFERENCIES', $resolved['rectification_mode']);
    }

    public function testEquivalentApprovalReusesSameDecisionEvent(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|IDEMPOTENT',
        ]));
        $classifier = $this->classifier($db);

        $first = $classifier->approveRectification(
            $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a002'),
            $issued['uuid_factura'],
            $this->correction(),
            $this->approval()
        );
        $second = $classifier->approveRectification(
            $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a003'),
            $issued['uuid_factura'],
            $this->correction(),
            $this->approval()
        );

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['decision_event_uuid'], $second['decision_event_uuid']);
        Assert::matchesRegularExpression(
            '/^[0-9a-f-]{36}$/',
            $second['reuse_audit_event_uuid']
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFICATION_REUSED'
                   AND RESULT = 'REUSED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'FISCAL_CORRECTION_CLASSIFICATION'
                   AND STATUS = 'REUSED'"
            )->fetchColumn()
        );
    }

    public function testRejectsActorThatOnlyHasUc005RectificationScope(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|SEPARATE-SCOPE',
        ]));

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                [
                    'actor_id' => 'uc005-only-operator',
                    'request_id' => '7bbdfe22-4e6d-4aa2-97fb-115451c7a012',
                    'source_channel' => 'INTERNAL_API',
                    'rectification_role' => 'FACTURACIO',
                    'rectification_scope' => [
                        'preview' => true,
                        'issue' => true,
                    ],
                ],
                $issued['uuid_factura'],
                $this->correction(),
                $this->approval()
            ),
            403
        );
    }

    public function testRejectsOversizedAuditActorBeforePersistence(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|ACTOR-BOUND',
        ]));

        $actor = $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a015');
        $actor['actor_id'] = str_repeat('x', 121);

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $actor,
                $issued['uuid_factura'],
                $this->correction(),
                $this->approval()
            ),
            403
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
    }

    public function testRejectsCallerOwnedPolicyOrDecisionFields(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|POLICY-OWNERSHIP',
        ]));

        $approval = $this->approval();
        $approval['policy_version'] = 'caller-policy';

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a004'),
                $issued['uuid_factura'],
                $this->correction(),
                $approval
            ),
            422
        );
    }

    public function testRejectsNativeAeatOrUnknownCorrectionFields(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|NATIVE-AEAT',
        ]));

        $correction = $this->correction();
        $correction['aeat_fields'] = ['TipoFactura' => 'R1'];

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a005'),
                $issued['uuid_factura'],
                $correction,
                $this->approval()
            ),
            422
        );
    }

    public function testRejectsOversizedAndUnknownNestedApprovalPayload(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|BOUNDS',
        ]));

        $oversized = $this->correction();
        $oversized['reason'] = str_repeat('X', 81);

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a007'),
                $issued['uuid_factura'],
                $oversized,
                $this->approval()
            ),
            422
        );

        $billing = $this->correction();
        $billing['mode'] = 'SUBSTITUCIO';
        $billing['billing'] = [
            'name' => 'Client Corregit',
            'nif' => '12345678Z',
            'unexpected' => 'not allowed',
        ];
        $approval = $this->approval();
        $approval['rectification_mode'] = 'SUBSTITUCIO';

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a008'),
                $issued['uuid_factura'],
                $billing,
                $approval
            ),
            422
        );
    }

    public function testRejectsCorrectedBillingIdentityThatAeatMapperWouldReject(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|INVALID-BILLING-ID',
        ]));

        $correction = $this->correction();
        $correction['mode'] = 'SUBSTITUCIO';
        $correction['billing'] = [
            'name' => 'Empresa Corregida, SL',
            'nif' => 'INVALID-NIF',
        ];
        $approval = $this->approval();
        $approval['rectification_mode'] = 'SUBSTITUCIO';

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a025'),
                $issued['uuid_factura'],
                $correction,
                $approval
            ),
            422
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
    }

    public function testRecipientCorrectionMustBeR4SubstitutionAndMonetaryNeutral(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|RECIPIENT-POLICY',
        ]));

        $baseCorrection = [
            'amount' => '120.00',
            'reason' => 'CANVI_RECEPTOR',
            'mode' => 'SUBSTITUCIO',
            'billing' => [
                'name' => 'Empresa Corregida, SL',
                'nif' => 'B12345678',
            ],
        ];

        $wrongType = [
            'reason_code' => 'RECIPIENT_CORRECTION',
            'invoice_type' => 'R1',
            'rectification_mode' => 'SUBSTITUCIO',
        ];
        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a026'),
                $issued['uuid_factura'],
                $baseCorrection,
                $wrongType
            ),
            422
        );

        $wrongModeCorrection = $baseCorrection;
        $wrongModeCorrection['mode'] = 'DIFERENCIES';
        $wrongMode = [
            'reason_code' => 'RECIPIENT_CORRECTION',
            'invoice_type' => 'R4',
            'rectification_mode' => 'DIFERENCIES',
        ];
        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a027'),
                $issued['uuid_factura'],
                $wrongModeCorrection,
                $wrongMode
            ),
            422
        );

        $changedAmount = $baseCorrection;
        $changedAmount['amount'] = '-40.00';
        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a028'),
                $issued['uuid_factura'],
                $changedAmount,
                [
                    'reason_code' => 'RECIPIENT_CORRECTION',
                    'invoice_type' => 'R4',
                    'rectification_mode' => 'SUBSTITUCIO',
                ]
            ),
            422
        );

        $unchangedBilling = $baseCorrection;
        $unchangedBilling['billing'] = [
            'name' => 'Client Exemple',
            'nif' => '12345678Z',
        ];
        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a029'),
                $issued['uuid_factura'],
                $unchangedBilling,
                [
                    'reason_code' => 'RECIPIENT_CORRECTION',
                    'invoice_type' => 'R4',
                    'rectification_mode' => 'SUBSTITUCIO',
                ]
            ),
            422
        );
    }

    public function testApprovesSimpleTaxedRectificationWithExplicitFiscalBlock(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|TAXED-EXPLICIT',
            'totals' => [
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'exemption_reason' => null,
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
            ],
            'lines' => [[
                'concept' => 'Servei subjecte',
                'detail' => 'Servei amb IVA',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'discount_amount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'exemption_reason' => null,
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
        ]));

        $correction = [
            'amount' => '-60.50',
            'reason' => 'AJUST_IMPORT',
            'mode' => 'DIFERENCIES',
            'fiscal' => [
                'import_base' => '-50.00',
                'taxable_base' => '-50.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '-10.50',
                'total' => '-60.50',
            ],
        ];

        $result = $this->classifier($db)->approveRectification(
            $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a009'),
            $issued['uuid_factura'],
            $correction,
            $this->approval()
        );

        Assert::same(true, $result['ok']);
        Assert::same('-50.00', $result['correction']['fiscal']['taxable_base']);
        Assert::same('-10.50', $result['correction']['fiscal']['iva_import']);
        Assert::same('-60.50', $result['correction']['fiscal']['total']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                   AND RESULT = 'SUCCEEDED'"
            )->fetchColumn()
        );
    }

    public function testRejectsAeAtRejectedOriginalBecauseItRequiresSubsanation(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|AEAT-REJECTED',
        ]));

        $db->prepare(
            "UPDATE factura SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a013'),
                $issued['uuid_factura'],
                $this->correction(),
                $this->approval()
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
    }

    public function testRejectsDivergentInvoiceAndFiscalRecordAeatState(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|AEAT-DIVERGENCE',
        ]));

        $db->prepare(
            "UPDATE factura SET ESTAT_AEAT = 'ACCEPTED' WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a014'),
                $issued['uuid_factura'],
                $this->correction(),
                $this->approval()
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
    }

    public function testRejectsR5ForF1AndBlocksF2UntilAccredited(): void
    {
        $db = TestDatabase::fresh();
        $ordinary = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|R5|F1',
            'type' => 'F1',
        ]));

        $r5 = $this->approval();
        $r5['invoice_type'] = 'R5';

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a021'),
                $ordinary['uuid_factura'],
                $this->correction(),
                $r5
            ),
            422
        );

        $f2 = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|R5|F2',
            'type' => 'F2',
        ]));

        foreach ([$this->approval(), $r5] as $f2Approval) {
            Assert::throws(
                SifException::class,
                fn () => $this->classifier($db)->approveRectification(
                    $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a022'),
                    $f2['uuid_factura'],
                    $this->correction(),
                    $f2Approval
                ),
                $f2Approval['invoice_type'] === 'R5' ? 422 : 409
            );
        }
    }

    public function testRejectsAlreadyRectificativeSourceInvoice(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC074|CLASSIFY|SOURCE-R',
            ])
        );

        $db->prepare(
            "UPDATE factura SET TIPUS_SERIE = 'R', TIPUS_FACTURA = 'R4'
             WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a024'),
                $issued['uuid_factura'],
                $this->correction(),
                [
                    'reason_code' => 'SECOND_RECTIFICATION',
                    'invoice_type' => 'R4',
                    'rectification_mode' => 'DIFERENCIES',
                ]
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn()
        );
    }

    public function testMoneyNormalizationIsExactAndRejectsExcessPrecision(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|DECIMAL-EXACT',
        ]));

        $normalized = $this->correction();
        $normalized['amount'] = '-40.5';

        $result = $this->classifier($db)->approveRectification(
            $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a010'),
            $issued['uuid_factura'],
            $normalized,
            $this->approval()
        );

        Assert::same('-40.50', $result['correction']['amount']);

        $tooPrecise = $this->correction();
        $tooPrecise['amount'] = '-40.005';

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a011'),
                $issued['uuid_factura'],
                $tooPrecise,
                $this->approval()
            ),
            422
        );
    }

    public function testDoesNotApproveCorrectionThatUc005CannotExecute(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC074|CLASSIFY|FAIL-CLOSED',
            'totals' => [
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'exemption_reason' => null,
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
            ],
            'lines' => [[
                'concept' => 'Servei subjecte',
                'detail' => 'Servei amb IVA',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'discount_amount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'exemption_reason' => null,
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
        ]));

        Assert::throws(
            SifException::class,
            fn () => $this->classifier($db)->approveRectification(
                $this->actor('7bbdfe22-4e6d-4aa2-97fb-115451c7a006'),
                $issued['uuid_factura'],
                [
                    'amount' => '-60.50',
                    'reason' => 'AJUST_IMPORT',
                    'mode' => 'DIFERENCIES',
                ],
                $this->approval()
            ),
            422
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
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

    private function correction(): array
    {
        return [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial',
        ];
    }

    private function approval(): array
    {
        return [
            'reason_code' => 'AMOUNT_DECREASE',
            'invoice_type' => 'R1',
            'rectification_mode' => 'DIFERENCIES',
        ];
    }

    private function actor(string $requestId): array
    {
        return [
            'actor_id' => 'responsable-fiscal',
            'request_id' => $requestId,
            'source_channel' => 'INTERNAL_API',
            'fiscal_correction_role' => 'FACTURACIO',
            'fiscal_correction_scope' => [
                'approve_rectification' => true,
            ],
        ];
    }
}
