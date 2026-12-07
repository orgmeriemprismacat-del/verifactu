<?php
declare(strict_types=1);

// Self-contained UC-069/UC-004 V2 request-boundary contract; no DB, HTTP,
// autoload, session, configuration, HMAC secrets, or runtime feature flags.
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';

$passed = 0;
$failed = 0;
$check = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        ++$passed;
        echo "[PASS] {$name}\n";
    } else {
        ++$failed;
        echo "[FAIL] {$name}\n";
    }
};
$reject = static function (array $input, string $name) use ($check): void {
    try {
        SifUc004IssueRequestValidator::normalize($input);
    } catch (InvalidArgumentException $error) {
        $check($error->getCode() === 422, $name);
        return;
    } catch (Throwable $error) {
        $check(false, $name . ' unexpected ' . $error::class);
        return;
    }
    $check(false, $name . ' was accepted');
};
$rejectWire = static function (string $wire, string $name) use ($check): void {
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray($wire);
    } catch (InvalidArgumentException $error) {
        $check($error->getCode() === 422, $name);
        return;
    } catch (Throwable $error) {
        $check(false, $name . ' unexpected ' . $error::class);
        return;
    }
    $check(false, $name . ' was accepted');
};

$base = [
    'action' => 'preview',
    'inscription_ids' => [9, '2', 5],
    'entity_id' => '7',
    'observations' => '',
];
$preview = SifUc004IssueRequestValidator::normalize($base);
$check($preview['inscription_ids'] === [2, 5, 9] && $preview['entity_id'] === 7,
    'preview uses canonical integer identities');
$check($preview['confirmed_fiscal_snapshot'] === false
    && !array_key_exists('billing_country', $preview),
    'legacy preview does not invent fiscal consent or domicile');
$confirm = array_replace($base, [
    'action' => ' CONFIRM ',
    'expected_fingerprint' => str_repeat('A', 64),
    'confirmed_fiscal_snapshot' => true,
    'billing_country' => ' es ',
    'billing_province' => '  Girona  ',
    'billing_id_type' => 'nif',
    'billing_document' => 'A12345678',
]);
$actual = SifUc004IssueRequestValidator::normalize($confirm);
$check($actual['action'] === 'confirm' && $actual['confirmed_fiscal_snapshot'] === true,
    'confirm requires literal boolean acceptance');
$check($actual['expected_fingerprint'] === str_repeat('a', 64),
    'fingerprint canonicalized without changing digest');
$check($actual['billing_country'] === 'ES'
    && $actual['billing_province'] === 'Girona'
    && $actual['billing_id_type'] === 'NIF',
    'declared ES fiscal country and province preserved');
$fr = SifUc004IssueRequestValidator::normalize(array_replace($confirm, [
    'billing_country' => 'FR',
    'billing_id_type' => 'NIF',
    'billing_id_country' => 'ES',
]));
$check($fr['billing_country'] === 'FR' && $fr['billing_id_type'] === 'NIF'
    && $fr['billing_id_country'] === 'ES',
    'foreign fiscal domicile does not turn a Spanish NIF into IDOtro');
$other = SifUc004IssueRequestValidator::normalize(array_replace($confirm, [
    'billing_country' => 'FR',
    'billing_id_type' => '03',
    'billing_id_country' => 'FR',
    'billing_document' => 'AB 22773',
]));
$check($other['billing_id_type'] === '03' && $other['billing_document'] === 'AB 22773',
    'declared foreign document preserved; issuance still gated elsewhere');
$unicode = SifUc004IssueRequestValidator::normalize(array_replace($base, [
    'observations' => str_repeat('à', 500),
]));
$check($unicode['observations'] === str_repeat('à', 500),
    'Unicode observations count characters not bytes');

foreach ([
    'missing consent' => ['confirmed_fiscal_snapshot' => null],
    'false consent' => ['confirmed_fiscal_snapshot' => false],
    'numeric consent' => ['confirmed_fiscal_snapshot' => 1],
    'text consent' => ['confirmed_fiscal_snapshot' => 'true'],
    'array consent' => ['confirmed_fiscal_snapshot' => ['yes']],
    'bad fingerprint' => ['expected_fingerprint' => str_repeat('x', 64)],
    'missing fingerprint' => ['expected_fingerprint' => null],
    'missing country' => ['billing_country' => null],
    'empty country' => ['billing_country' => ''],
    'unsupported document type' => ['billing_id_type' => '07'],
    'malformed document country' => ['billing_id_country' => 'FR1'],
    'lowercase NIF document' => ['billing_document' => 'a12345678'],
    'zero-width document' => ['billing_document' => "A123\xE2\x80\x8B45678"],
    'markup document' => ['billing_document' => '<script>'],
    'broken UTF-8 document' => ['billing_document' => "\xFF"],
] as $name => $override) {
    $reject(array_replace($confirm, $override), $name);
}
foreach ([
    'null IDs' => ['inscription_ids' => null],
    'empty IDs' => ['inscription_ids' => []],
    'associative IDs' => ['inscription_ids' => ['0' => 11, 'label' => 22]],
    'duplicate IDs' => ['inscription_ids' => [9, '9']],
    'too many IDs' => ['inscription_ids' => range(1, 201)],
    'boolean ID' => ['inscription_ids' => [true]],
    'decimal ID' => ['inscription_ids' => ['01']],
    'float ID' => ['inscription_ids' => [2.0]],
    'invalid entity' => ['entity_id' => '7oops'],
    'overlong observations' => ['observations' => str_repeat('à', 501)],
    'invalid UTF-8 observations' => ['observations' => "\xC3"],
    'non-string province' => ['billing_province' => 4],
    'unicode-whitespace province' => ['billing_province' => "\u{2003}\u{2003}"],
    'markup province' => ['billing_province' => '<i>Girona</i>'],
    'overlong province' => ['billing_province' => str_repeat('X', 101)],
    'bad action' => ['action' => 'issue'],
] as $name => $override) {
    $reject(array_replace($base, $override), $name);
}

foreach ([
    'list JSON' => '{"action":"preview","inscription_ids":[11],"entity_id":7}',
    'valid confirm JSON' => '{"action":"confirm","inscription_ids":[1,2],"entity_id":7}',
] as $name => $wire) {
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray($wire);
        $check(true, $name);
    } catch (Throwable) {
        $check(false, $name);
    }
}
foreach ([
    'numeric-key JSON object' => '{"inscription_ids":{"0":11}}',
    'nonzero-key JSON object' => '{"inscription_ids":{"1":11}}',
    'scalar JSON property' => '{"inscription_ids":7}',
    'null JSON property' => '{"inscription_ids":null}',
    'missing JSON property' => '{"action":"preview"}',
    'top-level JSON array' => '[{"inscription_ids":[11]}]',
    'invalid JSON' => '{oops}',
] as $name => $wire) {
    $rejectWire($wire, $name);
}

echo "UC-069 V2 typed input: {$passed} PASS / {$failed} FAIL (no network/DB)\n";
exit($failed === 0 ? 0 : 1);
