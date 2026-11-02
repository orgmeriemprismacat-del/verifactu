<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PayGroupReturnContext.php';
require dirname(__DIR__) . '/app/inc/PayGroupStatusClient.php';

putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=unit-key');
putenv('SIF_INTERNAL_API_SECRET=unit-secret-not-real');
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';

$pass = 0; $fail = 0;
$assert = static function (bool $ok, string $label) use (&$pass, &$fail): void {
    if ($ok) $pass++;
    else { $fail++; fwrite(STDERR, "FAIL {$label}\n"); }
};
$throws = static function (callable $call, string $label) use ($assert): void {
    try { $call(); $assert(false, $label); }
    catch (RuntimeException) { $assert(true, $label); }
};
$intent = [
    'ds_order' => '2026G001', 'idpag' => 950,
    'uuid_intent' => '11111111-1111-4111-8111-111111111111',
    'source_type' => 'GRUP', 'source_id' => 'IDPAG:950|PAID_BEFORE:0',
    'paid_before' => '0.00', 'currency' => 'EUR', 'status' => 'PENDING',
];
$view = PayGroupReturnContext::remember($intent, 950);
$sid = session_id();
$assert((bool) preg_match('/^[a-f0-9]{32}$/D', $view), 'opaque 128-bit selector');
$assert($sid !== '', 'session exists');
$assert(session_get_cookie_params()['samesite'] === 'Lax', 'bank-return cookie uses Lax');
$_COOKIE['PRISMA_PAY_GROUP_RETURN'] = $sid;
$resolved = PayGroupReturnContext::resolve($view);
$assert($resolved === [
    'ds_order' => '2026G001', 'idpag' => 950,
    'uuid_intent' => $intent['uuid_intent'],
], 'exact session resolver binds SIF UUID privately');

$same = PayGroupReturnContext::remember($intent, 950);
$assert($same === $view, 'same attempt reuses the selector');
$second = $intent;
$second['ds_order'] = '2026G002';
$second['uuid_intent'] = '22222222-2222-4222-8222-222222222222';
$second['source_id'] = 'IDPAG:950|PAID_BEFORE:8000';
$second['paid_before'] = '80.00';
$view2 = PayGroupReturnContext::remember($second, 950);
$assert($view2 !== $view && strlen($view2) === 32, 'second receipt gets its own selector');
$assert(PayGroupReturnContext::resolve($view)['ds_order'] === '2026G001', 'first tab still resolves first intent');
$assert(PayGroupReturnContext::resolve($view2)['ds_order'] === '2026G002', 'second tab resolves second intent');
// Same Redsys order is never an excuse to reuse a selector for another
// immutable UUID or a different source snapshot.
$conflict = $intent;
$conflict['uuid_intent'] = '33333333-3333-4333-8333-333333333333';
$throws(static fn () => PayGroupReturnContext::remember($conflict, 950),
    'same DS_ORDER, different intent UUID fails closed');
// One merchant DS_ORDER cannot become a different group obligation even if the
// second forged session request has a self-consistent IDPAG/SOURCE_ID pair.
$conflictGroup = $intent;
$conflictGroup['idpag'] = 951;
$conflictGroup['source_id'] = 'IDPAG:951|PAID_BEFORE:0';
$throws(static fn () => PayGroupReturnContext::remember($conflictGroup, 951),
    'same DS_ORDER, different IDPAG refuses reuse');

$conflict = $intent;
$conflict['source_id'] = 'IDPAG:950|PAID_BEFORE:100';
$conflict['paid_before'] = '1.00';
$throws(static fn () => PayGroupReturnContext::remember($conflict, 950),
    'same DS_ORDER, different frozen balance fails closed');
$conflict = $intent;
$conflict['uuid_intent'] = 'bad-uuid';
$throws(static fn () => PayGroupReturnContext::remember($conflict, 950),
    'invalid SIF UUID cannot create return capability');
$conflict = $intent;
unset($conflict['uuid_intent']);
$throws(static fn () => PayGroupReturnContext::remember($conflict, 950),
    'missing SIF UUID cannot create return capability');
$throws(static fn () => PayGroupReturnContext::resolve('missing'), 'invalid selector rejected');
$throws(static fn () => PayGroupReturnContext::resolve(str_repeat('f', 32)), 'unknown selector rejected');
// Older sessions produced before UUID binding must fail closed, not inherit a
// new SIF attempt that happens to share DS_ORDER/IDPAG.
if (!session_start()) throw new RuntimeException('Cannot reopen isolated PAY test session');
$oldEntry = $_SESSION['group_return_v1'][$view] ?? null;
if (!is_array($oldEntry)) throw new RuntimeException('Missing original test return entry');
unset($_SESSION['group_return_v1'][$view]['uuid_intent']);
session_write_close();
$throws(static fn () => PayGroupReturnContext::resolve($view),
    'legacy selector without immutable UUID rejected');
if (!session_start()) throw new RuntimeException('Cannot restore isolated PAY test session');
$_SESSION['group_return_v1'][$view] = $oldEntry;
session_write_close();
$assert(PayGroupReturnContext::resolve($view)['ds_order'] === '2026G001',
    'restored immutable return identity accepted');
// A corrupted or obsolete cached SOURCE_ID must never authorize the
// private SIF status call even with a valid selector and UUID.
if (!session_start()) throw new RuntimeException('Cannot reopen isolated PAY test session');
$_SESSION['group_return_v1'][$view]['source_id'] = 'IDPAG:951|PAID_BEFORE:0';
session_write_close();
$throws(static fn () => PayGroupReturnContext::resolve($view),
    'cached SOURCE_ID from a different group rejected');
