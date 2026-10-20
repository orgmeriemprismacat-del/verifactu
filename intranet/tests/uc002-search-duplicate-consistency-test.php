<?php

declare(strict_types=1);

/** UC-002 SIF search merge: typed duplicate economic data may not drift. Read-only. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/Uc002PaymentSearch.php';

$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$invoice = [
    'uuid_factura' => $uuid,
    'total' => '100.00',
    'paid' => '0.00',
    'before_payment' => false,
    'financial' => ['total' => '100.00', 'paid' => '0.00'],
];
$envelope = static fn(array $results, bool $more = false): array => [
    '_http_status' => 200, 'ok' => true, 'results' => $results,
    'count' => count($results), 'has_more' => $more,
];
$assert = static function (bool $condition, string $reason): void {
    if (!$condition) throw new RuntimeException($reason);
};
$passed = $failed = 0;
$check = static function (string $label, callable $test) use (&$passed, &$failed): void {
    try { $test(); ++$passed; echo "PASS {$label}\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL {$label}: {$e->getMessage()}\n"; }
};
$merge = static fn(array $left, array $right): array =>
    Uc002PaymentSearch::merge([$envelope([$left]), $envelope([$right])]);
$expectConflict = static function (array $left, array $right) use ($merge): void {
    try { $merge($left, $right); }
    catch (RuntimeException $e) {
        if ($e->getCode() === 409) return;
        throw new RuntimeException('Expected 409, got ' . $e->getCode());
    }
    throw new RuntimeException('Inconsistent duplicate was accepted');
};

$check('byte-equivalent duplicate collapses', static function () use ($invoice, $merge, $assert): void {
    $result = $merge($invoice, $invoice);
    $assert($result['count'] === 1 && $result['results'][0] === $invoice, 'Duplicate changed result');
});
$check('associative key order is not a semantic difference', static function () use ($invoice, $merge, $assert): void {
    $differentOrder = array_reverse($invoice, true);
    $differentOrder['financial'] = array_reverse($invoice['financial'], true);
    $result = $merge($invoice, $differentOrder);
    $assert($result['count'] === 1 && $result['results'][0] === $invoice, 'Equivalent map rejected');
});
$check('same UUID with different hexadecimal letter case is equivalent', static function () use ($invoice, $merge, $assert): void {
    $other = $invoice;
    $other['uuid_factura'] = strtoupper($invoice['uuid_factura']);
    $result = $merge($invoice, $other);
    $assert($result['count'] === 1, 'Case-equivalent UUID rejected');
});
foreach ([
    'string amount vs integer' => ['total', 100],
    'string amount vs float' => ['total', 100.0],
    'numeric string zero vs integer' => ['paid', 0],
    'boolean false vs zero' => ['before_payment', 0],
    'boolean false vs string zero' => ['before_payment', '0'],
    'amount value drift' => ['total', '99.99'],
] as $label => [$key, $value]) {
    $check('409 ' . $label, static function () use ($invoice, $expectConflict, $key, $value): void {
        $other = $invoice;
        $other[$key] = $value;
        $expectConflict($invoice, $other);
    });
}
$check('409 nested monetary coercion', static function () use ($invoice, $expectConflict): void {
    $other = $invoice; $other['financial']['paid'] = 0;
    $expectConflict($invoice, $other);
});
$check('409 missing economic field', static function () use ($invoice, $expectConflict): void {
    $other = $invoice; unset($other['financial']['paid']);
    $expectConflict($invoice, $other);
});
$check('two different invoices stay separate', static function () use ($invoice, $merge, $assert): void {
    $other = $invoice; $other['uuid_factura'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $assert($merge($invoice, $other)['count'] === 2, 'Different invoice lost');
});
$check('pagination incompleteness is preserved', static function () use ($invoice, $envelope, $assert): void {
    $out = Uc002PaymentSearch::merge([$envelope([$invoice]), $envelope([$invoice], true)]);
    $assert($out['count'] === 1 && $out['has_more'] === true, 'Pagination signal lost');
});
$check('incomplete response 502', static function () use ($invoice, $envelope): void {
    $broken = $envelope([$invoice]); $broken['count'] = 2;
    try { Uc002PaymentSearch::merge([$broken]); }
    catch (RuntimeException $e) { if ($e->getCode() === 502) return; throw $e; }
    throw new RuntimeException('Incomplete response accepted');
});
$check('empty result never authorizes issuance', static function () use ($envelope, $assert): void {
    $search = new Uc002PaymentSearch(
        static fn(array $criteria): array => $envelope([]),
        static fn(string $value): array => [],
        static fn(string $value): array => []
    );
    $result = $search->run(['num_fact' => 'F002']);
    $assert(($result['resolution'] ?? null) === 'NO_SIF_INVOICE', 'No-result resolution changed');
    $assert(($result['invoice_issuance_allowed'] ?? null) === false, 'Blank search enabled invoice issuance');
});
printf("UC002 duplicate SIF search: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);

