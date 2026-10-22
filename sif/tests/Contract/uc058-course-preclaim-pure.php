<?php

declare(strict_types=1);

/**
 * UC-058 static contract for the COURSE notification CLI worker.
 * This test has no DB, SMTP, fiscal, or external side effects.
 */
$path = __DIR__ . '/../../scripts/process-course-notification-outbox.php';
if (!is_file($path)) {
    fwrite(STDERR, "FAIL: course runner not found\n");
    exit(1);
}
$source = file_get_contents($path);
if (!is_string($source)) {
    fwrite(STDERR, "FAIL: cannot read course runner\n");
    exit(1);
}
$markers = [
    'notification_lookup' => '    $row = loadCourseNotification($sifDb, $uuid);',
    'terminal_guard' => '    if (isset($terminalReasons[$status])) {',
    'version_guard' => 'COURSE_NOTIFICATION_TEMPLATE_VERSION_NOT_SUPPORTED',
    'due_guard' => "'reason' => 'NOT_DUE_YET'",
    'environment_guard' => 'COURSE_NOTIFICATION_DELIVERY_ENV_NOT_ALLOWED',
    'smtp_opt_in' => 'COURSE_NOTIFICATION_SMTP_DISABLED',
    'release_opt_in' => 'COURSE_NOTIFICATION_ENV_NOT_AUTHORIZED',
    'legacy_setup' => '    $legacyDb = ConnectionFactory::makeLegacy($config);',
    'dry_run' => "    if (\$dryRun) {",
    'vendor_runtime' => "    \$mailerDir = dirname(__DIR__) . '/vendor/phpmailer/src';",
    'dev_guard' => 'SIF_DEV_SMTP_TEST_RECIPIENT_REQUIRED',
    'smtp_setup' => '    $mail = buildMailer();',
    'html_render' => "renderCoursePaymentHtml(\$payload, \$recipient['name'])",
    'text_render' => "renderCoursePaymentText(\$payload, \$recipient['name'])",
    'claim' => "    \$claim = \$delivery->claim(\$sifDb, \$uuid, 'SMTP');",
    'send' => '        $accepted = $mail->send();',
];
$positions = [];
foreach ($markers as $label => $marker) {
    $position = strpos($source, $marker);
    if ($position === false) {
        fwrite(STDERR, "FAIL: missing {$label}\n");
        exit(1);
    }
    $positions[$label] = $position;
}
if (!($positions['notification_lookup'] < $positions['terminal_guard']
    && $positions['terminal_guard'] < $positions['version_guard']
    && $positions['version_guard'] < $positions['due_guard']
    && $positions['due_guard'] < $positions['environment_guard']
    && $positions['environment_guard'] < $positions['smtp_opt_in']
    && $positions['smtp_opt_in'] < $positions['release_opt_in']
    && $positions['release_opt_in'] < $positions['legacy_setup']
    && $positions['legacy_setup'] < $positions['dry_run']
    && $positions['dry_run'] < $positions['dev_guard']
    && $positions['dev_guard'] < $positions['vendor_runtime']
    && $positions['vendor_runtime'] < $positions['smtp_setup']
    && $positions['dev_guard'] < $positions['smtp_setup']
    && $positions['legacy_setup'] < $positions['html_render']
    && $positions['html_render'] < $positions['claim']
    && $positions['text_render'] < $positions['claim']
    && $positions['claim'] < $positions['send'])
    || substr_count($source, '$mail->send();') !== 1
    || substr_count($source, '$delivery->claim($sifDb, $uuid,') !== 1
) {
    fwrite(STDERR, "FAIL: unsafe COURSE preparation/claim order\n");
    exit(1);
}
// Unsupported versions cannot reach WEB, SMTP or claim for a PENDING row.
if (strpos($source, "if ((\$row['TEMPLATE_VERSION'] ?? null) !== 'v1')") === false) {
    fwrite(STDERR, "FAIL: missing strict template version guard\n");
    exit(1);
}
// A dry-run must exit before DEV SMTP setup, PHPMailer or any claim.
$dryRunStart = strpos($source, "    if (\$dryRun) {");
$dryRunEnd = strpos($source, '    // Prevalidate DEV delivery', $dryRunStart);
$dryRunBody = substr($source, $dryRunStart, $dryRunEnd - $dryRunStart);
if (strpos($dryRunBody, "return ['exit_code' => 0, 'result' => [") === false
    || strpos($dryRunBody, "'status' => 'DRY_RUN_READY'") === false
    || strpos($dryRunBody, '->claim(') !== false
    || strpos($dryRunBody, '->send(') !== false
    || strpos($dryRunBody, '->complete(') !== false
    || strpos($dryRunBody, "'transport_verified' => false") === false
) {
    fwrite(STDERR, "FAIL: dry-run may have delivery side effects\n");
    exit(1);
}
// Local/test/unknown environments cannot start outbound delivery, while the
// normalized DEV spelling must still route to the QA recipient.
if (strpos($source, "['development', 'preproduction', 'production']") === false
    || strpos($source, "if (\$deliveryEnv === 'development')") === false
    || strpos($source, "strtolower(trim((string) (\$config['env'] ?? '')))") === false
) {
    fwrite(STDERR, "FAIL: missing normalized fail-closed SMTP environment guard\n");
    exit(1);
}

