<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceMigrationServiceTest
{
    public function testImportsHistoricalInvoiceWithoutFiscalRecordOrQueue(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $input = $this->input();

        $first = $service->importHistoricalInvoice($input);
        $second = $service->importHistoricalInvoice($input);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same('A2024/000123', $first['num_visible']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        // Original PDF bytes are not present in the historical source dump.
        // Archive them only through HistoricalInvoiceDocumentCustodyService.
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());

        $invoice = $db->query(
            'SELECT IDEMPOTENCY_KEY, NUM_VISIBLE, TIPUS_SERIE, ANY_FACT, NUM_SEQ,
                    ESTAT_FACTURA, ESTAT_AEAT, ESTAT_COBRAMENT, SOURCE_CHANNEL
             FROM factura'
        )->fetch(\PDO::FETCH_ASSOC);
        $relation = $db->query(
            'SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, FACTURA_RELACIONADA, VISIBLE_ALUMNE
             FROM fact_rels'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('HISTORIC|FACT:A2024/000123', $invoice['IDEMPOTENCY_KEY']);
        Assert::same('A2024/000123', $invoice['NUM_VISIBLE']);
        Assert::same('A', $invoice['TIPUS_SERIE']);
        Assert::same(2024, (int) $invoice['ANY_FACT']);
        Assert::same(123, (int) $invoice['NUM_SEQ']);
        Assert::same('HISTORICAL', $invoice['ESTAT_FACTURA']);
        Assert::same('NO_VERIFACTU', $invoice['ESTAT_AEAT']);
        Assert::same('UNKNOWN', $invoice['ESTAT_COBRAMENT']);
        Assert::same('MIGRACIO', $invoice['SOURCE_CHANNEL']);
        Assert::same('HISTORIC_WEB_FACTURES', $relation['SOURCE_TYPE']);
        Assert::same(9123, (int) $relation['SOURCE_ID']);
        Assert::same('HISTORIC_LINK', $relation['RELATION_TYPE']);
        Assert::same(700, (int) $relation['FACTURA_RELACIONADA']);
        Assert::same(1, (int) $relation['VISIBLE_ALUMNE']);
    }

    public function testRejectsSameIdempotencyKeyWithDifferentPayload(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $input = $this->input();

        $service->importHistoricalInvoice($input);

        $conflicting = $input;
        $conflicting['billing']['name'] = 'Client Historic Changed';

        Assert::throws(SifException::class, function () use ($service, $conflicting): void {
            $service->importHistoricalInvoice($conflicting);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPreservesDistinctElectronicAndBeforePaymentFlags(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['E_FACT'] = 1;
        $input['emesa_abans_cobrament'] = 1;
        $input['relations'] = [
            [
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
                'relation_type' => 'HISTORIC_LINK',
                'factura_relacionada' => 700,
                'visible_alumne' => 1,
            ],
            [
                'source_type' => 'INSCRIPCIO',
                'source_id' => 8123,
                'relation_type' => 'ORIGIN',
                'visible_alumne' => 0,
            ],
        ];

        $this->service($db)->importHistoricalInvoice($input);

        $row = $db->query(
            'SELECT E_FACT, EMESA_ABANS_COBRAMENT FROM factura'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same(1, (int) $row['E_FACT']);
        Assert::same(1, (int) $row['EMESA_ABANS_COBRAMENT']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testElectronicHistoricalInvoiceDoesNotClaimBeforePaymentCoverage(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['E_FACT'] = 1;
        $input['emesa_abans_cobrament'] = 0;

        // Only a historical document relation, no INSCRIPCIO/ORIGIN relation.
        $this->service($db)->importHistoricalInvoice($input);

        $row = $db->query(
            'SELECT E_FACT, EMESA_ABANS_COBRAMENT FROM factura'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same(1, (int) $row['E_FACT']);
        Assert::same(0, (int) $row['EMESA_ABANS_COBRAMENT']);
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM invoice_before_payment_coverage'
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testBeforePaymentHistoricalInvoiceNeedsExplicitEnrollmentEvenIfNotElectronic(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['E_FACT'] = 0;
        $input['emesa_abans_cobrament'] = 1;

        $error = Assert::throws(
            SifException::class,
            fn (): array => $this->service($db)->importHistoricalInvoice($input),
            422
        );
        Assert::stringContainsString('before payment', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM invoice_before_payment_coverage'
        )->fetchColumn());
    }

    public function testStoresIdempotencyPayloadHash(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);

        $service->importHistoricalInvoice($this->input());

        $hash = (string) $db->query('SELECT IDEMPOTENCY_PAYLOAD_HASH FROM factura')->fetchColumn();
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
    }

    public function testDefaultsHistoricalRelationVisibilityToPrivate(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $input = $this->input();
        unset($input['visible_alumne']);

        $service->importHistoricalInvoice($input);

        Assert::same(0, (int) $db->query('SELECT VISIBLE_ALUMNE FROM fact_rels')->fetchColumn());
    }

    public function testEquivalentAliasPayloadReusesSameHistoricalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $firstInput = $this->input();

        $first = $service->importHistoricalInvoice($firstInput);

        $aliasInput = $this->input();
        $aliasInput['num_factura'] = $aliasInput['num_visible'];
        unset($aliasInput['num_visible']);
        $aliasInput['data_emissio'] = $aliasInput['issue_date'];
        unset($aliasInput['issue_date']);

        $second = $service->importHistoricalInvoice($aliasInput);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testEquivalentPersistedFormatsReuseSameHistoricalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $firstInput = $this->input();
        $firstInput['issue_date'] = '2024-03-15';
        $firstInput['totals']['import_base'] = 100;
        $firstInput['totals']['taxable_base'] = 100;
        $firstInput['totals']['total'] = 100;
        $firstInput['lines'][0]['quantity'] = 1;
        $firstInput['lines'][0]['unit_price'] = 100;
        $firstInput['lines'][0]['base'] = 100;
        $firstInput['lines'][0]['import_base'] = 100;
        $firstInput['lines'][0]['taxable_base'] = 100;
        $firstInput['lines'][0]['total'] = 100;

        $first = $service->importHistoricalInvoice($firstInput);
        $secondInput = $this->input();
        $secondInput['issue_date'] = '2024-03-15 00:00:00';
        $second = $service->importHistoricalInvoice($secondInput);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPersistsIssuerOperationAndHistoricalFiscalFields(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $input = $this->input();
        $input['issuer'] = [
            'nif' => 'B12345678',
            'name' => 'Emissor Historic SL',
        ];
        $input['operation_description'] = 'Formació històrica amb recàrrec';
        $input['totals']['iva_regim'] = 'GENERAL';
        $input['totals']['iva_pct'] = '21.00';
        $input['totals']['iva_import'] = '21.00';
        $input['totals']['rec_equivalence_pct'] = '5.20';
        $input['totals']['rec_equivalence_import'] = '5.20';
        $input['totals']['total'] = '126.20';

        $input['lines'][0]['iva_regim'] = 'GENERAL';
        $input['lines'][0]['iva_pct'] = '21.00';
        $input['lines'][0]['iva_import'] = '21.00';
        $input['lines'][0]['rec_equivalence_pct'] = '5.20';
        $input['lines'][0]['rec_equivalence_import'] = '5.20';
        $input['lines'][0]['total'] = '126.20';

        $service->importHistoricalInvoice($input);

        $invoice = $db->query(
            'SELECT EMISSOR_NIF, EMISSOR_NOM, DESCRIPCIO_OPERACIO,
                    INVERSIO_SUBJECTE_PASSIU, RECARREC_EQUIVALENCIA_PCT,
                    RECARREC_EQUIVALENCIA_IMPORT
             FROM factura'
        )->fetch(\PDO::FETCH_ASSOC);
        $line = $db->query(
            'SELECT INVERSIO_SUBJECTE_PASSIU, RECARREC_EQUIVALENCIA_PCT,
                    RECARREC_EQUIVALENCIA_IMPORT
             FROM factura_linia'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('B12345678', $invoice['EMISSOR_NIF']);
        Assert::same('Emissor Historic SL', $invoice['EMISSOR_NOM']);
        Assert::same('Formació històrica amb recàrrec', $invoice['DESCRIPCIO_OPERACIO']);
        Assert::same(0, (int) $invoice['INVERSIO_SUBJECTE_PASSIU']);
        Assert::same('5.20', $invoice['RECARREC_EQUIVALENCIA_PCT']);
        Assert::same('5.20', $invoice['RECARREC_EQUIVALENCIA_IMPORT']);
        Assert::same(0, (int) $line['INVERSIO_SUBJECTE_PASSIU']);
        Assert::same('5.20', $line['RECARREC_EQUIVALENCIA_PCT']);
        Assert::same('5.20', $line['RECARREC_EQUIVALENCIA_IMPORT']);
    }

    public function testCanonicalImporterRejectsUnrepresentableHistoricalLineDecimalsWithoutWrites(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        foreach (['10.001', '10.004'] as $invalid) {
            $input = $this->input();
            $input['totals']['import_base'] = '10.00';
            $input['totals']['taxable_base'] = '10.00';
            $input['totals']['total'] = '10.00';
            $input['lines'][0]['unit_price'] = '10.00';
            $input['lines'][0]['base'] = $invalid;
            $input['lines'][0]['import_base'] = $invalid;
            $input['lines'][0]['taxable_base'] = $invalid;
            $input['lines'][0]['total'] = $invalid;

            Assert::throws(SifException::class, function () use ($service, $input): void {
                $service->importHistoricalInvoice($input);
            }, 422);
        }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testCanonicalImporterDoesNotTreatThirdDecimalAsIdempotentRetry(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $first = $this->input();
        $created = $service->importHistoricalInvoice($first);
        Assert::same(false, $created['idempotency_reused']);

        foreach (['100.001', '100.004'] as $invalid) {
            $different = $first;
            $different['lines'][0]['total'] = $invalid;
            Assert::throws(SifException::class, function () use ($service, $different): void {
                $service->importHistoricalInvoice($different);
            }, 422);
        }

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testCanonicalImporterReusesEquivalentSupportedDecimalLexicalForms(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $first = $this->input();
        $created = $service->importHistoricalInvoice($first);

        $retry = $first;
        $retry['totals']['total'] = '100.0';
        $retry['lines'][0]['total'] = '100';
        $retry['lines'][0]['quantity'] = '1';
        $retry['totals']['iva_pct'] = '0';
        $result = $service->importHistoricalInvoice($retry);

        Assert::same(true, $result['idempotency_reused']);
        Assert::same($created['uuid_factura'], $result['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testImportRefusesIncompleteClaimsBeforeCreatingAnotherHistoricalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $first = $service->importHistoricalInvoice($this->input());
        Assert::same(true, $first['ok']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());

        // Simulate a damaged backfill in the isolated sif_test database only.
        // The canonical preflight must reject another import before INSERT.
        $db->exec('DELETE FROM historical_invoice_legacy_coverage');
        $next = $this->input();
        $next['num_visible'] = 'A2024/000124';
        $next['legacy_id'] = 9124;
        $next['lines'][0]['source_id'] = 9124;
        Assert::throws(SifException::class, function () use ($service, $next): void {
            $service->importHistoricalInvoice($next);
        }, 503);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testHistoricalRectificationPersistsReviewedOriginalAndReusesItOnce(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $original = $this->input();
        $original['issuer'] = ['nif' => 'G12345678', 'name' => 'Emissor històric sintètic'];
        $first = $service->importHistoricalInvoice($original);

        $r = $this->input();
        $r['issuer'] = $original['issuer'];
        $r['num_visible'] = 'R2024/000124';
        $r['legacy_id'] = 9124;
        $r['lines'][0]['source_id'] = 9124;
        $r['type'] = 'R4';
        $r['payment_status'] = 'UNKNOWN';
        unset($r['document']); // A regenerated PDF is not a stored historical original.
        $r['rectification'] = \Prisma\Sif\Service\HistoricalRectificationEvidence::prepare([
            'rectification' => [
                'original_link_verified' => true,
                'mode_verified' => true,
                'reason_verified' => true,
                'original_legacy_id' => 9123,
                'original_uuid_factura' => $first['uuid_factura'],
                'original_num_visible' => 'A2024/000123',
                'mode' => 'DIFERENCIES',
                'reason' => 'RETORN_PARCIAL',
                'review_reference' => 'TEST-UC011-A-9123-R-9124',
            ],
        ], 9124);

        $created = $service->importHistoricalInvoice($r);
        $reused = $service->importHistoricalInvoice($r);
        Assert::same(false, $created['idempotency_reused']);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same($created['uuid_factura'], $reused['uuid_factura']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());

        $link = $db->query('SELECT UUID_FACTURA_RECTIFICADA, UUID_FACTURA_RECTIFICATIVA, MOTIU, MODE_RECTIFICACIO
            FROM factura_rectificacio')->fetch(\PDO::FETCH_ASSOC);
        Assert::same($first['uuid_factura'], $link['UUID_FACTURA_RECTIFICADA']);
        Assert::same($created['uuid_factura'], $link['UUID_FACTURA_RECTIFICATIVA']);
        Assert::same('DIFERENCIES', $link['MODE_RECTIFICACIO']);
        Assert::same('RETORN_PARCIAL', $link['MOTIU']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testHistoricalPaymentDatePersistsWithoutProvingPayment(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['payment_date'] = '2024-04-18 12:30:00';
        $input['payment_status'] = 'UNKNOWN';
        $service = $this->service($db);
        $service->importHistoricalInvoice($input);

        $invoice = $db->query('SELECT DATA_PAGAMENT, ESTAT_COBRAMENT FROM factura')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('2024-04-18 12:30:00', $invoice['DATA_PAGAMENT']);
        Assert::same('UNKNOWN', $invoice['ESTAT_COBRAMENT']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testHistoricalLineSourceCannotPointAtDifferentLegacyInvoice(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        foreach ([9124, '9124', 9123.5, null, 'INVALID'] as $otherSource) {
            $input = $this->input();
            $input['lines'][0]['source_type'] = 'HISTORIC_WEB_FACTURES';
            $input['lines'][0]['source_id'] = $otherSource;
            Assert::throws(SifException::class, function () use ($service, $input): void {
                $service->importHistoricalInvoice($input);
            }, 422);
        }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fact_rels')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
    }

    public function testHistoricalLineAllowsSameZeroPaddedLegacyOriginWithoutCreatingPayment(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['payment_status'] = 'UNKNOWN';
        $input['lines'][0]['source_type'] = 'HISTORIC_WEB_FACTURES';
        $input['lines'][0]['source_id'] = '0009123';
        $result = $this->service($db)->importHistoricalInvoice($input);

        Assert::same(true, $result['ok']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testInvoiceImportRejectsMetadataOnlyArchiveWithoutChangingSif(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['document'] = [
            'type' => 'PDF',
            'path' => '/historic/factures/never-proven.pdf',
            'hash' => str_repeat('b', 64),
            'status' => 'ARCHIVED',
        ];
        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service($db)->importHistoricalInvoice($input);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
    }

    public function testUnreviewedHistoricalRectificationCannotReachSifWrites(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['num_visible'] = 'R2024/000124';
        $input['type'] = 'R4';
        $input['legacy_id'] = 9124;
        $input['payment_status'] = 'UNKNOWN';
        $input['lines'][0]['source_id'] = 9124;
        $input['rectification'] = [
            'original_legacy_id' => 9123,
            'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
            'original_num_visible' => 'A2024/000123',
            'mode' => 'DIFERENCIES', 'reason' => 'RETORN_PARCIAL',
            // Missing independent review reference and prepared schema.
        ];

        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service($db)->importHistoricalInvoice($input);
        }, 422);
        Assert::throws(SifException::class, function () use ($db, $input): void {
            (new HistoricalInvoiceMigrationRepository(new UuidGenerator()))
                ->importHistoricalInvoice($db, ['series'=>'R','legacy_id'=>9124,
                    'rectification'=>$input['rectification']]);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testHistoricalPaidStatusCannotBeManufacturedByRetry(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['payment_status'] = 'UNKNOWN';
        $service = $this->service($db);
        $created = $service->importHistoricalInvoice($input);
        Assert::same(false, $created['idempotency_reused']);

        foreach (['PAID', 'PARTIAL', 'REFUNDED', 'OVERPAID'] as $unproven) {
            $retry = $input;
            $retry['payment_status'] = $unproven;
            Assert::throws(SifException::class, function () use ($service, $retry): void {
                $service->importHistoricalInvoice($retry);
            }, 422);
        }

        $invoice = $db->query(
            'SELECT UUID_FACTURA, ESTAT_COBRAMENT, DATA_PAGAMENT FROM factura'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same($created['uuid_factura'], $invoice['UUID_FACTURA']);
        Assert::same('UNKNOWN', $invoice['ESTAT_COBRAMENT']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testHistoricalRWithTwoReviewedOriginalsAndExactReplay(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $first = $this->input();
        $first['issuer'] = ['nif' => 'G12345678', 'name' => 'Synthetic fiscal entity'];
        $first['payment_status'] = 'UNKNOWN';
        $firstResult = $service->importHistoricalInvoice($first);

        $second = $first;
        $second['num_visible'] = 'A2024/000125';
        $second['legacy_id'] = 9125;
        $second['lines'][0]['source_id'] = 9125;
        $secondResult = $service->importHistoricalInvoice($second);

        $rectifying = $first;
        $rectifying['num_visible'] = 'R2024/000126';
        $rectifying['legacy_id'] = 9126;
        $rectifying['lines'][0]['source_id'] = 9126;
        $rectifying['type'] = 'R4';
        // Supply the originals in reverse order. The evidence builder sorts
        // by UUID so the idempotency hash does not depend on list order.
        $parents = [
            [
                'original_link_verified' => true,
                'original_legacy_id' => 9123,
                'original_uuid_factura' => $firstResult['uuid_factura'],
                'original_num_visible' => 'A2024/000123',
                'review_reference' => 'UC011-REVIEW-ORIGINAL-9123',
            ],
            [
                'original_link_verified' => true,
                'original_legacy_id' => 9125,
                'original_uuid_factura' => $secondResult['uuid_factura'],
                'original_num_visible' => 'A2024/000125',
                'review_reference' => 'UC011-REVIEW-ORIGINAL-9125',
            ],
        ];
        $rectifying['rectification'] = \Prisma\Sif\Service\HistoricalRectificationEvidence::prepare([
            'rectification' => [
                'original_link_verified' => true,
                'mode_verified' => true,
                'reason_verified' => true,
                'mode' => 'DIFERENCIES',
                'reason' => 'RETORN_PARCIAL',
                'originals' => array_reverse($parents),
            ],
        ], 9126);
        $created = $service->importHistoricalInvoice($rectifying);
        $replayed = $service->importHistoricalInvoice($rectifying);

        Assert::same(false, $created['idempotency_reused']);
        Assert::same(true, $replayed['idempotency_reused']);
        Assert::same($created['uuid_factura'], $replayed['uuid_factura']);
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        $actual = $db->query('SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            ORDER BY UUID_FACTURA_RECTIFICADA')->fetchAll(\PDO::FETCH_COLUMN);
        $expected = [$firstResult['uuid_factura'], $secondResult['uuid_factura']];
        sort($expected);
        Assert::same($expected, $actual);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $modified = $rectifying;
        $modified['rectification'] = \Prisma\Sif\Service\HistoricalRectificationEvidence::prepare([
            'rectification' => [
                'original_link_verified' => true,
                'mode_verified' => true,
                'reason_verified' => true,
                'mode' => 'SUBSTITUCIO',
                'reason' => 'RETORN_PARCIAL',
                'originals' => $parents,
            ],
        ], 9126);
        Assert::throws(SifException::class, function () use ($service, $modified): void {
            $service->importHistoricalInvoice($modified);
        }, 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }

    private function service(\PDO $db): HistoricalInvoiceMigrationService
    {
        return new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        );
    }

    private function input(): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'payment_status' => 'UNKNOWN',
            'legacy_id' => 9123,
            'factura_relacionada' => 700,
            'visible_alumne' => 1,
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'address' => 'Carrer Historic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'historic@example.test',
            ],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'detail' => 'Servei migrat',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'discount_amount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ];
    }
}
