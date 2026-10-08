<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysGroupPreflightScriptTest
{
    public function testPreflightRequiresCommercialGroupCoverageInfrastructure(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-redsys-group.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys group preflight');
        }

        foreach ([
            'commercial_operation_table',
            'commercial_operation_party_table',
            'commercial_operation_line_table',
            'operation_line_invoice_link_table',
            'group_commercial_staging_present',
            'group_intent_service_present',
            'group_intent_endpoint_present',
            'redsys_payment_intent_table',
            'redsys_callback_queue_table',
            'GroupInvoiceCommercialStager.php',
            'RedsysGroupPaymentIntentService.php',
            'public/api/redsys/group-intent.php',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        if (str_contains($source, 'issueInvoice(')
            || str_contains($source, 'issueFromValidatedNotification(')
        ) {
            Assert::fail('Group preflight must not issue invoices.');
        }
    }
}
