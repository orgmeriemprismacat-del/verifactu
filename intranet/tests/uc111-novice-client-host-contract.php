<?php

declare(strict_types=1);

putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_KEY_ID=synthetic-uc111-test');
putenv('SIF_INTERNAL_API_SECRET=' . str_repeat('a', 40));
putenv('SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH=/api/novice-promotion/manage.php');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=0');
require dirname(__DIR__) . '/SifInternalNovicePromotionClient.php';

$passed = 0;
putenv('SIF_INTERNAL_NOVICE_PROMOTION_URL=https://pay-dev.prisma.cat/api/novice-promotion/manage.php');
new SifInternalNovicePromotionClient();
++$passed;
foreach ([
    'https://pay.prisma.cat/api/novice-promotion/manage.php',
    'https://malicious.example/api/novice-promotion/manage.php',
    'https://pay-dev.prisma.cat/api/novice-promotion/manage.php?redirect=1',
    'https://pay-dev.prisma.cat/api/other.php',
    'http://pay-dev.prisma.cat/api/novice-promotion/manage.php',
] as $url) {
    putenv('SIF_INTERNAL_NOVICE_PROMOTION_URL=' . $url);
    try {
        new SifInternalNovicePromotionClient();
        throw new LogicException('An untrusted recipient host was accepted.');
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        ++$passed;
    }
}
putenv('SIF_INTERNAL_NOVICE_PROMOTION_URL=https://pay-dev.prisma.cat/api/novice-promotion/manage.php');
putenv('SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH=/api/wrong.php');
try {
    new SifInternalNovicePromotionClient();
    throw new LogicException('Wrong HMAC path accepted');
} catch (RuntimeException $error) {
    if ($error instanceof LogicException) throw $error;
    ++$passed;
}
echo "UC111 signed PAY destination: {$passed} PASS / 0 FAIL (no request made)\n";
