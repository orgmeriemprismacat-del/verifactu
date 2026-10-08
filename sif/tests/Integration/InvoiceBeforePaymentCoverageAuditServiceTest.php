<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Service\InvoiceBeforePaymentCoverageAuditService;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceBeforePaymentCoverageAuditServiceTest
{
    public function testReportsConsistentCoverageForIssuedUc004(): void
    {
        $db = TestDatabase::fresh();
        $this->issueUc004($db, 11, 'INTRANET|FACTURA_ABANS_COBRAR|SEL:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');

        $audit = (new InvoiceBeforePaymentCoverageAuditService())->audit($db);

        Assert::same(0, $audit['missing_claims']);
        Assert::same(0, $audit['orphaned_claims']);
        Assert::same(0, $audit['idempotency_mismatches']);
        Assert::same(true, (new InvoiceBeforePaymentCoverageAuditService())->isConsistent($audit));
    }

    public function testDetectsMissingCoverageClaim(): void
    {
        $db = TestDatabase::fresh();
        $this->issueUc004($db, 11, 'INTRANET|FACTURA_ABANS_COBRAR|SEL:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');

        $db->exec('DELETE FROM invoice_before_payment_coverage');

        $audit = (new InvoiceBeforePaymentCoverageAuditService())->audit($db);

        Assert::same(1, $audit['missing_claims']);
        Assert::same(0, $audit['orphaned_claims']);
        Assert::same(false, (new InvoiceBeforePaymentCoverageAuditService())->isConsistent($audit));
    }

    public function testDetectsOrphanedCoverageClaim(): void
    {
        $db = TestDatabase::fresh();
        $issued = $this->issueUc004(
            $db,
            11,
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:cccccccccccccccccccccccccccccccccccccccc'
        );

        $db->prepare(
            'INSERT INTO invoice_before_payment_coverage (
                SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
             ) VALUES (?, ?, ?, ?)'
        )->execute([
            'INSCRIPCIO',
            999,
            $issued['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:cccccccccccccccccccccccccccccccccccccccc',
        ]);

        $audit = (new InvoiceBeforePaymentCoverageAuditService())->audit($db);

        Assert::same(0, $audit['missing_claims']);
        Assert::same(1, $audit['orphaned_claims']);
        Assert::same(false, (new InvoiceBeforePaymentCoverageAuditService())->isConsistent($audit));
    }

    public function testDetectsCoverageIdempotencyMismatch(): void
    {
        $db = TestDatabase::fresh();
        $this->issueUc004(
            $db,
            11,
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:dddddddddddddddddddddddddddddddddddddddd'
        );

        $db->exec(
            "UPDATE invoice_before_payment_coverage
             SET IDEMPOTENCY_KEY = 'INTRANET|FACTURA_ABANS_COBRAR|SEL:wrong'"
        );

        $audit = (new InvoiceBeforePaymentCoverageAuditService())->audit($db);

        Assert::same(0, $audit['missing_claims']);
        Assert::same(0, $audit['orphaned_claims']);
        Assert::same(1, $audit['idempotency_mismatches']);
        Assert::same(false, (new InvoiceBeforePaymentCoverageAuditService())->isConsistent($audit));
    }

    private function issueUc004(\PDO $db, int $sourceId, string $key): array
    {
        return (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment(
            Fixtures::invoicePayload([
                'idempotency_key' => $key,
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => $sourceId,
                    'relation_type' => 'ORIGIN',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => $sourceId,
                ]],
            ])
        );
    }
}
