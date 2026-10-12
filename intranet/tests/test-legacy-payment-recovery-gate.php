<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/LegacyPaymentRecoveryIntranetGate.php';

function checkRecoveryGate(bool $condition, string $name): void
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL ' . $name . PHP_EOL);
        exit(1);
    }
}
function rejectRecoveryGate(callable $action): void
{
    try { $action(); } catch (InvalidArgumentException|RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL invalid input accepted\n");
    exit(1);
}
$ok = LegacyPaymentRecoveryIntranetGate::normalize(
    ['identity_type' => 'ENROLLMENT_ID', 'id' => '23']
);
checkRecoveryGate($ok['id'] === 23 && is_int($ok['id']), 'integer forwarded to SIF');
checkRecoveryGate($ok['identity_type'] === 'ENROLLMENT_ID', 'type preserved');
$pay = LegacyPaymentRecoveryIntranetGate::normalize(
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '2147483647']
);
checkRecoveryGate($pay['id'] === 2147483647, 'upper bound');
foreach ([
    ['identity_type' => 'LEGACY_IDPAG', 'id' => 23],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '0'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '01'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '2147483648'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '9999999999'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '21474836470'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '2147483647.0'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '2147483647 '],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '1.00'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '1e2'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '1/2'],
    ['identity_type' => 'PAY_TOKEN', 'id' => '23'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '23', 'amount' => '10.00'],
    ['identity_type' => 'LEGACY_IDPAG', 'id' => '23', 'token' => 'untrusted']
] as $bad) rejectRecoveryGate(
    static fn() => LegacyPaymentRecoveryIntranetGate::normalize($bad)
);

putenv('SIF_ENV=development');
putenv('INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED=1');
putenv('INTRANET_LEGACY_RECOVERY_EXPECTED_HOST=intranet-dev.example.test');
LegacyPaymentRecoveryIntranetGate::assertEnabled(['HTTP_HOST' => 'intranet-dev.example.test']);
foreach ([
    ['HTTP_HOST' => 'intranet.prisma.cat'],
    ['HTTP_HOST' => 'evil.example.test'],
    ['HTTP_HOST' => 'intranet-dev.example.test:8080'],
    ['HTTP_HOST' => 'intranet-dev.example.test.evil.test']
] as $server) rejectRecoveryGate(
    static fn()=>LegacyPaymentRecoveryIntranetGate::assertEnabled($server)
);
putenv('SIF_ENV=production');
rejectRecoveryGate(static fn()=>LegacyPaymentRecoveryIntranetGate::assertEnabled([
    'HTTP_HOST' => 'intranet-dev.example.test'
]));
putenv('SIF_ENV=development');
putenv('INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED=0');
rejectRecoveryGate(static fn()=>LegacyPaymentRecoveryIntranetGate::assertEnabled([
    'HTTP_HOST' => 'intranet-dev.example.test'
]));
putenv('INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED=1');
putenv('INTRANET_LEGACY_RECOVERY_EXPECTED_HOST=intranet.prisma.cat');
rejectRecoveryGate(static fn()=>LegacyPaymentRecoveryIntranetGate::assertEnabled([
    'HTTP_HOST' => 'intranet.prisma.cat'
]));
echo "PASS: intranet legacy recovery gates & strict identifier validation (no network)\n";
