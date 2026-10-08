<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceCandidatePreflightService;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceCandidatePreflightServiceTest
{
    public function testCandidatePreflightIsRollbackOnlyForCreate(): void
    {
        $db = TestDatabase::fresh();
        $service = new HistoricalInvoiceCandidatePreflightService(
            new HistoricalInvoicePayloadBuilder()
        );

        $result = $service->check($db, $this->input());

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['read_only']);
        Assert::same('CREATE', $result['mode']);
        Assert::same(9123, $result['legacy_id']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());
    }

    public function testCandidatePreflightRecognizesSafeIdempotentReuse(): void
    {
        $db = TestDatabase::fresh();
        $this->import($db, $this->input());

        $result = (new HistoricalInvoiceCandidatePreflightService(
            new HistoricalInvoicePayloadBuilder()
        ))->check($db, $this->input());

        Assert::same('REUSE', $result['mode']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());
    }

    public function testCandidatePreflightRejectsSameKeyWithDifferentMaterialPayload(): void
    {
        $db = TestDatabase::fresh();
        $this->import($db, $this->input());

        $candidate = $this->input();
        $candidate['billing']['name'] = 'Client Historic Diferent';

        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoiceCandidatePreflightService(
                new HistoricalInvoicePayloadBuilder()
            ))->check($db, $candidate),
            409
        );

        Assert::stringContainsString('payload', strtolower($error->getMessage()));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testCandidatePreflightRejectsLegacyOriginOwnedByAnotherInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->import($db, $this->input());

        $candidate = $this->input();
        $candidate['num_visible'] = 'A2024/000124';
        $candidate['idempotency_key'] = 'HISTORIC|SECOND-CANDIDATE';

        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoiceCandidatePreflightService(
                new HistoricalInvoicePayloadBuilder()
            ))->check($db, $candidate),
            409
        );

        Assert::stringContainsString('legacy origin', $error->getMessage());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testCandidatePreflightRejectsEFactClaimPointingToDifferentUuid(): void
    {
        $db = TestDatabase::fresh();

        $first = $this->input();
        $first['E_FACT'] = 1;
        $first['relations'] = [
            [
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
                'relation_type' => 'HISTORIC_LINK',
                'factura_relacionada' => 700,
            ],
            [
                'source_type' => 'INSCRIPCIO',
                'source_id' => 8123,
                'relation_type' => 'ORIGIN',
            ],
        ];
        $firstResult = $this->import($db, $first);

        $second = $this->input();
        $second['num_visible'] = 'A2024/000124';
        $second['legacy_id'] = 9124;
        $second['idempotency_key'] = 'HISTORIC|FACT:A2024/000124';
        $second['relations'] = [[
            'source_type' => 'HISTORIC_WEB_FACTURES',
            'source_id' => 9124,
            'relation_type' => 'HISTORIC_LINK',
        ]];
        $secondResult = $this->import($db, $second);

        $db->prepare(
            'UPDATE invoice_before_payment_coverage
             SET UUID_FACTURA = ?
             WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?'
        )->execute([
            $secondResult['uuid_factura'],
            'INSCRIPCIO',
            8123,
        ]);

        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoiceCandidatePreflightService(
                new HistoricalInvoicePayloadBuilder()
            ))->check($db, $first),
            409
        );

        Assert::stringContainsString('owned by another invoice', $error->getMessage());
        Assert::same(
            $firstResult['uuid_factura'],
            (string) $db->query(
                "SELECT UUID_FACTURA FROM factura WHERE NUM_VISIBLE = 'A2024/000123'"
            )->fetchColumn()
        );
    }

    public function testCandidatePreflightUsesSameFiscalSequenceRules(): void
    {
        $db = TestDatabase::fresh();
        $db->prepare(
            'INSERT INTO fiscal_sequence (TIPUS_SERIE, ANY_FACT, LAST_NUM) VALUES (?, ?, ?)'
        )->execute(['A', 2024, 100]);

        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoiceCandidatePreflightService(
                new HistoricalInvoicePayloadBuilder()
            ))->check($db, $this->input()),
            409
        );

        Assert::stringContainsString('active fiscal sequence', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testCandidatePreflightRejectsEFactWithoutInscriptionOrigin(): void
    {
        $db = TestDatabase::fresh();
        $candidate = $this->input();
        $candidate['E_FACT'] = 1;

        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoiceCandidatePreflightService(
                new HistoricalInvoicePayloadBuilder()
            ))->check($db, $candidate),
            422
        );

        Assert::stringContainsString('INSCRIPCIO/ORIGIN', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    private function import(\PDO $db, array $input): array
    {
        return (new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        ))->importHistoricalInvoice($input);
    }

    private function input(): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'payment_status' => 'UNKNOWN',
            'legacy_id' => 9123,
            'factura_relacionada' => 700,
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'address' => 'Carrer Historic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'country' => 'ES',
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
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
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
