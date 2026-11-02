<?php
declare(strict_types=1);

// UC-015: pure PAY POST and SIF intent response boundaries. No DB, merchant
// keys, bank contact, invoice, mail, session or AEAT.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/app/inc/PackIntentResponseGuard.php';
require dirname(__DIR__) . '/app/inc/PackPaymentConfirmationPost.php';

$checks = 0;
$pass = static function (bool $ok, string $why) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('UC015 PACK transport contract failed: ' . $why);
    }
    ++$checks;
};
$deny = static function (callable $action, string $why) use ($pass): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $pass($error->getCode() === 409, $why . ': 409 required');
        return;
    }
    throw new RuntimeException('UC015 PACK transport accepted: ' . $why);
};

$base = [
    'uuid_intent' => '550e8400-e29b-41d4-a716-446655440000',
    'ds_order' => '123456789012',
    'idpag' => 701,
    'source_type' => 'PACK',
    'source_id' => '21',
    'expected_amount' => '1999.98',
    'currency' => 'EUR',
    'terminal' => '1',
    'status' => 'PENDING',
];
$canonical = static fn (array $data): string =>
    PackIntentResponseGuard::canonicalOrder($data, 701, '21', '1999.98', '1');
$pass($canonical($base) === '123456789012', 'valid immutable SIF intent');
$stringId = $base;
$stringId['idpag'] = '701';
$pass($canonical($stringId) === '123456789012', 'canonical IDPAG decimal string');

$wrongIntents = [
    ['idpag', '0701'], ['idpag', 701.0], ['idpag', true], ['idpag', ['701']],
    ['uuid_intent', 'malformed'], ['uuid_intent', ['uuid']], ['uuid_intent', null],
    ['ds_order', '123'], ['ds_order', ['123456789012']], ['ds_order', true],
    ['source_type', 'GRUP'], ['source_type', 'pack'],
    ['source_id', 21], ['source_id', '22'],
    ['expected_amount', 1999.98], ['expected_amount', '1999.980'],
    ['currency', 'USD'], ['currency', ['EUR']],
    ['terminal', 1], ['terminal', '2'],
    ['status', 'CONFIRMED'], ['status', null],
];
foreach ($wrongIntents as [$field, $value]) {
    $attempt = $base;
    $attempt[$field] = $value;
    $deny(static fn (): string => $canonical($attempt), 'reject SIF ' . $field);
}
foreach (['idpag', 'ds_order', 'uuid_intent', 'source_id', 'status'] as $field) {
    $attempt = $base;
    unset($attempt[$field]);
    $deny(static fn (): string => $canonical($attempt), 'reject missing ' . $field);
}
foreach ([
    ['invalid amount', 701, '21', '1999.981', '1'],
    ['noncanonical PACK source', 701, '021', '1999.98', '1'],
    ['nonpositive IDPAG', 0, '21', '1999.98', '1'],
    ['invalid terminal', 701, '21', '1999.98', 'abcd'],
] as [$why, $idpag, $sourceId, $amount, $terminal]) {
    $deny(static fn (): string =>
        PackIntentResponseGuard::canonicalOrder($base, $idpag, $sourceId, $amount, $terminal),
        $why
    );
}

$validPost = [
    'pack_checkout_token' => 'opaque-signed-checkout-token',
    'pack_billing_nonce' => str_repeat('a', 64),
];
$pass(PackPaymentConfirmationPost::requireFields($validPost) === [
    'checkout_token' => $validPost['pack_checkout_token'],
    'billing_nonce' => $validPost['pack_billing_nonce'],
], 'valid checkout/nonce transported unchanged');

$wrongPosts = [
    ['pack_checkout_token', ''],
    ['pack_checkout_token', str_repeat('x', 257)],
    ['pack_checkout_token', ['bearer']],
    ['pack_checkout_token', true],
    ['pack_checkout_token', 12.3],
    ['pack_billing_nonce', 'a'],
    ['pack_billing_nonce', str_repeat('A', 64)],
    ['pack_billing_nonce', str_repeat('z', 64)],
    ['pack_billing_nonce', ['nonce']],
    ['pack_billing_nonce', false],
    ['pack_billing_nonce', null],
];
foreach ($wrongPosts as [$field, $value]) {
    $post = $validPost;
    $post[$field] = $value;
    $deny(static fn (): array => PackPaymentConfirmationPost::requireFields($post),
        'reject POST ' . $field);
}
foreach (['pack_checkout_token', 'pack_billing_nonce'] as $field) {
    $post = $validPost;
    unset($post[$field]);
    $deny(static fn (): array => PackPaymentConfirmationPost::requireFields($post),
        'reject missing POST ' . $field);
}

$expected = 3 + count($wrongIntents) + 5 + 4 + count($wrongPosts) + 2;
echo "UC015 PACK intent/POST pure transport: {$checks}/{$expected} PASS (no DB)" . PHP_EOL;
exit($checks === $expected ? 0 : 1);
