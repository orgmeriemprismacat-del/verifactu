<?php
declare(strict_types=1);

/**
 * An unauthenticated MerchantParameters JSON can contain arrays for fields
 * normally interpreted as scalars. Reject before/after the V1 MAC without
 * leaking an "Array to string conversion" warning into the callback response.
 *
 * No network, credentials, database or settlement.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysSignatureValidator;

const UC051_SYNTHETIC_KEY = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3';

function uc051SignV1(string $parameters, string $order): string
{
    $rawKey = base64_decode(UC051_SYNTHETIC_KEY, true);
    if (!is_string($rawKey)) throw new RuntimeException('Synthetic key is invalid');
    $remainder = strlen($order) % 8;
    $padded = $order . str_repeat("\0", $remainder === 0 ? 0 : 8 - $remainder);
    $derived = openssl_encrypt(
        $padded, 'des-ede3-cbc', $rawKey,
        OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 8)
    );
    if (!is_string($derived)) throw new RuntimeException('Synthetic MAC encryption failed');
    return rtrim(strtr(base64_encode(hash_hmac('sha256', $parameters, $derived, true)), '+/', '-_'), '=');
}

function uc051Input(array $json, bool $validMac = true): array
{
    $params = base64_encode(json_encode($json, JSON_THROW_ON_ERROR));
    return [
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $params,
        'Ds_Signature' => $validMac
            ? uc051SignV1($params, '051000000001')
            : rtrim(strtr(base64_encode(str_repeat("\0", 32)), '+/', '-_'), '='),
    ];
}

$base = [
    'Ds_Order' => '051000000001',
    'Ds_Amount' => '1000',
    'Ds_Response' => '0000',
    'Ds_TransactionType' => '0',
    'Ds_MerchantCode' => '999008881',
    'Ds_Currency' => '978',
    'Ds_Terminal' => '1',
];

$cases = [
    ['order-list pre-MAC', 'Ds_Order', ['051000000001'], false],
    ['order-object pre-MAC', 'Ds_Order', ['value' => '051000000001'], false],
    ['amount-array post-MAC', 'Ds_Amount', ['1000'], true],
    ['response-array post-MAC', 'Ds_Response', ['0000'], true],
    ['type-array post-MAC', 'Ds_TransactionType', ['0'], true],
    ['merchant-array post-MAC', 'Ds_MerchantCode', ['999008881'], true],
    ['currency-array post-MAC', 'Ds_Currency', ['978'], true],
    ['terminal-array post-MAC', 'Ds_Terminal', ['1'], true],
    ['amount-object post-MAC', 'Ds_Amount', ['value' => '1000'], true],
    ['terminal-object post-MAC', 'Ds_Terminal', ['value' => '1'], true],
];

$validator = new RedsysSignatureValidator(UC051_SYNTHETIC_KEY, '999008881');
$passed = 0;
$failed = 0;
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException('PHP warning from signed callback: ' . $message, 0, $severity);
});
try {
    foreach ($cases as [$name, $key, $invalid, $validMac]) {
        $input = $base;
        $input[$key] = $invalid;
        $ok = false;
        try {
            $validator->decodeAndVerify(uc051Input($input, $validMac));
        } catch (SifException $exception) {
            $ok = $exception->getCode() === 422
                && $exception->getMessage() === 'Invalid Redsys field type';
        } catch (Throwable) {
            $ok = false;
        }
        if ($ok) $passed++; else $failed++;
        echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    }

    $valid = false;
    try {
        $result = $validator->decodeAndVerify(uc051Input($base));
        $valid = $result['ds_order'] === '051000000001'
            && $result['amount'] === '10.00'
            && $result['currency'] === 'EUR'
            && $result['signature_version'] === 'HMAC_SHA256_V1';
    } catch (Throwable) {
        $valid = false;
    }
    $valid ? $passed++ : $failed++;
    echo ($valid ? 'PASS ' : 'FAIL ') . 'valid V1 scalar callback still accepted' . PHP_EOL;

    $numeric = $base;
    $numeric['Ds_Amount'] = 1000;
    $valid = false;
    try {
        $result = $validator->decodeAndVerify(uc051Input($numeric));
        $valid = $result['amount'] === '10.00';
    } catch (Throwable) {
        $valid = false;
    }
    $valid ? $passed++ : $failed++;
    echo ($valid ? 'PASS ' : 'FAIL ') . 'signed JSON integer amount compatibility' . PHP_EOL;

    $oversizedRejected = false;
    try {
        $validator->decodeAndVerify([
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
            'Ds_MerchantParameters' => str_repeat('A', 16385),
            'Ds_Signature' => rtrim(strtr(base64_encode(str_repeat("\0", 32)), '+/', '-_'), '='),
        ]);
    } catch (SifException $exception) {
        $oversizedRejected = $exception->getCode() === 422
            && $exception->getMessage() === 'Invalid Redsys merchant parameters';
    } catch (Throwable) {
        $oversizedRejected = false;
    }
    $oversizedRejected ? $passed++ : $failed++;
    echo ($oversizedRejected ? 'PASS ' : 'FAIL ')
        . 'oversized unauthenticated signed parameters rejected pre-decode' . PHP_EOL;
} finally {
    restore_error_handler();
}
echo "UC-051 nested merchant parameters: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === count($cases) + 3 ? 0 : 1);
