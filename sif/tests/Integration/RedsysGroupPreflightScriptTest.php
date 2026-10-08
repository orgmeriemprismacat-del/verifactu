<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysGroupPreflightScriptTest
{
    public function testPreflightRequiresCompleteGroupCutoverSurface(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-redsys-group.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys group preflight');
        }

        foreach ([
            'group_cutover_enabled',
            'group_legacy_drain_confirmed',
            'group_cutover_and_drain_consistent',
            'redsys_merchant_key_configured',
            'redsys_merchant_code_configured',
            'internal_api_key_configured',
            'internal_api_secret_configured',
            'intent_create_roles_configured',
            'checkout_actor_roles_configured',
            'callback_url_secure',
            'intent_api_url_secure',
            'redsys_payment_url_allowed',
            'group_commercial_services_present',
            'group_checkout_gate_present',
            'group_checkout_cutover_present',
            'group_legacy_callback_guard_present',
            'redsys_payment_intent_table',
            'redsys_callback_queue_table',
            'commercial_operation_table',
            'commercial_operation_party_table',
            'commercial_operation_line_table',
            'operation_line_invoice_link_table',
        ] as $check) {
            Assert::stringContainsString("'" . $check . "'", $source);
        }

        foreach ([
            'GroupPaymentCommercialStager.php',
            'RedsysGroupPaymentIntentService.php',
            'GroupPaymentGate.php',
            'SIF_REDSYS_GROUP_CUTOVER_ENABLED',
            'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED',
            'public/api/redsys/intents/create.php',
            'public/api/redsys/callback.php',
            'process-redsys-callback-queue.php',
        ] as $surface) {
            Assert::stringContainsString($surface, $source);
        }

        Assert::stringContainsString(
            'https://sis.redsys.es/sis/realizarPago',
            $source
        );
        Assert::stringContainsString(
            'https://sis-t.redsys.es:25443/sis/realizarPago',
            $source
        );

        if (str_contains($source, 'issueInvoice(')
            || str_contains($source, 'registerPayment(')
        ) {
            Assert::fail('Group preflight must not emit invoices or payments.');
        }
    }
}
