<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Service\GiftEntitlementIssuerService;
use Prisma\Sif\Service\HistoricalGiftEntitlementBackfillService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');
$incidentReadRoles = normalizeRoles((array) ($config['incidents']['read_roles'] ?? []));
$incidentManageRoles = normalizeRoles((array) ($config['incidents']['manage_roles'] ?? []));
$giftCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$giftLegacyDrainConfirmed = filter_var(
    getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$giftCheckoutUrl = trim((string) getenv('SIF_GIFT_CHECKOUT_URL'));
$giftCheckoutHost = strtolower((string) (parse_url($giftCheckoutUrl, PHP_URL_HOST) ?: ''));
$giftCheckoutPath = rtrim((string) (parse_url($giftCheckoutUrl, PHP_URL_PATH) ?: ''), '/');
$giftCheckoutSecret = (string) getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
$giftIntentTtl = (int) (getenv('SIF_REDSYS_GIFT_INTENT_TTL_SECONDS') ?: 1800);
$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$groupLegacyDrainConfirmed = filter_var(
    getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$legacyInvoiceMutationGuardEnabled = filter_var(
    getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$uc007QueryEnabled = filter_var(
    getenv('SIF_UC007_QUERY_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$repoRoot = dirname($baseDir);
$checks = [
    'schema_verified' => false,
    'php_pdo_mysql' => extension_loaded('pdo_mysql'),
    'php_openssl' => extension_loaded('openssl'),
    'environment_not_production' => in_array($env, ['test', 'preproduction'], true),
    'core_preflight_script_present' => is_file($baseDir . '/scripts/preflight-sif.php'),
    'invoice_issue_preflight_present' => is_file($baseDir . '/scripts/preflight-invoice-issue.php'),
    'invoice_issue_preproduction_verifier_present' => is_file(
        $baseDir . '/scripts/verify-invoice-issue-preproduction.php'
    ),
    'tests_runner_present' => is_file($baseDir . '/tests/run-tests.php'),
    'migrations_runner_present' => is_file($baseDir . '/scripts/run-migrations.php'),
    'sif_database_configured' => (string) ($config['db']['dsn'] ?? '') !== '',
    'legacy_database_configured' => (string) ($config['legacy_db']['dsn'] ?? '') !== '',
    'redsys_merchant_key_configured' => (string) ($config['redsys']['merchant_key'] ?? '') !== '',
    'incident_panel_preflight_present' => is_file($baseDir . '/scripts/preflight-incidents-panel.php'),
    'historical_gift_entitlement_preflight_present' => is_file(
        $baseDir . '/scripts/preflight-historical-gift-entitlements.php'
    ),
    'gift_redemption_preflight_present' => is_file(
        $baseDir . '/scripts/preflight-gift-redemption.php'
    ),
    'gift_redemption_verifier_present' => is_file(
        $baseDir . '/scripts/verify-gift-redemption-preproduction.php'
    ),
    'novice_promotion_preflight_present' => is_file(
        $baseDir . '/scripts/preflight-novice-promotion.php'
    ),
    'gift_redemption_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/GiftRedemptionTrustedContextResolver.php',
        'src/Service/GiftEnrollmentStager.php',
        'src/Service/GiftRedemptionService.php',
        'src/Service/GiftRedemptionOrchestrator.php',
        'src/Service/LegacyGiftUsageReconciler.php',
        'src/Service/GiftRedemptionNotificationBundleService.php',
        'src/Service/NotificationOutboxDeliveryService.php',
        'public/api/gifts/redemption/redeem.php',
        'public/api/gifts/redemption/notifications.php',
    ]),
    'gift_redemption_concurrency_evidence_present' => allFilesPresent($baseDir, [
        'tests/Integration/GiftRedemptionConcurrencyTest.php',
        'tests/Support/ConcurrentGiftRedemptionWorker.php',
    ]),
    'historical_gift_entitlement_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/HistoricalGiftEntitlementBackfillService.php',
        'scripts/inventory-historical-gift-entitlements.php',
        'scripts/process-historical-gift-entitlement-backfill.php',
        'scripts/preflight-historical-gift-entitlements.php',
    ]),
    'historical_unused_gifts_covered' => false,
    'incident_read_roles_configured' => $incidentReadRoles !== [],
    'incident_manage_roles_configured' => $incidentManageRoles !== [],
    'incident_manage_roles_can_read' => array_diff($incidentManageRoles, $incidentReadRoles) === [],
    'incident_internal_api_secret_strong' => strlen((string) ($config['internal_api']['secret'] ?? '')) >= 32,
    'incident_panel_launch_secret_strong' => strlen((string) ($config['panel']['launch_secret'] ?? '')) >= 32,
    'incident_panel_launch_path_exact' => (string) ($config['panel']['launch_path'] ?? '') === '/sif/incidencies/',
    'legacy_invoice_mutation_guard_enabled' => $legacyInvoiceMutationGuardEnabled,
    'legacy_invoice_query_protection_enabled' => $uc007QueryEnabled,
    'legacy_invoice_cutover_consistent' =>
        $legacyInvoiceMutationGuardEnabled && $uc007QueryEnabled,
    'sif_database_connectivity' => false,
    'legacy_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'factura_registres_table' => false,
    'fiscal_queue_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'redsys_notifications_table' => false,
    'redsys_payment_intent_table' => false,
    'redsys_callback_queue_table' => false,
    'factura_documents_table' => false,
    'errors_verifactu_table' => false,
    'sif_incident_action_table' => false,
    'internal_api_request_table' => false,
    'fact_rels_table' => false,
    'commercial_operation_table' => false,
    'commercial_operation_party_table' => false,
    'commercial_operation_line_table' => false,
    'operation_line_invoice_link_table' => false,
    'fiscal_chain_state_seeded' => false,
    'legacy_inscripcions_table' => false,
    'legacy_curs_table' => false,
    'legacy_regal_table' => false,
    'legacy_respGrups_table' => false,
    'redsys_course_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/RedsysCourseInvoiceService.php',
        'scripts/preflight-redsys-course.php',
        'scripts/preview-redsys-course.php',
        'scripts/process-redsys-course.php',
    ]),
    'redsys_async_circuit_present' => allFilesPresent($baseDir, [
        'database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql',
        'database/migrations/2026_06_19_000004_harden_redsys_notifications.sql',
        'src/Service/RedsysCallbackWorker.php',
        'src/Service/RedsysCallbackDispatcher.php',
        'scripts/preflight-redsys-callback-queue.php',
        'scripts/process-redsys-callback-queue.php',
    ]),
    'manual_payment_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/ManualPaymentInvoiceRepository.php',
        'src/Service/ManualPaymentService.php',
        'scripts/preflight-manual-payment.php',
        'scripts/preview-manual-payment.php',
        'scripts/process-manual-payment.php',
    ]),
    'claim_payment_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/ManualPaymentInvoiceRepository.php',
        'src/Service/ClaimPaymentPayloadBuilder.php',
        'src/Service/ClaimPaymentService.php',
        'scripts/preflight-claim-payment.php',
        'scripts/preview-claim-payment.php',
        'scripts/process-claim-payment.php',
    ]),
    'bank_receipt_reconciliation_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/BankReceiptPaymentService.php',
        'public/api/payments/bank-receipt.php',
        'scripts/preflight-bank-receipt.php',
    ]) && trim((string) ($config['internal_api']['bank_receipt_signed_path'] ?? '')) !== ''
       && normalizeRoles((array) ($config['payments']['reconcile_roles'] ?? [])) !== [],
    'manual_installment_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/ManualInstallmentPaymentPayloadBuilder.php',
        'src/Service/ManualInstallmentPaymentService.php',
        'scripts/preview-manual-installment.php',
        'scripts/process-manual-installment.php',
    ]),
    'manual_rectification_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/RectificationRepository.php',
        'src/Service/ManualRectificationPayloadBuilder.php',
        'src/Service/ManualRectificationService.php',
        'scripts/preview-manual-rectification.php',
        'scripts/process-manual-rectification.php',
    ]),
    'manual_refund_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/ManualRefundPayloadBuilder.php',
        'src/Service/ManualRefundService.php',
        'scripts/preview-manual-refund.php',
        'scripts/process-manual-refund.php',
    ]),
    'manual_invoice_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/ManualInvoicePayloadBuilder.php',
        'src/Service/ManualInvoiceService.php',
        'scripts/preview-manual-invoice.php',
        'scripts/process-manual-invoice.php',
    ]),
    'historical_migration_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/HistoricalInvoiceMigrationRepository.php',
        'src/Service/HistoricalInvoicePayloadBuilder.php',
        'src/Service/HistoricalInvoiceMigrationService.php',
        'scripts/preview-historical-invoice-migration.php',
        'scripts/process-historical-invoice-migration.php',
    ]),
    'manual_course_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/CoursePaymentCommercialStager.php',
        'src/Service/ManualCourseInvoiceService.php',
        'scripts/preflight-manual-course.php',
        'scripts/preview-manual-course.php',
        'scripts/process-manual-course.php',
    ]),
    'credit_balance_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/CreditBalanceRepository.php',
        'src/Service/CreditBalancePayloadBuilder.php',
        'src/Service/CreditBalanceService.php',
        'scripts/preview-credit-balance.php',
        'scripts/process-credit-balance.php',
        'scripts/preview-credit-compensation.php',
        'scripts/process-credit-compensation.php',
    ]),
    'redsys_pack_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/PackPaymentCommercialStager.php',
        'src/Service/RedsysPackPaymentIntentService.php',
        'src/Service/RedsysPackInvoiceService.php',
        'scripts/preflight-redsys-pack.php',
        'scripts/preview-redsys-pack.php',
        'scripts/process-redsys-pack.php',
        'scripts/verify-redsys-pack-preproduction.php',
        'scripts/verify-redsys-pack-evidence.php',
    ]),
    'manual_pack_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/PackPaymentCommercialStager.php',
        'src/Service/ManualPackInvoiceService.php',
        'scripts/preflight-manual-pack.php',
        'scripts/preview-manual-pack.php',
        'scripts/process-manual-pack.php',
    ]),
    'redsys_group_cutover_enabled' => $groupCutoverEnabled,
    'redsys_group_legacy_drain_confirmed' => $groupLegacyDrainConfirmed,
    'redsys_group_cutover_and_drain_consistent' =>
        $groupCutoverEnabled && $groupLegacyDrainConfirmed,
    'redsys_group_pay_legacy_callback_retired' =>
        groupLegacyCallbackRetired(
            $repoRoot . '/codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php'
        )
        && groupLegacyCallbackRetired(
            $repoRoot . '/codi-drive/web-actual/realitzaPagamentGrupAutomatic.php'
        ),
    'redsys_group_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/LegacyGroupSnapshotRepository.php',
        'src/Service/LegacyGroupInvoicePayloadBuilder.php',
        'src/Service/GroupInvoiceCommercialStager.php',
        'src/Service/RedsysGroupPaymentIntentService.php',
        'src/Service/RedsysGroupInvoiceService.php',
        'public/api/redsys/group-intent.php',
        'scripts/preflight-redsys-group.php',
        'scripts/preview-redsys-group.php',
        'scripts/process-redsys-group.php',
        'scripts/verify-redsys-group-preproduction.php',
    ]),
    'manual_group_circuit_present' => allFilesPresent($baseDir, [
        'src/Repository/LegacyGroupSnapshotRepository.php',
        'src/Service/GroupInvoiceCommercialStager.php',
        'src/Service/LegacyGroupInvoicePayloadBuilder.php',
        'src/Service/ManualGroupInvoicePayloadBuilder.php',
        'src/Service/ManualGroupInvoiceService.php',
        'scripts/preflight-manual-group.php',
        'scripts/preview-manual-group.php',
        'scripts/process-manual-group.php',
    ]),
    'manual_gift_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/GiftPurchaseCommercialStager.php',
        'src/Service/ManualGiftInvoiceService.php',
        'scripts/preflight-manual-gift.php',
        'scripts/preview-manual-gift.php',
        'scripts/process-manual-gift.php',
    ]),
    'redsys_gift_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/GiftAeatInvoicePayloadEnricher.php',
        'src/Service/GiftPurchaseCommercialStager.php',
        'src/Service/GiftPaymentNotificationService.php',
        'src/Service/RedsysGiftInvoiceService.php',
        'src/Service/RedsysGiftPaymentIntentService.php',
        'src/Service/RedsysGiftPaymentStatusService.php',
        'public/api/redsys/gift-intent.php',
        'public/api/redsys/gift-status.php',
        'scripts/preflight-redsys-gift.php',
        'scripts/preview-redsys-gift.php',
        'scripts/process-redsys-gift.php',
        'scripts/verify-redsys-gift-preproduction.php',
    ]),
    'redsys_gift_cutover_enabled' => $giftCutoverEnabled,
    'redsys_gift_legacy_drain_confirmed' => $giftLegacyDrainConfirmed,
    'redsys_gift_cutover_and_drain_consistent' =>
        $giftCutoverEnabled && $giftLegacyDrainConfirmed,
    'redsys_gift_checkout_url_https' => str_starts_with($giftCheckoutUrl, 'https://'),
    'redsys_gift_checkout_host_is_pay_domain' =>
        preg_match('/^pay(?:-(?:dev|test|pre))?\.prisma\.cat$/D', $giftCheckoutHost) === 1,
    'redsys_gift_checkout_path_is_candidate' => in_array(
        $giftCheckoutPath,
        ['/pagina_efectuar_pagament_regal_automatic.php', '/regal/efectuarPagament'],
        true
    ),
    'redsys_gift_checkout_hmac_secret_strong' => strlen($giftCheckoutSecret) >= 32,
    'redsys_gift_intent_ttl_bounded' => $giftIntentTtl >= 300 && $giftIntentTtl <= 7200,
    'redsys_gift_web_preflight_present' => is_file(
        $repoRoot . '/codi-drive/web-actual/preflight-uc017-gift-web.php'
    ),
    'redsys_gift_pay_legacy_callback_retired' => giftPayCallbackIsRetired(
        $repoRoot . '/codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentRegalAutomatic.php'
    ),
    'redsys_gift_aeat_configured' =>
        trim((string) ($config['issuer']['name'] ?? '')) !== ''
        && trim((string) ($config['issuer']['nif'] ?? '')) !== ''
        && trim((string) ($config['aeat']['producer_name'] ?? '')) !== ''
        && trim((string) ($config['aeat']['producer_nif'] ?? '')) !== ''
        && trim((string) ($config['aeat']['system_name'] ?? '')) !== ''
        && preg_match('/^[A-Za-z0-9]{1,2}$/D', trim((string) ($config['aeat']['system_id'] ?? ''))) === 1
        && trim((string) ($config['aeat']['system_version'] ?? '')) !== ''
        && trim((string) ($config['aeat']['installation_id'] ?? '')) !== ''
        && in_array(trim((string) ($config['aeat']['gift_tax_code'] ?? '')), ['01', '02', '03', '05'], true)
        && in_array(
            trim((string) ($config['aeat']['gift_regime_key'] ?? '')),
            ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '14', '15', '17', '18', '19', '20', '21'],
            true
        )
        && in_array(
            strtoupper(trim((string) ($config['aeat']['gift_exemption_code'] ?? ''))),
            ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'],
            true
        ),
    'redsys_usoc_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/UsocCommercialStager.php',
        'src/Service/LegacyUsocPriceSnapshotResolver.php',
        'src/Service/RedsysCoursePaymentIntentService.php',
        'public/api/redsys/course-intent.php',
        'src/Service/RedsysUsocInvoiceService.php',
        'scripts/preflight-redsys-usoc.php',
        'scripts/preview-redsys-usoc.php',
        'scripts/process-redsys-usoc.php',
    ]),
    'usoc_entity_circuit_present' => allFilesPresent($baseDir, [
        'src/Service/UsocCommercialStager.php',
        'src/Service/UsocEntityInvoiceService.php',
        'scripts/preflight-usoc-entity.php',
        'scripts/preview-usoc-entity.php',
        'scripts/process-usoc-entity.php',
    ]),
    'legacy_sync_present' => allFilesPresent($baseDir, [
        'src/Repository/LegacySyncRepository.php',
        'src/Service/LegacySyncService.php',
    ]),
    'documents_incidents_present' => allFilesPresent($baseDir, [
        'src/Repository/DocumentRepository.php',
        'src/Repository/IncidentRepository.php',
    ]),
    'incident_panel_e2e_present' => is_file($baseDir . '/scripts/e2e-incidents-panel.php'),
    'incident_panel_verifier_present' => is_file($baseDir . '/scripts/verify-incidents-panel-preproduction.php'),
    'incident_panel_circuit_present' => allFilesPresent($baseDir, [
        'scripts/preflight-incidents-panel.php',
        'scripts/e2e-incidents-panel.php',
        'scripts/verify-incidents-panel-preproduction.php',
        'src/Http/IncidentPanelSession.php',
        'src/Service/PanelLaunchAuthenticator.php',
        'src/Service/IncidentLifecycleService.php',
        'src/Repository/IncidentActionRepository.php',
        'public/api/incidents/manage.php',
        'public/sif/incidencies/index.php',
        'public/sif/incidencies/actions.php',
        'public/sif/incidencies/app.js',
        'public/sif/incidencies/style.css',
    ]),
];
$errors = [];
$giftInventorySummary = null;
$sifDb = null;
$legacyDb = null;

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;
    $schemaChecks = (new MigrationRunner($baseDir . '/database'))->inspect($sifDb);
    $checks = array_merge($checks, $schemaChecks);
    $checks['schema_verified'] = !in_array(false, $schemaChecks, true);

    foreach ([
        'factura',
        'factura_linia',
        'factura_registres',
        'fiscal_queue',
        'payment_transaction',
        'payment_allocation',
        'payment_external_receipt_claim',
        'redsys_notifications',
        'redsys_payment_intent',
        'redsys_callback_queue',
        'factura_documents',
        'errors_verifactu',
        'sif_incident_action',
        'internal_api_request',
        'fact_rels',
        'commercial_operation',
        'commercial_operation_party',
        'commercial_operation_line',
        'operation_line_invoice_link',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($sifDb, $table);
    }

    $checks['fiscal_chain_state_seeded'] = rowExists(
        $sifDb,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

try {
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $checks['legacy_database_connectivity'] = true;
    $checks['legacy_inscripcions_table'] = tableExists($legacyDb, 'inscripcions');
    $checks['legacy_curs_table'] = tableExists($legacyDb, 'curs');
    $checks['legacy_regal_table'] = tableExists($legacyDb, 'regal');
    $checks['legacy_respGrups_table'] = tableExists($legacyDb, 'respGrups');
} catch (\Throwable $exception) {
    $errors['legacy_database'] = $exception->getMessage();
}

if ($sifDb instanceof \PDO && $legacyDb instanceof \PDO) {
    try {
        $entitlements = new CommercialEntitlementRepository(new UuidGenerator());
        $giftInventory = (new HistoricalGiftEntitlementBackfillService(
            $entitlements,
            new GiftEntitlementIssuerService(new UuidGenerator(), $entitlements)
        ))->inventory($sifDb, $legacyDb);
        $giftInventorySummary = (array) ($giftInventory['summary'] ?? []);
        $checks['historical_unused_gifts_covered'] =
            (int) ($giftInventorySummary['blocking_unused'] ?? -1) === 0;
    } catch (\Throwable $exception) {
        $errors['historical_gift_entitlements'] = $exception->getMessage();
    }
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$decision = count($failed) === 0 ? 'GO' : 'NO-GO';
$result = [
    'ok' => $decision === 'GO',
    'scope' => 'technical_preflight_only',
    'production_authorized' => false,
    'go_no_go_decision' => $decision,
    'environment' => $env,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}

if (is_array($giftInventorySummary)) {
    $result['historical_gift_inventory_summary'] = $giftInventorySummary;
}

if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($decision === 'GO' ? 0 : 1);

function normalizeRoles(array $roles): array
{
    $normalized = [];
    foreach ($roles as $role) {
        $role = strtoupper(trim((string) $role));
        if ($role !== '') {
            $normalized[$role] = true;
        }
    }

    $result = array_keys($normalized);
    sort($result, SORT_STRING);
    return $result;
}

function giftPayCallbackIsRetired(string $path): bool
{
    $source = @file_get_contents($path);

    return is_string($source)
        && str_contains($source, 'http_response_code(410)')
        && !str_contains($source, 'INSERT INTO factures')
        && !str_contains($source, 'UPDATE regal SET FACT_REL')
        && !str_contains($source, 'RedsysAPI');
}

function groupLegacyCallbackRetired(string $path): bool
{
    $source = @file_get_contents($path);

    return is_string($source)
        && str_contains($source, 'SIF_REDSYS_GROUP_CUTOVER_ENABLED')
        && str_contains($source, 'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED')
        && str_contains($source, 'http_response_code(410)');
}

function allFilesPresent(string $baseDir, array $relativePaths): bool
{
    foreach ($relativePaths as $path) {
        if (!is_file($baseDir . '/' . $path)) {
            return false;
        }
    }

    return true;
}

function tableExists(\PDO $db, string $table): bool
{
    $stmt = $db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $stmt->execute([$table]);

    return $stmt !== false && $stmt->fetchColumn() !== false;
}

function rowExists(\PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}



