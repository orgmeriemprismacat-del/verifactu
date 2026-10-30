<?php
declare(strict_types=1);

/**
 * Focused UC-107 HMAC configuration regression, offline and with synthetic
 * credentials only. NOT UC107-FIN-01..17; no mysqli, HTTP, Moodle or flags.
 *
 * Run: php -n web/tests/uc107_recovery_hmac_whitespace_no_db.php
 */
require_once dirname(__DIR__) . '/app/inc/Uc107RecoverySignedProtocol.php';

$passed = 0;
$check = static function (bool $ok, string $reason) use (&$passed): void {
    if (!$ok) {
        throw new LogicException('UC107_HMAC_TEST_FAILED: ' . $reason);
    }
    ++$passed;
};
$reject = static function (callable $callback, string $reason) use ($check): void {
    try {
        $callback();
    } catch (RuntimeException $exception) {
        $check(
            $exception->getMessage() === 'UC107_RECOVERY_UNAVAILABLE'
                && $exception->getCode() === 503,
            $reason . ' must fail closed with 503'
        );
        return;
    }
    throw new LogicException('UC107_HMAC_TEST_FAILED: accepted ' . $reason);
};

$portalKey = str_repeat('p', 48);    // Synthetic, not a deployment secret.
$secretaryKey = str_repeat('s', 48); // Synthetic, distinct channel key.
$whitespace = str_repeat(' ', 32);
$timestamp = 1760691600;
$nonce = str_repeat('a', 32);
$body = json_encode([
    'channel' => 'PORTAL',
    'idInsc' => '101',
    'moodleOrigin' => 'https://campus.example.test',
    'moodleUserId' => '501',
    'username' => 'student.one',
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

$reject(
    static fn () => Uc107RecoverySignedProtocol::sign(
        'PORTAL', $body, $whitespace, $timestamp, $nonce
    ), '32 blank bytes on signing'
);
$reject(
    static fn () => Uc107RecoverySignedProtocol::sign(
        'PORTAL', $body, str_repeat("\t", 40), $timestamp, $nonce
    ), '40 tab bytes on signing'
);
$reject(
    static fn () => Uc107RecoverySignedProtocol::sign(
        'PORTAL', $body, str_repeat(" \t\r\n", 12), $timestamp, $nonce
    ), 'mixed whitespace on signing'
);
$reject(
    static fn () => Uc107RecoverySignedProtocol::sign(
        'PORTAL', $body, str_repeat('x', 31), $timestamp, $nonce
    ), 'short secret'
);
$reject(
    static fn () => Uc107RecoverySignedProtocol::sign(
        'PORTAL', $body, str_repeat('x', 4097), $timestamp, $nonce
    ), 'oversized secret'
);

putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET=' . $portalKey);
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET=' . $secretaryKey);

$toServer = static function (array $headers): array {
    $server = ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'];
    foreach ($headers as $header => $value) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $header))] = $value;
    }
    return $server;
};
$valid = Uc107RecoverySignedProtocol::sign(
    'PORTAL', $body, $portalKey, $timestamp, $nonce
);
$check(
    preg_match('/^[a-f0-9]{64}$/D', $valid['X-UC107-Recovery-Signature']) === 1,
    'ordinary long secret signs a sha256 HMAC'
);
$check(
    ($valid['X-UC107-Recovery-Channel'] ?? null) === 'PORTAL',
    'channel is signed and preserved'
);
$check(
    ($valid['X-UC107-Recovery-Nonce'] ?? null) === $nonce,
    'nonce is signed and preserved'
);
$verified = Uc107RecoverySignedProtocol::verify($toServer($valid), $body, $timestamp);
$check($verified['channel'] === 'PORTAL', 'valid portal HMAC verifies');
$check(
    $verified['request_hash'] === hash('sha256', 'PORTAL:' . $nonce),
    'request hash preserves its replay contract'
);
$check(
    $verified['payload']['moodleUserId'] === '501',
    'stable Moodle identity stays authenticated'
);

// An attacker can compute the MAC for a predictable whitespace-only key.
// WEB must refuse that configuration BEFORE even comparing the MAC.
$forgedHeaders = $valid;
$forgedHeaders['X-UC107-Recovery-Signature'] = hash_hmac(
    'sha256',
    implode("\n", [
        'prisma:uc107:recover:v1',
        'POST',
        Uc107RecoverySignedProtocol::PATH,
        'PORTAL',
        (string) $timestamp,
        $nonce,
        hash('sha256', $body),
    ]),
    $whitespace
);
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET=' . $whitespace);
$reject(
    static fn () => Uc107RecoverySignedProtocol::verify(
        $toServer($forgedHeaders), $body, $timestamp
    ), 'forged valid MAC with 32 blank bytes on WEB'
);

// Signer and verifier must be symmetric for the secretary channel, too.
$staffBody = json_encode([
    'actor' => 'staff.operator',
    'channel' => 'SECRETARIA',
    'idInsc' => '101',
    'roles' => ['SECRETARIA'],
    'verificationRef' => 'CASE-42',
    'verified' => true,
], JSON_THROW_ON_ERROR);
$secretaryHeaders = Uc107RecoverySignedProtocol::sign(
    'SECRETARIA', $staffBody, $secretaryKey, $timestamp, str_repeat('b', 32)
);
$check(
    Uc107RecoverySignedProtocol::verify(
        $toServer($secretaryHeaders), $staffBody, $timestamp
    )['channel'] === 'SECRETARIA',
    'secretary channel remains independently valid'
);
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET=' . str_repeat(' ', 40));
$reject(
    static fn () => Uc107RecoverySignedProtocol::verify(
        $toServer($secretaryHeaders), $staffBody, $timestamp
    ), 'whitespace-only secretary verifier'
);

// Restore synthetic keys; identical channel keys are still forbidden.
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET=' . $portalKey);
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET=' . $portalKey);
$reject(
    static fn () => Uc107RecoverySignedProtocol::verify(
        $toServer($valid), $body, $timestamp
    ), 'reused portal/secretary HMAC credential'
);

fwrite(STDOUT, "UC107 HMAC configuration: {$passed} PASS, 0 FAIL (offline)\n");
