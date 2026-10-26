<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ManualGiftPreproductionScriptTest
{
    public function testScriptBuildsManualPreproductionGiftProcessor(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/process-manual-gift.php');

        if ($source === false) {
            Assert::fail('Could not read manual gift preproduction script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('ConnectionFactory::make($config)', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('new ManualGiftInvoiceService(', $source);
        Assert::stringContainsString('new LegacyGiftSnapshotRepository()', $source);
        Assert::stringContainsString('new ManualGiftInvoicePayloadBuilder()', $source);
        Assert::stringContainsString('--gift-id=', $source);
        Assert::stringContainsString('--gift-code=', $source);
        Assert::stringContainsString('issueByGiftIdFromManualPayment', $source);
        Assert::stringContainsString('issueByGiftCodeFromManualPayment', $source);
        Assert::stringContainsString('legacy_sync_executed', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        Assert::stringContainsString('->syncAfterSifSuccess(', $source);
        Assert::stringContainsString("['status'] ?? null) !== 'VERIFIED'", $source);
        Assert::stringContainsString("['projection_key']", $source);
        $repository = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Repository/LegacySyncRepository.php');
        $start = strpos($repository, 'public function syncGiftSummary(');
        $end = strpos($repository, 'public function groupPaymentState(', $start);
        $giftProjection = substr($repository, $start, $end - $start);
        Assert::stringContainsString('UPDATE regal', $giftProjection);
        Assert::same(false, str_contains($giftProjection, 'FACT_REL'));
    }
}
