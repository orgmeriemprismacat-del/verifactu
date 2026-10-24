<?php

declare(strict_types=1);

/** UC-069 SIF HMAC input contract, no DB, no network, no credentials. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;

$base = [
    'contract_version' => 'UC004-V2', 'billing_country' => 'ES',
    'action' => 'confirm',
    'inscription_ids' => [11],
    'entity_id' => 7,
    'expected_fingerprint' => str_repeat('a', 64),
];

$pass = 0;
$fail = 0;
$run = static function (string $description, callable $fn) use (&$pass, &$fail): void {
    try {
        $fn();
        $pass++;
        echo '[PASS] ' . $description . PHP_EOL;
    } catch (Throwable $error) {
        $fail++;
        fwrite(STDERR, '[FAIL] ' . $description . ': ' . $error->getMessage() . PHP_EOL);
    }
};

foreach ([null, false, 0, 1, 'true', ['confirmed' => true]] as $value) {
    $name = $value === null ? 'missing' : get_debug_type($value) . ':' . json_encode($value);
    $run('SIF rejects consent ' . $name, static function () use ($base, $value): void {
        $payload = $base;
        if ($value !== null) {
            $payload['confirmed_fiscal_snapshot'] = $value;
        }
        try {
            InvoiceBeforePaymentHttpInputValidator::normalize($payload);
        } catch (SifException $error) {
            if ($error->getCode() === 422) {
                return;
            }
            throw $error;
        }
        throw new RuntimeException('Unconfirmed SIF fiscal request was accepted');
    });
}

$run('SIF accepts signed explicit boolean consent', static function () use ($base): void {
    $payload = $base;
    $payload['confirmed_fiscal_snapshot'] = true;
    $result = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if (($result['action'] ?? null) !== 'confirm'
        || ($result['expected_fingerprint'] ?? null) !== str_repeat('a', 64)) {
        throw new RuntimeException('Unexpected normalized fiscal acceptance');
    }
});

$run('Preview is still read-only without consent', static function () use ($base): void {
    $payload = $base;
    $payload['action'] = 'preview';
    unset($payload['expected_fingerprint']);
    $result = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if (($result['action'] ?? null) !== 'preview'
        || !array_key_exists('expected_fingerprint', $result)
        || $result['expected_fingerprint'] !== null) {
        throw new RuntimeException('Preview contract changed');
    }
});

$run('V1 remains available only for read-only draft previews', static function () use ($base): void {
    $payload = $base; $payload['contract_version'] = 'UC004-V1'; $payload['action'] = 'preview';
    unset($payload['billing_country']);
    $normalized = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if ($normalized['contract_version'] !== 'UC004-V1' || isset($normalized['context']['billing_country'])) {
        throw new RuntimeException('V1 preview invented confirmed country');
    }
});
foreach (['downgrade', 'missing-country'] as $case) {
    $run('V2 protects fiscal acceptance against ' . $case, static function () use ($base, $case): void {
        $payload = $base; $payload['confirmed_fiscal_snapshot'] = true;
        if ($case === 'downgrade') $payload['contract_version'] = 'UC004-V1'; else unset($payload['billing_country']);
        try { InvoiceBeforePaymentHttpInputValidator::normalize($payload); }
        catch (SifException $error) { if ($error->getCode() === 422) return; throw $error; }
        throw new RuntimeException('Recipient context downgrade accepted');
    });
}

$run('SIF accepts 500 Unicode characters with no dependency on mbstring', static function () use ($base): void {
    $payload = $base;
    $payload['confirmed_fiscal_snapshot'] = true;
    $payload['observations'] = str_repeat('à', 500);
    $normalized = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    if (($normalized['context']['observations'] ?? null) !== str_repeat('à', 500)) {
        throw new RuntimeException('SIF did not retain valid Unicode observations');
    }
});
$run('SIF denies 501 Unicode characters before fiscal preparation', static function () use ($base): void {
    $payload = $base;
    $payload['confirmed_fiscal_snapshot'] = true;
    $payload['observations'] = str_repeat('à', 501);
    try {
        InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Overlong Unicode observations accepted');
});
$run('SIF denies invalid UTF-8 observations before fiscal preparation', static function () use ($base): void {
    $payload = $base;
    $payload['confirmed_fiscal_snapshot'] = true;
    $payload['observations'] = "\xFF\xFF";
    try {
        InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Invalid UTF-8 observations accepted');
});

$run('SIF rejects numeric-key JSON object despite associative decode to a list', static function (): void {
    $raw = '{"contract_version":"UC004-V2","inscription_ids":{"0":11},"entity_id":7}';
    if (!array_is_list(json_decode($raw, true)['inscription_ids'])) {
        throw new RuntimeException('Numeric-key fixture cannot reproduce parser ambiguity');
    }
    try {
        InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray($raw);
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('JSON object was accepted as fiscal selection');
});
$run('SIF permits an actual JSON inscription array', static function (): void {
    InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray(
        '{"contract_version":"UC004-V2","inscription_ids":[11,12],"entity_id":7}'
    );
});
$run('SIF rejects JSON object with named inscription keys', static function (): void {
    try {
        InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray(
            '{"contract_version":"UC004-V2","inscription_ids":{"other":11},"entity_id":7}'
        );
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Object array bypassed boundary');
});

printf("UC-069 SIF HMAC consent: %d PASS / %d FAIL\n", $pass, $fail);
exit($pass === 17 && $fail === 0 ? 0 : 1);