if (!session_start()) throw new RuntimeException('Cannot restore isolated PAY test session');
$_SESSION['group_return_v1'][$view] = $oldEntry;
session_write_close();
$assert(PayGroupReturnContext::resolve($view)['uuid_intent'] === $intent['uuid_intent'],
    'restored session retains immutable UUID');



unset($_COOKIE['PRISMA_PAY_GROUP_RETURN']);
$throws(static fn () => PayGroupReturnContext::resolve($view), 'cookie absent rejects selector');
$_COOKIE['PRISMA_PAY_GROUP_RETURN'] = $sid;

$_SERVER['HTTP_ORIGIN'] = 'https://web-dev.prisma.cat';
$throws(static fn () => PayGroupReturnContext::remember($intent, 950), 'cross-origin checkout rejected');
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['HTTP_HOST'] = 'pay.prisma.cat';
$throws(static fn () => PayGroupReturnContext::remember($intent, 950), 'other PAY environment rejected');
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$wrong = $intent;
$wrong['source_id'] = 'IDPAG:950';
$throws(static fn () => PayGroupReturnContext::remember($wrong, 950), 'obsolete IDPAG-only contract rejected');
$wrong = $intent;
$wrong['source_type'] = 'PACK';
$throws(static fn () => PayGroupReturnContext::remember($wrong, 950), 'PACK cannot create GRUP read capability');

$payment = [
    'ds_order' => '2026G001', 'idpag' => 950, 'status' => 'CONFIRMED',
    'uuid_payment' => '22222222-2222-4222-8222-222222222222',
    'invoice_count' => 2, 'document_status' => 'NOT_CHECKED',
];
$mock = $payment; $requests = [];
$client = new PayGroupStatusClient(static function ($url, $body, $headers) use (&$mock, &$requests): array {
    $requests[] = ['url' => $url, 'body' => $body, 'headers' => $headers];
    return ['status' => 200, 'body' => json_encode([
        'ok' => true, 'payment' => $mock,
    ], JSON_THROW_ON_ERROR)];
});
$result = $client->read('2026G001', 950, $intent['uuid_intent']);
$assert($result === ['status' => 'CONFIRMED', 'document_status' => 'NOT_CHECKED'],
    'return status hides fiscal IDs and total debt');
$last = $requests[0];
$assert($last['url'] === 'https://pay-dev.prisma.cat/api/redsys/group-status.php',
    'signed query stays on expected PAY host');
$assert(json_decode($last['body'], true) === [
    'ds_order' => '2026G001', 'idpag' => 950,
    'uuid_intent' => $intent['uuid_intent'],
], 'private request ties DS_ORDER, IDPAG and immutable SIF UUID');
$headers = [];
foreach ($last['headers'] as $header) {
    [$name, $value] = explode(': ', $header, 2);
    $headers[$name] = $value;
}
$canonical = implode("\n", [
    'POST', '/api/redsys/group-status.php', $headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'], 'pay-prisma-cat', 'PAYMENT_CHANNEL',
    hash('sha256', $last['body']),
]);
$assert(hash_equals(hash_hmac('sha256', $canonical, 'unit-secret-not-real'),
    $headers['X-SIF-Signature']), 'HMAC covers exact endpoint, body and request ID');
$assert(($headers['X-SIF-Actor-Roles'] ?? '') === 'PAYMENT_CHANNEL',
    'read role included');
// The old internal two-field interface stays accepted for controlled callers;
// the browser return always uses the stricter UUID-bound form.
$client->read('2026G001', 950);
$assert(json_decode(end($requests)['body'], true) === [
    'ds_order' => '2026G001', 'idpag' => 950,
], 'legacy signed status contract remains backward-compatible');
$throws(static fn () => $client->read('2026G001', 950, 'wrong-uuid'),
    'malformed intent UUID rejected before signed network request');

$mock['invoice_count'] = 0;
$throws(static fn () => $client->read('2026G001', 950), 'confirmed without invoices is rejected');
$mock = $payment; unset($mock['uuid_payment']);
$throws(static fn () => $client->read('2026G001', 950), 'confirmed without CHARGE UUID is rejected');
$mock = $payment; $mock['ds_order'] = '2026G002';
$throws(static fn () => $client->read('2026G001', 950), 'mismatched response order rejected');
$mock = $payment; $mock['status'] = 'PENDING';
$throws(static fn () => $client->read('2026G001', 950), 'nonconfirmed status cannot carry CHARGE');
$mock = $payment; $mock['document_status'] = 'READY';
$throws(static fn () => $client->read('2026G001', 950), 'SIF status cannot claim PDF ready');
$mock = ['ds_order' => '2026G001', 'idpag' => 950, 'status' => 'REVIEW',
    'uuid_payment' => null, 'invoice_count' => null, 'document_status' => 'NOT_CHECKED'];
$assert($client->read('2026G001', 950)['status'] === 'REVIEW', 'review displayed without fiscal data');
$throws(static fn () => $client->read('bad-order', 950), 'invalid order rejected before network');
putenv('SIF_INTERNAL_API_BASE_URL=https://www.prisma.cat');
$throws(static fn () => $client->read('2026G001', 950), 'unexpected host rejected before transport');

printf("UC-016 GRUP return PAY: PASS %d / FAIL %d\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
