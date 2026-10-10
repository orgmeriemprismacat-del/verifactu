<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class ManualRectificationAeatMappingTest
{
    private const ISSUER_NIF = '89890001K';
    private const ISSUER_NAME = 'EMISOR DE PROVES';

    public function testDifferencesBuildsOfficialAeatRectificationFromOriginalSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $original = $this->officialOriginal($db, 'AEAT|UC005|DIFF');
        $commands = $this->commands($db);

        $input = $this->taxedInput('DIFERENCIES', '-50.00', '-10.50', '-60.50');
        $input['type'] = 'R5';
        $input['aeat_fields'] = [
            'SistemaInformatico' => ['Version' => 'ATTACKER'],
        ];
        $preview = $commands->preview(
            $this->actor('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'),
            $original['uuid_factura'],
            $input,
            $this->classification('DIFERENCIES')
        );
        $result = $commands->confirm(
            $this->actor('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'),
            $original['uuid_factura'],
            $input,
            $this->classification('DIFERENCIES'),
            $preview['fingerprint']
        );

        $documentSnapshot = (new InvoiceDocumentSnapshotRepository())->loadFrozen(
            $db,
            $result['uuid_factura']
        );
        Assert::same('R1', $documentSnapshot['invoice']['type']);
        Assert::same('DIFERENCIES', $documentSnapshot['payload']['rectification']['mode']);

        $aeat = $this->storedAeat($db, $result['uuid_factura']);
        Assert::same('R1', $aeat['record']['TipoFactura']);
        Assert::same('I', $aeat['record']['TipoRectificativa']);
        Assert::same(
            $original['num_visible'],
            $aeat['record']['FacturasRectificadas']['IDFacturaRectificada'][0]['NumSerieFactura']
        );
        Assert::same(
            '-50.00',
            $aeat['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']
        );
        Assert::same(
            '-10.50',
            $aeat['record']['Desglose']['DetalleDesglose'][0]['CuotaRepercutida']
        );
        $originalAeat = $this->storedAeat($db, $original['uuid_factura']);
        Assert::same(
            $originalAeat['record']['SistemaInformatico']['Version'],
            $aeat['record']['SistemaInformatico']['Version']
        );
        Assert::same(false, array_key_exists('ImporteRectificacion', $aeat['record']));
    }

    public function testMixedOriginalUsesExplicitNormalizedLinesThroughDatabaseAndAeat(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|UC005|MIXED',
            'totals' => [
                'import_base' => '140.00',
                'taxable_base' => '140.00',
                'iva_regim' => 'MIXED',
                'exemption_reason' => null,
                'iva_pct' => '0.00',
                'iva_import' => '4.20',
                'total' => '144.20',
            ],
            'lines' => [
                [
                    'concept' => 'Curs exempt',
                    'quantity' => '1.00', 'unit_price' => '120.00',
                    'base' => '120.00', 'import_base' => '120.00',
                    'taxable_base' => '120.00', 'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00', 'iva_import' => '0.00',
                    'exemption_reason' => 'E1', 'total' => '120.00',
                    'source_type' => 'CURS', 'source_id' => 10,
                ],
                [
                    'concept' => 'Servei subjecte',
                    'quantity' => '1.00', 'unit_price' => '20.00',
                    'base' => '20.00', 'import_base' => '20.00',
                    'taxable_base' => '20.00', 'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00', 'iva_import' => '4.20',
                    'tax_qualification' => 'S1', 'total' => '24.20',
                    'source_type' => 'SERVEI', 'source_id' => 11,
                ],
            ],
        ]));

        $input = [
            'reference' => 'UC005-MIXED-R4-I',
            'reason' => 'AJUST_IMPORT',
            'mode' => 'DIFERENCIES',
            'amount' => '-62.10',
            'fiscal' => [
                'import_base' => '-60.00',
                'taxable_base' => '-60.00',
                'iva_regim' => 'MIXED',
                'iva_pct' => '0.00',
                'iva_import' => '-2.10',
                'total' => '-62.10',
            ],
            'fiscal_lines' => [
                [
                    'concept' => 'Rectificacio curs exempt',
                    'taxable_base' => '-50.00', 'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00', 'iva_import' => '0.00',
                    'exemption_reason' => 'E1', 'total' => '-50.00',
                    'tax_code' => '01', 'tax_regime_key' => '01',
                ],
                [
                    'concept' => 'Rectificacio servei subjecte',
                    'taxable_base' => '-10.00', 'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00', 'iva_import' => '-2.10',
                    'tax_qualification' => 'S1', 'total' => '-12.10',
                    'tax_code' => '01', 'tax_regime_key' => '01',
                ],
            ],
        ];
        $classification = $this->classification('DIFERENCIES');
        $classification['invoice_type'] = 'R4';
        $commands = $this->commands($db);
        $preview = $commands->preview(
            $this->actor('11111111-1111-4111-8111-111111111111'),
            $original['uuid_factura'],
            $input,
            $classification
        );
        $issued = $commands->confirm(
            $this->actor('22222222-2222-4222-8222-222222222222'),
            $original['uuid_factura'],
            $input,
            $classification,
            $preview['fingerprint']
        );
        $aeat = $this->storedAeat($db, $issued['uuid_factura']);
        Assert::same('R4', $aeat['record']['TipoFactura']);
        Assert::same('I', $aeat['record']['TipoRectificativa']);
        Assert::same('-62.10', $aeat['record']['ImporteTotal']);
        Assert::same(2, count($aeat['record']['Desglose']['DetalleDesglose']));
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM factura_linia WHERE UUID_FACTURA = '
            . $db->quote($issued['uuid_factura'])
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA = '
            . $db->quote($issued['uuid_factura'])
        )->fetchColumn());
    }

    public function testSubstitutionRejectsRefundDeltaBeforePreviewOrInvoiceIssuance(): void
    {
        $db = TestDatabase::fresh();
        $original = $this->officialOriginal($db, 'AEAT|UC005|SUB|DELTA_REJECTED');
        $commands = $this->commands($db);

        // This is an attempted full reversal, not a corrected final fiscal invoice.
        $input = $this->taxedInput('SUBSTITUCIO', '-100.00', '-21.00', '-121.00');

        Assert::throws(
            SifException::class,
            fn () => $commands->preview(
                $this->actor('abababab-abab-4bab-8bab-abababababab'),
                $original['uuid_factura'],
                $input,
                $this->classification('SUBSTITUCIO')
            ),
            422
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }

    public function testSubstitutionIncludesAmountsFromImmutableOriginalAeatSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $original = $this->officialOriginal($db, 'AEAT|UC005|SUB');
        $commands = $this->commands($db);

        $input = $this->taxedInput('SUBSTITUCIO', '80.00', '16.80', '96.80');
        $input['billing'] = [
            'name' => 'CLIENT RECTIFICAT',
            'nif' => 'B12345678',
        ];

        $preview = $commands->preview(
            $this->actor('cccccccc-cccc-4ccc-8ccc-cccccccccccc'),
            $original['uuid_factura'],
            $input,
            $this->classification('SUBSTITUCIO')
        );
        $result = $commands->confirm(
            $this->actor('dddddddd-dddd-4ddd-8ddd-dddddddddddd'),
            $original['uuid_factura'],
            $input,
            $this->classification('SUBSTITUCIO'),
            $preview['fingerprint']
        );

        $documentSnapshot = (new InvoiceDocumentSnapshotRepository())->loadFrozen(
            $db,
            $result['uuid_factura']
        );
        Assert::same('SUBSTITUCIO', $documentSnapshot['payload']['rectification']['mode']);
        Assert::same('96.80', $documentSnapshot['payload']['totals']['total']);

        $aeat = $this->storedAeat($db, $result['uuid_factura']);
        Assert::same('S', $aeat['record']['TipoRectificativa']);
        Assert::same('100.00', $aeat['record']['ImporteRectificacion']['BaseRectificada']);
        Assert::same('21.00', $aeat['record']['ImporteRectificacion']['CuotaRectificada']);
        Assert::same('96.80', $aeat['record']['ImporteTotal']);
        Assert::same('80.00', $aeat['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
        Assert::same('16.80', $aeat['record']['Desglose']['DetalleDesglose'][0]['CuotaRepercutida']);
        Assert::same('CLIENT RECTIFICAT', $aeat['record']['Destinatarios']['IDDestinatario'][0]['NombreRazon']);
        Assert::same('B12345678', $aeat['record']['Destinatarios']['IDDestinatario'][0]['NIF']);
    }

    public function testConfirmRejectsChangedOriginalAeatSnapshotAfterPreview(): void
    {
        $db = TestDatabase::fresh();
        $original = $this->officialOriginal($db, 'AEAT|UC005|STALE');
        $commands = $this->commands($db);
        $input = $this->taxedInput('DIFERENCIES', '-50.00', '-10.50', '-60.50');
        $classification = $this->classification('DIFERENCIES');

        $preview = $commands->preview(
            $this->actor('eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee'),
            $original['uuid_factura'],
            $input,
            $classification
        );

        $stmt = $db->prepare(
            'SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA = ? ORDER BY FISCAL_ORDER DESC LIMIT 1'
        );
        $stmt->execute([$original['uuid_factura']]);
        $payload = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $payload['aeat']['record']['Desglose']['DetalleDesglose'][0]['ClaveRegimen'] = '02';

        $db->prepare(
            'INSERT INTO factura_registres (
                UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE,
                HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON, ESTAT_AEAT
            ) VALUES (?, 900, ?, ?, NULL, ?, ?)'
        )->execute([
            $original['uuid_factura'],
            'ALTA',
            str_repeat('a', 64),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'PENDING',
        ]);

        Assert::throws(SifException::class, function () use (
            $commands,
            $original,
            $input,
            $classification,
            $preview
        ): void {
            $commands->confirm(
                $this->actor('ffffffff-ffff-4fff-8fff-ffffffffffff'),
                $original['uuid_factura'],
                $input,
                $classification,
                $preview['fingerprint']
            );
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }


    public function testPdfSnapshotRejectsMismatchInPersistedRectificationModeAndReason(): void
    {
        $db = TestDatabase::fresh();
        $original = $this->officialOriginal($db, 'AEAT|UC005|PDF-SNAPSHOT-LINK');
        $commands = $this->commands($db);
        $input = $this->taxedInput('DIFERENCIES', '-50.00', '-10.50', '-60.50');
        $classification = $this->classification('DIFERENCIES');

        $preview = $commands->preview(
            $this->actor('11111111-1111-4111-8111-111111111111'),
            $original['uuid_factura'],
            $input,
            $classification
        );
        $result = $commands->confirm(
            $this->actor('22222222-2222-4222-8222-222222222222'),
            $original['uuid_factura'],
            $input,
            $classification,
            $preview['fingerprint']
        );

        $reader = new InvoiceDocumentSnapshotRepository();
        $valid = $reader->loadFrozen($db, $result['uuid_factura']);
        Assert::same('R1', $valid['invoice']['type']);

        $db->prepare(
            "UPDATE factura_rectificacio SET MODE_RECTIFICACIO = 'SUBSTITUCIO'
             WHERE UUID_FACTURA_RECTIFICATIVA = ?"
        )->execute([$result['uuid_factura']]);
        Assert::throws(SifException::class, function () use ($reader, $db, $result): void {
            $reader->loadFrozen($db, $result['uuid_factura']);
        }, 409);

        $db->prepare(
            "UPDATE factura_rectificacio SET MODE_RECTIFICACIO = 'DIFERENCIES',
             MOTIU = 'ANOTHER_REASON'
             WHERE UUID_FACTURA_RECTIFICATIVA = ?"
        )->execute([$result['uuid_factura']]);
        Assert::throws(SifException::class, function () use ($reader, $db, $result): void {
            $reader->loadFrozen($db, $result['uuid_factura']);
        }, 409);
    }

    private function officialOriginal(\PDO $db, string $idempotencyKey): array
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => $idempotencyKey,
            'source_channel' => 'INTRANET',
            'billing' => [
                'name' => 'CLIENT ORIGINAL',
                'nif' => '12345678Z',
            ],
            'operation_description' => 'Servei original',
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
                'concept' => 'Servei original',
                'detail' => 'Operacio original subjecta',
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
                'tax_code' => '01',
                'tax_regime_key' => '01',
                'tax_qualification' => 'S1',
                'total' => '121.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
        ]));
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
            'test'
        );
    }

    private function taxedInput(
        string $mode,
        string $base,
        string $quota,
        string $total
    ): array {
        return [
            'amount' => $total,
            'reason' => 'AJUST_FISCAL',
            'mode' => $mode,
            'concept' => 'Rectificacio fiscal',
            'detail' => 'Correccio validada per UC-74',
            'fiscal' => [
                'import_base' => $base,
                'taxable_base' => $base,
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => $quota,
                'total' => $total,
            ],
        ];
    }

    private function classification(string $mode): array
    {
        return [
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => 'AMOUNT_DECREASE',
            'policy_version' => '2026-10',
            'invoice_type' => 'R1',
            'rectification_mode' => $mode,
        ];
    }

    private function actor(string $requestId): array
    {
        return [
            'actor_id' => 'operator-1',
            'roles' => ['FACTURACIO'],
            'request_id' => $requestId,
            'source_channel' => 'INTERNAL_API',
            'rectification_role' => 'FACTURACIO',
            'rectification_scope' => [
                'preview' => true,
                'issue' => true,
            ],
        ];
    }

    private function storedAeat(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA = ? ORDER BY FISCAL_ORDER DESC LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $stored = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $aeat = $stored['aeat'] ?? null;

        if (!is_array($aeat)) {
            Assert::fail('Rectification fiscal record has no official AEAT snapshot');
        }

        return $aeat;
    }

}