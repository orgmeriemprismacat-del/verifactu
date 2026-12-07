<?php

declare(strict_types=1);

/**
 * Read-only PAY-DEV release contract. No runtime configuration, database,
 * HTTP, callback, SMTP, PDF generation or migration is executed here.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
$root = dirname(__DIR__);
$bytes = file_get_contents($root . '/config/pay-domain-deployment.json');
$manifest = is_string($bytes) ? json_decode($bytes, true, 512, JSON_THROW_ON_ERROR) : null;
$files = is_array($manifest) ? ($manifest['sifFiles'] ?? null) : null;
if (!is_array($files) || !array_is_list($files) || count($files) !== count(array_unique($files))) {
    fwrite(STDERR, "PAY-DEV manifest invalid or duplicates present\n");
    exit(1);
}
$required = [
    'src/Repository/LegacyGroupSnapshotRepository.php',
    'src/Service/LegacyGroupInvoicePayloadBuilder.php',
    'src/Service/GroupPaymentNotificationService.php',
    'src/Service/RedsysGroupInvoiceService.php',
    'src/Service/SharedDeclaredPayerIdentityPolicy.php',
    'src/Service/SharedAtomicIntentConfirmationGate.php',
    'src/Service/SharedReceiptCheckoutPayerResolver.php',
    'src/Service/NotificationMailComposer.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'scripts/process-redsys-callback-queue.php',
    'scripts/run-payment-notifications.php',
    'src/Service/RedsysWorkerResultClassifier.php',
    'scripts/verify-redsys-callback-queue-health.php',
    'scripts/inspect-redsys-callback-queue.php',
    'src/Service/WebInvoiceRelationOutbox.php',
    'src/Service/WebInvoiceRelationWriter.php',
    'database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql',
];
$missing = [];
foreach ($required as $relative) {
    if (count(array_filter($files, static fn ($v): bool => $v === $relative)) !== 1
        || !is_file($root . '/' . $relative)
    ) {
        $missing[] = $relative;
    }
}
$composer = file_get_contents($root . '/src/Service/NotificationMailComposer.php');
$worker = file_get_contents($root . '/src/Service/PrivatePaymentNotificationWorker.php');
$courseConsumer = file_get_contents($root . '/scripts/process-course-notification-outbox.php');
$flags = file_get_contents($root . '/config/pay-domain.development.runtime-secrets.example.ini');
$checks = [
    'group_mail_composer_present' => is_string($composer)
        && str_contains($composer, "elseif (\$code === 'GROUP_RECEIPT_CONFIRMED')"),
    'group_mail_never_attaches_individual_documents' => is_string($composer)
        && str_contains($composer, 'GROUP intentionally keeps invoiceIds empty'),
    'group_mail_resolves_frozen_responsible' => is_string($composer)
        && str_contains($composer, 'FROM respGrups WHERE IDPAG = ? LIMIT 2'),
    'supplemental_worker_claims_group_only' => is_string($worker)
        && str_contains($worker, "'GROUP_RECEIPT_CONFIRMED'")
        && !str_contains($worker, "'COURSE_PAYMENT_CONFIRMED'"),
    'course_consumer_preserved' => is_string($courseConsumer)
        && str_contains($courseConsumer, 'Course'),
    'smtp_disabled_by_default' => is_string($flags)
        && preg_match('/^SIF_NOTIFICATION_SMTP_ENABLED="0"$/m', $flags) === 1,
];
$ok = $missing === [] && !in_array(false, $checks, true);
echo json_encode([
    'ok' => $ok, 'read_only' => true,
    'required_files' => count($required),
    'missing' => $missing,
    'checks' => $checks,
    'manifest_sha256' => is_string($bytes) ? hash('sha256', $bytes) : null,
    'php_executed' => true, 'mysql_executed' => false,
    'smtp_executed' => false, 'sandbox_redsys_executed' => false,
    'package_built' => false, 'environment_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($ok ? 0 : 1);
