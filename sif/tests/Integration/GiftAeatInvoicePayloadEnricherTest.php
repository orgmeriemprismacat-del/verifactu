<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\GiftAeatInvoicePayloadEnricher;
use Prisma\Sif\Service\GiftPurchaseCommercialStager;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\ManualGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysGiftInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GiftAeatInvoicePayloadEnricherTest
{
    public function testPreproductionGiftBuildsOfficialAeatSnapshotAndPersistsIt(): void
    {
        // Prepare the isolated fixture while the destructive-test guard permits it.
        $db = TestDatabase::fresh();
        $this->withQualifiedEnvironment(function () use ($db): void {
            $payload = $this->builder()->build($this->snapshot());
            foreach (['aeat_header', 'aeat_fields', 'aeat'] as $nativeKey) {
                Assert::same(false, array_key_exists($nativeKey, $payload));
            }
            Assert::same('01', $payload['lines'][0]['tax_code']);
            Assert::same('01', $payload['lines'][0]['tax_regime_key']);
            Assert::same('E1', $payload['lines'][0]['exemption_reason']);

            $result = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
            Assert::same(true, $result['ok']);

            $stored = json_decode(
                (string) $db->query('SELECT PAYLOAD_JSON FROM factura_registres LIMIT 1')
                    ->fetchColumn(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            Assert::same('RegistroAlta', $stored['aeat']['type']);
            Assert::same('89890001K', $stored['aeat']['header']['ObligadoEmision']['NIF']);
            Assert::same('Curs regal Comunicacio assertiva', $stored['aeat']['record']['DescripcionOperacion']);
            Assert::same('120.00', $stored['aeat']['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
            Assert::same('PM', $stored['aeat']['record']['SistemaInformatico']['IdSistemaInformatico']);
            Assert::same('89890001K', $stored['aeat']['record']['SistemaInformatico']['NIF']);
            Assert::same('01', $stored['fiscal_snapshot']['invoice']['lines'][0]['tax_code']);
            Assert::same('01', $stored['fiscal_snapshot']['invoice']['lines'][0]['tax_regime_key']);
            Assert::same('E1', $stored['fiscal_snapshot']['invoice']['lines'][0]['exemption_reason']);
            Assert::matchesRegularExpression('/^[0-9a-f]{64}$/', $stored['fiscal_snapshot_sha256']);
            Assert::same(
                '89890001K',
                $stored['aeat']['record']['IDFactura']['IDEmisorFactura']
            );
            Assert::same(
                'E1',
                $stored['aeat']['record']['Desglose']['DetalleDesglose'][0]['OperacionExenta']
            );
            Assert::same(
                'S',
                $stored['aeat']['record']['SistemaInformatico']['TipoUsoPosibleSoloVerifactu']
            );
        });
    }

    public function testQualifiedRedsysGiftKeepsCommercialCoverageAndReplay(): void
    {
        $db = TestDatabase::fresh();
        $snapshot = $this->snapshot();
        $staged = (new GiftPurchaseCommercialStager(new UuidGenerator()))
            ->stage($db, $snapshot['gift'], 'gift-fiscal-test');
        $snapshot['operation'] = [
            'uuid' => $staged['uuid_operation'],
            'line_uuid' => $staged['uuid_operation_line'],
        ];
        $notifications = new RedsysNotificationRepository();
        $order = '770000000099';
        $notifications->recordReceived($db, $order, null, '120.00', '0000', true, [], 'VALIDATED');

        $this->withQualifiedEnvironment(function () use ($db, $snapshot, $notifications, $order): void {
            $service = new RedsysGiftInvoiceService(
                $notifications,
                new LegacyGiftSnapshotRepository(),
                $this->builder(),
                new RedsysInvoicePayloadBuilder($notifications),
                IssueInvoiceTest::serviceFor($db)
            );
            $first = $service->issueFromIntentSnapshot($db, $order, $snapshot);
            $replay = $service->issueFromIntentSnapshot($db, $order, $snapshot);
            Assert::same(true, $first['ok']);
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_factura'], $replay['uuid_factura']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same($first['gift_entitlement']['uuid_entitlement'], $replay['gift_entitlement']['uuid_entitlement']);
            foreach (['factura', 'factura_registres', 'payment_transaction', 'payment_allocation',
                'commercial_operation', 'commercial_entitlement', 'operation_line_invoice_link'] as $table) {
                Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
            }
            $row = $db->query('SELECT UUID_LINE, LINKED_AMOUNT FROM operation_line_invoice_link')
                ->fetch(\PDO::FETCH_ASSOC);
            Assert::same($snapshot['operation']['uuid'], $db->query('SELECT UUID_OPERATION FROM commercial_operation')->fetchColumn());
            Assert::same($snapshot['operation']['line_uuid'], $row['UUID_LINE']);
            Assert::same('120.00', $row['LINKED_AMOUNT']);
        });
    }

    public function testConfiguredManualGiftComposesWithCentralMapper(): void
    {
        $db = TestDatabase::fresh();
        $this->withQualifiedEnvironment(function () use ($db): void {
            $payload = (new ManualGiftInvoicePayloadBuilder($this->builder()))->buildFromSnapshot(
                $this->snapshot(),
                ['amount' => '120.00', 'movement_date' => '2026-06-10 10:15:00', 'reference' => 'GIFT-CENTRAL-77']
            );
            $service = IssueInvoiceTest::serviceFor($db);
            $first = $service->issueInvoice($payload);
            $replay = $service->issueInvoice($payload);
            Assert::same(true, $first['ok']);
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        });
    }

    public function testMissingRuntimeIdentityCannotBeSuppliedByGiftConfiguration(): void
    {
        $db = TestDatabase::fresh();
        $this->withQualifiedEnvironment(function () use ($db): void {
            $payload = $this->builder()->build($this->snapshot());
            $error = Assert::throws(SifException::class,
                fn () => IssueInvoiceTest::serviceFor($db)->issueInvoice($payload), 422);
            Assert::stringContainsString('SIF_ISSUER_NIF', $error->getMessage());
            foreach (['factura', 'factura_registres', 'fiscal_sequence'] as $table) {
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
            }
        }, ['SIF_ISSUER_NIF' => '']);
    }

    public function testNativeAeatInjectionStillFailsBeforeMutation(): void
    {
        $db = TestDatabase::fresh();
        $this->withQualifiedEnvironment(function () use ($db): void {
            foreach (['aeat_fields', 'aeat_header', 'aeat'] as $nativeKey) {
                $payload = $this->builder()->build($this->snapshot());
                $payload[$nativeKey] = null;
                $error = Assert::throws(SifException::class,
                    fn () => IssueInvoiceTest::serviceFor($db)->issueInvoice($payload), 422);
                Assert::stringContainsString('Caller-supplied AEAT structures are forbidden', $error->getMessage());
            }
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_sequence')->fetchColumn());
        });
    }

    public function testGiftTaxConfigurationMustBeExplicitAndMatchItsExemption(): void
    {
        $this->withQualifiedEnvironment(function (): void {
            foreach ([
                ['gift_tax_code' => ''], ['gift_tax_code' => '99'],
                ['gift_regime_key' => ''], ['gift_regime_key' => '99'],
                ['gift_exemption_code' => ''], ['gift_exemption_code' => 'E9'],
                ['gift_exemption_code' => 'E2'],
            ] as $config) {
                Assert::throws(SifException::class, fn () => $this->builder($config)->build($this->snapshot()), 422);
            }
        });
    }

    public function testEnricherPreservesTaxCodesAndRejectsConflictingLines(): void
    {
        $payload = (new LegacyGiftInvoicePayloadBuilder())->build($this->snapshot());
        $enricher = $this->enricher(['gift_tax_code' => '02', 'gift_regime_key' => '02']);
        $enriched = $enricher->enrich($payload);
        Assert::same('02', $enriched['lines'][0]['tax_code']);
        Assert::same('02', $enriched['lines'][0]['tax_regime_key']);
        Assert::same($payload['totals'], $enriched['totals']);
        Assert::same($payload['gift'], $enriched['gift']);
        foreach ([['tax_code' => '01'], ['tax_regime_key' => '01'],
            ['exemption_reason' => 'E2'], ['iva_regim' => 'TAXABLE']] as $conflict) {
            $modified = $payload;
            $modified['lines'][0] = array_replace($modified['lines'][0], $conflict);
            Assert::throws(SifException::class, fn () => $enricher->enrich($modified), 422);
        }
    }

    public function testPreproductionGiftFailsClosedWithoutConfiguredAeatContext(): void
    {
        $previousEnv = getenv('SIF_ENV');
        putenv('SIF_ENV=PREPRODUCTION');

        try {
            Assert::throws(
                \RuntimeException::class,
                fn (): array => (new LegacyGiftInvoicePayloadBuilder())->build($this->snapshot())
            );

            Assert::throws(
                SifException::class,
                fn (): array => (new LegacyGiftInvoicePayloadBuilder(
                    new GiftAeatInvoicePayloadEnricher([], [])
                ))->build($this->snapshot()),
                422
            );
        } finally {
            if ($previousEnv === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previousEnv);
            }
        }
    }

    private function builder(array $overrides = []): LegacyGiftInvoicePayloadBuilder
    {
        return new LegacyGiftInvoicePayloadBuilder($this->enricher($overrides));
    }

    private function enricher(array $overrides = []): GiftAeatInvoicePayloadEnricher
    {
        // Deliberately different from runtime: this config cannot select fiscal identity.
        return new GiftAeatInvoicePayloadEnricher(
            ['name' => 'LEGACY ISSUER', 'nif' => 'G12345678'],
            array_replace([
                'producer_name' => 'LEGACY PRODUCER', 'producer_nif' => 'G12345678',
                'system_name' => 'Legacy gift', 'system_id' => 'ZZ',
                'system_version' => 'legacy', 'installation_id' => 'LEGACY',
                'gift_tax_code' => '01', 'gift_regime_key' => '01', 'gift_exemption_code' => 'E1',
            ], $overrides)
        );
    }

    private function withQualifiedEnvironment(callable $test, array $overrides = []): void
    {
        $values = array_replace([
            'SIF_ENV' => 'PREPRODUCTION', 'SIF_ISSUER_NIF' => '89890001K',
            'SIF_ISSUER_ADDRESS' => 'Carrer de Proves 1', 'SIF_ISSUER_POSTAL_CODE' => '08001',
            'SIF_ISSUER_CITY' => 'Barcelona', 'SIF_ISSUER_PROVINCE' => 'Barcelona',
            'SIF_ISSUER_COUNTRY' => 'ES',
            'SIF_ISSUER_NAME' => 'EMISOR DE PRUEBAS', 'SIF_AEAT_SYSTEM_NAME' => 'SIF PrisMa TEST',
            'SIF_AEAT_SYSTEM_ID' => 'PM', 'SIF_AEAT_SYSTEM_VERSION' => '0.3-TEST',
            'SIF_AEAT_INSTALLATION_ID' => 'LOCAL-TEST',
            'SIF_AEAT_SYSTEM_PRODUCER_NIF' => '89890001K',
            'SIF_AEAT_SYSTEM_PRODUCER_NAME' => 'PRODUCTOR DE PRUEBAS',
        ], $overrides);
        $previous = [];
        foreach ($values as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            $test();
        } finally {
            foreach ($previous as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
        }
    }

    private function snapshot(): array
    {
        return [
            'gift' => [
                'ID' => 77,
                'NOM_CURS' => 'Comunicacio assertiva',
                'CCURS' => 'COM',
                'NOMC' => 'Compradora Regal',
                'NIFC' => '55555555R',
                'MAILC' => 'compradora@example.test',
                'ADRECAC' => 'Carrer Regal 5',
                'POBLEC' => 'Barcelona',
                'CPC' => '08005',
                'PROVINCIA' => 'Barcelona',
                'CODI' => 'REGAL-77',
                'IMPORT' => '120.00',
                'FACT_REL' => 0,
                'ORIGEN' => 'Compradora Regal',
                'DESTI' => 'Destinatari Regal',
                'OBSERVACIONS' => 'Dedicatoria',
            ],
        ];
    }
}
