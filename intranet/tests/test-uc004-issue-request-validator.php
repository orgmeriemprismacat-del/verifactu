<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';

$base = [
    'action' => 'preview',
    'inscription_ids' => [9, '2', 5],
    'entity_id' => '7',
    'observations' => '',
    'billing_country' => 'ES',
];
$passed = 0;

foreach ([
    $base,
    array_replace($base, [
        'action' => ' CONFIRM ',
        'expected_fingerprint' => str_repeat('A', 64),
        'confirmed_fiscal_snapshot' => true,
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
foreach ([[], [9, 9], range(1, 201), ['unexpected_object_key' => 9]] as $ids) {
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
    $bad['confirmed_fiscal_snapshot'] = true;
    $invalid[] = $bad;
}
// UC-069: a preview fingerprint is not equivalent to operator acceptance.
foreach ([null, false, 0, 1, 'true', [], ['accepted' => true]] as $consent) {
    $bad = $base;
    $bad['action'] = 'confirm';
    $bad['expected_fingerprint'] = str_repeat('a', 64);
    if ($consent !== null) {
        $bad['confirmed_fiscal_snapshot'] = $consent;
    }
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

// UC-069: normalization must retain the values the HMAC adapter needs.
foreach (['preview', 'confirm'] as $action) {
    $input = array_replace($base, [
        'action' => $action, 'billing_province' => '  Girona  ',
        'confirmed_fiscal_snapshot' => true,
        'expected_fingerprint' => str_repeat('a', 64),
    ]);
    $normalized = SifUc004IssueRequestValidator::normalize($input);
    if ($normalized['billing_province'] !== 'Girona'
        || $normalized['confirmed_fiscal_snapshot'] !== ($action === 'confirm')) {
        throw new RuntimeException('Verified fiscal context lost during proxy normalization');
    }
    $passed++;
}
$normalized = SifUc004IssueRequestValidator::normalize($base);
if (array_key_exists('billing_province', $normalized)
    || $normalized['confirmed_fiscal_snapshot'] !== false) {
    throw new RuntimeException('Missing declaration must not be guessed or accepted');
}
$passed++;
foreach ([null, true, 7, [], '', ' ', 'A', '<b>Girona</b>', "Gi\x00rona", str_repeat('a', 101), "\u{00A0}\u{00A0}", "\u{2003}\u{2003}", "\xFF\xFF"] as $province) {
    try {
        SifUc004IssueRequestValidator::normalize(array_replace($base, [
            'billing_province' => $province,
        ]));
        throw new LogicException('Invalid declared province accepted by proxy');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
    $passed++;
}

// UC069-V2: INTRANET must reject missing country BEFORE the signed client.
// V1 preview remains a non-issuing read-only compatibility route.
$legacyPreview = $base;
unset($legacyPreview['billing_country']);
if (array_key_exists('billing_country', SifUc004IssueRequestValidator::normalize($legacyPreview))) {
    throw new RuntimeException('Legacy preview invented an explicit fiscal country');
}
$passed++;
$missingCountryConfirm = array_replace($legacyPreview, [
    'action' => 'confirm',
    'expected_fingerprint' => str_repeat('a', 64),
    'confirmed_fiscal_snapshot' => true,
]);
try {
    SifUc004IssueRequestValidator::normalize($missingCountryConfirm);
    throw new LogicException('UC004 V2 confirmed without billing_country');
} catch (InvalidArgumentException $error) {
    if ($error->getCode() !== 422) throw $error;
}
$passed++;

// Character limits must be consistent across INTRANET and SIF even when
// mbstring is absent, and malformed bytes must never reach JSON/HMAC.
$unicodeObservations = array_replace($base, ['observations' => str_repeat('à', 500)]);
if (SifUc004IssueRequestValidator::normalize($unicodeObservations)['observations']
    !== str_repeat('à', 500)) {
    throw new RuntimeException('Valid Unicode observations were rejected or altered');
}
$passed++;
foreach ([str_repeat('à', 501), "\xFF\xFF", "valid\xC3"] as $badObservations) {
    try {
        SifUc004IssueRequestValidator::normalize(array_replace($base, [
            'observations' => $badObservations,
        ]));
        throw new LogicException('Invalid/overlong Unicode observations accepted');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
    $passed++;
}

// Keep the wire-level JSON list/object distinction. PHP associative decoding
// otherwise turns {"0":11} into [11] and would silently accept an object.
foreach ([
    '{"action":"preview","inscription_ids":[11],"entity_id":7}',
    '{"action":"confirm","inscription_ids":[11,12],"entity_id":7,"billing_country":"ES","confirmed_fiscal_snapshot":true}',
] as $rawJson) {
    SifUc004IssueRequestValidator::assertRawJsonSelectionArray($rawJson);
    $passed++;
}
foreach ([
    '{"action":"preview","inscription_ids":{"0":11},"entity_id":7}',
    '{"action":"preview","inscription_ids":{"1":11},"entity_id":7}',
    '{"action":"preview","inscription_ids":null,"entity_id":7}',
    '{"action":"preview","inscription_ids":11,"entity_id":7}',
    '{"action":"preview","entity_id":7}',
    '[{"action":"preview","inscription_ids":[11],"entity_id":7}]',
    'not-json',
] as $rawJson) {
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray($rawJson);
        throw new LogicException('UC-069 allowed an object instead of a JSON selection array');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
    $passed++;
}

// UC-069 integration stage: the legacy HTTP proxy remains disabled with
// 503. UI and HMAC wiring belong to #944/#1064, not to this pure validator
// lot. The old static UI check is intentionally not promoted.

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

