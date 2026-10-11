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
                [['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY']],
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

        $documents = [
            ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
            ['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
        ];
        $projection = $service->project($documents, $jobs);

        Assert::same('READY', $projection['document_status']);
        Assert::same(true, $projection['download_available']);
        Assert::same(20, $projection['document_id']);

        $service->assertCurrentDownload($documents, $jobs, 20);

        Assert::throws(
            SifException::class,
            fn () => $service->assertCurrentDownload($documents, $jobs, 10),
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

    public function testPreJobFallbackRejectsOlderPdfWithSameInvoice(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
            ['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
        ];

        Assert::same(20, $service->project($documents, [])['document_id']);
        $service->assertCurrentDownload($documents, [], 20);

        Assert::throws(
            SifException::class,
            fn () => $service->assertCurrentDownload($documents, [], 10),
            409
        );
    }

    public function testFailClosedWhenLatestCompletedPdfIsNotReady(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
            ['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'PENDING'],
        ];
        $jobs = [
            ['UUID_JOB' => 'old', 'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED', 'FACTURA_DOCUMENT_ID' => 10],
            ['UUID_JOB' => 'new', 'DOCUMENT_TYPE' => 'PDF',
                'STATUS' => 'COMPLETED', 'FACTURA_DOCUMENT_ID' => 20],
        ];

        Assert::throws(SifException::class,
            fn () => $service->assertCurrentDownload($documents, $jobs, 10), 409);
        Assert::throws(SifException::class,
            fn () => $service->assertCurrentDownload($documents, $jobs, 20), 409);
    }

    public function testPreJobArchivedRepresentationUsesReadyContract(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'ARCHIVED'],
        ];

        $projection = $service->project($documents, []);
        Assert::same('READY', $projection['document_status']);
        Assert::same(true, $projection['download_available']);
        Assert::same(10, $projection['document_id']);
        $service->assertCurrentDownload($documents, [], 10);
    }

    public function testPreJobNewestPendingBlocksOlderReadyRepresentation(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 10, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
            ['ID' => 20, 'TIPUS' => 'PDF', 'ESTAT' => 'PENDING'],
        ];
        $projection = $service->project($documents, []);
        Assert::same('PENDING', $projection['document_status']);
        Assert::same(false, $projection['download_available']);

        Assert::throws(SifException::class,
            fn () => $service->assertCurrentDownload($documents, [], 10), 409);
        Assert::throws(SifException::class,
            fn () => $service->assertCurrentDownload($documents, [], 20), 409);
    }

    public function testCompletedPdfJobRejectsXmlRepresentationEvenWhenReady(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 12, 'TIPUS' => 'XML', 'ESTAT' => 'READY'],
        ];
        $jobs = [
            ['DOCUMENT_TYPE' => 'PDF', 'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 12],
        ];

        $projection = $service->project($documents, $jobs);
        Assert::same('ERROR', $projection['document_status']);
        Assert::same(false, $projection['download_available']);
        Assert::same(null, $projection['document_id']);
        Assert::throws(
            SifException::class,
            fn () => $service->assertCurrentDownload($documents, $jobs, 12),
            409
        );
    }

    public function testCompletedPdfJobKeepsValidPdfAvailable(): void
    {
        $service = new InvoiceBeforePaymentDocumentProjectionService();
        $documents = [
            ['ID' => 12, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'],
        ];
        $jobs = [
            ['DOCUMENT_TYPE' => 'PDF', 'STATUS' => 'COMPLETED',
                'FACTURA_DOCUMENT_ID' => 12],
        ];

        $projection = $service->project($documents, $jobs);
        Assert::same('READY', $projection['document_status']);
        Assert::same(true, $projection['download_available']);
        Assert::same(12, $projection['document_id']);
        $service->assertCurrentDownload($documents, $jobs, 12);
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