// Terminal-only views must remain possible even for historical records
// that predate invoice/payment UUID persistence; the mandatory UUID guard
// applies strictly after the terminal return and before a PENDING delivery.
// A future PENDING is a status observation without WEB/SMTP/claim.
$terminalReturn = strpos($source, "    if (isset(\$terminalReasons[\$status])) {");
$pendingFiscalGuard = strpos($source, "Pending course notification lacks fiscal identity");
$loader = strpos($source, 'function loadCourseNotification(');
$loaderEnd = strpos($source, 'function resolveRecipient(', $loader);
$loaderBody = $loader !== false && $loaderEnd !== false
    ? substr($source, $loader, $loaderEnd - $loader) : '';
if ($terminalReturn === false || $pendingFiscalGuard === false
    || !($terminalReturn < $pendingFiscalGuard
        && $pendingFiscalGuard < $positions['version_guard'])
    || $loaderBody === ''
    || strpos($loaderBody, 'NEXT_ATTEMPT_AT') === false
    || strpos($loaderBody, "trim((string) (\$row['UUID_FACTURA'] ?? ''))") !== false
    || strpos($loaderBody, "trim((string) (\$row['UUID_PAYMENT'] ?? ''))") !== false
    || strpos($source, "if (!\$dryRun && \$dueAt !== '' && \$dueAt > \$nowMadrid)") === false
    || strpos($source, "new \\DateTimeZone('Europe/Madrid')") === false
) {
    fwrite(STDERR, "FAIL: terminal or future PENDING view reaches a delivery boundary\n");
    exit(1);
}

// Reuse the two existing notification transport release gates. An SMTP
// invocation cannot claim PENDING when the opt-ins have not been provided.
if (strpos($source, "getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'") === false
    || strpos($source, "getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1'") === false
    || strpos($source, "['preproduction', 'production']") === false
    || strpos($source,
        "preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', \$argument)") === false
) {
    fwrite(STDERR, "FAIL: missing delivery opt-in or canonical UUID guard\n");
    exit(1);
}

// A real CURS email must be tied to a confirmed SIF CHARGE, not merely
// an outbox payload and WEB address. Both guards are SELECT-only and the
// second one must precede the first SMTP handoff.
$firstCharge = strpos($source,
    '    assertConfirmedCourseReceipt($sifDb, $row, $payload);');
$secondCharge = strpos($source,
    '        assertConfirmedCourseReceipt($sifDb, $afterClaim, $latestPayload);');
$dryRunPosition = strpos($source, "    if (\$dryRun) {");
$chargeFunction = strpos($source, 'function assertConfirmedCourseReceipt(');
$chargeEnd = strpos($source, 'function buildMailer(): PHPMailer', $chargeFunction);
$chargeBody = $chargeFunction === false || $chargeEnd === false
    ? '' : substr($source, $chargeFunction, $chargeEnd - $chargeFunction);
if ($firstCharge === false || $secondCharge === false
    || !($dryRunPosition < $firstCharge && $firstCharge < $positions['dev_guard']
        && $positions['claim'] < $secondCharge && $secondCharge < $positions['send'])
    || $chargeBody === ''
    || strpos($chargeBody, 'FROM payment_transaction WHERE UUID_PAYMENT = ?') === false
    || strpos($chargeBody, "!== 'CHARGE'") === false
    || strpos($chargeBody, "!== 'CONFIRMED'") === false
    || strpos($chargeBody, "!== 'REDSYS'") === false
    || strpos($chargeBody, "['IMPORT'] ?? null") === false
    || strpos($chargeBody, "['IDPAG'] ?? ''") === false
    || strpos($chargeBody, "['CORRELATION_ID'] ?? null") === false
    || strpos($chargeBody, '->execute([$uuidPayment]);') === false
    || strpos($chargeBody, 'FROM course_payment_fiscal_link WHERE DS_ORDER = ?') === false
    || strpos($chargeBody, '->execute([$order]);') === false
    || strpos($chargeBody, "['inscription_id'] ?? null") === false
    || strpos($chargeBody, "['UUID_FACTURA'] ?? null") === false
    || strpos($chargeBody, "['ID_INSC'] ?? ''") === false
    || strpos($chargeBody, "['UUID_FACTURA'] ?? ''") === false
    || strpos($chargeBody, "['UUID_PAYMENT'] ?? ''") === false
    || strpos($chargeBody, "\$cents(\$link['IMPORT'] ?? null) !== \$amount") === false
    || preg_match('/\b(?:UPDATE|INSERT|DELETE|FOR\s+UPDATE)\b/i', $chargeBody)
) {
    fwrite(STDERR, "FAIL: COURSE delivery does not prove confirmed CHARGE and fiscal ownership twice\n");
    exit(1);
}

