<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysGroupPreviewScriptTest
{
    public function testPreviewBuildsGroupPayloadWithoutIssuingInvoice(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/preview-redsys-group.php');

        if ($source === false) {
            Assert::fail('Could not read Redsys group preview script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('ConnectionFactory::make($config)', $source);
        Assert::stringContainsString('new RedsysNotificationRepository()', $source);
        Assert::stringContainsString('new RedsysPaymentIntentRepository()', $source);
        Assert::stringContainsString('findByDsOrder($sifDb, $dsOrder)', $source);
        Assert::stringContainsString('SNAPSHOT_JSON', $source);
        Assert::stringContainsString('new LegacyGroupInvoicePayloadBuilder()', $source);
        Assert::stringContainsString('new RedsysInvoicePayloadBuilder($notifications)', $source);
        Assert::stringContainsString('buildFromValidatedNotification($sifDb, $dsOrder, $basePayload)', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        if (str_contains($source, 'ConnectionFactory::makeLegacy($config)')
            || str_contains($source, 'LegacyGroupSnapshotRepository')
        ) {
            Assert::fail('Group preview must use the frozen intent snapshot.');
        }

        if (str_contains($source, 'new InvoiceService(')) {
            Assert::fail('Group preview must not build InvoiceService.');
        }

        if (str_contains($source, 'issueInvoice(') || str_contains($source, 'issueFromValidatedNotification(')) {
            Assert::fail('Group preview must not issue invoices.');
        }
    }
}
