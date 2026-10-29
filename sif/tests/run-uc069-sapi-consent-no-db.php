<?php

declare(strict_types=1);

/** Pure UC-069 guard regression: TEST HTTP must never bypass fiscal consent. */
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/InvoiceBeforePaymentFiscalConsentGate.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate;

$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('UC069 SAPI consent regression: ' . $label);
    $passed++;
};

// Exercise the private, pure predicate with simulated SAPIs. HTTP/SAPI
// behavior must be verified without touching real sessions, SQL or invoices.
$policy = new ReflectionMethod(InvoiceBeforePaymentFiscalConsentGate::class, 'isSyntheticCliContext');
foreach ([
    ['test', 'cli', true],
    ['testing', 'cli', true],
    ['TEST', 'cli', false], // assertCanIssue does normalization first.
    ['test', 'cli-server', false],
    ['test', 'fpm-fcgi', false],
    ['test', 'cgi-fcgi', false],
    ['test', 'apache2handler', false],
    ['production', 'cli', false],
    ['development', 'cli', false],
    ['', 'cli', false],
] as [$env, $sapi, $expected]) {
    $actual = $policy->invoke(null, $env, $sapi);
    $check($actual === $expected, "environment={$env}, sapi={$sapi}");
}

$check(PHP_SAPI === 'cli', 'fixture itself must run only as CLI');
foreach (['test', 'testing', ' TEST '] as $env) {
    InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(null, $env);
    $check(true, 'synthetic CLI is accepted');
}
foreach (['', 'local', 'development', 'preproduction', 'production'] as $env) {
    try {
        InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(null, $env);
        throw new RuntimeException('Unconfirmed fiscal issuance was allowed');
    } catch (SifException $error) {
        $check($error->getCode() === 403, 'no writer refused with 403');
    }
}
foreach (['test', 'development', 'production'] as $env) {
    InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(static function (): void {}, $env);
    $check(true, 'non-null writer retains existing contract');
}
$check(InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer([], null, 'test') === null,
    'synthetic CLI wrapper remains available');
try {
    InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer([], null, 'production');
    throw new RuntimeException('Unconfirmed fiscal wrapper was allowed');
} catch (SifException $error) {
    $check($error->getCode() === 403, 'production wrapper is denied before hash/SQL');
}

echo "UC069 TEST SAPI consent: {$passed} PASS / 0 FAIL (pure, no DB/HTTP)\n";
