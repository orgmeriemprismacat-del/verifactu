<?php
declare(strict_types=1);

// #2023 candidate regression: pure helpers, synthetic values, no DB/SMTP/HTTP.
// Prepared only; execution deliberately postponed.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PaymentAccessOtpService;

$matches = new ReflectionMethod(PaymentAccessOtpService::class, 'academicRevisionMatches');
$mac = new ReflectionMethod(PaymentAccessOtpService::class, 'otpMac');
$oldSecret = getenv('SIF_PAYMENT_ACCESS_OTP_SECRET');
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=' . str_repeat('x', 32));

function expectRevision(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
}

try {
    $a = ['academic_revision' => '1'];
    $b = ['academic_revision' => '2'];
    $aAgain = ['academic_revision' => '3'];
    $uuid = '00000000-0000-4000-8000-000000000001';
    $code = '012345';
    expectRevision($matches->invoke(null, $a, $a) === true, 'unchanged revision');
    expectRevision($matches->invoke(null, $a, $b) === false, 'changed revision');
    expectRevision($matches->invoke(null, $a, $aAgain) === false, 'ABA revision');
    expectRevision($matches->invoke(null, [], $a) === false, 'old grant on enable');
    expectRevision($matches->invoke(null, $a, []) === false, 'versioned grant after disable');
    expectRevision($matches->invoke(null, [], []) === true, 'legacy sources');
    expectRevision($matches->invoke(null, ['academic_revision'=>1], $a) === false, 'strict type');
    $legacy = hash_hmac('sha256', $uuid . '|' . $code, str_repeat('x', 32));
    expectRevision($mac->invoke(null, $uuid, $code, []) === $legacy, 'legacy MAC preserved');
    $first = $mac->invoke(null, $uuid, $code, $a);
    expectRevision($first !== $legacy, 'domain separated MAC');
    expectRevision($first !== $mac->invoke(null, $uuid, $code, $b), 'different revision MAC');
    expectRevision($first !== $mac->invoke(null, $uuid, $code, $aAgain), 'ABA MAC');
    expectRevision($first === $mac->invoke(null, $uuid, $code, $a), 'stable MAC');
    echo "12 pure assertions passed\n";
} finally {
    if ($oldSecret === false) putenv('SIF_PAYMENT_ACCESS_OTP_SECRET');
    else putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=' . $oldSecret);
}