// Batch selection and locked claim must compare NEXT_ATTEMPT_AT in the
// same Europe/Madrid clock domain, not in the DB session's assumed timezone.
if (strpos($source, "NEXT_ATTEMPT_AT <= ?") === false
    || strpos($source, "new \\DateTimeZone('Europe/Madrid')") === false
    || strpos($source, '$stmt->execute([$nowMadrid]);') === false
    || strpos($source, 'NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6)') !== false
) {
    fwrite(STDERR, "FAIL: COURSE due-time selection differs from claim clock\n");
    exit(1);
}

// Terminal statuses are read-only observations, never an SMTP retry.
foreach ([
    "'SENT' => 'ALREADY_SENT'",
    "'SENDING' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW'",
    "'FAILED' => 'FAILED_REQUIRES_REVIEW'",
    "'CANCELLED' => 'CANCELLED_OBSOLETE'",
] as $mapping) {
    if (strpos($source, $mapping) === false) {
        fwrite(STDERR, "FAIL: missing terminal status mapping\n");
        exit(1);
    }
}
if (strpos($source, "return ['exit_code' => 0, 'result' => [") === false) {
    fwrite(STDERR, "FAIL: terminal lookup must exit without SMTP\n");
    exit(1);
}
// DEC-UC058-BATCH-PRECLAIM-2026-10-16-01: bounded selection and
// a failed postclaim outcome stop, while a preclaim error can continue.
foreach (['LIMIT 20', 'foreach ($uuids as $uuid)', '$claimAttempted = true;',
    "'PRECLAIM_FAILED'", "'BATCH_STOPPED'", "'BATCH_COMPLETED'"] as $marker) {
    if (strpos($source, $marker) === false) {
        fwrite(STDERR, "FAIL: missing bounded batch marker\n");
        exit(1);
    }
}
if (strpos($source, 'if ($claimAttempted) {') === false
    || strpos($source, 'break;') === false
    || strpos($source, 'pot no reflectir el saldo actual') === false
) {
    fwrite(STDERR, "FAIL: missing conservative stop or historical receipt wording\n");
    exit(1);
}
// Postclaim protection: claim can race with a changed outbox or WEB contact.
// No email may leave SMTP until a second SIF/WEB read has succeeded. A known
// pre-transport discrepancy must complete as FAILED, never mark SMTP sent.
$postclaimMarker = strpos($source, '$claim = $delivery->claim($sifDb, $uuid');
$postclaimReRead = strpos($source, '$afterClaim = loadCourseNotification($sifDb, $uuid);');
$postclaimRecipient = strpos($source, '$latestRecipient = resolveRecipient(');
$postclaimFailure = strpos($source, "'PRE_SEND_CONFLICT'");
$postclaimSend = strpos($source, '$accepted = $mail->send();');
if ($postclaimMarker === false || $postclaimReRead === false
    || $postclaimRecipient === false || $postclaimFailure === false
    || $postclaimSend === false || !($postclaimMarker < $postclaimReRead
        && $postclaimReRead < $postclaimRecipient
        && $postclaimRecipient < $postclaimFailure
        && $postclaimFailure < $postclaimSend)
    || strpos($source, "'IDEMPOTENCY_KEY', 'CORRELATION_ID'") === false
    || strpos($source, "'PAYLOAD_JSON', 'UUID_FACTURA', 'UUID_PAYMENT'") === false
    || strpos($source, "if ((\$afterClaim['STATUS'] ?? '') !== 'SENDING')") === false
    || strpos($source, "\$recipient['email'] !== \$latestRecipient['email']") === false
    || strpos($source, "\$recipient['name'] !== \$latestRecipient['name']") === false
    || strpos($source, "'PRE_SEND_CONFLICT_REQUIRES_REVIEW'") === false
) {
    fwrite(STDERR, "FAIL: missing postclaim SIF/WEB protection before SMTP\n");
    exit(1);
}
$guardBlock = substr($source, $postclaimReRead, $postclaimSend - $postclaimReRead);
if (strpos($guardBlock, '$delivery->complete(') === false
    || strpos($guardBlock, "false,\n            null,\n            'PRE_SEND_CONFLICT'") === false
    || strpos($guardBlock, '->send(') !== false
) {
    fwrite(STDERR, "FAIL: postclaim drift was not reconciled before SMTP\n");
    exit(1);
}
// An SMTP call that returns false has already crossed the transport boundary;
// it can never be recorded as a known pre-SMTP failure or a safe automatic retry.
$falseStart = strpos($source, '    if ($accepted !== true) {');
$falseEnd = strpos($source, '    $providerRef = ', $falseStart);
$falseBody = $falseStart === false || $falseEnd === false ? ''
    : substr($source, $falseStart, $falseEnd - $falseStart);
if ($falseBody === ''
    || strpos($falseBody, "'status' => 'SENDING'") === false
    || strpos($falseBody, "'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW'") === false
    || strpos($falseBody, '->complete(') !== false
    || strpos($falseBody, "'SMTP_SEND_FAILED'") !== false
) {
    fwrite(STDERR, "FAIL: false result after SMTP handoff treated as definite failure\n");
    exit(1);
}

echo "PASS: UC-058 COURSE static pre-claim contract\n";
