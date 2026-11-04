<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/LegacyPaymentToken.php';

// Process-local fixtures only; no runtime configuration or network is changed.
putenv('SIF_ENV=development');
putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('test-only-', 8));
$pass = 0;
$assert = static function (bool $condition, string $name) use (&$pass): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$reject = static function (callable $run, string $name) use ($assert): void {
    try { $run(); } catch (RuntimeException $error) {
        $assert(in_array($error->getCode(), [400, 409, 503], true), $name);
        return;
    }
    throw new RuntimeException('FAIL accepted ' . $name);
};
$request = '123e4567-e89b-42d3-a456-426614174000';
$hash = hash('sha256', 'student@example.test');
$now = time();
foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    $token = UsocPaymentHandoffToken::issue(101, 201, $model, $hash, $request, $now);
    $claims = UsocPaymentHandoffToken::verify($token, $now);
    $assert($claims['id_insc'] === 101 && $claims['idpag'] === 201 && $claims['model'] === $model, 'identity roundtrip');
    $assert($claims['expires_at'] === $now + 86400, 'bounded expiry');
    $assert(preg_match('/^usoc2\.[A-Za-z0-9_-]+$/D', $token) === 1 && strlen($token) < 2048, 'browser transport');
    $assert(!str_contains($token, 'student@example.test') && !str_contains($token, $request), 'opaque data');
    $assert($token !== UsocPaymentHandoffToken::issue(101, 201, $model, $hash, $request, $now), 'random nonce');
    $row = ['ID' => '101', 'IDPAG' => '201', 'TIPUS_DESC' => '4', 'VALID_DESC' => '1',
        'USOC_PAYMENT_MODEL' => $model, 'ENTITAT' => $model === 'ENTITY_FINANCING' ? 'USOC' : '',
        'CORREU' => ' STUDENT@example.test ', 'INSC CURS' => '0', 'TIPUS_INSC' => null];
    UsocPaymentHandoffToken::assertEnrollment($claims, $row);
    $assert(true, 'current source matches');
    foreach ([['ID' => 102], ['IDPAG' => 202], ['TIPUS_DESC' => 0], ['VALID_DESC' => 0],
        ['VALID_DESC' => 2], ['USOC_PAYMENT_MODEL' => 'OTHER'], ['CORREU' => 'other@example.test'],
        ['INSC CURS' => 'D'], ['TIPUS_INSC' => 'T']] as $change) {
        $reject(static fn () => UsocPaymentHandoffToken::assertEnrollment($claims, array_replace($row, $change)), 'changed WEB source');
    }
    if ($model === 'ENTITY_FINANCING') {
        $reject(static fn () => UsocPaymentHandoffToken::assertEnrollment($claims, array_replace($row, ['ENTITAT' => ''])), 'missing entity');
    }
    $reject(static fn () => UsocPaymentHandoffToken::verify($token, $now + 86400), 'expired token');
    $reject(static fn () => UsocPaymentHandoffToken::verify($token, $now - 61), 'future token');
    $position = strlen('usoc2.') + 25;
    $bad = $token;
    $bad[$position] = $bad[$position] === 'A' ? 'B' : 'A';
    $reject(static fn () => UsocPaymentHandoffToken::verify($bad, $now), 'modified ciphertext/tag');
    $reject(static fn () => UsocPaymentHandoffToken::verify(' ' . $token, $now), 'extra whitespace');
    $reject(static fn () => UsocPaymentHandoffToken::verify($token . '=', $now), 'noncanonical base64');
    putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('wrong-test-', 8));
    $reject(static fn () => UsocPaymentHandoffToken::verify($token, $now), 'different key');
    putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('test-only-', 8));
    putenv('SIF_ENV=production');
    $reject(static fn () => UsocPaymentHandoffToken::verify($token, $now), 'different environment');
    putenv('SIF_ENV=development');
    putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=0');
    $reject(static fn () => UsocPaymentHandoffToken::verify($token, $now), 'disabled gate');
    putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
}
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=short');
$reject(static fn () => UsocPaymentHandoffToken::issue(101, 201, 'AFFILIATE_DISCOUNT', $hash, $request), 'missing secure key');
echo "UC019 encrypted enrollment handoff: {$pass} PASS / 0 FAIL (no network/SQL)\n";
