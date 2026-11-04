<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/SifNoviceEnrollmentStageClient.php';

$good = [
    'development' => 'https://pay-dev.prisma.cat',
    'test' => 'https://pay-test.prisma.cat',
    'preproduction' => 'https://pay-pre.prisma.cat',
    'production' => 'https://pay.prisma.cat',
];
$pass = 0;
foreach ($good as $env => $url) {
    SifNoviceEnrollmentStageClient::assertOrigin($url, $env);
    ++$pass;
}
foreach ([
    ['https://pay.prisma.cat', 'development'],
    ['https://evil.example', 'development'],
    ['http://pay-dev.prisma.cat', 'development'],
    ['https://pay-dev.prisma.cat:443', 'development'],
    ['https://pay-dev.prisma.cat/evil', 'development'],
    ['https://pay-dev.prisma.cat?key=token', 'development'],
    ['https://a:b@pay-dev.prisma.cat', 'development'],
    ['https://pay-dev.prisma.cat', 'unknown'],
] as [$url, $env]) {
    try {
        SifNoviceEnrollmentStageClient::assertOrigin($url, $env);
        throw new LogicException('Origin mismatch not rejected');
    } catch (RuntimeException $error) {
        ++$pass;
    }
}
putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=0');
try {
    (new SifNoviceEnrollmentStageClient())->stageCommitted(11, 'person:11', []);
    throw new LogicException('Disabled staging connected to PAY');
} catch (RuntimeException $error) { ++$pass; }
echo "UC111 WEB stage client: {$pass} PASS / 0 FAIL; no request/DB.\n";
