<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';

$base = [
    'action' => 'preview',
    'inscription_ids' => [9, '2', 5],
    'entity_id' => '7',
    'observations' => '',
];
$passed = 0;

foreach ([
    $base,
    array_replace($base, [
        'action' => ' CONFIRM ',
        'expected_fingerprint' => str_repeat('A', 64),
    ]),
] as $valid) {
    $normalized = SifUc004IssueRequestValidator::normalize($valid);
    if ($normalized['inscription_ids'] !== [2, 5, 9] || $normalized['entity_id'] !== 7) {
        throw new RuntimeException('Valid UC-004 issuance payload not normalized');
    }
    if ($normalized['action'] === 'confirm'
        && $normalized['expected_fingerprint'] !== str_repeat('a', 64)) {
        throw new RuntimeException('Expected fingerprint is not canonical');
    }
    $passed++;
}

$invalid = [];
foreach ([true, false, null, 1.0, 0, -1, [], [1],
    '01', '1junk', ' 1 ', '+1', str_repeat('9', 30)] as $id) {
    $bad = $base;
    $bad['inscription_ids'] = [$id];
    $invalid[] = $bad;

    $bad = $base;
    $bad['entity_id'] = $id;
    $invalid[] = $bad;
}
foreach ([[], [9, 9], range(1, 201)] as $ids) {
    $bad = $base;
    $bad['inscription_ids'] = $ids;
    $invalid[] = $bad;
}
foreach ([true, [], str_repeat('Z', 501)] as $obs) {
    $bad = $base;
    $bad['observations'] = $obs;
    $invalid[] = $bad;
}
foreach ([null, [], true, 'BAD', str_repeat('0', 63)] as $fingerprint) {
    $bad = $base;
    $bad['action'] = 'confirm';
    $bad['expected_fingerprint'] = $fingerprint;
    $invalid[] = $bad;
}
foreach ([null, true, 'issue', '', []] as $action) {
    $bad = $base;
    $bad['action'] = $action;
    $invalid[] = $bad;
}

foreach ($invalid as $payload) {
    try {
        SifUc004IssueRequestValidator::normalize($payload);
        throw new LogicException('Invalid fiscal issuance payload was accepted');
    } catch (InvalidArgumentException $exception) {
        if ($exception->getCode() !== 422) {
            throw new RuntimeException('Invalid fiscal input must return 422');
        }
    }
    $passed++;
}

$proxy = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/sifFacturaAbansPagar.php');
if (!is_string($proxy)
    || !str_contains($proxy, 'SifUc004IssueRequestValidator::normalize($payload)')
    || str_contains($proxy, '$entityId = (int) ($payload[' . "'entity_id'" . '] ?? 0)')
) {
    throw new RuntimeException('Invoice proxy does not enforce typed payload validation');
}
$passed++;

// The browser must distinguish an expired/missing actor session from a
// transient SIF outage. Do not turn a local authorization 401 into HTTP 500.
if (!str_contains($proxy, 'if ($status === 401)')
    || !str_contains($proxy, 'http_response_code(401)')
    || !str_contains($proxy, 'Invoice-before-payment session not authorized')
) {
    throw new RuntimeException('The issue proxy must preserve an invalid session as HTTP 401');
}
$passed++;

echo "[PASS] {$passed} UC-004 preview/confirm request boundary tests (no network/DB)\n";
