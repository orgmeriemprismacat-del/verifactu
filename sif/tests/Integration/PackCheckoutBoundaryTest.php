<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class PackCheckoutBoundaryTest
{
    public function testPackCheckoutUsesServerAuthoritativeHolderAndEscapesPostedHtml(): void
    {
        $root = dirname(__DIR__, 3);
        $paths = [
            $root . '/codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
            $root . '/codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
        ];

        foreach ($paths as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                Assert::fail('Could not load PACK checkout page: ' . $path);
            }

            Assert::stringContainsString(
                "htmlspecialchars(\$checkoutDisplayDni, ENT_QUOTES, 'UTF-8')",
                $source
            );
            Assert::stringContainsString(
                "htmlspecialchars(\$checkoutDisplayName, ENT_QUOTES, 'UTF-8')",
                $source
            );
            Assert::stringContainsString(
                "htmlspecialchars(\$checkoutDisplayEmail, ENT_QUOTES, 'UTF-8')",
                $source
            );
            Assert::stringContainsString(
                "\$checkoutDisplayDni = (string) (\$validatedPackCheckout['snapshot']['billing']['nif'] ?? '')",
                $source
            );
            Assert::stringContainsString(
                "\$checkoutDisplayName = (string) (\$validatedPackCheckout['snapshot']['billing']['name'] ?? '')",
                $source
            );
            Assert::stringContainsString(
                "\$validatedPackCheckout['snapshot']['billing']['nif']",
                $source
            );
            Assert::stringContainsString(
                "\$validatedPackCheckout['snapshot']['billing']['name']",
                $source
            );
            Assert::stringContainsString(
                "\$validatedPackCheckout['snapshot']['billing']['email']",
                $source
            );
            Assert::stringContainsString(
                "getenv('SIF_REDSYS_PAYMENT_URL')",
                $source
            );
            Assert::stringContainsString(
                "'https://sis.redsys.es/sis/realizarPago'",
                $source
            );
            Assert::stringContainsString(
                "'https://sis-t.redsys.es:25443/sis/realizarPago'",
                $source
            );
            Assert::stringContainsString(
                "\$redsysPaymentUrl = (\$validatedPackCheckout !== null || \$validatedGroupCheckout !== null)",
                $source
            );
            Assert::stringContainsString(
                "htmlspecialchars(\$redsysPaymentUrl, ENT_QUOTES, 'UTF-8')",
                $source
            );
            Assert::stringContainsString(
                "if (\$dniTitularPag === '' || trim(\$nomTitularPag) === '' || trim(\$email) === '')",
                $source
            );
            Assert::stringContainsString(
                "\$canonicalPackOrder = trim((string) (\$intent['ds_order'] ?? ''))",
                $source
            );
            Assert::stringContainsString(
                "\$packOrder = \$canonicalPackOrder",
                $source
            );

            if (str_contains($source, "echo \$_POST['dni']") || str_contains($source, "echo \$_POST['email']")) {
                Assert::fail('PACK checkout must not echo raw POST holder values.');
            }
        }
    }

    public function testPackIntentEndpointUsesCommercialStagingService(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/redsys/intents/create.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys intent endpoint');
        }

        Assert::stringContainsString('RedsysPackPaymentIntentService', $source);
        Assert::stringContainsString("\$sourceType === 'PACK'", $source);
        Assert::stringContainsString(
            '(new RedsysPackPaymentIntentService($service))->create($db, $payload)',
            $source
        );
    }
}
