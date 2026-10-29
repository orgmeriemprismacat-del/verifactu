<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePreviewSummary;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoicePreviewSummaryTest
{
    public function testPreviewKeepsNonSensitiveFiscalSummaryOnly(): void
    {
        $payload = $this->fixture();
        $summary = HistoricalInvoicePreviewSummary::fromPayload($payload);

        Assert::same('A2024/00123', $summary['document_number']);
        Assert::same('100.00', $summary['total']);
        Assert::same('90.00', $summary['taxable_base']);
        Assert::same(1, $summary['line_count']);
        Assert::same(1, $summary['source_relation_count']);
        Assert::same(true, $summary['dry_run']);
        Assert::same(false, $summary['ready_for_import']);
        Assert::same(false, $summary['payment_proven']);
        Assert::same(false, $summary['document_custody_verified']);

        $encoded = json_encode($summary, JSON_THROW_ON_ERROR);
        foreach (['SECRET_NIF', 'SECRET_NAME', 'SECRET_EMAIL', 'SECRET_DNI',
            'SECRET_ADDRESS', 'SECRET_DS_ORDER', 'SECRET_PRIVATE_PATH',
            'SECRET_ORIGINAL_UUID', 'SECRET_CONCEPT'] as $secret) {
            if (str_contains($encoded, $secret)) {
                Assert::fail('Historical preview disclosed private fiscal content');
            }
        }
    }

    public function testDocumentalPaymentDateNeverProvesBankPayment(): void
    {
        $withDate = HistoricalInvoicePreviewSummary::fromPayload($this->fixture());
        Assert::same(true, $withDate['payment_date_recorded']);
        Assert::same(false, $withDate['payment_proven']);

        $withoutDate = $this->fixture();
        unset($withoutDate['payment_date']);
        Assert::same(false,
            HistoricalInvoicePreviewSummary::fromPayload($withoutDate)['payment_date_recorded']
        );
    }

    public function testMultiOriginalDoesNotExposeOriginalUuids(): void
    {
        $payload = $this->fixture();
        $payload['num_visible'] = 'R2024/00002';
        $payload['type'] = 'R4';
        $payload['rectification'] = ['originals' => [
            ['original_uuid_factura' => 'SECRET_ORIGINAL_UUID_ONE'],
            ['original_uuid_factura' => 'SECRET_ORIGINAL_UUID_TWO'],
        ]];
        $summary = HistoricalInvoicePreviewSummary::fromPayload($payload);
        Assert::same(2, $summary['reviewed_originals_declared']);
        if (str_contains(json_encode($summary, JSON_THROW_ON_ERROR), 'SECRET_ORIGINAL_UUID')) {
            Assert::fail('Historical preview disclosed a corrected invoice UUID');
        }
    }

    public function testInvalidNumberIsRejectedBeforePreview(): void
    {
        $payload = $this->fixture();
        $payload['num_visible'] = "A2024/1\nSECRET_NIF";
        Assert::throws(SifException::class, static function () use ($payload): void {
            HistoricalInvoicePreviewSummary::fromPayload($payload);
        }, 422);
    }

    private function fixture(): array
    {
        return [
            'num_visible' => 'A2024/00123',
            'issue_date' => '2024-03-15 10:00:00',
            'type' => 'F1',
            'payment_status' => 'PAID',
            'payment_date' => '2024-03-18 12:00:00',
            'ready_for_import' => true,
            'issuer' => ['nif' => 'SECRET_NIF', 'name' => 'SECRET_NAME'],
            'billing' => [
                'nif' => 'SECRET_DNI', 'name' => 'SECRET_NAME',
                'address' => 'SECRET_ADDRESS', 'email' => 'SECRET_EMAIL',
            ],
            'totals' => ['total' => '100.00', 'taxable_base' => '90.00'],
            'lines' => [['concept' => 'SECRET_CONCEPT']],
            'relations' => [['source_id' => 9123, 'ds_order' => 'SECRET_DS_ORDER']],
            'document' => ['path' => 'SECRET_PRIVATE_PATH'],
            'rectification' => ['original_uuid_factura' => 'SECRET_ORIGINAL_UUID'],
        ];
    }
}
