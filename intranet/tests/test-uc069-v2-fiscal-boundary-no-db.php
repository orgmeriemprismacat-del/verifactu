<?php

declare(strict_types=1);

/** UC-069 typed INTRANET gate; requires only the real validator, no DB/session/HTTP. */
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';

$base = [
    'action' => 'preview',
    'inscription_ids' => ['11', 3, 7],
    'entity_id' => '5',
    'observations' => '',
    'billing_country' => 'ES',
];
$passed = 0;
$check = static function (string $label, callable $assert) use (&$passed): void {
    $assert();
    $passed++;
    echo "[PASS] {$label}\n";
};
$deny422 = static function (array $payload): void {
    try {
        SifUc004IssueRequestValidator::normalize($payload);
    } catch (InvalidArgumentException $exception) {
        if ($exception->getCode() === 422) return;
        throw $exception;
    }
    throw new RuntimeException('Invalid fiscal confirmation unexpectedly passed');
};

$check('V1 compatibility preview may omit fiscal country, without acceptance', static function () use ($base): void {
    $payload = $base;
    unset($payload['billing_country']);
    $payload['confirmed_fiscal_snapshot'] = true;
    $result = SifUc004IssueRequestValidator::normalize($payload);
    if ($result['action'] !== 'preview' || array_key_exists('billing_country', $result)
        || $result['confirmed_fiscal_snapshot'] !== false) {
        throw new RuntimeException('Legacy preview gained issuance authority');
    }
});
$check('Explicit V2 fiscal confirmation preserves ordered IDs and provenance', static function () use ($base): void {
    $payload = $base;
    $payload['action'] = ' CONFIRM ';
    $payload['billing_country'] = ' es ';
    $payload['billing_id_type'] = 'nif';
    $payload['billing_province'] = ' Girona ';
    $payload['confirmed_fiscal_snapshot'] = true;
    $payload['expected_fingerprint'] = strtoupper(str_repeat('ab', 32));
    $result = SifUc004IssueRequestValidator::normalize($payload);
    if ($result['action'] !== 'confirm' || $result['inscription_ids'] !== [3, 7, 11]
        || $result['entity_id'] !== 5 || $result['billing_country'] !== 'ES'
        || $result['billing_id_type'] !== 'NIF' || $result['billing_province'] !== 'Girona'
        || $result['confirmed_fiscal_snapshot'] !== true
        || $result['expected_fingerprint'] !== str_repeat('ab', 32)) {
        throw new RuntimeException('Confirmed fiscal context was dropped or transformed');
    }
});
$confirm = $base;
$confirm['action'] = 'confirm';
$confirm['confirmed_fiscal_snapshot'] = true;
$confirm['expected_fingerprint'] = str_repeat('a', 64);

$check('Explicit fiscal NIF correction remains in normalized signed intent', static function () use ($confirm): void {
    $data = $confirm;
    $data['billing_document'] = 'B12345674';
    $data['billing_id_type'] = 'NIF';
    $valid = SifUc004IssueRequestValidator::normalize($data);
    if ($valid['billing_document'] !== 'B12345674'
        || $valid['billing_id_type'] !== 'NIF') {
        throw new RuntimeException('Operator fiscal document changed during validation');
    }
});
$check('Foreign IDOtro document case survives typed V2 normalization', static function () use ($confirm): void {
    $data = $confirm;
    $data['billing_country'] = 'FR';
    $data['billing_id_type'] = '03';
    $data['billing_id_country'] = 'DE';
    $data['billing_document'] = 'pA-1234/7';
    $valid = SifUc004IssueRequestValidator::normalize($data);
    if ($valid['billing_document'] !== 'pA-1234/7'
        || $valid['billing_id_country'] !== 'DE') {
        throw new RuntimeException('Foreign document was lost or uppercased');
    }
});
$check('Malformed or invisible fiscal document denied before signing', static function () use ($confirm, $deny422): void {
    foreach ([null, false, '', ' ', "\u{00A0}", "\u{200B}",
        "p\u{202E}assport", '<ID>', "\xFF", str_repeat('X', 21),
        'pA-1234/7'] as $document) {
        $bad = $confirm;
        $bad['billing_id_type'] = 'NIF';
        $bad['billing_document'] = $document;
        $deny422($bad);
    }
});

