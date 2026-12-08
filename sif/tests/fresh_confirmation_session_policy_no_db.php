<?php
declare(strict_types=1);

// Offline policy test: php sif/tests/fresh_confirmation_session_policy_no_db.php
// No HTTP, SMTP, MySQL or Redsys connection is made.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/web/app/inc/FreshConfirmationTicket.php';
require dirname(__DIR__) . '/src/Service/FreshConfirmationSession.php';
require dirname(__DIR__) . '/src/Service/PaymentAccessOtpService.php';

function check(bool $value, string $label): void {
    if (!$value) throw new RuntimeException('FAILED: ' . $label);
}
function rejects(callable $run, string $label): void {
    try {
        $run();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('FAILED: ' . $label);
}
$prior = [];
foreach (['SIF_ENV', 'SIF_FRESH_CONFIRMATION_SESSION_ENABLED',
          'SIF_FRESH_CONFIRMATION_SESSION_SECRET','SIF_FRESH_GIFT_SESSION_PROD_ENABLED',
          'SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED','SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED',
          'SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED',
          'SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED',
          'SIF_PAYMENT_ACCESS_OTP_SECRET','SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'] as $key) {
    $prior[$key] = getenv($key);
}
try {
    putenv('SIF_ENV=development');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=1');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET=' . str_repeat('A', 40));
    $receipt = 'uc107v2.' . str_repeat('x', 40);
    $ticket = FreshConfirmationTicket::issue('CURS', 3000123, 789, $receipt);
    check(is_string($ticket) && preg_match('/^fc1\.CURS\./', $ticket) === 1, 'signed ticket');
    $claimsMethod = new ReflectionMethod(
        Prisma\Sif\Service\FreshConfirmationSession::class, 'claims'
    );
    $claims = $claimsMethod->invoke(null, $ticket, $receipt);
    check($claims['source'] === 'CURS'
        && $claims['idpag'] === 3000123
        && $claims['id_insc'] === 789, 'signed scope');
    rejects(
        static fn () => $claimsMethod->invoke(null, $ticket, 'uc107v2.' . str_repeat('y', 40)),
        'different confirmation receipt'
    );
    $last = substr($ticket, -1);
    $tampered = substr($ticket, 0, -1) . ($last === 'A' ? 'B' : 'A');
    rejects(static fn () => $claimsMethod->invoke(null, $tampered, $receipt),
        'altered HMAC signature');
    rejects(static fn () => FreshConfirmationTicket::issue('INVALID', 1, 2, $receipt),
        'invalid source');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=0');
    check(FreshConfirmationTicket::issue('CURS', 123, 789, $receipt) === null,
        'default-off issuer');
    rejects(static fn () => $claimsMethod->invoke(null, $ticket, $receipt),
        'default-off verifier');
    putenv('SIF_ENV=production');
    putenv('SIF_FRESH_GIFT_SESSION_PROD_ENABLED=0');
    $giftReceipt='v2.'.str_repeat('z',40);
    check(FreshConfirmationTicket::issue('REGAL',77,77,$giftReceipt)===null,'PROD default off');
    foreach (['SIF_FRESH_GIFT_SESSION_PROD_ENABLED','SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED',
        'SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED',
        'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_ALLOW_PRODUCTION',
        'SIF_NOTIFICATION_SMTP_ENABLED'] as $flag) putenv($flag.'=1');
    putenv('SIF_PAYMENT_ACCESS_OTP_SECRET='.str_repeat('o',40));
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET='.str_repeat('g',40));
    $giftTicket=FreshConfirmationTicket::issue('REGAL',77,77,$giftReceipt);
    check(is_string($giftTicket),'PROD REGAL issuance');
    check($claimsMethod->invoke(null,$giftTicket,$giftReceipt)['source']==='REGAL','PROD signed REGAL scope');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=1');
    check(FreshConfirmationTicket::issue('CURS',123,789,$receipt)===null,'PROD CURS disabled');
    rejects(static fn()=>$claimsMethod->invoke(null,$ticket,$receipt),'PROD rejects DEV CURS ticket');
    putenv('SIF_FRESH_GIFT_SESSION_PROD_ENABLED=0');
    rejects(static fn()=>$claimsMethod->invoke(null,$giftTicket,$giftReceipt),'PROD fresh off invalidates verifier');
    echo "Fresh confirmation policy: PASS (offline only)\n";
} finally {
    foreach ($prior as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
