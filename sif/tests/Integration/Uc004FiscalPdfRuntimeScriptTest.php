<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc004FiscalPdfRuntimeScriptTest
{
    public function testRuntimeVerifierUsesActualRendererAndSyntheticPrivatePreview(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-uc004-fiscal-pdf-runtime.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-004 fiscal PDF runtime verifier');
        }

        foreach ([
            'SIF_ENV=production',
            'VerifactuFiscalPdfRenderer',
            'DompdfPdfEngine',
            'QrencodeCliPngEncoder',
            'AeatInvoiceQrUrlBuilder',
            'PrivateDocumentWriter',
            'PrivateDocumentStore',
            'UC004_FISCAL_PDF_RUNTIME',
            'actual_verifactu_fiscal_renderer_used',
            'private_storage_write_read_hash_match',
            'synthetic_data_only',
            '--keep-preview',
            'runtime-checks/uc004-fiscal-preview-',
            "hash('sha256',",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        foreach ([
            'ConnectionFactory::make(',
            'SELECT ',
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            'issueInvoice(',
            'registerPayment(',
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail(
                    'UC-004 fiscal PDF runtime verifier must not read or mutate business data: '
                    . $forbidden
                );
            }
        }
    }
}
