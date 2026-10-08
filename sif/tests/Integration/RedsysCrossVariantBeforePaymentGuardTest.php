<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysCrossVariantBeforePaymentGuardTest
{
    public function testInscriptionBasedRedsysVariantsReuseStrictUc004Coverage(): void
    {
        foreach ([
            'sif/src/Service/RedsysPackInvoiceService.php',
            'sif/src/Service/RedsysGroupInvoiceService.php',
            'sif/src/Service/RedsysUsocInvoiceService.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString(
                '$this->coveredPayments->registerIfCovered(',
                $source
            );
            Assert::stringContainsString(
                'issueInvoiceRespectingBeforePaymentCoverage($payload)',
                $source
            );
        }

        $gift = $this->read('sif/src/Service/RedsysGiftInvoiceService.php');
        Assert::stringContainsString('$this->invoices->issueInvoice($payload)', $gift);
        if (str_contains($gift, 'issueInvoiceRespectingBeforePaymentCoverage')) {
            Assert::fail(
                'REGAL must not use the INSCRIPCIO-only UC-004 overlap guard.'
            );
        }
    }

    public function testDirectVariantProcessorsInjectCoveredInvoiceResolver(): void
    {
        foreach ([
            'sif/scripts/process-redsys-pack.php',
            'sif/scripts/process-redsys-group.php',
            'sif/scripts/process-redsys-usoc.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString(
                'new InvoiceBeforePaymentCoverageRepository()',
                $source
            );
            Assert::stringContainsString('$beforePaymentCoverage', $source);
            Assert::stringContainsString(
                'new RedsysCoveredInvoicePaymentService(',
                $source
            );
            Assert::stringContainsString('$coveredInvoicePayments', $source);
        }
    }

    public function testCallbackWorkerInjectsCoveredResolverIntoAllInscriptionVariants(): void
    {
        $source = $this->read('sif/scripts/process-redsys-callback-queue.php');

        Assert::stringContainsString(
            '$coveredInvoicePayments = new RedsysCoveredInvoicePaymentService(',
            $source
        );
        foreach ([
            'new RedsysCourseInvoiceService(',
            'new RedsysPackInvoiceService(',
            'new RedsysGroupInvoiceService(',
            'new RedsysUsocInvoiceService(',
        ] as $handler) {
            Assert::stringContainsString($handler, $source);
        }

        $uses = substr_count($source, '$coveredInvoicePayments');
        Assert::same(true, $uses >= 5);
    }

    public function testVariantPreflightsRequireCoverageAndOriginMutexTables(): void
    {
        foreach ([
            'sif/scripts/preflight-redsys-pack.php',
            'sif/scripts/preflight-redsys-group.php',
            'sif/scripts/preflight-redsys-usoc.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString(
                'invoice_before_payment_coverage_table',
                $source
            );
            Assert::stringContainsString('invoice_origin_guard_table', $source);
        }
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        $content = file_get_contents($path);
        if ($content === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $content;
    }
}
