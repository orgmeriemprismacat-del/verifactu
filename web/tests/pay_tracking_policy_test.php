<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/PayTrackingPolicy.php';

$cases = [
    ['development', 'web-dev.prisma.cat', true],
    ['development', 'pay-dev.prisma.cat', false],
    ['preproduction', 'web-pre.prisma.cat', true],
    ['preproduction', 'pay-pre.prisma.cat', false],
    ['production', 'www.prisma.cat', true],
    ['production', 'prisma.cat', true],
    ['production', 'pay.prisma.cat', false],
    ['test', 'pay-test.prisma.cat', false],
    ['production', 'evil.example', false],
    ['production', 'www.prisma.cat:8443', false],
    ['', 'www.prisma.cat', false],
];
foreach ($cases as [$environment, $host, $expected]) {
    putenv('SIF_ENV=' . $environment);
    $_SERVER['HTTP_HOST'] = $host;
    if (PayTrackingPolicy::marketingAnalyticsAllowed() !== $expected) {
        fwrite(STDERR, "Unexpected WEB/PAY tracking policy for $environment/$host\n");
        exit(1);
    }
}
echo "PAY tracking policy: " . count($cases) . " environment/hostname cases PASS\n";
