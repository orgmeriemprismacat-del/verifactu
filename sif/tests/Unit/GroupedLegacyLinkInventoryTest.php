<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/scripts/compile-grouped-legacy-link-inventory.php';
require dirname(__DIR__, 3) . '/web/app/inc/GroupedPaymentLegacyCompatibility.php';
$router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__, 2) . '/config/pay-web-routes.php');
$token = base64_encode(str_repeat("\xfb\xff\x00", 21) . "\x01");
$base = 'https://www.prisma.cat/pagaments/';
$expected = hash('sha256', $token);
$count = 0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Assertion failed #' . ($count + 1));
    ++$count;
}
function rejects(string $url, \Prisma\Sif\Http\PayWebRouter $router): void {
    try { groupedLegacyInventoryHash($url, $router); }
    catch (RuntimeException $e) { check(true); return; }
    check(false);
}
check(str_contains($token, '+') && str_contains($token, '/') && str_ends_with($token, '='));
check(groupedLegacyInventoryHash($base . $token, $router) === $expected);
check(groupedLegacyInventoryHash($base . rawurlencode($token), $router) === $expected);
check(groupedLegacyInventoryHash('https://pay.prisma.cat/pagaments/' . $token, $router) === $expected);
rejects($base . rawurlencode(rawurlencode($token)), $router);
rejects($base . str_replace('+', ' ', $token), $router);
rejects($base . 'gp2.example', $router);
rejects($base . base64_encode('too short'), $router);
rejects('https://www.prisma.cat/pagament/' . $token, $router);
rejects('https://www.prisma.cat.attacker.example/pagaments/' . $token, $router);
rejects('https://web-dev.prisma.cat/pagaments/' . $token, $router);
rejects('https://user@www.prisma.cat/pagaments/' . $token, $router);
rejects($base . $token . '?test=1', $router);
rejects($base . $token . '#fragment', $router);
$stream = fopen('php://temp', 'w+');
fwrite($stream, $base . $token . "\n" . $base . rawurlencode($token) . "\n");
rewind($stream);
$inventory = groupedLegacyInventoryCompile($stream, $router);
check($inventory === ['hashes' => [$expected], 'accepted' => 2]);
fclose($stream);
$stream = fopen('php://temp', 'w+');
fwrite($stream, $base . $token . "\ninvalid\n");
rewind($stream);
try {
    groupedLegacyInventoryCompile($stream, $router);
    check(false);
} catch (RuntimeException $e) {
    check($e->getMessage() === 'LINE_2_INVALID_ORIGIN_OR_COMPONENTS');
}
fclose($stream);
// Confirm the compiler's exact representation against the existing runtime gate.
putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=1');
putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=2027-01-31');
putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST=' . $expected);
$now = new DateTimeImmutable('2027-01-01', new DateTimeZone('Europe/Madrid'));
check(GroupedPaymentLegacyCompatibility::isTokenAllowed($token, $now));
$altered = base64_encode("\x00" . substr(base64_decode($token, true), 1));
check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($altered, $now));
check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($token, new DateTimeImmutable('2027-02-01', new DateTimeZone('Europe/Madrid'))));
putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=0');
check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($token, $now));
echo "PASS $count assertions\n";
