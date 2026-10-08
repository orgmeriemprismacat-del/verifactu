<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupCheckoutBoundaryTest
{
    public function testGroupCheckoutUsesOptInSifCutoverAndCanonicalIntentOrder(): void
    {
        $root = dirname(__DIR__, 3);
        $paths = [
            $root . '/codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
            $root . '/codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
        ];

        foreach ($paths as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                Assert::fail('Could not load group checkout page: ' . $path);
            }

            Assert::stringContainsString(
                "getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED')",
                $source
            );
            Assert::stringContainsString(
                "getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED')",
                $source
            );
            Assert::stringContainsString(
                "if (!\$groupLegacyDrainConfirmed)",
                $source
            );
            Assert::stringContainsString(
                "in_array('G', \$preflightTypes, true) && \$groupCutoverEnabled",
                $source
            );
            Assert::stringContainsString(
                "require_once __DIR__ . '/inc/GroupPaymentGate.php'",
                $source
            );
            Assert::stringContainsString(
                "'source_type' => 'GRUP'",
                $source
            );
            Assert::stringContainsString(
                "\$canonicalGroupOrder = trim((string) (\$intent['ds_order'] ?? ''))",
                $source
            );
            Assert::stringContainsString(
                "\$groupOrder = \$canonicalGroupOrder",
                $source
            );
            Assert::stringContainsString(
                "\$url = \$groupCallbackUrl",
                $source
            );
            Assert::stringContainsString(
                'realitzaPagamentGrupAutomatic.php?idPag=',
                $source
            );
            Assert::stringContainsString(
                "\$redsysPaymentUrl = (\$validatedPackCheckout !== null || \$validatedGroupCheckout !== null)",
                $source
            );
            Assert::stringContainsString(
                "Aquest pagament de grup requereix revisió",
                $source
            );
        }
    }

    public function testGenericIntentEndpointRoutesGroupThroughCommercialStaging(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/redsys/intents/create.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys intent endpoint');
        }

        Assert::stringContainsString('RedsysGroupPaymentIntentService', $source);
        Assert::stringContainsString("\$sourceType === 'GRUP'", $source);
        Assert::stringContainsString(
            '(new RedsysGroupPaymentIntentService($service))->create($db, $payload)',
            $source
        );
    }
}
