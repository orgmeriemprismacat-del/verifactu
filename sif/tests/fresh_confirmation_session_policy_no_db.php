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
          'SIF_FRESH_CONFIRMATION_SESSION_SECRET'] as $key) {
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
    $sessionClass = Prisma\Sif\Service\FreshConfirmationSession::class;
    // The fallback is a fixed ordinary reader path, not a fresh grant.
    $routes = [
        'CURS'=>['uc107v2.','/confirmacio/'],
        'PACK'=>['v2.','/packs/confirmacio/'],
        'GRUP'=>['gc2.','/descompte-curs-grup/confirmacio/'],
        'TALLER'=>['uc107v2.','/tallers/confirmacio/#'],
        'REGAL'=>['v2.','/regal/confirmacio/'],
    ];
    foreach ($routes as $source => [$prefix, $route]) {
        $r = $prefix . str_repeat('x', 40);
        $t = FreshConfirmationTicket::issue($source, 3000123, 789, $r);
        check($sessionClass::ordinaryConfirmationLocation($t, $r) === $route . rawurlencode($r),
            $source . ' ordinary route');
        rejects(static fn () => $sessionClass::ordinaryConfirmationLocation($t, $r.'x'),
            $source . ' wrong receipt cannot redirect');
        rejects(static fn () => $sessionClass::ordinaryConfirmationLocation(
            substr_replace($t, $t[strlen($t)-7] === 'A' ? 'B' : 'A', -7, 1), $r),
            $source . ' invalid signature cannot redirect');
        $parts = explode('.', $t);
        $parts[4] = (string)(time()-121);
        $payload = implode('.', array_slice($parts, 0, 7));
        $expired = $payload.'.'.rtrim(strtr(base64_encode(hash_hmac(
            'sha256', "PRISMA|FRESH_CONFIRMATION|".$payload, str_repeat('A', 40), true
        )), '+/', '-_'), '=');
        rejects(static fn () => $sessionClass::ordinaryConfirmationLocation($expired, $r),
            $source . ' expired ticket cannot redirect');
    }
    check(session_status() === PHP_SESSION_NONE, 'ordinary reader URL does not create session');
    check($sessionClass::handoffFailureReason(new RuntimeException('FRESH_CONFIRMATION_LINK_REVOKED',403))
        === 'FRESH_CONFIRMATION_LINK_REVOKED', 'explicit denial diagnosis');
    check($sessionClass::handoffFailureReason(new RuntimeException('private data must not leak'))
        === 'UNCLASSIFIED', 'sanitize arbitrary errors');
    $pdoError = new PDOException('private SQL must not leak');
    $pdoError->errorInfo = ['42S02', 1146, 'private SQL must not leak'];
    check($sessionClass::handoffFailureReason($pdoError) === 'DATABASE_FAILURE_42S02_1146',
        'only SQLSTATE/errno');
    $url = $sessionClass::ordinaryConfirmationLocation($ticket, $receipt);
    check($sessionClass::allowsOrdinaryFallback($url,'REDEEM',$pdoError),
        'database failure can open ordinary reader');
    check($sessionClass::allowsOrdinaryFallback($url,'WEB_CONNECTION',new RuntimeException('config')),
        'WEB connection failure can open ordinary reader');
    check($sessionClass::allowsOrdinaryFallback($url,'REDEEM',
        new RuntimeException('FRESH_CONFIRMATION_SESSION_UNAVAILABLE',503)),
        'session storage failure can open ordinary reader');
    foreach (['FRESH_CONFIRMATION_PAYER_CHANGED','FRESH_CONFIRMATION_LINK_REVOKED',
        'FRESH_CONFIRMATION_ENROLLMENT_NOT_PAYABLE','FRESH_CONFIRMATION_CONTEXT_CHANGED'] as $deny) {
        check(!$sessionClass::allowsOrdinaryFallback($url,'REDEEM',new RuntimeException($deny,403)),
            'explicit authorization denial remains denied');
    }
    check(!$sessionClass::allowsOrdinaryFallback(null,'TICKET',$pdoError),
        'no authenticated receipt, no redirect');
    check(!$sessionClass::allowsOrdinaryFallback($url,'REDEEM',new RuntimeException('unknown')),
        'unknown application failures remain denied');
    putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=0');
    check(FreshConfirmationTicket::issue('CURS', 123, 789, $receipt) === null,
        'default-off issuer');
    rejects(static fn () => $claimsMethod->invoke(null, $ticket, $receipt),
        'default-off verifier');
    rejects(static fn () => $sessionClass::ordinaryConfirmationLocation($ticket, $receipt),
        'default-off ordinary handoff');
    echo "Fresh confirmation policy: PASS (offline only)\n";
} finally {
    foreach ($prior as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
