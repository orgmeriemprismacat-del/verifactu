<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupCheckoutBoundaryTest
{
    public function testBothCheckoutSurfacesRouteGroupsThroughSifIntentAndCallback(): void
    {
        foreach ([
            dirname(__DIR__, 3) . '/codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
            dirname(__DIR__, 3) . '/codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
        ] as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                Assert::fail('Could not read group checkout surface: ' . $path);
            }

            Assert::stringContainsString('GroupPaymentGate.php', $source);
            Assert::stringContainsString('GroupPaymentGate::assertCanPrepare', $source);
            Assert::stringContainsString("'source_type' => 'GRUP'", $source);
            Assert::stringContainsString('$canonicalGroupOrder', $source);
            Assert::stringContainsString('$groupOrder = $canonicalGroupOrder', $source);
            Assert::stringContainsString('$groupCallbackUrl', $source);
            Assert::stringContainsString('$url = $groupCallbackUrl', $source);
            Assert::stringContainsString('$validatedGroupCheckout !== null', $source);
        }
    }

    public function testGenericIntentEndpointDispatchesGroupsToDedicatedService(): void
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
