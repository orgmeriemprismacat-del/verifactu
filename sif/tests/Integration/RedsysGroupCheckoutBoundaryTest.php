<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysGroupCheckoutBoundaryTest
{
    public function testBothGroupCheckoutSurfacesUseSignedSifIntentAndCanonicalOrder(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
            'codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
        ] as $relativePath) {
            $source = file_get_contents(dirname(__DIR__, 3) . '/' . $relativePath);
            if (!is_string($source)) {
                Assert::fail('Could not read group checkout surface ' . $relativePath);
            }

            foreach ([
                'SIF_REDSYS_GROUP_CUTOVER_ENABLED',
                'SifRedsysGroupIntentClient.php',
                'new SifRedsysGroupIntentClient()',
                "\$groupOrder = trim((string) (\$validatedGroupIntent['ds_order'] ?? ''))",
                "\$order = (string) \$groupOrder",
                "\$url = \$groupCallbackUrl",
                "\$importAPagar = (string) \$validatedGroupIntent['total_amount']",
                "\$importPagare = (float) \$validatedGroupIntent['amount']",
                "\$importPagat = (float) \$validatedGroupIntent['paid_before']",
                "\$dniTitularPag = trim((string) (\$validatedGroupIntent['billing']['nif'] ?? ''))",
                "\$nomTitularPag = (string) (\$validatedGroupIntent['billing']['name'] ?? '')",
            ] as $required) {
                Assert::stringContainsString($required, $source);
            }

            Assert::stringContainsString(
                "else {\n            \$url=\"https://www.prisma.cat/realitzaPagamentGrupAutomatic.php",
                $source
            );
        }
    }

    public function testGroupIntentClientSignsOnlyIdpagAmountAndTerminal(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/inc/SifRedsysGroupIntentClient.php',
            'codi-drive/web-actual/inc/SifRedsysGroupIntentClient.php',
        ] as $relativePath) {
            $source = file_get_contents(dirname(__DIR__, 3) . '/' . $relativePath);
            if (!is_string($source)) {
                Assert::fail('Could not read group intent client');
            }

            Assert::stringContainsString('/api/redsys/group-intent.php', $source);
            Assert::stringContainsString("'idpag' => \$idPag", $source);
            Assert::stringContainsString("'requested_amount' => \$requestedAmount", $source);
            Assert::stringContainsString("'terminal' => \$terminal", $source);
            Assert::stringContainsString("'X-SIF-Signature: ' . \$signature", $source);
            Assert::stringContainsString(
                "\$billing = \$intent['billing'] ?? null",
                $source
            );
            Assert::stringContainsString(
                "\$billing['nif'] ?? ''",
                $source
            );
        }
    }

    public function testGroupIntentEndpointRebuildsAuthoritativeLegacySnapshot(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/redsys/group-intent.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read group intent endpoint');
        }

        foreach ([
            'InternalApiAuthenticator',
            'PAYMENT_CHANNEL',
            'ConnectionFactory::makeLegacy',
            'LegacyGroupSnapshotRepository',
            'LegacyGroupInvoicePayloadBuilder',
            'GroupInvoiceCommercialStager',
            'RedsysGroupPaymentIntentService',
            'redsys_group_intent_signed_path',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        if (str_contains($source, "['snapshot']") || str_contains($source, "['billing']")) {
            Assert::fail(
                'Group intent endpoint must not accept browser-supplied fiscal snapshot or billing.'
            );
        }
    }

    public function testGroupCutoverRequiresExplicitEnablementAndSafeExampleDefaults(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents($root . '/sif/public/api/redsys/group-intent.php');
        $genericIntent = file_get_contents($root . '/sif/public/api/redsys/intents/create.php');
        if (!is_string($endpoint) || !is_string($genericIntent)) {
            Assert::fail('Could not inspect Redsys group cutover boundary');
        }

        Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED', $endpoint);
        Assert::stringContainsString('Redsys group cutover is not enabled', $endpoint);
        Assert::stringContainsString('GRUP intents must use /api/redsys/group-intent.php', $genericIntent);

        foreach (['preproduction', 'production'] as $environment) {
            $file = $root . '/sif/config/environments/'
                . $environment . '.runtime-secrets.example.ini';
            $example = file_get_contents($file);
            if (!is_string($example)) {
                Assert::fail('Could not load ' . $environment . ' runtime example');
            }
            Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED="0"', $example);
            Assert::stringContainsString('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED="0"', $example);
        }
    }

    public function testLegacyGroupCallbackHasDrainControlledRetirement(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php',
            'codi-drive/web-actual/realitzaPagamentGrupAutomatic.php',
        ] as $relativePath) {
            $source = file_get_contents(dirname(__DIR__, 3) . '/' . $relativePath);
            if (!is_string($source)) {
                Assert::fail('Could not read legacy group callback');
            }

            Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED', $source);
            Assert::stringContainsString('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED', $source);
            Assert::stringContainsString('http_response_code(410)', $source);
        }
    }
}
