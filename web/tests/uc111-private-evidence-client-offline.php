<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/SifNovicePrivateEvidenceClient.php';

$pass = 0;
foreach ([
    'development' => 'https://pay-dev.prisma.cat',
    'test' => 'https://pay-test.prisma.cat',
    'preproduction' => 'https://pay-pre.prisma.cat',
    'production' => 'https://pay.prisma.cat',
] as $env => $host) {
    SifNovicePrivateEvidenceClient::assertOrigin($host, $env);
    $pass++;
}
foreach ([
    ['http://pay-dev.prisma.cat', 'development'],
    ['https://pay.prisma.cat', 'development'],
    ['https://evil.test', 'production'],
    ['https://a:b@pay-dev.prisma.cat', 'development'],
    ['https://pay-dev.prisma.cat:443', 'development'],
    ['https://pay-dev.prisma.cat/other', 'development'],
    ['https://pay-dev.prisma.cat?token=test', 'development'],
    ['https://pay-dev.prisma.cat#token', 'development'],
    ['https://pay-dev.prisma.cat', 'unknown'],
] as [$url, $env]) {
    try {
        SifNovicePrivateEvidenceClient::assertOrigin($url, $env);
        throw new RuntimeException('Unsafe UC111 PAY origin accepted.');
    } catch (RuntimeException $e) {
        if ($e->getMessage() === 'Unsafe UC111 PAY origin accepted.') throw $e;
        $pass++;
    }
}
putenv('SIF_NOVICE_EVIDENCE_INGRESS_ENABLED=0');
$resolverCalled = false;
try {
    (new SifNovicePrivateEvidenceClient())->submitAuthorizedUpload(
        10, [], static function (int $id) use (&$resolverCalled): string {
            $resolverCalled = true;
            return 'student:10';
        }
    );
    throw new RuntimeException('Disabled UC111 upload unexpectedly accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'Disabled UC111 upload unexpectedly accepted.') throw $e;
    $pass++;
}
if ($resolverCalled) throw new RuntimeException('Disabled upload unexpectedly queried owner.');
$pass++;
echo "UC111 WEB evidence client offline: {$pass} PASS / 0 FAIL; no network/file uploads\n";
