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
                "\$redsysPaymentUrl = \$validatedPackCheckout !== null",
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
                "\$intentContractMatches =",
                $source
            );
            foreach ([
                "intent['uuid_intent']",
                "intent['ds_order']",
                "intent['idpag']",
                "intent['source_type']",
                "intent['source_id']",
                "intent['expected_amount']",
                "intent['currency']",
                "intent['terminal']",
                "intent['status']",
                'PACK_INTENT_CONTRACT_MISMATCH',
            ] as $contractFragment) {
                Assert::stringContainsString($contractFragment, $source);
            }

            $intentCreate = strpos($source, '(new SifPaymentIntentClient())->create([');
            $contractCheck = strpos($source, '$intentContractMatches =');
            $callbackConfig = strpos(
                $source,
                "\$packCallbackUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'))"
            );
            Assert::same(
                true,
                $intentCreate !== false
                    && $contractCheck !== false
                    && $callbackConfig !== false
            );
            Assert::same(true, $intentCreate < $contractCheck);
            Assert::same(true, $contractCheck < $callbackConfig);

            if (str_contains($source, "echo \$_POST['dni']") || str_contains($source, "echo \$_POST['email']")) {
                Assert::fail('PACK checkout must not echo raw POST holder values.');
            }
        }
    }
}
