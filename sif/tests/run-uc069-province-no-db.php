<?php

declare(strict_types=1);

/** UC-069 fiscal province / signed-preview contract; no database or network. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentProvinceInput;
use Prisma\Sif\Service\InvoiceBeforePaymentRecipientInput;

$success = 0;
$errors = 0;
$check = static function (string $name, callable $action) use (&$success, &$errors): void {
    try {
        $action();
        echo '[PASS] ' . $name . PHP_EOL;
        $success++;
    } catch (Throwable $failure) {
        fwrite(STDERR, '[FAIL] ' . $name . ': ' . $failure->getMessage() . PHP_EOL);
        $errors++;
    }
};
$denied = static function (callable $action): void {
    try {
        $action();
    } catch (SifException $e) {
        if ($e->getCode() === 422) return;
        throw $e;
    }
    throw new RuntimeException('Invalid province was accepted');
};
$base = [
    'contract_version' => 'UC004-V2', 'billing_country' => 'ES',
    'action' => 'preview',
    'entity_id' => 7,
    'inscription_ids' => [11],
];
$check('Province name preserves explicit value', static function (): void {
    if (InvoiceBeforePaymentProvinceInput::normalize('Barcelona') !== 'Barcelona') {
        throw new RuntimeException('Province changed unexpectedly');
    }
});
$check('Province is normalized before fingerprinting', static function (): void {
    if (InvoiceBeforePaymentProvinceInput::normalize('  Girona  ') !== 'Girona') {
        throw new RuntimeException('Province was not normalized');
    }
});
$check('UTF-8 human province names remain valid', static function (): void {
    if (InvoiceBeforePaymentProvinceInput::normalize('Illes Balears') !== 'Illes Balears') {
        throw new RuntimeException('Province name corrupted');
    }
});
$check('Non-string values are rejected', static function () use ($denied): void {
    foreach ([null, true, false, 8, 4.2, [], ['Barcelona']] as $bad) {
        $denied(static fn () => InvoiceBeforePaymentProvinceInput::normalize($bad));
    }
});
$check('Empty/unsafe/out-of-bounds province denied', static function () use ($denied): void {
    foreach (['', ' ', 'x', "\u{00A0}\u{00A0}", "\u{2003}", "\u{202F}", "\u{200B}\u{200B}", "\u{FEFF}\u{FEFF}", "\u{2060}\u{2060}", "Bar\u{202E}celona", "Par\u{FFFE}is", "Par\u{FFFF}is", "\xFF\xFF", '<script>', "Bar\ncelona", str_repeat('a', 101)] as $bad) {
        $denied(static fn () => InvoiceBeforePaymentProvinceInput::normalize($bad));
    }
});
$check('SIF preview uses the signed declared province', static function () use ($base): void {
    $payload = $base;
    $payload['billing_province'] = '  Barcelona  ';
    $parsed = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if ($parsed['context'] !== ['billing_province' => 'Barcelona', 'billing_country' => 'ES']) {
        throw new RuntimeException('Signed province not retained for preview');
    }
});
$check('SIF confirmation freezes same declared province', static function () use ($base): void {
    $payload = $base;
    $payload['action'] = 'confirm';
    $payload['expected_fingerprint'] = str_repeat('a', 64);
    $payload['confirmed_fiscal_snapshot'] = true;
    $payload['billing_province'] = ' Barcelona ';
    $parsed = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if ($parsed['context'] !== ['billing_province' => 'Barcelona', 'billing_country' => 'ES']) {
        throw new RuntimeException('Signed province not retained for confirm');
    }
});
$check('No province remains unset rather than guessed', static function () use ($base): void {
    $parsed = InvoiceBeforePaymentHttpInputValidator::normalize($base);
    if ($parsed['context'] !== ['billing_country' => 'ES']) {
        throw new RuntimeException('SIF invented a province');
    }
});
$check('Malformed province blocked before any SIF read', static function () use ($base, $denied): void {
    foreach ([null, false, ' ', "\u{00A0}\u{00A0}", "\u{2003}", "\u{202F}", "\u{200B}\u{200B}", "\u{FEFF}\u{FEFF}", "\u{2060}\u{2060}", "Bar\u{202E}celona", "Par\u{FFFE}is", "Par\u{FFFF}is", "\xFF\xFF", '<Barcelona>', str_repeat('x', 101)] as $bad) {
        $payload = $base;
        $payload['billing_province'] = $bad;
        $denied(static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($payload));
    }
});
$check('Provenance is deliberately recorded in the SIF preparation service', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/src/Service/InvoiceBeforePaymentLegacyPreparationService.php');
    if (!is_string($source)
        || !str_contains($source, "['billing_province']")
        || !str_contains($source, "['billing_province_source'] = 'OPERATOR_DECLARED'")) {
        throw new RuntimeException('Server preparation does not preserve province provenance');
    }
});

$check('SIF declared NIF is preserved for fiscal proposal', static function (): void {
    $a = InvoiceBeforePaymentRecipientInput::normalize([
        'billing_country' => 'ES', 'billing_id_type' => 'NIF',
        'billing_document' => 'B12345674',
    ]);
    if (($a['billing_document'] ?? null) !== 'B12345674') {
        throw new RuntimeException('Fiscal NIF override was not preserved');
    }
});
$check('SIF foreign passport number retains exact original case', static function (): void {
    $a = InvoiceBeforePaymentRecipientInput::normalize([
        'billing_country' => 'FR', 'billing_id_type' => '03',
        'billing_id_country' => 'DE', 'billing_document' => 'pA-1234/7',
    ]);
    if (($a['billing_document'] ?? null) !== 'pA-1234/7') {
        throw new RuntimeException('Foreign fiscal document was transformed');
    }
});
$check('SIF document override rejects invisible/malformed data before fiscal preview', static function () use ($denied): void {
    foreach ([null, false, '', "\u{00A0}", "\u{200B}", "a\u{202E}b",
        "<ID>", "\xFF", str_repeat('A', 21)] as $bad) {
        $denied(static fn() => InvoiceBeforePaymentRecipientInput::normalize([
            'billing_country' => 'FR', 'billing_id_type' => '03',
            'billing_id_country' => 'DE', 'billing_document' => $bad,
        ]));
    }
    $denied(static fn() => InvoiceBeforePaymentRecipientInput::normalize([
        'billing_country' => 'ES', 'billing_document' => 'pA-1234/7',
    ]));
});

printf("UC-069 province contract: %d PASS / %d FAIL\n", $success, $errors);
exit($success === 13 && $errors === 0 ? 0 : 1);
