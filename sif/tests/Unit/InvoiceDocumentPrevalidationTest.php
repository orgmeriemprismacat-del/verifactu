<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;

final class InvoiceDocumentPrevalidationTest
{
    public function testMissingIssuerStopsIssueBeforeAnyFiscalWriteAndRollsBack(): void
    {
        $this->withEnvironment(Fixtures::issuerEnvironment(), function (): void {
            $this->withEnvironment(['SIF_ISSUER_ADDRESS' => ''], function (): void {
                $db = new class extends \PDO {
                    public bool $active = false;
                    public bool $rolledBack = false;
                    public array $queries = [];
                    public function __construct() {}
                    public function beginTransaction(): bool { $this->active = true; return true; }
                    public function inTransaction(): bool { return $this->active; }
                    public function rollBack(): bool { $this->rolledBack = true; $this->active = false; return true; }
                    public function prepare(string $query, array $options = []): \PDOStatement|false
                    {
                        $this->queries[] = $query;
                        if (!str_starts_with($query, 'SELECT * FROM factura WHERE IDEMPOTENCY_KEY')) {
                            throw new \RuntimeException('Unexpected access before document prevalidation: ' . $query);
                        }
                        return new class extends \PDOStatement {
                            public function execute(?array $params = null): bool { return true; }
                            public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $orientation = \PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return false; }
                        };
                    }
                };
                $service = new \Prisma\Sif\Service\InvoiceService(
                    new \Prisma\Sif\Database\TransactionRunner($db),
                    new InvoicePayloadValidator(),
                    new \Prisma\Sif\Repository\FiscalSequenceRepository(),
                    new \Prisma\Sif\Repository\InvoiceRepository(
                        new \Prisma\Sif\Domain\UuidGenerator(), new \Prisma\Sif\Domain\HashCalculator())
                );
                Assert::throws(SifException::class, static fn () => $service->issueInvoice(Fixtures::invoicePayload()), 422);
                Assert::same(true, $db->rolledBack);
                Assert::same(1, count($db->queries));
            });
        });
    }

    public function testRecipientFieldsAreRequiredInEveryEnvironmentAndFullInvoiceType(): void
    {
        foreach (['development', 'test', 'preproduction', 'production'] as $env) {
            $this->withEnvironment(['SIF_ENV' => $env], function (): void {
                foreach (['F1', 'R1', 'R3', 'R4'] as $type) {
                    foreach (['address', 'cp', 'city', 'country'] as $field) {
                        foreach ([null, '', '  ', []] as $value) {
                            $payload = Fixtures::invoicePayload(['type' => $type, 'series' => $type === 'F1' ? 'A' : 'R']);
                            $payload['billing'][$field] = $value;
                            $error = Assert::throws(SifException::class,
                                static fn () => (new InvoicePayloadValidator())->validate($payload), 422);
                            Assert::stringContainsString('billing.' . $field, $error->getMessage());
                        }
                    }
                }
            });
        }
    }

    public function testDevelopmentFreezeRejectsEveryMissingIssuerField(): void
    {
        $this->withEnvironment(Fixtures::issuerEnvironment(), function (): void {
            foreach (['ADDRESS', 'POSTAL_CODE', 'CITY', 'COUNTRY'] as $field) {
                $name = 'SIF_ISSUER_' . $field;
                $this->withEnvironment([$name => ''], function () use ($field): void {
                    $error = Assert::throws(SifException::class,
                        static fn () => (new FiscalSnapshotFactory())->prevalidate(Fixtures::invoicePayload()), 422);
                    Assert::stringContainsString('issuer.' . strtolower($field), $error->getMessage());
                    Assert::throws(SifException::class, static fn () => (new FiscalSnapshotFactory())->freeze(
                        Fixtures::invoicePayload(), 'A2026/000001', new \DateTimeImmutable('2026-10-12')), 422);
                });
            }
            $this->withEnvironment(['SIF_ISSUER_ADDRESS' => str_repeat('x', 251)], function (): void {
                Assert::throws(SifException::class,
                    static fn () => (new FiscalSnapshotFactory())->prevalidate(Fixtures::invoicePayload()), 422);
            });
        });
    }

    public function testDevelopmentFreezeRejectsAllMissingRecipientFieldsTogether(): void
    {
        $this->withEnvironment(Fixtures::issuerEnvironment(), function (): void {
            $payload = Fixtures::invoicePayload();
            unset($payload['billing']['address'], $payload['billing']['cp'], $payload['billing']['city']);
            $error = Assert::throws(SifException::class, static fn () => (new FiscalSnapshotFactory())->freeze(
                $payload, 'A2026/000001', new \DateTimeImmutable('2026-10-12')), 422);
            foreach (['address', 'cp', 'city'] as $field) {
                Assert::stringContainsString('billing.' . $field, $error->getMessage());
            }
        });
    }

    public function testCompleteDevFixtureFreezesAndSimplifiedInvoiceKeepsItsException(): void
    {
        $this->withEnvironment(Fixtures::issuerEnvironment(), function (): void {
            foreach (['F1', 'F2'] as $type) {
                $payload = Fixtures::invoicePayload(['type' => $type]);
                if ($type === 'F2') {
                    foreach (['address', 'cp', 'city', 'country'] as $field) {
                        unset($payload['billing'][$field]);
                    }
                }
                $payload = (new InvoicePayloadValidator())->validate($payload);
                (new FiscalSnapshotFactory())->prevalidate($payload);
                $snapshot = (new FiscalSnapshotFactory())->freeze($payload, 'A2026/000001', new \DateTimeImmutable('2026-10-12'));
                Assert::same($type, $snapshot['invoice']['type']);
                Assert::same('Carrer Exemple 1', $snapshot['issuer']['address']);
                $mapped = (new \Prisma\Sif\Aeat\FiscalMapper())->map($snapshot);
                $payload['fiscal_snapshot'] = $snapshot;
                $payload['aeat'] = (new \Prisma\Sif\Aeat\RecordFactory())->freeze(
                    'RegistroAlta', $mapped['aeat_header'], $mapped['aeat_fields'], null,
                    new \DateTimeImmutable('2026-10-12'));
                $pdf = new class implements \Prisma\Sif\Contract\PdfEngineInterface {
                    public function renderHtml(string $html): string { return '%PDF-1.4 synthetic'; }
                };
                $qr = new class implements \Prisma\Sif\Contract\QrCodePngEncoderInterface {
                    public function encode(string $payload, string $errorCorrection = 'M'): string
                    { return "\x89PNG\r\n\x1a\nsynthetic"; }
                };
                $renderer = new \Prisma\Sif\Service\VerifactuFiscalPdfRenderer(
                    $pdf, $qr, new \Prisma\Sif\Service\AeatInvoiceQrUrlBuilder(
                        'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'), 'G00000000', 'Emissor sintetic DEV');
                $result = $renderer->render([
                    'invoice' => ['type' => $type, 'num_visible' => 'A2026/000001', 'issued_at' => '2026-10-12'],
                    'payload' => $payload,
                ], ['DOCUMENT_TYPE' => 'PDF']);
                Assert::same('pdf', $result['extension']);
            }
        });
    }

    private function withEnvironment(array $values, callable $test): void
    {
        $previous = [];
        foreach ($values as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            $test();
        } finally {
            foreach ($previous as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }
}
