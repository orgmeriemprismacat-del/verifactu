<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GoNoGoPreproductionScriptTest
{
    public function testExecutableReportsCompleteSchemaButDoesNotAuthorizeProduction(): void
    {
        $db = TestDatabase::fresh();
        $result = ScriptRunner::run('scripts/go-no-go-preproduction.php', [
            'SIF_REDSYS_MERCHANT_KEY' => '',
            'SIF_LEGACY_DB_DSN' => '',
        ]);
        Assert::same(1, $result['exit_code']);
        Assert::same('', $result['stderr']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same('NO-GO', $json['go_no_go_decision']);
        Assert::same(true, $json['checks']['schema_verified']);
        Assert::same(true, $json['checks']['redsys_callback_queue_table']);
        Assert::same(true, $json['checks']['academic_reconciliation_item_table']);
        Assert::same(false, $json['checks']['redsys_merchant_key_configured']);
        Assert::same(false, $json['checks']['legacy_database_configured']);
        Assert::same(false, $json['checks']['legacy_invoice_mutation_guard_enabled']);
        Assert::same(false, $json['checks']['legacy_invoice_query_protection_enabled']);
        Assert::same(false, $json['checks']['legacy_invoice_cutover_consistent']);
        Assert::same('technical_preflight_only', $json['scope']);
        Assert::same(false, $json['production_authorized']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testExecutableRecognizesEnabledLegacyInvoiceCutoverGuards(): void
    {
        TestDatabase::fresh();
        $result = ScriptRunner::run('scripts/go-no-go-preproduction.php', [
            'SIF_BLOCK_LEGACY_INVOICE_MUTATIONS' => '1',
            'SIF_UC007_QUERY_ENABLED' => '1',
            'SIF_REDSYS_MERCHANT_KEY' => '',
            'SIF_LEGACY_DB_DSN' => '',
        ]);

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(true, $json['checks']['legacy_invoice_mutation_guard_enabled']);
        Assert::same(true, $json['checks']['legacy_invoice_query_protection_enabled']);
        Assert::same(true, $json['checks']['legacy_invoice_cutover_consistent']);
        Assert::same('NO-GO', $json['go_no_go_decision']);
    }

    public function testExecutableRejectsMissingExtensionTableAndProductionEnvironment(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('RENAME TABLE academic_reconciliation_item TO test_hidden_academic_item');
        try {
            $result = ScriptRunner::run('scripts/go-no-go-preproduction.php', [
                'SIF_ENV' => 'test',
                'SIF_LEGACY_DB_DSN' => '',
            ]);
            Assert::same(1, $result['exit_code']);
            $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(false, $json['checks']['schema_verified']);
            Assert::same(false, $json['checks']['academic_reconciliation_item_table']);
            Assert::same(true, $json['checks']['environment_not_production']);
            Assert::same('NO-GO', $json['go_no_go_decision']);
        } finally {
            $db->exec('RENAME TABLE test_hidden_academic_item TO academic_reconciliation_item');
        }
        $production = ScriptRunner::run('scripts/go-no-go-preproduction.php', [
            'SIF_ENV' => 'production', 'SIF_DB_DSN' => 'invalid',
        ]);
        Assert::same(1, $production['exit_code']);
        $json = json_decode($production['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['checks']['environment_not_production']);
        Assert::same('NO-GO', $json['go_no_go_decision']);
        Assert::same(false, array_key_exists('schema_verified', $json['checks']));
        Assert::same(false, array_key_exists('errors', $json));
    }

    public function testGoNoGoScriptChecksBlockingPreproductionReadiness(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/go-no-go-preproduction.php');

        if ($source === false) {
            Assert::fail('Could not read go/no-go preproduction script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('ConnectionFactory::make($config)', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('environment_not_production', $source);
        Assert::stringContainsString('core_preflight_script_present', $source);
        Assert::stringContainsString('invoice_issue_preflight_present', $source);
        Assert::stringContainsString('invoice_issue_preproduction_verifier_present', $source);
        Assert::stringContainsString('verify-invoice-issue-preproduction.php', $source);
        Assert::stringContainsString('tests_runner_present', $source);
        Assert::stringContainsString('sif_database_connectivity', $source);
        Assert::stringContainsString('legacy_database_connectivity', $source);
        Assert::stringContainsString('redsys_merchant_key_configured', $source);
        Assert::stringContainsString('incident_panel_preflight_present', $source);
        Assert::stringContainsString('historical_gift_entitlement_preflight_present', $source);
        Assert::stringContainsString('novice_promotion_preflight_present', $source);
        Assert::stringContainsString('preflight-novice-promotion.php', $source);
        Assert::stringContainsString('historical_gift_entitlement_circuit_present', $source);
        Assert::stringContainsString('historical_unused_gifts_covered', $source);
        Assert::stringContainsString('preflight-historical-gift-entitlements.php', $source);
        Assert::stringContainsString('HistoricalGiftEntitlementBackfillService', $source);
        Assert::stringContainsString('incident_panel_e2e_present', $source);
        Assert::stringContainsString('incident_panel_verifier_present', $source);
        Assert::stringContainsString('verify-incidents-panel-preproduction.php', $source);
        Assert::stringContainsString('e2e-incidents-panel.php', $source);
        Assert::stringContainsString('incident_read_roles_configured', $source);
        Assert::stringContainsString('incident_manage_roles_can_read', $source);
        Assert::stringContainsString('incident_internal_api_secret_strong', $source);
        Assert::stringContainsString('incident_panel_launch_secret_strong', $source);
        Assert::stringContainsString('incident_panel_circuit_present', $source);
        Assert::stringContainsString('preflight-incidents-panel.php', $source);
        Assert::stringContainsString('legacy_invoice_mutation_guard_enabled', $source);
        Assert::stringContainsString('legacy_invoice_query_protection_enabled', $source);
        Assert::stringContainsString('legacy_invoice_cutover_consistent', $source);
        Assert::stringContainsString('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $source);
        Assert::stringContainsString('SIF_UC007_QUERY_ENABLED', $source);
        Assert::stringContainsString('manual_payment_circuit_present', $source);
        Assert::stringContainsString('manual_installment_circuit_present', $source);
        Assert::stringContainsString('manual_rectification_circuit_present', $source);
        Assert::stringContainsString('manual_invoice_circuit_present', $source);
        Assert::stringContainsString('historical_migration_circuit_present', $source);
        Assert::stringContainsString('manual_gift_circuit_present', $source);
        Assert::stringContainsString('redsys_gift_circuit_present', $source);
        Assert::stringContainsString('redsys_gift_cutover_enabled', $source);
        Assert::stringContainsString('redsys_gift_legacy_drain_confirmed', $source);
        Assert::stringContainsString('redsys_gift_checkout_url_https', $source);
        Assert::stringContainsString('redsys_gift_checkout_host_is_pay_domain', $source);
        Assert::stringContainsString('redsys_gift_checkout_path_is_candidate', $source);
        Assert::stringContainsString('redsys_gift_checkout_hmac_secret_strong', $source);
        Assert::stringContainsString('redsys_gift_intent_ttl_bounded', $source);
        Assert::stringContainsString('redsys_gift_web_preflight_present', $source);
        Assert::stringContainsString('redsys_gift_pay_legacy_callback_retired', $source);
        Assert::stringContainsString('giftPayCallbackIsRetired', $source);
        Assert::stringContainsString('redsys_gift_aeat_configured', $source);
        Assert::stringContainsString('GiftAeatInvoicePayloadEnricher.php', $source);
        Assert::stringContainsString('GiftPurchaseCommercialStager.php', $source);
        Assert::stringContainsString('RedsysGiftPaymentIntentService.php', $source);
        Assert::stringContainsString('RedsysGiftPaymentStatusService.php', $source);
        Assert::stringContainsString('GiftPaymentNotificationService.php', $source);
        Assert::stringContainsString('public/api/redsys/gift-intent.php', $source);
        Assert::stringContainsString('public/api/redsys/gift-status.php', $source);
        Assert::stringContainsString('verify-redsys-gift-preproduction.php', $source);
        Assert::stringContainsString('redsys_course_circuit_present', $source);
        Assert::stringContainsString('redsys_pack_circuit_present', $source);
        Assert::stringContainsString('PackPaymentCommercialStager.php', $source);
        Assert::stringContainsString('RedsysPackPaymentIntentService.php', $source);
        Assert::stringContainsString('verify-redsys-pack-preproduction.php', $source);
        Assert::stringContainsString('verify-redsys-pack-evidence.php', $source);
        Assert::stringContainsString('credit_balance_circuit_present', $source);
        Assert::stringContainsString('manual_refund_circuit_present', $source);
        Assert::stringContainsString('redsys_usoc_circuit_present', $source);
        Assert::stringContainsString('LegacyUsocPriceSnapshotResolver.php', $source);
        Assert::stringContainsString('RedsysCoursePaymentIntentService.php', $source);
        Assert::stringContainsString('public/api/redsys/course-intent.php', $source);
        Assert::stringContainsString('usoc_entity_circuit_present', $source);
        Assert::stringContainsString('UsocCommercialStager.php', $source);
        Assert::stringContainsString('redsys_group_circuit_present', $source);
        Assert::stringContainsString('GroupInvoiceCommercialStager.php', $source);
        Assert::stringContainsString('RedsysGroupPaymentIntentService.php', $source);
        Assert::stringContainsString('public/api/redsys/group-intent.php', $source);
        Assert::stringContainsString('verify-redsys-group-preproduction.php', $source);
        Assert::stringContainsString('redsys_group_cutover_enabled', $source);
        Assert::stringContainsString('redsys_group_legacy_drain_confirmed', $source);
        Assert::stringContainsString('redsys_group_cutover_and_drain_consistent', $source);
        Assert::stringContainsString('redsys_group_pay_legacy_callback_retired', $source);
        Assert::stringContainsString('groupLegacyCallbackRetired', $source);
        Assert::stringContainsString('SIF_REDSYS_GROUP_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED', $source);
        Assert::stringContainsString('manual_group_circuit_present', $source);
        Assert::stringContainsString('claim_payment_circuit_present', $source);
        Assert::stringContainsString('bank_receipt_reconciliation_circuit_present', $source);
        Assert::stringContainsString('BankReceiptPaymentService.php', $source);
        Assert::stringContainsString('public/api/payments/bank-receipt.php', $source);
        Assert::stringContainsString('preflight-bank-receipt.php', $source);
        Assert::stringContainsString('payment_external_receipt_claim', $source);
        Assert::stringContainsString('redsys_async_circuit_present', $source);
        Assert::stringContainsString('redsys_payment_intent_table', $source);
        Assert::stringContainsString('redsys_callback_queue_table', $source);
        Assert::stringContainsString('2026_06_19_000003_create_redsys_callback_queue.sql', $source);
        Assert::stringContainsString('2026_06_19_000004_harden_redsys_notifications.sql', $source);
        Assert::stringContainsString('preflight-redsys-callback-queue.php', $source);
        Assert::stringContainsString('process-redsys-callback-queue.php', $source);
        Assert::stringContainsString('go_no_go_decision', $source);
        Assert::stringContainsString('NO-GO', $source);
        Assert::stringContainsString('GO', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        if (str_contains($source, 'issueInvoice(') || str_contains($source, 'registerPayment(')) {
            Assert::fail('Go/no-go preproduction script must not emit invoices or register payments.');
        }

        if (str_contains($source, 'syncAfterSifSuccess(')) {
            Assert::fail('Go/no-go preproduction script must not sync legacy.');
        }
    }
}
