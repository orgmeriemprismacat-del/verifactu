<?php
declare(strict_types=1);

// Read-only *static* UC-002 composed-release preflight.
// A passing result is NOT a payment, deployment, MySQL or HTTP acceptance test.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

require dirname(__DIR__) . '/src/Service/Uc002PayRuntimeInventory.php';
require dirname(__DIR__) . '/src/Service/Uc002PayManifestCandidate.php';
use Prisma\Sif\Service\Uc002PayRuntimeInventory as Inventory;
use Prisma\Sif\Service\Uc002PayManifestCandidate as Composer;

$sif = dirname(__DIR__);
$repo = dirname($sif);
$manifestPath = $sif . '/config/pay-domain-deployment.json';
$raw = @file_get_contents($manifestPath);
$checks = [];
$check = static function (string $name, bool $pass) use (&$checks): void {
    $checks[$name] = $pass;
};
$check('manifest_readable', is_string($raw) && $raw !== '');
try { $manifest = is_string($raw) ? json_decode($raw, true, 128, JSON_THROW_ON_ERROR) : null; }
catch (JsonException) { $manifest = null; }
$check('manifest_parseable', is_array($manifest));
// The receipt email endpoint/worker belongs to the independent UC-058
// integration. It is NOT a prerequisite for verifying UC-002 ordinary
// invoice receipts. Preserve the full 21-path inventory separately; this
// preflight checks only the 13 path core subset already governed by UC-002.
$noticeOwned = [
    'public/api/payments/manual-notice.php',
    'scripts/process-uc002-manual-receipt-notice.php',
    'scripts/queue-uc002-manual-receipt-notice.php',
    'src/Service/ManualCourseReceiptDeliveryWorker.php',
    'src/Service/ManualCourseReceiptMailComposer.php',
    'src/Service/ManualCourseReceiptNoticePlan.php',
    'src/Service/ManualCourseReceiptNoticeService.php',
    'src/Service/Uc002ManualNoticeWebReader.php',
];
$required = array_values(array_diff(Inventory::PATHS, $noticeOwned));
$check('inventory_21_paths', count(Inventory::PATHS) === 21
    && count(array_unique(Inventory::PATHS)) === 21);
$check('ordinary_core_is_13_paths', count($required) === 13
    && count(array_unique($required)) === 13
    && count($noticeOwned) === 8
    && count(array_intersect($required, $noticeOwned)) === 0);
$sourceExists = static function (string $path) use ($sif): bool {
    $realRoot = realpath($sif);
    $source = $sif . '/' . $path;
    $actual = realpath($source);
    return is_string($realRoot) && is_string($actual)
        && str_starts_with($actual, $realRoot . DIRECTORY_SEPARATOR)
        && is_file($source) && !is_link($source);
};
$report = is_array($manifest)
    ? Composer::compose($manifest, $required, $sourceExists)
    : ['status' => 'INVALID_MANIFEST'];
$check('all_runtime_sources_present', ($report['source_validated'] ?? false) === true);
$check('all_runtime_paths_declared', ($report['added_paths'] ?? null) === []);
$check('still_no_deploy_authorization', ($report['deploy_allowed'] ?? true) === false
    && ($report['production_authorized'] ?? true) === false);

$read = static fn(string $path): string => (string) (@file_get_contents($repo . '/' . $path) ?: '');
$runtime = $read('sif/src/Service/Uc002WebPaymentProjectionRuntime.php');
$projection = $read('sif/src/Service/OrdinaryEnrollmentPaymentProjection.php');
$paymentService = $read('sif/src/Service/PaymentService.php');
$chargeRoute = $read('intranet/app/ajax/alumnes/efectuarPagament.php');
$legacyA = $read('intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
$legacyB = $read('intranet/app/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php');
$check('postcommit_typed_receipt_guards',
    str_contains($runtime, 'Uc002PostcommitAckGuard::assertCoherent($receipt)')
    && str_contains($runtime, 'Uc002PostcommitReceiptSourceGuard::assertPersisted($row, $payload)')
    && str_contains($runtime, 'self::assertCommittedReceiptIdentity($sif, $payload, $receipt, $invoice)'));
// A conflicting existing bank receipt must be rejected before any new alias.
$replayGuard = strpos($paymentService, 'Uc002ManualReceiptReplayIdentity::assert($payload, $existing)');
$aliasGuard = strpos($paymentService, 'Uc002ManualReceiptAliasConsistency::assert(');
$claim = strpos($paymentService, 'claimVerifiedExternalReceipts(');
$idempotentStart = strpos($paymentService, 'private function reuseSameIdempotencyPayment(');
$externalStart = strpos($paymentService, 'private function reuseVerifiedExternalReceipt(');
$externalEnd = strpos($paymentService, 'private function rollbackCreateAttempt(');
$check('manual_replay_identity_external_only_before_alias_claim',
    $replayGuard !== false && $aliasGuard !== false && $claim !== false && $idempotentStart !== false
    && $externalStart !== false && $externalEnd !== false
    && $idempotentStart < $externalStart && $externalStart < $replayGuard
    && $replayGuard < $aliasGuard && $aliasGuard < $externalEnd
    && $externalEnd < $claim);
$check('web_projector_full_invoice_scope_and_date',
    str_contains($projection, 'Uc002OrdinaryInvoiceChargeScope::assert(')
    && str_contains($projection, 'Uc002WebPaymentDatePostcondition::assert(')
    && str_contains($projection, 'SELECT COUNT(*) FROM payment_allocation charge_scope')
    && str_contains($projection, 'pt.IMPORT AS PAYMENT_TOTAL'));
// strpos() returns false for absent markers. Comparing that false to an
// integer position can incorrectly pass an ordering check; require all
// three sentinels to exist before accepting the source order.
$readTargetsAt = strpos($projection, '$targets = $this->readTargets($sif, $invoice, $rows)');
$updateEnrollmentAt = strpos($projection, 'UPDATE inscripcions SET');
$postconditionAt = strpos($projection, 'Uc002WebPaymentDatePostcondition::assert(');
$check('web_read_before_write',
    $readTargetsAt !== false && $updateEnrollmentAt !== false
    && $postconditionAt !== false
    && $readTargetsAt < $updateEnrollmentAt
    && $updateEnrollmentAt < $postconditionAt);
$predispatch503At = strpos($chargeRoute, 'http_response_code(503);');
$predispatchReturnAt = strpos($chargeRoute, 'return;');
$check('payment_post_retains_predispatch_503',
    $predispatch503At !== false && $predispatchReturnAt !== false
    && $predispatch503At < $predispatchReturnAt);
$check('legacy_mutating_GETs_are_410',
    str_contains($legacyA, 'http_response_code(410);')
    && str_contains($legacyB, 'http_response_code(410);'));

$failed = array_keys(array_filter($checks, static fn(bool $passed): bool => !$passed));
echo json_encode([
    'uc' => 'UC-002',
    'status' => $failed === [] ? 'STATIC_CANDIDATE_REQUIRES_RUNTIME' : 'NO_GO',
    'static_checks' => $checks,
    'failed' => $failed,
    'verified_at_runtime' => false,
    'mysql_tested' => false,
    'http_tested' => false,
    'payment_executed' => false,
    'deploy_allowed' => false,
    'production_authorized' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 3);
