<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentProjectionService;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentDocumentProjectionServiceTest
{
    public function testLatestPendingJobHidesOlderReadyPdf(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();

        $projection = $service->project(
            [[
                'ID' => 10,
                'TIPUS' => 'PDF',
                'ESTAT' => 'READY',
            ]],
            [
                [
                    'UUID_JOB' => 'job-v1',
                    'DOCUMENT_TYPE' => 'PDF',
                    'GENERATOR_VERSION' => 'v1',
                    'STATUS' => 'COMPLETED',
                    'FACTURA_DOCUMENT_ID' => 10,
                ],
                [
                    'UUID_JOB' => 'job-v2',
                    'DOCUMENT_TYPE' => 'PDF',
                    'GENERATOR_VERSION' => 'v2',
                    'STATUS' => 'PENDING',
                    'FACTURA_DOCUMENT_ID' => null,
                ],
            ]
        );

        Assert::same('PENDING', $projection['document_status']);
        Assert::same(false, $projection['download_available']);
        Assert::same(null, $projection['document_id']);

        Assert::throws(
            SifException::class,
            fn () => $service->assertCurrentDownload(
                [
                    [
                        'UUID_JOB' => 'job-v1',
                        'DOCUMENT_TYPE' => 'PDF',
                        'STATUS' => 'COMPLETED',
                        'FACTURA_DOCUMENT_ID' => 10,
                    ],
                    [
                        'UUID_JOB' => 'job-v2',
                        'DOCUMENT_TYPE' => 'PDF',
                        'STATUS' => 'PENDING',
                        'FACTURA_DOCUMENT_ID' => null,
                    ],
                ],
                10
            ),
            409
        );
    }

    public function testLatestCompletedJobExposesOnlyItsReadyPdf(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();

        $jobs = [
            [
                'UUID_JOB' => 'job-v1',
                'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 10,
            ],
            [
                'UUID_JOB' => 'job-v2',
                'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 20,
            ],
        ];

        $projection = $service->project(
            [
                ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
                ['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
            ],
            $jobs
        );

        Assert::same('READY', $projection['document_status']);
        Assert::same(true, $projection['download_available']);
        Assert::same(20, $projection['document_id']);

        $service->assertCurrentDownload($jobs, 20);

        Assert::throws(
            SifException::class,
            fn () => $service->assertCurrentDownload($jobs, 10),
            409
        );
    }

    public function testCompletedJobWithMissingOrUnavailableDocumentFailsClosed(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();

        $missing = $service->project(
            [],
            [[
                'UUID_JOB' => 'job-v2',
                'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 20,
            ]]
        );

        Assert::same('ERROR', $missing['document_status']);
        Assert::same(false, $missing['download_available']);
        Assert::same(null, $missing['document_id']);

        $notReady = $service->project(
            [['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'PENDING']],
            [[
                'UUID_JOB' => 'job-v2',
                'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 20,
            ]]
        );

        Assert::same('ERROR', $notReady['document_status']);
        Assert::same(false, $notReady['download_available']);
    }

    public function testPreJobReadyDocumentRemainsAvailableForCompatibility(): void
    {
        $projection = (new InvoiceBeforePaymentDocumentProjectionService())->project(
            [['ID' => 7, 'TIPUS' => 'PDF', 'ESTAT' => 'READY']],
            []
        );

        Assert::same('READY', $projection['document_status']);
        Assert::same(true, $projection['download_available']);
        Assert::same(7, $projection['document_id']);
    }
}
