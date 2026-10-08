<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Service\InvoiceBeforePaymentCoverageBackfillAuditService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceBeforePaymentCoverageBackfillAuditServiceTest
{
    public function testCleanUc004OriginsAreSafeForBackfill(): void
    {
        $db = TestDatabase::fresh();
        $issued = $this->issueHistoricalBeforePayment($db, 11, 'HIST|UC004|ONE');

        $audit = (new InvoiceBeforePaymentCoverageBackfillAuditService())->audit($db);

        Assert::same(true, $audit['safe_for_backfill']);
        Assert::same(0, $audit['duplicate_relation_row_count']);
        Assert::same(0, $audit['conflicting_origin_count']);
        Assert::same(0, $audit['missing_idempotency_count']);
        Assert::same(0, $audit['invalid_origin_count']);
        Assert::same(true, $issued['uuid_factura'] !== '');
    }

    public function testDuplicateRelationRowsInsideSameInvoiceBlockBackfill(): void
    {
        $db = TestDatabase::fresh();
        $issued = $this->issueHistoricalBeforePayment($db, 11, 'HIST|UC004|DUP-REL');

        $db->exec(
            "INSERT INTO fact_rels (
                UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID,
                ID_FACTURA_LINIA, RELATION_TYPE, IDPAG, DS_ORDER, VISIBLE_ALUMNE
             )
             SELECT UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID,
                    ID_FACTURA_LINIA, RELATION_TYPE, IDPAG, DS_ORDER, VISIBLE_ALUMNE
             FROM fact_rels
             WHERE UUID_FACTURA = " . $db->quote($issued['uuid_factura']) . "
             LIMIT 1"
        );

        $audit = (new InvoiceBeforePaymentCoverageBackfillAuditService())->audit($db);

        Assert::same(false, $audit['safe_for_backfill']);
        Assert::same(1, $audit['duplicate_relation_row_count']);
        Assert::same(0, $audit['conflicting_origin_count']);
        Assert::same(2, (int) $audit['duplicate_relation_rows'][0]['RELATION_COUNT']);
    }

    public function testTwoHistoricalBeforePaymentInvoicesOnSameOriginBlockBackfill(): void
    {
        $db = TestDatabase::fresh();
        $this->issueHistoricalBeforePayment($db, 11, 'HIST|UC004|A');
        $this->issueHistoricalBeforePayment($db, 11, 'HIST|UC004|B');

        $audit = (new InvoiceBeforePaymentCoverageBackfillAuditService())->audit($db);

        Assert::same(false, $audit['safe_for_backfill']);
        Assert::same(0, $audit['duplicate_relation_row_count']);
        Assert::same(1, $audit['conflicting_origin_count']);
        Assert::same(2, (int) $audit['conflicting_origins'][0]['INVOICE_COUNT']);
        Assert::same(11, (int) $audit['conflicting_origins'][0]['SOURCE_ID']);
    }

    private function issueHistoricalBeforePayment(
        \PDO $db,
        int $sourceId,
        string $key
    ): array {
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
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

        $stmt = $db->prepare(
            'UPDATE factura
             SET EMESA_ABANS_COBRAMENT = 1
             WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$issued['uuid_factura']]);

        return $issued;
    }
}
