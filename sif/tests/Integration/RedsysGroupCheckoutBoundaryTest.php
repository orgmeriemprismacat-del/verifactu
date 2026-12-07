<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

/**
 * UC-016 boundary contracts must target the canonical runtime web/ + sif/.
 * codi-drive/ and original/ are historical references, never runtime oracles.
 */
final class RedsysGroupCheckoutBoundaryTest
{
    private function canonical(string $path): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/' . $path);
        if (!is_string($source)) {
            Assert::fail('Cannot read canonical runtime ' . $path);
        }
        return $source;
    }

    public function testGroupCheckoutUsesSignedSifIntentAndExactMerchantCents(): void
    {
        $source = $this->canonical('web/pagina_efectuar_pagament_grup_automatic.php');
        foreach ([
            'SIF_REDSYS_GROUP_CUTOVER_ENABLED',
            'SifRedsysGroupIntentClient.php',
            'new SifRedsysGroupIntentClient()',
            "\$groupOrder = trim((string) (\$validatedGroupIntent['ds_order'] ?? ''))",
            "\$order = \$hasPackIntent ? (string) \$packOrder : (string) \$groupOrder;",
            "\$url = \$groupCallbackUrl",
            "\$importAPagar = (string) \$validatedGroupIntent['total_amount']",
            "\$importPagare = (string) \$validatedGroupIntent['amount']",
            "\$importPagat = (string) \$validatedGroupIntent['paid_before']",
            'RedsysExactMoney::cents($importPagare)',
            'GROUP_INTENT_CONTRACT_MISMATCH',
            'GroupBillingScopeReader::canonicalIdpag(',
            'GroupBillingScopeReader::activePaymentType(',
            'GroupBillingScopeReader::groupFormFields(',
            'GroupBillingScopeReader::assertPreparedIntent(',
            'GroupBillingScopeReader::groupIntentEchoMatches(',
            'PrismaPayUrls::assertSignedRedsysCallbackUrl(',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
        Assert::same(false, str_contains($source, "\$importPagare = (float) \$validatedGroupIntent['amount']"));
        Assert::same(false, str_contains($source, "\$importPagat = (float) \$validatedGroupIntent['paid_before']"));
        // This route is now SIF-only: a POST preflight failure can never
        // manufacture a time-based V1 bank order or leak buyer data in callback.
        Assert::same(false, str_contains($source, '$id = time();'));
        Assert::same(false, str_contains($source, 'realitzaPagamentGrupAutomatic.php?idPag='));
        Assert::same(false, str_contains($source, '11250743'));
        Assert::same(false, str_contains($source, 'SELECT c.NOM_CURS, c.CURS, i.TIPUS_INSC'));
        Assert::same(false, str_contains($source, 'new ConnexioBBDDSTMT();') 
            && substr_count($source, 'new ConnexioBBDDSTMT();') > 1);
        Assert::same(false, str_contains($source, 'include("./Mail.php");'));
        Assert::stringContainsString(
            'name="rebut" value="<?php echo htmlspecialchars((string) $order',
            $source
        );
    }

    public function testGroupCheckoutEscapesCanonicalBillingOutput(): void
    {
        $source = $this->canonical('web/pagina_efectuar_pagament_grup_automatic.php');
        foreach (['checkoutDisplayDni', 'checkoutDisplayName', 'checkoutDisplayImport', 'checkoutDisplayPaid', 'checkoutDisplayEmail'] as $variable) {
            Assert::stringContainsString(
                'htmlspecialchars($' . $variable . ", ENT_QUOTES, 'UTF-8')",
                $source
            );
        }
        Assert::same(false, str_contains($source, '<?php echo $checkoutDisplayName; ?>'));
        Assert::same(false, str_contains($source, '<?php echo $checkoutDisplayDni; ?>'));
    }

    public function testGroupCutoverDefaultsDisabledAndEndpointEnforcesIt(): void
    {
        foreach ([
            'sif/config/environments/preproduction.runtime-secrets.example.ini',
            'sif/config/environments/production.runtime-secrets.example.ini',
        ] as $path) {
            $source = $this->canonical($path);
            Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED="0"', $source);
            Assert::stringContainsString('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED="0"', $source);
        }
        $endpoint = $this->canonical('sif/public/api/redsys/group-intent.php');
        Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED', $endpoint);
        Assert::stringContainsString('Redsys group cutover is not enabled', $endpoint);
    }

    public function testGroupIntentClientUsesSignedPrivatePayRequestAndFiscalConfirmation(): void
    {
        $source = $this->canonical('web/inc/SifRedsysGroupIntentClient.php');
        foreach ([
            '/api/redsys/group-intent.php',
            "'idpag' => \$idPag",
            "'requested_amount' => \$requestedAmount",
            "'terminal' => \$terminal",
            "'billing_confirmation'",
            "'X-SIF-Signature: ' . \$signature",
            "\$billing = \$intent['billing'] ?? null",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
    }

    public function testEndpointRebuildsAuthoritativeLegacyGroupSnapshot(): void
    {
        $source = $this->canonical('sif/public/api/redsys/group-intent.php');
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
        Assert::same(false, str_contains($source, "['snapshot']"));
    }

    public function testOldGroupCallbackIsCustodyOnlyNotFiscalWriter(): void
    {
        $source = $this->canonical('web/realitzaPagamentGrupAutomatic.php');
        foreach ([
            'GroupLegacyCallbackVerifier::verify',
            'GroupLegacyReviewInbox::store',
            'SIF_GROUP_LEGACY_REDSYS_KEY',
            'http_response_code(405)',
            'http_response_code(403)',
            'http_response_code(503)',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
        foreach (['INSERT INTO factures', 'UPDATE inscripcions SET', 'sendMessage()'] as $forbidden) {
            Assert::same(false, str_contains($source, $forbidden));
        }
    }
}
