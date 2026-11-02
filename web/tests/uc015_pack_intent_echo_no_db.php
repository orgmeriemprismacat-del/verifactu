<?php

declare(strict_types=1);

/** UC-015: strict SIF response shape; no HTTPS, DB, HMAC, Redsys or session. */
require dirname(__DIR__) . '/app/inc/PackIntentResponseGuard.php';

$passed = 0;
$check = static function(bool $ok, string $what) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $what);
    ++$passed;
};
$intent = [
    'uuid_intent' => '00000000-0000-4000-8000-000000000001',
    'ds_order' => '123456789012',
    'idpag' => 940,
    'source_type' => 'PACK',
    'source_id' => '21',
    'expected_amount' => '1999.98',
    'currency' => 'EUR',
    'terminal' => '1',
    'status' => 'PENDING',
];
$valid = static fn(array $response): string =>
    PackIntentResponseGuard::canonicalOrder($response, 940, '21', '1999.98', '1');
$reject = static function(array $response, string $reason) use ($valid, $check): void {
    try {
        $valid($response);
    } catch (RuntimeException $error) {
        $check($error->getCode() === 409
            && $error->getMessage() === 'PACK_INTENT_CONTRACT_MISMATCH', $reason);
        return;
    }
    throw new RuntimeException('Accepted invalid SIF response: ' . $reason);
};

$check($valid($intent) === '123456789012', 'valid signed-client fields echoed');
$check($valid(array_replace($intent, ['idpag' => '940'])) === '123456789012',
    'canonical idpag JSON string tolerated without lossy casts');
$check($valid(array_replace($intent, [
    'uuid_intent' => strtoupper($intent['uuid_intent'])
])) === '123456789012', 'case-insensitive UUID hex supported');

foreach ([
    'idpag' => [940.0, true, [], '940junk', '0940', '9.4e2', ''],
    'ds_order' => [[], 123456789012, '', '123', '1234567890123',
        '12345678901!', ' 123456789012', '123456789012 '],
    'uuid_intent' => [[], 'a', str_repeat('x', 36), '', 1, false],
    'source_type' => ['pack', 'GRUP', [], false, ' PACK'],
    'source_id' => [21, '021', '22', '21.0', [], true],
    'expected_amount' => [1999.98, '1999.980', '1999,98', '1999.97',
        '01999.98', '1999.98 ', [], false],
    'currency' => ['eur', 'USD', [], 978],
    'terminal' => [1, '2', '', '01', []],
    'status' => ['processed', 'CONFIRMED', 'REVIEW', [], true, ' PENDING'],
] as $field => $invalid) {
    foreach ($invalid as $case => $bad) {
        $reject(array_replace($intent, [$field => $bad]), $field . '#' . $case);
    }
    $missing = $intent;
    unset($missing[$field]);
    $reject($missing, $field . ' missing');
}
foreach ([
    [0, '21', '1999.98', '1'],
    [940, '22', '1999.98', '1'],
    [940, '21', '1999.97', '1'],
    [940, '21', '1999.98', '2'],
    [940, 'bad', '1999.98', '1'],
    [940, '21', '1999.980', '1'],
    [940, '21', '1999.98', ''],
] as $i => [$id, $source, $amount, $terminal]) {
    try {
        PackIntentResponseGuard::canonicalOrder($intent, $id, $source, $amount, $terminal);
        throw new RuntimeException('Accepted mismatched caller ' . $i);
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'PACK_INTENT_CONTRACT_MISMATCH'
            && $error->getCode() === 409, 'caller mismatch #' . $i);
    }
}
echo "UC015 PACK strict SIF intent echo: {$passed} PASS / 0 FAIL (no DB)\n";