$check('Missing fiscal country fails before the signed V2 client', static function () use ($confirm, $deny422): void {
    $bad = $confirm;
    unset($bad['billing_country']);
    $deny422($bad);
});
foreach ([null, false, 0, 1, 'true', [], ['confirmed' => true]] as $value) {
    $check('Typed consent blocks ' . get_debug_type($value), static function () use ($confirm, $deny422, $value): void {
        $deny422(array_replace($confirm, ['confirmed_fiscal_snapshot' => $value]));
    });
}
foreach ([null, 2, [], 'ZZZ', 'F1', '', '12'] as $value) {
    $check('Fiscal country rejects ' . get_debug_type($value) . ':' . (is_scalar($value) ? (string) $value : ''),
        static function () use ($confirm, $deny422, $value): void {
            $deny422(array_replace($confirm, ['billing_country' => $value]));
        });
}
foreach (['', ' ', 'G', "\u{00A0}\u{00A0}", "\u{2003}", "\u{202F}",
    "\u{200B}\u{200B}", "\u{FEFF}\u{FEFF}", "Bar\u{202E}celona",
    "Par\u{FFFE}is", "Par\u{FFFF}is",
    "\xFF\xFF", '<b>X</b>'] as $value) {
    $check('Province rejects missing/Unicode-only/invalid declaration', static function () use ($confirm, $deny422, $value): void {
        $deny422(array_replace($confirm, ['billing_province' => $value]));
    });
}
$check('100 multibyte province characters are allowed without mbstring', static function () use ($base): void {
    $province = str_repeat('À', 100);
    $payload = array_replace($base, ['billing_province' => $province]);
    if (SifUc004IssueRequestValidator::normalize($payload)['billing_province'] !== $province) {
        throw new RuntimeException('Province was counted in bytes or modified');
    }
});
$check('101 multibyte province characters are rejected without mbstring', static function () use ($base, $deny422): void {
    $payload = array_replace($base, ['billing_province' => str_repeat('À', 101)]);
    $deny422($payload);
});
$check('500 accented Unicode observation characters are accepted with or without mbstring', static function () use ($base): void {
    $payload = array_replace($base, ['observations' => str_repeat('à', 500)]);
    if (SifUc004IssueRequestValidator::normalize($payload)['observations'] !== str_repeat('à', 500)) {
        throw new RuntimeException('Unicode observation was incorrectly rejected');
    }
});
foreach ([str_repeat('à', 501), str_repeat('a', 501), "\xFF\xFF", "A\xC3"] as $invalid) {
    $check('Reject overlong or invalid UTF-8 observation', static function () use ($base, $deny422, $invalid): void {
        $deny422(array_replace($base, ['observations' => $invalid]));
    });
}
$check('Duplicate inscription IDs fail before signing', static function () use ($base, $deny422): void {
    $deny422(array_replace($base, ['inscription_ids' => [11, '11']]));
});
$check('Object-style inscription identifiers cannot become a fiscal selection', static function () use ($base, $deny422): void {
    $deny422(array_replace($base, ['inscription_ids' => ['unexpected_object_key' => 11]]));
});
$check('Raw JSON numeric-key object is rejected despite associative decode', static function () use ($deny422): void {
    $raw = '{"action":"preview","inscription_ids":{"0":11},"entity_id":5}';
    if (!array_is_list(json_decode($raw, true)['inscription_ids'])) {
        throw new RuntimeException('Negative fixture did not reproduce the PHP object/list ambiguity');
    }
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray($raw);
        throw new RuntimeException('Numeric-key JSON object masqueraded as a list');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
});
$check('Raw JSON real array remains valid', static function (): void {
    SifUc004IssueRequestValidator::assertRawJsonSelectionArray(
        '{"action":"preview","inscription_ids":[11,12],"entity_id":5}'
    );
});
$check('Raw JSON nonnumeric object is rejected before normalization', static function (): void {
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray(
            '{"action":"preview","inscription_ids":{"other":11},"entity_id":5}'
        );
        throw new RuntimeException('Object admitted as selection');
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
});
$check('Foreign ID type 07 is not silently authorized', static function () use ($confirm, $deny422): void {
    $deny422(array_replace($confirm, ['billing_id_type' => '07']));
});
$check('Invalid fingerprint fails before signing', static function () use ($confirm, $deny422): void {
    $deny422(array_replace($confirm, ['expected_fingerprint' => str_repeat('x', 64)]));
});

printf("UC-069 INTRANET typed V2 boundary: %d PASS / 0 FAIL\n", $passed);
exit($passed === 47 ? 0 : 1);
