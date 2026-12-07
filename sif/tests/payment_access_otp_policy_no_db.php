<?php
declare(strict_types=1);
// UC-1764: no database, network, mail, invoices or payment side effects.
require dirname(__DIR__) . '/src/Service/PaymentAccessOtpService.php';

use Prisma\Sif\Service\PaymentAccessOtpService;

$before = [];
foreach (['SIF_ENV','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_ACCESS_OTP_SECRET','UC014_COURSE_CHECKOUT_HMAC_SECRET'] as $key) {
    $before[$key] = getenv($key);
}
try {
    putenv('SIF_ENV=development');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=' . str_repeat('o', 40));
    putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('h', 40));

    $make = static function (string $payload): string {
        $mac = hash_hmac('sha256', 'UC014|COURSE_CHECKOUT|' . $payload,
            str_repeat('h', 40), true);
        return $payload . '.' . rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    };
    $expiry = time() + 600;
    $valid = $make('v1.42.7.' . $expiry);
    $claims = PaymentAccessOtpService::claims($valid);
    if ($claims['idpag'] !== 42 || $claims['id_insc'] !== 7
        || $claims['expires_at'] !== $expiry) {
        throw new RuntimeException('Valid signed payment claim not accepted');
    }
    foreach ([
        $make('v1.042.7.' . $expiry),
        $make('v1.42.7.' . (time() - 1)),
        substr($valid, 0, -1) . ($valid[-1] === 'A' ? 'B' : 'A'),
        '',
    ] as $invalid) {
        try {
            PaymentAccessOtpService::claims($invalid);
        } catch (Throwable) {
            continue;
        }
        throw new RuntimeException('Invalid OTP checkout claim accepted');
    }
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
    if (PaymentAccessOtpService::enabled()) throw new RuntimeException('OTP enabled with flag OFF');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    putenv('SIF_ENV=production');
    if (PaymentAccessOtpService::enabled()) throw new RuntimeException('OTP enabled outside DEV');
    echo "UC1764_OTP_TOKEN_POLICY_OK\n";
} finally {
    foreach ($before as $key => $value) {
        $value === false ? putenv($key) : putenv($key . '=' . $value);
    }
}
