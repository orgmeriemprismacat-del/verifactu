<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IssueInvoiceTest
{
    public function testMissingFiscalClassificationCannotReserveNumberOrWriteGraph(): void
    {
        foreach (['header_reason', 'line_reason', 'line_regime', 'nonzero_vat',
            'subcent_unit_price', 'float_money', 'scientific_money'] as $case) {
            $db = TestDatabase::fresh();
            $payload = Fixtures::invoicePayload(['idempotency_key' => 'UC001|CLASSIFICATION|' . $case]);
            if ($case === 'header_reason') unset($payload['totals']['exemption_reason']);
            if ($case === 'line_reason') unset($payload['lines'][0]['exemption_reason']);
            if ($case === 'line_regime') unset($payload['lines'][0]['iva_regim']);
            if ($case === 'nonzero_vat') $payload['lines'][0]['iva_pct'] = '0.000000001';
            if ($case === 'subcent_unit_price') $payload['lines'][0]['unit_price'] = '120.001';
            if ($case === 'float_money') $payload['totals']['total'] = 120.0;
            if ($case === 'scientific_money') $payload['totals']['total'] = '1.2e2';
            Assert::throws(\Prisma\Sif\Exception\SifException::class,
                fn () => self::serviceFor($db)->issueInvoice($payload), 422);
            foreach (['factura', 'factura_linia', 'factura_registres', 'fiscal_sequence',
                'fiscal_queue', 'document_job', 'operational_event', 'sif_audit_event'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        }
    }

    public function testSharedInstallmentManifestCannotBeIssuedByLegacyGraphWriter(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|SHARED|UNBILLED|PARTIAL',
        ]);
        $payload['net_line_links'] = [
            ['uuid_operation_line' => '11111111-1111-4111-8111-111111111111',
             'id_insc' => 751, 'net_amount' => '20.00', 'fiscal_line_index' => 0],
        ];
        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => self::serviceFor($db)->issueInvoice($payload), 409
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
    }

    public function testQualifiedEnvironmentRejectsInvoiceWithoutOfficialAeatSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=preproduction');

            Assert::throws(
                \Prisma\Sif\Exception\SifException::class,
                fn () => $service->issueInvoice(Fixtures::invoicePayload([
                    'idempotency_key' => 'INTRANET|AEAT-GUARD|UC001',
                    'source_channel' => 'INTRANET',
                ])),
                422
            );
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
        } finally {
            if ($previous === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previous);
            }
        }
    }

    public function testQualifiedEnvironmentRejectsNullOfficialAeatSnapshotBeforeMutation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=preproduction');

            Assert::throws(
                \Prisma\Sif\Exception\SifException::class,
                fn () => $service->issueInvoice(Fixtures::invoicePayload([
                    'idempotency_key' => 'INTRANET|AEAT-GUARD-NULL|UC001',
                    'source_channel' => 'INTRANET',
                    'aeat_fields' => null,
                ])),
                422
            );
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
        } finally {
            if ($previous === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previous);
            }
        }
    }

    public function testInvoiceServiceDoesNotExecuteDeprecatedLegacyFiscalMapper(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Service/InvoiceService.php');
        if ($source === false) {
            Assert::fail('Could not load InvoiceService source for fiscal mapper contract');
        }

        Assert::same(false, str_contains($source, '->sealAndMap('));
        Assert::same(false, str_contains($source, 'new AeatFiscalMapper('));
        Assert::stringContainsString('createInvoiceGraph(', $source);
    }

    public function testQualifiedEnvironmentBuildsOfficialSnapshotServerSide(): void
    {
        $db = TestDatabase::fresh();
        $environment = [
            'SIF_ENV' => 'preproduction',
            'SIF_ISSUER_NIF' => 'G12345678',
            'SIF_ISSUER_NAME' => 'Associacio PrisMa Test',
            'SIF_ISSUER_ADDRESS' => 'Carrer de Proves 1',
            'SIF_ISSUER_POSTAL_CODE' => '08001',
            'SIF_ISSUER_CITY' => 'Barcelona',
            'SIF_ISSUER_PROVINCE' => 'Barcelona',
            'SIF_ISSUER_COUNTRY' => 'ES',
            'SIF_AEAT_SYSTEM_NAME' => 'SIF PrisMa',
            'SIF_AEAT_SYSTEM_ID' => 'PM',
            'SIF_AEAT_SYSTEM_VERSION' => '1.0.0-test',
            'SIF_AEAT_INSTALLATION_ID' => 'TEST-01',
        ];
        $previous = [];

        foreach ($environment as $name => $value) {
            $previous[$name] = getenv($name);
            putenv($name . '=' . $value);
        }

        try {
            $service = $this->makeService($db);
            $payload = Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|AEAT|SERVER-SIDE-MAPPER',
                'source_channel' => 'INTRANET',
            ]);

            Assert::same(false, array_key_exists('aeat_fields', $payload));
            Assert::same(false, array_key_exists('aeat_header', $payload));

            $result = $service->issueInvoice($payload);
            Assert::same(true, $result['ok']);

            $stored = json_decode(
                (string) $db->query(
                    'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1'
                )->fetchColumn(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            Assert::same('RegistroAlta', $stored['aeat']['type']);
            Assert::same('G12345678', $stored['aeat']['header']['ObligadoEmision']['NIF']);
            Assert::same('PM', $stored['aeat']['record']['SistemaInformatico']['IdSistemaInformatico']);
            Assert::same(true, is_array($stored['fiscal_snapshot'] ?? null));
            Assert::matchesRegularExpression(
                '/^[0-9a-f]{64}$/',
                (string) ($stored['fiscal_snapshot_sha256'] ?? '')
            );
            Assert::same(false, array_key_exists('aeat_fields', $stored));
            Assert::same(false, array_key_exists('aeat_header', $stored));
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }

    public function testRejectsFiscalYearDifferentFromServerIssueYearBeforeMutation(): void
    {
        $db = TestDatabase::fresh();
        $resolver = new FiscalYearResolver(
            new \DateTimeImmutable('2027-01-10T12:00:00+01:00')
        );
        $service = self::serviceFor($db, $resolver);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $service->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|FISCAL-YEAR|MISMATCH',
                'source_channel' => 'INTRANET',
                'year' => 2026,
            ])),
            422
        );

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
    }

    public function testCrossYearReplayUsesOriginalFiscalYearWithoutRenumbering(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'year' => 2026,
            'idempotency_key' => 'INTRANET|FISCAL-YEAR|REPLAY-AFTER-NEW-YEAR',
            'source_channel' => 'INTRANET',
        ]);
        $originalYear = new FiscalYearResolver(new \DateTimeImmutable('2026-12-31T23:55:00+01:00'));
        $first = self::serviceFor($db, $originalYear)->issueInvoice($payload);
        Assert::same(true, $first['ok']);

        // Simulate retry processing in the next fiscal year. The request
        // refers to the same immutable invoice, not a new issue.
        $nextYearResolver = new FiscalYearResolver(
            new \DateTimeImmutable('2027-01-01T00:05:00+01:00')
        );
        $replay = self::serviceFor($db, $nextYearResolver)->issueInvoice($payload);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['uuid_factura'], $replay['uuid_factura']);
        Assert::same($first['num_visible'], $replay['num_visible']);

        // Also support replay of originally omitted, server-assigned year.
        $withoutYear = $payload;
        unset($withoutYear['year']);
        $replayWithoutYear = self::serviceFor($db, $nextYearResolver)
            ->issueInvoice($withoutYear);
        Assert::same(true, $replayWithoutYear['idempotency_reused']);

        // Normal production builders send the current fiscal year on every
        // attempt. A next-year retry with the same immutable economic payload
        // must return the original invoice.
        $newYearBuilderPayload = $payload;
        $newYearBuilderPayload['year'] = 2027;
        $replayWithBuilderYear = self::serviceFor($db, $nextYearResolver)
            ->issueInvoice($newYearBuilderPayload);
        Assert::same(true, $replayWithBuilderYear['idempotency_reused']);
        Assert::same($first['uuid_factura'], $replayWithBuilderYear['uuid_factura']);

        // A changed year that is neither the original nor the server year
        // remains invalid for this idempotency key.
        $unexpectedYear = $payload;
        $unexpectedYear['year'] = 2028;
        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => self::serviceFor($db, $nextYearResolver)->issueInvoice($unexpectedYear),
            409
        );

        // Even a new-year replay hint cannot disguise a changed amount.
        $changedAmount = $newYearBuilderPayload;
        $changedAmount['billing']['name'] = 'Another legal payer';
        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => self::serviceFor($db, $nextYearResolver)->issueInvoice($changedAmount),
            409
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testIssueInvoiceCreatesFiscalRecordAndQueue(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);

        $result = $service->issueInvoice(Fixtures::invoicePayload());

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same('A' . (new FiscalYearResolver())->currentIssueYear() . '/1', $result['num_visible']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_factura']);
        Assert::same('ISSUED', $result['status']['invoice']);
        Assert::same('PENDING', $result['status']['payment']);
        Assert::same('PENDING', $result['status']['aeat']);
        Assert::same('PENDING', $result['status']['fiscal_queue']);
        Assert::same(null, $result['status']['document']);
        Assert::same(null, $result['status']['document_type']);
        Assert::same(1, $result['fiscal_order']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registre_control')->fetchColumn());
        Assert::same('ALTA', (string) $db->query('SELECT RECORD_ACTION FROM factura_registre_control LIMIT 1')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same($result['correlation_id'], (string) $db->query(
            'SELECT CORRELATION_ID FROM operational_event LIMIT 1'
        )->fetchColumn());
        Assert::same('SUCCEEDED', (string) $db->query(
            'SELECT RESULT FROM sif_audit_event LIMIT 1'
        )->fetchColumn());
        Assert::same(
            (int) $db->query('SELECT ID FROM factura_linia LIMIT 1')->fetchColumn(),
            (int) $db->query('SELECT ID_FACTURA_LINIA FROM fact_rels LIMIT 1')->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());

        $recordPayload = (string) $db->query('SELECT PAYLOAD_JSON FROM factura_registres LIMIT 1')->fetchColumn();
        $queue = $db->query('SELECT IDEMPOTENCY_KEY, PAYLOAD_JSON, STATUS FROM fiscal_queue LIMIT 1')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same(JSON_ERROR_NONE, $this->jsonError($recordPayload));
        Assert::same(JSON_ERROR_NONE, $this->jsonError((string) $queue['PAYLOAD_JSON']));
        Assert::same($recordPayload, (string) $queue['PAYLOAD_JSON']);
        Assert::same('AEAT|REDSYS|CURS|IDPAG:123|ORDER:999999', (string) $queue['IDEMPOTENCY_KEY']);
        Assert::same('PENDING', (string) $queue['STATUS']);
    }

    /**
     * A pre-existing fiscal sequence must not be reset or padded. Both the
     * stored invoice and immutable AEAT ALTA retain the exact same identifier.
     */
    public function testVisibleNumberUsesUnpaddedPreexistingFiscalSequence(): void
    {
        $db = TestDatabase::fresh();
        $year = (new FiscalYearResolver())->currentIssueYear();
        $db->exec("INSERT INTO fiscal_sequence (TIPUS_SERIE, ANY_FACT, LAST_NUM) VALUES ('A', $year, 2933)");

        $result = $this->makeService($db)->issueInvoice(Fixtures::invoicePayload());

        Assert::same("A{$year}/2934", $result['num_visible']);
        $stored = $db->query('SELECT NUM_SEQ, NUM_VISIBLE FROM factura LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        Assert::same(2934, (int) $stored['NUM_SEQ']);
        Assert::same("A{$year}/2934", $stored['NUM_VISIBLE']);
        Assert::same(
            2934,
            (int) $db->query('SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear())->fetchColumn()
        );

        $record = json_decode(
            (string) $db->query("SELECT PAYLOAD_JSON FROM factura_registres WHERE TIPUS_REGISTRE = 'ALTA' LIMIT 1")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same("A{$year}/2934", $record['num_visible']);
        Assert::same("A{$year}/2934", $record['fiscal_snapshot']['invoice']['number']);
        Assert::same("A{$year}/2934", $record['aeat']['record']['IDFactura']['NumSerieFactura']);
    }

    public function testIssueInvoiceReusesExistingInvoiceForSameIdempotencyKey(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);

        $first = $service->issueInvoice(Fixtures::invoicePayload());
        $second = $service->issueInvoice(Fixtures::invoicePayload());

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['num_visible'], $second['num_visible']);
        Assert::same($first['status'], $second['status']);
        Assert::same(1, $second['fiscal_order']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same('REUSED', (string) $db->query(
            'SELECT RESULT FROM sif_audit_event ORDER BY ID DESC LIMIT 1'
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear())->fetchColumn());
    }

    public function testInvoiceInitialPaymentRequiresStableMovementDateBeforeMutation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|UC001|PAYMENT-MOVEMENT-DATE-REQUIRED',
            'source_channel' => 'INTRANET',
            'payment' => [
                'idempotency_key' => 'PAYMENT|UC001|MOVEMENT-DATE-REQUIRED',
                'movement_type' => 'CHARGE',
                'method' => 'MANUAL',
                'source_channel' => 'INTRANET',
                'amount' => '120.00',
            ],
        ]);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $service->issueInvoice($payload),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear())->fetchColumn());
    }

    public function testIssueInvoiceWithPaymentCreatesPaymentTransactionAndAllocation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|CURS|IDPAG:222|ORDER:ORDER222',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 222,
                'factura_relacionada' => 522,
                'idpag' => 222,
                'ds_order' => 'ORDER222',
                'visible_alumne' => 1,
            ]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|REDSYS|ORDER:ORDER222',
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => '120.00',
                'movement_date' => '2026-06-02 10:00:00',
                'ds_order' => 'ORDER222',
                'idpag' => 222,
            ],
        ]);

        $result = $service->issueInvoice($payload);
        $second = $service->issueInvoice($payload);

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($result['uuid_payment'], $second['uuid_payment']);
        Assert::same('PAID', $result['status']['payment']);
        Assert::same('PAID', $second['status']['payment']);
        Assert::same('PENDING', $result['status']['aeat']);
        Assert::same('PENDING', $result['status']['fiscal_queue']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $payment = $db->query('SELECT METODE, DS_ORDER, IDPAG FROM payment_transaction')
            ->fetch(\PDO::FETCH_ASSOC);
        $allocation = $db->query('SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same('REDSYS', $payment['METODE']);
        Assert::same('ORDER222', $payment['DS_ORDER']);
        Assert::same(222, (int) $payment['IDPAG']);
        Assert::same($result['uuid_factura'], $allocation['UUID_FACTURA']);
        Assert::same('120.00', $allocation['IMPORT_ASSIGNAT']);
        Assert::same('INVOICE_PAYMENT', $allocation['TIPUS_ASSIGNACIO']);
    }

    public function testIssueInvoicePersistsLineExemptionReason(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|EXEMPTION|UC001',
            'source_channel' => 'INTRANET',
            'totals' => [
                'exemption_reason' => 'E1',
            ],
            'lines' => [[
                'exemption_reason' => 'E1',
            ]],
        ]);

        $service->issueInvoice($payload);

        Assert::same(
            'E1',
            (string) $db->query('SELECT CAUSA_EXEMPCIO_NO_SUBJECTA FROM factura_linia LIMIT 1')->fetchColumn()
        );
    }


    public function testAmbiguousOriginDoesNotGuessInvoiceLineRelation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|AMBIGUOUS-LINE|UC001',
            'source_channel' => 'INTRANET',
            'totals' => [
                'import_base' => '240.00',
                'taxable_base' => '240.00',
                'total' => '240.00',
            ],
            'lines' => [
                [
                    'concept' => 'Part A',
                    'detail' => 'Mateix origen comercial',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'base' => '120.00',
                    'import_base' => '120.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '120.00',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                ],
                [
                    'concept' => 'Part B',
                    'detail' => 'Mateix origen comercial',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'base' => '120.00',
                    'import_base' => '120.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '120.00',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                ],
            ],
        ]);

        $service->issueInvoice($payload);

        $lineId = $db->query('SELECT ID_FACTURA_LINIA FROM fact_rels LIMIT 1')->fetchColumn();
        Assert::same(null, $lineId === false ? null : $lineId);
    }

    public function testFiscalRegisterControlLinksPreviousGlobalRecord(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);

        $first = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|CONTROL|FIRST',
            'source_channel' => 'INTRANET',
            'correlation_id' => 'UC001-CONTROL-FIRST',
        ]));
        $second = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|CONTROL|SECOND',
            'source_channel' => 'INTRANET',
            'correlation_id' => 'UC001-CONTROL-SECOND',
        ]));

        Assert::notSame($first['uuid_factura'], $second['uuid_factura']);
        $rows = $db->query(
            'SELECT frc.FACTURA_REGISTRE_ID, frc.PREVIOUS_REGISTRE_ID,
                    frc.RECORD_ACTION, frc.GENERATOR_VERSION, frc.CORRELATION_ID
             FROM factura_registre_control frc
             ORDER BY frc.ID'
        )->fetchAll(\PDO::FETCH_ASSOC);

        Assert::same(2, count($rows));
        Assert::same(null, $rows[0]['PREVIOUS_REGISTRE_ID']);
        Assert::same((int) $rows[0]['FACTURA_REGISTRE_ID'], (int) $rows[1]['PREVIOUS_REGISTRE_ID']);
        Assert::same('ALTA', $rows[1]['RECORD_ACTION']);
        Assert::same('invoice-repository-v2-aeat-central-mapper', $rows[1]['GENERATOR_VERSION']);
        Assert::same('UC001-CONTROL-SECOND', $rows[1]['CORRELATION_ID']);
    }

    public function testMaterialisesCommercialOperationLineToInvoiceLineWhenProvided(): void
    {
        $db = TestDatabase::fresh();
        $uuidOperation = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $uuidLine = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

        $db->prepare(
            'INSERT INTO commercial_operation (
                UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
                SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION,
                CLASSIFICATION, CLASSIFICATION_REASON, STATUS, CURRENCY,
                GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                PRICE_SNAPSHOT_JSON, CAPACITY_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON,
                EXPIRES_AT, CREATED_BY
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)'
        )->execute([
            $uuidOperation,
            'COMMERCIAL|UC001|LINK',
            'SALE',
            'INTRANET',
            'INSCRIPCIO',
            '10',
            'COURSE',
            'TEST',
            '2026',
            'INVOICE',
            'UC001_TEST',
            'CONFIRMED',
            'EUR',
            '120.00',
            '0.00',
            '120.00',
            '{}',
            '{}',
            'test-runner',
        ]);

        $db->prepare(
            'INSERT INTO commercial_operation_line (
                UUID_LINE, UUID_OPERATION, PARENT_UUID_LINE, LINE_TYPE, ORDRE,
                PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION, PARTICIPANT_PARTY_KEY,
                DESCRIPTION, QUANTITY, UNIT_PRICE, GROSS_AMOUNT, DISCOUNT_AMOUNT,
                NET_AMOUNT, TAX_REGIME, TAX_RATE, TAX_AMOUNT,
                EXEMPTION_OR_NON_SUBJECT_REASON, PRICE_RULE_VERSION, SNAPSHOT_JSON, STATUS
            ) VALUES (?, ?, NULL, ?, 1, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidLine,
            $uuidOperation,
            'PRODUCT',
            'COURSE',
            'TEST',
            '2026',
            'Curs de prova',
            '1.00',
            '120.00',
            '120.00',
            '0.00',
            '120.00',
            'EXEMPT',
            '0.00',
            '0.00',
            'E1',
            'test-v1',
            '{}',
            'CONFIRMED',
        ]);

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|COMMERCIAL-LINE|UC001',
            'source_channel' => 'INTRANET',
            'uuid_operation' => $uuidOperation,
            'lines' => [[
                'uuid_operation_line' => $uuidLine,
            ]],
        ]);
        $service = $this->makeService($db);
        $result = $service->issueInvoice($payload);
        $second = $service->issueInvoice($payload);

        $link = $db->query(
            'SELECT UUID_LINE, FACTURA_LINE_ID, LINK_TYPE, LINKED_AMOUNT
             FROM operation_line_invoice_link LIMIT 1'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same(false, $result['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($result['uuid_factura'], $second['uuid_factura']);
        Assert::same(
            $result['uuid_factura'],
            (string) $db->query('SELECT UUID_FACTURA FROM commercial_operation LIMIT 1')->fetchColumn()
        );
        Assert::same($uuidLine, $link['UUID_LINE']);
        Assert::same(
            (int) $db->query('SELECT ID FROM factura_linia WHERE UUID_FACTURA = '
                . $db->quote($result['uuid_factura']) . ' LIMIT 1')->fetchColumn(),
            (int) $link['FACTURA_LINE_ID']
        );
        Assert::same('MATERIALISED_AS', $link['LINK_TYPE']);
        Assert::same('120.00', $link['LINKED_AMOUNT']);
    }

    public function testRejectsNewInvoiceKeyForAlreadyCoveredCommercialOperationBeforeNumbering(): void
    {
        $db = TestDatabase::fresh();
        $operation = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $this->insertCommercialOperation($db, $operation, 'COMMERCIAL|UC001|SAME-OP');

        $service = $this->makeService($db);
        $first = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INVOICE|COMMERCIAL-COVERAGE|ORIGINAL',
            'source_channel' => 'INTRANET',
            'uuid_operation' => $operation,
        ]));

        Assert::same(true, $first['ok']);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $service->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'INVOICE|COMMERCIAL-COVERAGE|SECOND-KEY',
                'source_channel' => 'INTRANET',
                'uuid_operation' => $operation,
            ])),
            409
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(
            1,
            (int) $db->query(
                'SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear()
            )->fetchColumn()
        );
    }

    public function testRejectsSecondCommercialOperationForSameSourceBeforeFiscalNumbering(): void
    {
        $db = TestDatabase::fresh();
        $operationA = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $operationB = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

        $this->insertCommercialOperation($db, $operationA, 'COMMERCIAL|UC001|SOURCE-A');
        $this->insertCommercialOperation($db, $operationB, 'COMMERCIAL|UC001|SOURCE-B');

        $service = $this->makeService($db);
        $first = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INVOICE|COMMERCIAL-COVERAGE|A',
            'source_channel' => 'INTRANET',
            'uuid_operation' => $operationA,
        ]));

        Assert::same(true, $first['ok']);
        Assert::same(
            $first['uuid_factura'],
            (string) $db->query(
                'SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION = '
                . $db->quote($operationA)
            )->fetchColumn()
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $service->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'INVOICE|COMMERCIAL-COVERAGE|B',
                'source_channel' => 'INTRANET',
                'uuid_operation' => $operationB,
            ])),
            409
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(
            1,
            (int) $db->query(
                'SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear()
            )->fetchColumn()
        );
        Assert::same(
            null,
            $db->query(
                'SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION = '
                . $db->quote($operationB)
            )->fetchColumn() ?: null
        );
    }

    public function testBeforeCommitHookRollsBackInvoiceGraphOnFailure(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->makeService($db);

        Assert::throws(\RuntimeException::class, function () use ($service): void {
            $service->issueInvoice(
                Fixtures::invoicePayload([
                    'idempotency_key' => 'INVOICE|ATOMIC|ROLLBACK',
                ]),
                static function (): void {
                    throw new \RuntimeException('Injected failure before invoice commit');
                }
            );
        });

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());
    }

    public function testRejectsCommercialLineFromDifferentOperationAndRollsBack(): void
    {
        $db = TestDatabase::fresh();
        $operationA = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $operationB = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $lineB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

        $this->insertCommercialOperation($db, $operationA, 'COMMERCIAL|UC001|OP-A');
        $this->insertCommercialOperation($db, $operationB, 'COMMERCIAL|UC001|OP-B');
        $this->insertCommercialOperationLine($db, $lineB, $operationB, '120.00');

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|COMMERCIAL-LINE-CROSS-OP|UC001',
            'source_channel' => 'INTRANET',
            'uuid_operation' => $operationA,
            'lines' => [[
                'uuid_operation_line' => $lineB,
            ]],
        ]);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $this->makeService($db)->issueInvoice($payload),
            409
        );

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = ' . (new FiscalYearResolver())->currentIssueYear())->fetchColumn());
    }

    public function testRejectsCommercialLineAmountMismatchAndRollsBack(): void
    {
        $db = TestDatabase::fresh();
        $operation = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $line = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

        $this->insertCommercialOperation($db, $operation, 'COMMERCIAL|UC001|AMOUNT');
        $this->insertCommercialOperationLine($db, $line, $operation, '100.00');

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|COMMERCIAL-LINE-AMOUNT|UC001',
            'source_channel' => 'INTRANET',
            'uuid_operation' => $operation,
            'lines' => [[
                'uuid_operation_line' => $line,
            ]],
        ]);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $this->makeService($db)->issueInvoice($payload),
            409
        );

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
    }

    public static function serviceFor(\PDO $db, ?FiscalYearResolver $fiscalYears = null): InvoiceService
    {
        return new InvoiceService(
            new TransactionRunner($db),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
            null,
            new InvoiceBeforePaymentCoverageRepository(),
            new OperationalEventRepository(new UuidGenerator()),
            null,
            null,
            null,
            $fiscalYears
        );
    }

    private function insertCommercialOperation(
        \PDO $db,
        string $uuidOperation,
        string $idempotencyKey
    ): void {
        $db->prepare(
            'INSERT INTO commercial_operation (
                UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
                SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION,
                CLASSIFICATION, CLASSIFICATION_REASON, STATUS, CURRENCY,
                GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                PRICE_SNAPSHOT_JSON, CAPACITY_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON,
                EXPIRES_AT, CREATED_BY
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)'
        )->execute([
            $uuidOperation,
            $idempotencyKey,
            'SALE',
            'INTRANET',
            'INSCRIPCIO',
            '10',
            'COURSE',
            'TEST',
            '2026',
            'INVOICE',
            'UC001_TEST',
            'CONFIRMED',
            'EUR',
            '120.00',
            '0.00',
            '120.00',
            '{}',
            '{}',
            'test-runner',
        ]);
    }

    private function insertCommercialOperationLine(
        \PDO $db,
        string $uuidLine,
        string $uuidOperation,
        string $netAmount
    ): void {
        $db->prepare(
            'INSERT INTO commercial_operation_line (
                UUID_LINE, UUID_OPERATION, PARENT_UUID_LINE, LINE_TYPE, ORDRE,
                PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION, PARTICIPANT_PARTY_KEY,
                DESCRIPTION, QUANTITY, UNIT_PRICE, GROSS_AMOUNT, DISCOUNT_AMOUNT,
                NET_AMOUNT, TAX_REGIME, TAX_RATE, TAX_AMOUNT,
                EXEMPTION_OR_NON_SUBJECT_REASON, PRICE_RULE_VERSION, SNAPSHOT_JSON, STATUS
            ) VALUES (?, ?, NULL, ?, 1, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidLine,
            $uuidOperation,
            'PRODUCT',
            'COURSE',
            'TEST',
            '2026',
            'Curs de prova',
            '1.00',
            $netAmount,
            $netAmount,
            '0.00',
            $netAmount,
            'EXEMPT',
            '0.00',
            '0.00',
            'E1',
            'test-v1',
            '{}',
            'CONFIRMED',
        ]);
    }

    private function makeService(\PDO $db): InvoiceService
    {
        return self::serviceFor($db);
    }

    private function jsonError(string $json): int
    {
        json_decode($json, true);

        return json_last_error();
    }
}
