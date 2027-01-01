<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysUsocWebCutoverBoundaryTest
{
    public function testCourseIntentApiBuildsUsocSplitServerSide(): void
    {
        $source = $this->read('sif/public/api/redsys/course-intent.php');

        Assert::stringContainsString('LegacyUsocPriceSnapshotResolver', $source);
        Assert::stringContainsString('LegacyUsocInvoicePayloadBuilder', $source);
        Assert::stringContainsString('UsocCommercialStager', $source);
        Assert::stringContainsString('usocPrices: $usocPrices', $source);
        Assert::stringContainsString('$usocPrices = new LegacyUsocPriceSnapshotResolver()', $source);
        Assert::stringContainsString('usocPayloads: $usocPayloads', $source);
        Assert::stringContainsString('$usocPayloads = new LegacyUsocInvoicePayloadBuilder()', $source);
        Assert::stringContainsString('usocCommercialStager: $usocCommercialStager', $source);
        Assert::stringContainsString('$usocCommercialStager = new UsocCommercialStager(', $source);
        Assert::stringContainsString("requireCanonicalIdpag(\$payload['idpag'] ?? null)", $source);
        Assert::stringContainsString("'idpag' => \$idpag", $source);
        Assert::stringContainsString(
            "'requested_amount' => \$payload['requested_amount'] ?? null",
            $source
        );
        Assert::stringContainsString("'terminal' => \$payload['terminal'] ?? null", $source);

        foreach (['entity_amount', 'base_amount', 'billing', 'uuid_operation'] as $forbidden) {
            if (str_contains($source, "\$payload['{$forbidden}']")) {
                Assert::fail(
                    'USOC web caller must not provide authoritative field ' . $forbidden
                );
            }
        }
    }

    public function testUsocPriceResolverUsesLegacyPriceAndDiscountTables(): void
    {
        $source=$this->read('sif/src/Service/LegacyUsocPriceSnapshotResolver.php');
        Assert::stringContainsString('FROM preu p',$source);
        Assert::stringContainsString('WEB_USOC_CONTRACT',$source);
        Assert::stringContainsString('UsocFundedCourseAmounts::split(',$source);
        Assert::same(false,str_contains($source,'d.TIPUS = 4'));
        $quote=$this->read('sif/src/Repository/UsocApprovedContractQuoteReader.php');
        Assert::stringContainsString('usoc_enrollment_contract_quote',$quote);
        Assert::stringContainsString('usoc_enrollment_quote_revocation',$quote);
        Assert::stringContainsString('APPROVED_AT',$quote);
    }

    public function testActiveCheckoutAdoptsServerSideUsocBilling(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString("\$authoritativeBilling = \$intent['billing'] ?? null", $source);
        Assert::stringContainsString("\$nomTitularPag = \$authoritativeName", $source);
        Assert::stringContainsString("\$dniTitularPag = \$authoritativeNif", $source);
        Assert::stringContainsString("\$email = \$authoritativeEmail", $source);

        $intent = strpos($source, 'SifRedsysCourseIntentClient.php');
        $billing = strpos($source, '$authoritativeBilling');
        $merchant = strpos($source, 'DS_MERCHANT_TITULAR');

        Assert::same(
            true,
            $intent !== false && $billing !== false && $merchant !== false
                && $intent < $billing && $billing < $merchant
        );
    }

    public function testUsocIntentIsDispatchedToUsocHandler(): void
    {
        $service = $this->read('sif/src/Service/RedsysUsocInvoiceService.php');
        $worker = $this->read('sif/scripts/process-redsys-callback-queue.php');

        Assert::stringContainsString("return 'USOC_ALUMNE';", $service);
        Assert::stringContainsString('new RedsysUsocInvoiceService(', $worker);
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
