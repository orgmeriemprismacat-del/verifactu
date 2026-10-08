<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupCheckoutBoundaryTest
{
    public function testBothGroupCheckoutSurfacesUseServerGateAndSifIntent(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php',
            'codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php',
        ] as $relativePath) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);
            if (!is_string($source)) {
                Assert::fail('Could not read group checkout surface: ' . $relativePath);
            }

            Assert::stringContainsString('GroupPaymentGate::assertCanPrepare', $source);
            Assert::stringContainsString("'source_type' => 'GRUP'", $source);
            Assert::stringContainsString('SifPaymentIntentClient', $source);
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

            $legacyGroupCallback = '"https://www.prisma.cat/realitzaPagamentGrupAutomatic.php?idPag="';
            if (!str_contains($source, $legacyGroupCallback)) {
                Assert::fail('Expected legacy fallback marker missing from group surface');
            }

            Assert::stringContainsString(
                'if ($validatedGroupCheckout !== null)',
                $source
            );
        }
    }

    public function testGroupIntentEndpointUsesDedicatedCommercialService(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/sif/public/api/redsys/intents/create.php'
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

    public function testGroupPreflightContainsCommercialAndWebCutoverChecks(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/sif/scripts/preflight-redsys-group.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read group preflight');
        }

        Assert::stringContainsString('group_commercial_staging_present', $source);
        Assert::stringContainsString('group_web_gate_present', $source);
        Assert::stringContainsString('commercial_operation_table', $source);
        Assert::stringContainsString('commercial_operation_party_table', $source);
        Assert::stringContainsString('commercial_operation_line_table', $source);
        Assert::stringContainsString('operation_line_invoice_link_table', $source);
    }

    public function testEvidenceScriptIsReadOnlyAndProductionGuarded(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/sif/scripts/verify-redsys-group-evidence.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read group evidence script');
        }

        Assert::stringContainsString('RedsysGroupEvidenceVerifier', $source);
        Assert::stringContainsString('SIF_UC016_EVIDENCE_ALLOW_PRODUCTION', $source);
        if (str_contains($source, 'issueInvoice(')
            || str_contains($source, 'registerPayment(')
            || str_contains($source, 'syncAfterSifSuccess(')
        ) {
            Assert::fail('Group evidence script must remain read-only');
        }
    }
}
