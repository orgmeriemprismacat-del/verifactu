<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Service\CrossChannelOriginCoverageAuditService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CrossChannelOriginCoverageAuditServiceTest
{
    public function testReportsOnlySingleOriginWhenThereIsOneInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'MANUAL|CURS|ONE', 'INTRANET', 11, null, '100.00');

        $audit = (new CrossChannelOriginCoverageAuditService())->audit($db);

        Assert::same(1, $audit['origin_count']);
        Assert::same(1, $audit['single_invoice_origin_count']);
        Assert::same(0, $audit['multi_invoice_origin_count']);
        Assert::same([], $audit['classification_counts']);
        Assert::same(0, $audit['review_required_count']);
        Assert::same([], $audit['multi_invoice_origins']);
    }

    public function testClassifiesRedsysCourseFractionsAsCandidateButKeepsReviewRequired(): void
    {
        $db = TestDatabase::fresh();

        $this->issue(
            $db,
            'REDSYS|CURS|IDPAG:400|ORDER:FRACTION-A',
            'REDSYS',
            11,
            400,
            '40.00'
        );
        $this->issue(
            $db,
            'REDSYS|CURS|IDPAG:400|ORDER:FRACTION-B',
            'REDSYS',
            11,
            400,
            '80.00'
        );

        $audit = (new CrossChannelOriginCoverageAuditService())->audit($db);
        $origin = $audit['multi_invoice_origins'][0];

        Assert::same(1, $audit['origin_count']);
        Assert::same(1, $audit['multi_invoice_origin_count']);
        Assert::same(1, $audit['review_required_count']);
        Assert::same(
            1,
            $audit['classification_counts']['REDSYS_COURSE_FRACTION_CANDIDATE']
        );
        Assert::same(2, $origin['invoice_count']);
        Assert::same('120.00', $origin['sum_invoice_total']);
        Assert::same('REDSYS_COURSE_FRACTION_CANDIDATE', $origin['classification']);
        Assert::same(true, $origin['review_required']);
        Assert::same(
            'MULTIPLE_REDSYS_COURSE_ORDERS_SAME_IDPAG',
            $origin['reason_code']
        );
    }

    public function testFlagsMultipleBillingNifsAsPotentialSplitPayerReview(): void
    {
        $db = TestDatabase::fresh();

        $this->issue(
            $db,
            'MANUAL|CURS|SPLIT-A',
            'INTRANET',
            13,
            null,
            '60.00',
            '11111111H'
        );
        $this->issue(
            $db,
            'MANUAL|CURS|SPLIT-B',
            'INTRANET',
            13,
            null,
            '40.00',
            'G22222222'
        );

        $audit = (new CrossChannelOriginCoverageAuditService())->audit($db);
        $origin = $audit['multi_invoice_origins'][0];

        Assert::same('MULTI_BILLING_ORIGIN_REVIEW', $origin['classification']);
        Assert::same(
            'MULTIPLE_BILLING_NIFS_SAME_INSCRIPTION_ORIGIN',
            $origin['reason_code']
        );
        Assert::same(true, $origin['review_required']);
        Assert::same(
            ['11111111H', 'G22222222'],
            $origin['billing_nifs']
        );
        Assert::same(
            ['11111111H', 'G22222222'],
            array_column($origin['invoices'], 'billing_nif')
        );
        Assert::same(
            1,
            $audit['classification_counts']['MULTI_BILLING_ORIGIN_REVIEW']
        );
    }

    public function testMixedChannelsRemainManualReview(): void
    {
        $db = TestDatabase::fresh();

        $this->issue(
            $db,
            'REDSYS|CURS|IDPAG:401|ORDER:ONE',
            'REDSYS',
            12,
            401,
            '50.00'
        );
        $this->issue(
            $db,
            'MANUAL|CURS|INSCRIPCIO:12|REF:TWO',
            'INTRANET',
            12,
            null,
            '50.00'
        );

        $audit = (new CrossChannelOriginCoverageAuditService())->audit($db);
        $origin = $audit['multi_invoice_origins'][0];

        Assert::same('MULTI_INVOICE_ORIGIN_REVIEW', $origin['classification']);
        Assert::same(true, $origin['review_required']);
        Assert::same(
            'MULTIPLE_FISCAL_INVOICES_SAME_INSCRIPTION_ORIGIN',
            $origin['reason_code']
        );
    }

    private function issue(
        \PDO $db,
        string $key,
        string $channel,
        int $sourceId,
        ?int $idpag,
        string $total,
        ?string $billingNif = null
    ): array {
        $relation = [
            'source_type' => 'INSCRIPCIO',
            'source_id' => $sourceId,
            'relation_type' => 'ORIGIN',
        ];
        if ($idpag !== null) {
            $relation['idpag'] = $idpag;
        }

        $overrides = [
            'idempotency_key' => $key,
            'source_channel' => $channel,
                'totals' => [
                    'import_base' => $total,
                    'discount' => '0.00',
                    'taxable_base' => $total,
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => $total,
                ],
                'relations' => [$relation],
            'lines' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
                'unit_price' => $total,
                'base' => $total,
                'import_base' => $total,
                'taxable_base' => $total,
                'total' => $total,
            ]],
        ];

        if ($billingNif !== null) {
            $billing = Fixtures::invoicePayload()['billing'];
            $billing['nif'] = $billingNif;
            $overrides['billing'] = $billing;
        }

        return IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload($overrides)
        );
    }
}
