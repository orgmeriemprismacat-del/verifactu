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
          'SIF_FRESH_CONFIRMATION_SESSION_SECRET', 'SIF_FRESH_CONFIRMATION_SESSION_SOURCES',
          'SIF_PAYMENT_ACCESS_OTP_ENABLED', 'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
          'SIF_REDSYS_GROUP_CUTOVER_ENABLED'] as $key) {
    $prior[$key] = getenv($key);
}
try {
    $ttl = new ReflectionMethod(Prisma\Sif\Service\FreshConfirmationSession::class, 'sessionTtl');
    check($ttl->invoke(null, 'GRUP') === 7200, 'temporary GRUP two-hour session');
    foreach (['CURS','PACK','TALLER','REGAL'] as $source) {
        check($ttl->invoke(null, $source) === 1800, 'other source retains 30 minutes');
    }
    putenv('SIF_ENV=development');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=1');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET=' . str_repeat('A', 40));
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    putenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1');
    putenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED=0');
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
    check(FreshConfirmationTicket::issue('GRUP', 123, 789, 'gc2.' . str_repeat('x', 40)) === null, 'default group denied');
    check(FreshConfirmationTicket::issue('TALLER', 123, 789, $receipt) === null, 'default workshop denied');
    check(FreshConfirmationTicket::issue('REGAL', 123, 123, 'v2.' . str_repeat('x', 40)) === null, 'default gift denied');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES=GRUP');
    $groupReceipt = 'gc2.' . str_repeat('x', 40);
    $groupTicket = FreshConfirmationTicket::issue('GRUP', 123, 789, $groupReceipt);
    check(is_string($groupTicket), 'selected group issuer');
    rejects(static fn () => $claimsMethod->invoke(null, $groupTicket, $groupReceipt), 'group cutover off verifier');
    rejects(static fn () => $claimsMethod->invoke(null, $ticket, $receipt), 'removed CURS source verifier');
    putenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED=1');
    check($claimsMethod->invoke(null, $groupTicket, $groupReceipt)['source'] === 'GRUP', 'group cutover on verifier');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES=CURS,UNKNOWN');
    check(FreshConfirmationTicket::issue('CURS', 123, 789, $receipt) === null, 'invalid list fail closed');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES=CURS,PACK');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
    rejects(static fn () => $claimsMethod->invoke(null, $ticket, $receipt), 'parent OTP off verifier');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=0');
    check(FreshConfirmationTicket::issue('CURS', 123, 789, $receipt) === null,
        'default-off issuer');
    rejects(static fn () => $claimsMethod->invoke(null, $ticket, $receipt),
        'default-off verifier');
    echo "Fresh confirmation policy: PASS (offline only)\n";
} finally {
    foreach ($prior as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
