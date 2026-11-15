<?php

declare(strict_types=1);

// Static gate for immediate, post-ACK denial notices. No DB/SMTP/HTTP effects.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
$root = dirname(__DIR__);
$sources = [
    'callback' => $root . '/public/api/redsys/callback.php',
    'immediate' => $root . '/src/Service/RedsysDeniedImmediateNotice.php',
    'planner' => $root . '/src/Service/CourseLegacyNoticeOutboxPlanner.php',
    'composer' => $root . '/src/Service/CourseLegacyNoticeComposer.php',
    'policy' => $root . '/src/Service/CourseLegacyNoticePolicy.php',
];
$loaded = [];
foreach ($sources as $name => $path) {
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Source unavailable: ' . $name);
    }
    $source = file_get_contents($path);
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Source unreadable: ' . $name);
    }
    token_get_all($source, TOKEN_PARSE);
    $loaded[$name] = $source;
}
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};

$callback = $loaded['callback'];
$ack = strpos($callback, 'JsonResponse::send($response);');
$flush = strpos($callback, 'fastcgi_finish_request()');
$dispatch = strpos($callback, '->afterBankAcknowledgement(');
$release = strpos($callback, 'RedsysOrderCriticalSection::release($db, $redsysOrderLock)');
$assert($ack !== false && $flush !== false && $dispatch !== false
    && $release !== false && $release < $ack && $ack < $flush
    && $flush < $dispatch,
    'bank DS_ORDER lock is released and the HTTP reply is closed before mail');
$assert(str_contains($callback, "($response['status'] ?? null) === 'ERROR'")
    && str_contains($callback, "($response['duplicate'] ?? true) === false")
    && str_contains($callback, "($config['env'] ?? null) === 'development'"),
    'callback only considers a new canonical error on DEV');
$assert(str_contains($callback, 'REDSYS_DENIED_NOTICE_POSTACK_FAILED')
    && str_contains($callback, 'catch (\\Throwable)'),
    'after-response mail failures never change the bank response');
$planner = $loaded['planner'];
$assert(str_contains($planner, 'public function enqueueDeniedAfterCommit')
    && str_contains($planner, "n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1")
    && str_contains($planner, "i.SOURCE_TYPE = 'CURS'")
    && str_contains($planner, 'BINARY n.DS_ORDER = BINARY ?'),
    'postcommit sender checks signed, exact CURS refusal');
$assert(str_contains($planner, 'SELECT 1 FROM payment_transaction')
    && str_contains($planner, 'SELECT 1 FROM course_payment_fiscal_link')
    && str_contains($planner, 'CourseLegacyNoticePolicy::isFinalPaymentDenialCode'),
    'refusal checks terminal code, no CHARGE and no invoice');
$method = substr($planner, (int) strpos($planner, 'public function enqueueDeniedAfterCommit'));
$method = substr($method, 0, (int) strpos($method, 'private function assertAccepted'));
$assert(str_contains($method, "'COURSE_TPV_DENEGAT_COMPRADOR'")
    && str_contains($method, "'COURSE_TPV_DENEGAT_RESGUARD'")
    && !str_contains($method, "'COURSE_TPV_DENEGAT_GESTIO'")
    && str_contains($method, '$this->stage($sif, $messages, true, $counts)')
    && str_contains($method, 'findByIdempotencyKey'),
    'buyer and archive outbox are committed before a selected UUID is dispatched');
$sender = $loaded['immediate'];
$enq = strpos($sender, '->enqueueDeniedAfterCommit(');
$smtp = strpos($sender, 'new NotificationPhpMailerTransport(');
$send = strpos($sender, '->processOne(');
$assert($enq !== false && $smtp !== false && $send !== false
    && $enq < $smtp && $smtp < $send
    && str_contains($sender, '$sif->inTransaction()'),
    'no SMTP before commit and no payment mutation inside notification worker');
$assert(str_contains($sender, "SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED")
    && str_contains($sender, "SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED")
    && str_contains($sender, "SIF_NOTIFICATION_SMTP_ENABLED")
    && str_contains($sender, "SIF_DEV_SMTP_TEST_RECIPIENT")
    && str_contains($sender, "'env'] = 'development'"),
    'DEV-only SMTP authorization and QA redirection preserved');
$assert(str_contains($sender, "new CoursePaymentLegacySmtpProfile()")
    && str_contains($sender, "CourseLegacyNoticePolicy::codes()")
    && !str_contains($sender, 'InvoiceService')
    && !str_contains($sender, 'PaymentService'),
    'reuse original SMTP profile and exact legacy worker scope without fiscal operations');
$assert(str_contains($loaded['composer'], 'isFinalPaymentDenialCode')
    && str_contains($loaded['policy'], 'isFinalPaymentDenialCode'),
    'terminal refusal is rechecked immediately before SMTP');
echo "UC058 immediate denial post-ACK wiring: {$checks}/10 checks PASS (static, no DB/SMTP)" . PHP_EOL;
