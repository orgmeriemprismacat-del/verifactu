<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Tests\Support\AeatFixtures;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class ManualRectificationServiceTest
{
    public function testIssuesRectificationInvoiceAndLinksOriginalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $service = $this->service($db);
        $input = [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial curs',
            'detail' => 'Retorn parcial per baixa',
            'created_by' => 'adam',
        ];

        $first = $service->issueByUuid($db, $original['uuid_factura'], $input);
        $second = $service->issueByUuid($db, $original['uuid_factura'], $input);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same('R2026/000001', $first['num_visible']);
        Assert::same($original['uuid_factura'], $first['uuid_factura_rectificada']);
        Assert::same($original['num_visible'], $first['num_visible_rectificada']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same('RECTIFIED', (string) $db->query('SELECT ESTAT_FACTURA FROM factura WHERE TIPUS_SERIE = "A"')->fetchColumn());

        $rectification = $db->query(
            'SELECT f.TIPUS_SERIE, f.TIPUS_FACTURA, f.TOTAL, fr.MOTIU, fr.MODE_RECTIFICACIO
             FROM factura_rectificacio fr
             JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('R', $rectification['TIPUS_SERIE']);
        Assert::same('R1', $rectification['TIPUS_FACTURA']);
        Assert::same('-40.00', $rectification['TOTAL']);
        Assert::same('DEVOLUCIO_PARCIAL', $rectification['MOTIU']);
        Assert::same('DIFERENCIES', $rectification['MODE_RECTIFICACIO']);

        $technicalRelation = $db->query(
            "SELECT RELATION_TYPE, VISIBLE_ALUMNE
             FROM fact_rels
             WHERE UUID_FACTURA = " . $db->quote($first['uuid_factura']) . "
               AND SOURCE_TYPE = 'RECTIFICATIVA'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('RECTIFIES', $technicalRelation['RELATION_TYPE']);
        Assert::same(0, (int) $technicalRelation['VISIBLE_ALUMNE']);
    }

    public function testInheritsParticipantAndBusinessTraceabilityWithoutCopyingPaymentIdentity(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|TRACEABILITY|MULTI',
            'relations' => [
                [
                    'source_type' => 'PACK',
                    'source_id' => 90,
                    'idpag' => 123,
                    'ds_order' => 'PACK-TRACE-001',
                    'visible_alumne' => 1,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                    'factura_relacionada' => 500,
                    'idpag' => 123,
                    'ds_order' => 'PACK-TRACE-001',
                    'visible_alumne' => 1,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'factura_relacionada' => 501,
                    'idpag' => 123,
                    'ds_order' => 'PACK-TRACE-001',
                    'visible_alumne' => 1,
                ],
                [
                    'source_type' => 'RESPONSABLE_GRUP',
                    'source_id' => 700,
                    'idpag' => 123,
                    'visible_alumne' => 0,
                ],
            ],
        ]));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);

        $stmt = $db->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, FACTURA_RELACIONADA, RELATION_TYPE,
                    ID_FACTURA_LINIA, IDPAG, DS_ORDER, VISIBLE_ALUMNE
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND RELATION_TYPE = 'RECTIFICATION_SCOPE'
             ORDER BY SOURCE_TYPE ASC, SOURCE_ID ASC"
        );
        $stmt->execute([$result['uuid_factura']]);
        $relations = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        Assert::same(4, count($relations));

        $bySource = [];
        foreach ($relations as $relation) {
            $bySource[$relation['SOURCE_TYPE'] . ':' . $relation['SOURCE_ID']] = $relation;
            Assert::same('RECTIFICATION_SCOPE', $relation['RELATION_TYPE']);
            Assert::same(null, $relation['ID_FACTURA_LINIA']);
            Assert::same(null, $relation['IDPAG']);
            Assert::same(null, $relation['DS_ORDER']);
        }

        Assert::same(1, (int) $bySource['PACK:90']['VISIBLE_ALUMNE']);
        Assert::same(1, (int) $bySource['INSCRIPCIO:10']['VISIBLE_ALUMNE']);
        Assert::same(1, (int) $bySource['INSCRIPCIO:11']['VISIBLE_ALUMNE']);
        Assert::same(0, (int) $bySource['RESPONSABLE_GRUP:700']['VISIBLE_ALUMNE']);
        Assert::same(500, (int) $bySource['INSCRIPCIO:10']['FACTURA_RELACIONADA']);
        Assert::same(501, (int) $bySource['INSCRIPCIO:11']['FACTURA_RELACIONADA']);

        $retry = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same(4, (int) $db->query(
            "SELECT COUNT(*) FROM fact_rels WHERE RELATION_TYPE = 'RECTIFICATION_SCOPE'"
        )->fetchColumn());
    }

    public function testIssuesRectificationByVisibleInvoiceNumber(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ORIGINAL|NUM',
        ]));

        $result = $this->service($db)->issueByNumVisible($db, $original['num_visible'], [
            'amount' => '-120.00',
            'reason' => 'ANULACIO_TOTAL',
            'mode' => 'SUBSTITUCIO',
        ]);

        Assert::same(true, $result['ok']);
        Assert::same($original['uuid_factura'], $result['uuid_factura_rectificada']);
        Assert::same('R2026/000001', $result['num_visible']);
        Assert::same('SUBSTITUCIO', (string) $db->query('SELECT MODE_RECTIFICACIO FROM factura_rectificacio')->fetchColumn());
    }

    public function testCatalanAliasesAreNormalizedBeforeIssuingAndLinking(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ALIASES|ORIGINAL',
        ]));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'import' => '-15.00',
            'motiu' => 'AJUST_IMPORT',
            'mode_rectificacio' => 'DIFERENCIES',
        ]);

        Assert::same(true, $result['ok']);
        Assert::same('R2026/000001', $result['num_visible']);

        $stored = $db->query(
            'SELECT MOTIU, MODE_RECTIFICACIO FROM factura_rectificacio LIMIT 1'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('AJUST_IMPORT', $stored['MOTIU']);
        Assert::same('DIFERENCIES', $stored['MODE_RECTIFICACIO']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }

    public function testOfficialDifferenceBuildsValidAeatRectificationSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->officialOriginalPayload(
            'RECTIFICATION|AEAT|DIFFERENCE'
        ));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);

        $originalAeat = $this->storedAeat($db, $original['uuid_factura']);
        $rectificationAeat = $this->storedAeat($db, $result['uuid_factura']);

        Assert::same('R1', $rectificationAeat['record']['TipoFactura']);
        Assert::same('I', $rectificationAeat['record']['TipoRectificativa']);
        Assert::same(
            $originalAeat['record']['IDFactura'],
            $rectificationAeat['record']['FacturasRectificadas']['IDFacturaRectificada'][0]
        );
        Assert::same(false, array_key_exists('ImporteRectificacion', $rectificationAeat['record']));
        Assert::same(
            '-40.00',
            $rectificationAeat['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']
        );

        $xml = (new XmlCodec())->request($rectificationAeat);
        Assert::stringContainsString('<sf:TipoRectificativa>I</sf:TipoRectificativa>', $xml);
        Assert::stringContainsString('<sf:FacturasRectificadas>', $xml);
    }

    public function testOfficialSubstitutionBuildsRequiredRectifiedAmounts(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->officialOriginalPayload(
            'RECTIFICATION|AEAT|SUBSTITUTION'
        ));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '100.00',
            'reason' => 'ERROR_IMPORT',
            'mode' => 'SUBSTITUCIO',
        ]);

        $rectificationAeat = $this->storedAeat($db, $result['uuid_factura']);

        Assert::same('S', $rectificationAeat['record']['TipoRectificativa']);
        Assert::same(
            '120.00',
            $rectificationAeat['record']['ImporteRectificacion']['BaseRectificada']
        );
        Assert::same(
            '0.00',
            $rectificationAeat['record']['ImporteRectificacion']['CuotaRectificada']
        );

        $xml = (new XmlCodec())->request($rectificationAeat);
        Assert::stringContainsString('<sf:ImporteRectificacion>', $xml);
    }

    public function testRejectsUnknownOriginalInvoiceBeforeIssuingRectification(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service($db)->issueByUuid($db, 'missing-invoice', [
                'amount' => '-40.00',
                'reason' => 'DEVOLUCIO_PARCIAL',
                'mode' => 'DIFERENCIES',
            ]);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }

    public function testPersistsCatalanAliasesInRectificationLink(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ORIGINAL|ALIASES',
        ]));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-25.00',
            'motiu' => 'AJUST_IMPORT',
            'mode_rectificacio' => 'DIFERENCIES',
            'detall' => 'Correccio amb aliases catalans',
        ]);

        Assert::same(true, $result['ok']);

        $rectification = $db->query(
            'SELECT MOTIU, MODE_RECTIFICACIO, DETAILS FROM factura_rectificacio'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('AJUST_IMPORT', $rectification['MOTIU']);
        Assert::same('DIFERENCIES', $rectification['MODE_RECTIFICACIO']);
        Assert::same('Correccio amb aliases catalans', $rectification['DETAILS']);
    }

    public function testSubstitutionPersistsCorrectedBillingWithoutMutatingOriginal(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ORIGINAL|BILLING',
        ]));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-120.00',
            'reason' => 'CANVI_RECEPTOR',
            'mode' => 'SUBSTITUCIO',
            'billing' => [
                'name' => 'Empresa Correcta SL',
                'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 2',
                'cp' => '17001',
                'city' => 'Girona',
                'province' => 'Girona',
                'country' => 'ES',
                'email' => 'fiscal@example.test',
            ],
        ]);

        $rectified = $db->query(
            'SELECT BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_ADRECA, BILLING_CP, BILLING_POBLACIO
             FROM factura WHERE UUID_FACTURA = ' . $db->quote($result['uuid_factura'])
        )->fetch(\PDO::FETCH_ASSOC);
        $source = $db->query(
            'SELECT BILLING_NOM_RAO, BILLING_NIF_CIF
             FROM factura WHERE UUID_FACTURA = ' . $db->quote($original['uuid_factura'])
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('Empresa Correcta SL', $rectified['BILLING_NOM_RAO']);
        Assert::same('B12345678', $rectified['BILLING_NIF_CIF']);
        Assert::same('Carrer Fiscal 2', $rectified['BILLING_ADRECA']);
        Assert::same('17001', $rectified['BILLING_CP']);
        Assert::same('Girona', $rectified['BILLING_POBLACIO']);
        Assert::same('Client Exemple', $source['BILLING_NOM_RAO']);
        Assert::same('12345678Z', $source['BILLING_NIF_CIF']);
    }

    public function testExplicitTaxedFiscalBlockIsPersistedEndToEnd(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ORIGINAL|TAXED',
            'totals' => [
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
            ],
            'lines' => [[
                'concept' => 'Servei subjecte',
                'detail' => 'Servei de prova amb IVA',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'discount_amount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
        ]));

        $result = $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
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
        ]);

        $stored = $db->query(
            'SELECT IMPORT_BASE, BASE_IMPOSABLE, IVA_REGIM, IVA_PCT, IVA_IMPORT, TOTAL
             FROM factura WHERE UUID_FACTURA = ' . $db->quote($result['uuid_factura'])
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('-50.00', $stored['IMPORT_BASE']);
        Assert::same('-50.00', $stored['BASE_IMPOSABLE']);
        Assert::same('GENERAL', $stored['IVA_REGIM']);
        Assert::same('21.00', $stored['IVA_PCT']);
        Assert::same('-10.50', $stored['IVA_IMPORT']);
        Assert::same('-60.50', $stored['TOTAL']);
    }

    public function testLinkFailureRollsBackEntireRectificationGraph(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RECTIFICATION|ORIGINAL|ROLLBACK',
        ]));

        Assert::throws(\PDOException::class, function () use ($db, $original): void {
            $this->service($db)->issueByUuid($db, $original['uuid_factura'], [
                'amount' => '-10.00',
                'reason' => str_repeat('X', 81),
                'mode' => 'DIFERENCIES',
                'reference' => 'ROLLBACK-LINK-FAILURE',
            ]);
        });

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = "R"')->fetchColumn());
        Assert::same('ISSUED', (string) $db->query(
            'SELECT ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ' . $db->quote($original['uuid_factura'])
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());
    }

    private function officialOriginalPayload(string $key): array
    {
        $snapshot = AeatFixtures::snapshot();
        $fields = $snapshot['record'];
        $fields['Desglose'] = [
            'DetalleDesglose' => [[
                'Impuesto' => '01',
                'ClaveRegimen' => '01',
                'OperacionExenta' => 'E1',
                'BaseImponibleOimporteNoSujeto' => '120.00',
            ]],
        ];

        return Fixtures::invoicePayload([
            'idempotency_key' => $key,
            'aeat_fields' => $fields,
            'aeat_header' => $snapshot['header'],
            'totals' => [
                'exemption_reason' => 'E1',
            ],
            'lines' => [[
                'exemption_reason' => 'E1',
            ]],
        ]);
    }

    private function storedAeat(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_JSON
             FROM factura_registres
             WHERE UUID_FACTURA = ?
             ORDER BY FISCAL_ORDER DESC
             LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $payload = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);

        return $payload['aeat'];
    }

    private function service(\PDO $db): ManualRectificationService
    {
        return new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        );
    }
}
