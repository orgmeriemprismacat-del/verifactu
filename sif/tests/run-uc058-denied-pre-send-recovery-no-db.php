<?php

declare(strict_types=1);

/**
 * DEV-only denied-mail pre-SMTP recovery regressions; no MySQL, bank or SMTP.
 * A successful offline check cannot establish a successful Comvive delivery.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysDeniedPaymentPreSendRecovery as Recovery;

$root = dirname(__DIR__);
$code = (string) file_get_contents($root . '/src/Service/RedsysDeniedPaymentPreSendRecovery.php');
$runner = (string) file_get_contents($root . '/scripts/comvive-postpayment-denied-mail.php');
$manifest = json_decode((string) file_get_contents($root . '/config/pay-domain-deployment.json'), true);
token_get_all($code, TOKEN_PARSE);
token_get_all($runner, TOKEN_PARSE);

$n = 0;
$check = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$n;
    echo 'PASS ' . $label . PHP_EOL;
};
$pre = ['ATTEMPT_NO' => 1, 'STATUS' => 'FAILED', 'ERROR_CODE' => 'PRE_SEND_CONFLICT'];
$check(Recovery::safePreSendHistory([$pre]), 'one definitive pre-SMTP failure may be recovered');
$pre2 = ['ATTEMPT_NO' => 2, 'STATUS' => 'FAILED', 'ERROR_CODE' => 'PRE_SEND_CONFLICT'];
$check(Recovery::safePreSendHistory([$pre, $pre2]), 'second pre-SMTP failure remains bounded');
$check(!Recovery::safePreSendHistory([])
    && !Recovery::safePreSendHistory([$pre, $pre2, [
        'ATTEMPT_NO' => 3, 'STATUS' => 'FAILED', 'ERROR_CODE' => 'PRE_SEND_CONFLICT'
    ]]), 'empty journal and a third failed attempt require review');
$check(!Recovery::safePreSendHistory([$pre, [
    'ATTEMPT_NO' => 2, 'STATUS' => 'SENDING', 'ERROR_CODE' => null
]]) && !Recovery::safePreSendHistory([[
    'ATTEMPT_NO' => 1, 'STATUS' => 'SENT', 'ERROR_CODE' => null
]]), 'never requeue in-flight or accepted SMTP');
$check(!Recovery::safePreSendHistory([[
    'ATTEMPT_NO' => 1, 'STATUS' => 'FAILED', 'ERROR_CODE' => 'SMTP_SEND_FAILED'
]]) && !Recovery::safePreSendHistory([[
    'ATTEMPT_NO' => 2, 'STATUS' => 'FAILED', 'ERROR_CODE' => 'PRE_SEND_CONFLICT'
]]), 'not every generic FAILED result or nonsequential journal is safe');

$details = [
    ['Original checkout payment instructions unavailable', 'PAY_PRIVATE_MAIL_TEMPLATE_MISSING'],
    ['Original PAY transfer template lacks payment or bank details', 'PAY_PRIVATE_MAIL_TEMPLATE_STALE'],
    ['WEB payment key unavailable', 'WEB_PAYMENT_KEY_UNAVAILABLE'],
    ['WEB payment key missing or ambiguous', 'WEB_PAYMENT_KEY_MISSING_OR_MULTIPLE'],
    ['Denied retry link requires verified web_dev', 'WEB_RUNTIME_DATABASE_MISMATCH'],
    ['WEB payer enrollment unavailable', 'WEB_ENROLLMENT_LOOKUP_FAILED'],
    ['Notification changed after claim', 'POSTCLAIM_CONTENT_MISMATCH'],
    ['PAY gp2 access codec missing', 'PAY_PRIVATE_ACCESS_CODEC_MISSING'],
    ['PAY grouped token policy missing', 'PAY_PRIVATE_ACCESS_CODEC_MISSING'],
    ['PAY legacy grouped token encoder missing', 'PAY_PRIVATE_ACCESS_CODEC_MISSING'],
    ['Call to undefined method SomeClass::foo()', 'PHP_RELEASE_MISMATCH'],
    ['Unexpected error at /private/secrets/example', 'PRE_SEND_CONFLICT_REVIEW'],
];
foreach ($details as [$input, $expected]) {
    $check(Recovery::failureCode(new RuntimeException($input)) === $expected,
        'preparation failures have strictly safe machine-readable diagnostics ' . $expected);
}
$check(str_contains($code, "getenv('SIF_ENV') !== 'development'")
    && str_contains($code, "'sif_dev'")
    && str_contains($code, "STATUS = 'FAILED'")
    && str_contains($code, "ERROR_CODE <> 'PRE_SEND_CONFLICT'")
    && str_contains($code, "STATUS = 'PENDING', NEXT_ATTEMPT_AT = NULL")
    && str_contains($code, 'FOR UPDATE')
    && str_contains($code, '$composer->prepare(')
    && !str_contains($code, '->send(')
    && !str_contains($code, 'registerPayment(')
    && !str_contains($code, 'issueInvoice('),
    'recovery is DEV-only, evidence-gated, and never emits SMTP or fiscal side-effects');
$check(str_contains($runner, 'RedsysDeniedPaymentPreSendRecovery')
    && strpos($runner, 'RedsysDeniedPaymentPreSendRecovery')
        < strpos($runner, '$worker->runBatch(')
    && str_contains($runner, "'pre_send_recovered'")
    && str_contains($runner, "'pre_send_blocked'")
    && in_array('src/Service/RedsysDeniedPaymentPreSendRecovery.php',
        $manifest['sifFiles'] ?? [], true),
    'existing negative-mail cron recovers first and deploy manifest includes service');
$diagnostic = (string) file_get_contents(
    $root . '/scripts/diagnose-denied-payment-mail-preflight.php'
);
token_get_all($diagnostic, TOKEN_PARSE);
$check(str_contains($diagnostic, "'READ_ONLY_NO_SMTP'")
    && str_contains($diagnostic, '$copy[\'STATUS\'] = \'PENDING\'')
    && str_contains($diagnostic, '$composer->prepare(')
    && !str_contains($diagnostic, '->send(')
    && !str_contains($diagnostic, '->commit(')
    && !str_contains($diagnostic, '->beginTransaction('),
    'safe dry-run diagnostic renders failed notices in memory and never sends or commits');
$check(in_array('scripts/diagnose-denied-payment-mail-preflight.php',
    $manifest['sifFiles'] ?? [], true),
    'private read-only diagnostic is included in PAY selective FTP manifest');
echo "UC058 pre-SMTP denied recovery: {$n} no-DB assertions PASS\n";
