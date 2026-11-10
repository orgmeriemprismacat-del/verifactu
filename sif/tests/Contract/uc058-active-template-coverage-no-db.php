<?php

declare(strict_types=1);

/**
 * UC-058 ownership matrix: SOURCE-ONLY gate. No database, transport, payment,
 * HTTP request, subprocess, environment mutation or fiscal effect.
 * Explicitly excluded templates have another delivery owner/cutover.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "UC-058 offline source gate only\n");
    exit(2);
}
$root = dirname(__DIR__, 2);
$paths = [
    'courseProducer' => 'src/Service/CoursePaymentNotificationService.php',
    'courseFiscalPlanner' => 'src/Service/CourseFiscalInvoiceOutboxPlanner.php',
    'courseFiscalComposer' => 'src/Service/CourseFiscalInvoiceMailComposer.php',
    'aeatFiscalGate' => 'src/Service/AeatInvoiceDeliveryGate.php',
    'packProducer' => 'src/Service/PackPaymentNotificationService.php',
    'groupProducer' => 'src/Service/GroupPaymentNotificationService.php',
    'giftProducer' => 'src/Service/GiftPaymentNotificationService.php',
    'recipientProducer' => 'src/Service/RecipientScopedReceiptNotificationService.php',
    'recipientComposer' => 'src/Service/RecipientScopedReceiptMailComposer.php',
    'recipientEvidence' => 'src/Service/RecipientScopedReceiptEvidence.php',
    'manualPlan' => 'src/Service/ManualCourseReceiptNoticePlan.php',
    'manualDelivery' => 'src/Service/ManualCourseReceiptDeliveryWorker.php',
    'manualQueue' => 'src/Service/ManualCourseReceiptNoticeService.php',
    'postcommit002' => 'src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php',
    'postcommit023' => 'src/Service/Uc023PostcommitManualNoticeRuntime.php',
    'recovery023' => 'src/Service/Uc023FamilyPostcommitRecovery.php',
    'summary047' => 'src/Service/Uc047PostcommitInvoiceSummaryRuntime.php',
    'summaryService' => 'src/Service/LegacySyncService.php',
    'redsysLegacy' => 'src/Service/RedsysLegacySyncingProcessor.php',
    'supplemental' => 'src/Service/PrivatePaymentNotificationWorker.php',
    'genericComposer' => 'src/Service/NotificationMailComposer.php',
    'courseConsumer' => 'scripts/process-course-notification-outbox.php',
    'manualConsumer' => 'scripts/process-uc002-manual-receipt-notice.php',
    'secretaryPlan' => 'src/Service/UsocSecretaryNotificationPlan.php',
    'secretaryConsumer' => 'scripts/process-usoc-secretary-notifications.php',
    'callback' => 'scripts/process-redsys-callback-queue.php',
    'inspector' => 'src/Service/NotificationOutboxStatusInspector.php',
    'delivery' => 'src/Service/NotificationOutboxDeliveryService.php',
    'transport' => 'src/Service/NotificationPhpMailerTransport.php',
    'manifest' => 'config/pay-domain-deployment.json',
];
$src = [];
foreach ($paths as $name => $relative) {
    $file = $root . '/' . $relative;
    if (!is_file($file) || is_link($file) || !is_readable($file)) {
        fwrite(STDERR, "FAIL missing UC-058 source: " . $relative . "\n");
        exit(1);
    }
    $content = file_get_contents($file);
    if (!is_string($content)) {
        fwrite(STDERR, "FAIL unreadable UC-058 source: " . $relative . "\n");
        exit(1);
    }
    if (str_ends_with($relative, '.php')) {
        token_get_all($content, TOKEN_PARSE);
    }
    $src[$name] = $content;
}
$manifest = json_decode($src['manifest'], true, 64, JSON_THROW_ON_ERROR);
$declared = $manifest['sifFiles'] ?? null;
if (!is_array($declared) || !array_is_list($declared)) {
    fwrite(STDERR, "FAIL invalid PAY manifest\n");
    exit(1);
}
$has = static fn (string $source, string $needle): bool => str_contains($source, $needle);
$checks = [
    'CURS: persisted outbox producer / dedicated consumer' =>
        $has($src['courseProducer'], "'COURSE_PAYMENT_CONFIRMED'")
        && $has($src['courseConsumer'], "COURSE_PAYMENT_CONFIRMED"),
    'CURS: fiscal PDF mail is distinct, accepted by AEAT and invoice-bound' =>
        $has($src['courseFiscalPlanner'], "'COURSE_FISCAL_INVOICE_READY'")
        && !$has($src['courseFiscalPlanner'], "n.STATUS = 'SENT'")
        && $has($src['courseFiscalPlanner'], 'CourseFiscalCheckoutContactGuard')
        && $has($src['courseFiscalPlanner'], 'Uc049FiscalAttachmentRecipientGuard')
        && $has($src['courseFiscalComposer'], 'CourseFiscalCheckoutContactGuard')
        && $has($src['courseFiscalComposer'], 'new AeatInvoiceDeliveryGate()')
        && $has($src['courseFiscalComposer'], 'readVerified(')
        && $has($src['aeatFiscalGate'], "'ACCEPTED'")
        && $has($src['supplemental'], "'COURSE_FISCAL_INVOICE_READY'")
        && $has($src['supplemental'], "getenv('SIF_COURSE_FISCAL_EMAIL_SMTP_ENABLED') !== '1'")
        && $has($src['genericComposer'], "'COURSE_FISCAL_INVOICE_READY'")
        && !$has($src['supplemental'], "'COURSE_PAYMENT_CONFIRMED'"),
    'PACK: full and partial receipt templates handled once' =>
        $has($src['packProducer'], "'PACK_RECEIPT_CONFIRMED'")
        && $has($src['packProducer'], "'PACK_PAYMENT_CONFIRMED'")
        && $has($src['supplemental'], "'PACK_RECEIPT_CONFIRMED'")
        && $has($src['supplemental'], "'PACK_PAYMENT_CONFIRMED'"),
    'GRUP: receipt producer / supplemental consumer' =>
        $has($src['groupProducer'], "'GROUP_RECEIPT_CONFIRMED'")
        && $has($src['supplemental'], "'GROUP_RECEIPT_CONFIRMED'"),
    'REGAL purchase: approved private consumer' =>
        $has($src['giftProducer'], "'GIFT_PAYMENT_CONFIRMED'")
        && $has($src['supplemental'], "'GIFT_PAYMENT_CONFIRMED'"),
    'UC-088: each original fiscal recipient has one scoped notice producer and consumer' =>
        $has($src['recipientProducer'], "'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'")
        && $has($src['recipientProducer'], "'FISCAL_RECIPIENT'")
        && $has($src['recipientProducer'], 'RecipientScopedReceiptEvidence')
        && $has($src['recipientEvidence'], 'Read-only reconciliation of one UC-088 receipt')
        && $has($src['supplemental'], "'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'")
        && $has($src['genericComposer'], "'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'")
        && $has($src['recipientComposer'], 'RecipientScopedReceiptNotificationService::message('),
    'UC-088: recipient-scoped SMTP revalidates committed receipt and private PDFs' =>
        $has($src['recipientComposer'], "(\$evidence['request']['STATUS'] ?? null) !== 'SETTLED'")
        && $has($src['recipientComposer'], 'new RecipientScopedReceiptEvidence()')
        && $has($src['recipientComposer'], 'new PrivateDocumentStore(')
        && $has($src['recipientComposer'], 'readVerified(')
        && $has($src['recipientComposer'], 'count($invoices) <= 10'),

    'USOC course-change: private consumer and dedicated composer' =>
        $has($src['supplemental'], "'COURSE_CHANGE_CONFIRMED'")
        && $has($src['genericComposer'], "'COURSE_CHANGE_CONFIRMED'"),
    'USOC secretary: approved/denied notices have a dedicated consumer' =>
        $has($src['secretaryPlan'], "'USOC_VALIDATION_'")
        && $has($src['secretaryConsumer'], "USOC_VALIDATION_APPROVED_ALUMNE")
        && $has($src['secretaryConsumer'], "USOC_VALIDATION_REJECTED_ALUMNE"),
    'Manual receipt and first fraction: own distinct consumer' =>
        $has($src['manualPlan'], "'MANUAL_COURSE_RECEIPT'")
        && $has($src['manualPlan'], "'MANUAL_INSTALLMENT_RECEIPT'")
        && $has($src['manualDelivery'], "'MANUAL_COURSE_RECEIPT'")
        && $has($src['manualDelivery'], "'MANUAL_INSTALLMENT_RECEIPT'"),
    'No duplicate manual/CURS ownership in supplemental worker' =>
        !$has($src['supplemental'], "'MANUAL_COURSE_RECEIPT'")
        && !$has($src['supplemental'], "'MANUAL_INSTALLMENT_RECEIPT'")
        && !$has($src['supplemental'], "'COURSE_PAYMENT_CONFIRMED'"),
    'REGAL reservation/redemption kept outside generic SMTP cutover' =>
        !$has($src['supplemental'], 'GIFT_RESERVATION_BUYER_CONFIRMATION')
        && !$has($src['supplemental'], 'GIFT_REDEEM_'),
    'Novice decision notices kept outside generic SMTP cutover' =>
        !$has($src['supplemental'], 'NOVICE_DECISION_'),
    'UC-020b neutral price-update notice remains outside this SMTP cutover' =>
        !$has($src['supplemental'], "'COURSE_PRICE_UPDATED_ALUMNE'"),
    'Shared SMTP revalidates semantic JSON and HTML after claim' =>
        $has($src['supplemental'], 'self::samePayloadJson(')
        && $has($src['supplemental'], "\$latest['html'] !== \$prepared['html']"),

    'Canonical Redsys callback references all four commerce producers' =>
        $has($src['callback'], 'CoursePaymentNotificationService')
        && $has($src['callback'], 'PackPaymentNotificationService')
        && $has($src['callback'], 'GroupPaymentNotificationService')
        && $has($src['callback'], 'GiftPaymentNotificationService'),
    'UC-002: postcommit summary and outbox flags default OFF' =>
        $has($src['postcommit002'], "getenv('SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED') !== '1'")
        && $has($src['postcommit002'], "SIF_UC047_WEB_WRITE_ENABLED"),
    'UC-023: original receipt must match UC-047 VERIFIED' =>
        $has($src['postcommit023'], 'verifiedUc023Projection')
        && $has($src['postcommit023'], 'verifiedUc047Summary'),
    'UC-023: recovery bounded and never retries money' =>
        $has($src['recovery023'], 'LIMIT 101')
        && $has($src['recovery023'], "'retry_payment' => false"),
    'UC-047: independent writer with typed original-UUID summary' =>
        $has($src['summary047'], 'refreshPaymentSummaries')
        && $has($src['summary047'], "'invoice_count'=>count("),
    'UC-047: ON denies unversioned five-argument bypass' =>
        $has($src['summaryService'], "getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'")
        && $has($src['summaryService'], 'UC-047 summary requires committed SIF context'),
    'UC-047: Redsys ON and OFF preserve separate execution' =>
        $has($src['redsysLegacy'], "getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'")
        && $has($src['redsysLegacy'], "['legacy_summary_projection']")
        && $has($src['redsysLegacy'], '$this->summaryWriterDb'),
    'Manual outbox BEGIN uncertain is not treated as a COMMIT' =>
        $has($src['manualQueue'], 'BEGIN uncertain')
        && $has($src['manualQueue'], 'if ($sif->inTransaction())'),
    'Manual SMTP re-reads persisted sources after delivery claim' =>
        $has($src['manualDelivery'], '$afterClaim = $this->load(')
        && $has($src['manualDelivery'], '$this->composer->prepare($sif, $web, $afterClaim)'),
    'SENDING ambiguity is not automatically resent' =>
        $has($src['delivery'], 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW'),
    'DEV transport only redirects to QA inbox' =>
        $has($src['transport'], 'dev_test_recipient')
        && $has($src['transport'], "'development'"),
    'Inspection is provided without a second SMTP worker' =>
        $has($src['inspector'], 'SELECT UUID_NOTIFICATION'),
    'PAY paths are unique and include both UC-002/023 notification handoffs' =>
        count(array_unique($declared)) === count($declared)
        && in_array('src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php', $declared, true)
        && in_array('src/Service/Uc023FamilyPostcommitRecovery.php', $declared, true)
        && in_array('src/Service/RecipientScopedReceiptNotificationService.php', $declared, true)
        && in_array('src/Service/RecipientScopedReceiptMailComposer.php', $declared, true)
        && in_array('src/Service/RecipientScopedReceiptEvidence.php', $declared, true),
];
$failed = [];
foreach ($checks as $name => $ok) {
    if (!$ok) $failed[] = $name;
}
foreach ($failed as $name) fwrite(STDERR, "FAIL: " . $name . "\n");
echo 'UC-058 active template coverage: ' . (count($checks) - count($failed))
    . ' PASS / ' . count($failed) . " FAIL (source only; no DB/SMTP)\n";
exit($failed === [] ? 0 : 1);
