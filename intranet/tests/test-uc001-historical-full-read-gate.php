<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001HistoricalFullReadGate.php';

$previousFull = getenv('SIF_INVOICE_FULL_READ_ROLES');
$previousMinimal = getenv('SIF_INVOICE_MINIMAL_READ_ROLES');
$passed = 0;
$failed = [];

function scopeCheck(string $name, callable $callback, ?int $error = null): void
{
    global $passed, $failed;
    try {
        $callback();
        if ($error !== null) {
            $failed[] = "$name: expected $error";
        } else {
            ++$passed;
        }
    } catch (Throwable $exception) {
        if ($error !== null && (int) $exception->getCode() === $error) {
            ++$passed;
        } else {
            $failed[] = "$name: " . $exception::class . ' ' . $exception->getCode();
        }
    }
}

try {
    putenv('SIF_INVOICE_FULL_READ_ROLES=FULL, FINANCE ,full');
    putenv('SIF_INVOICE_MINIMAL_READ_ROLES=MINIMAL,STUDENT');
    scopeCheck('valid exact full', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']));
    scopeCheck('trim and normalize full', static fn () => Uc001HistoricalFullReadGate::assertAllowed(' actor ', [' finance ']));
    scopeCheck('extra minimal alongside full', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['MINIMAL', 'FULL']));
    scopeCheck('minimal only denied', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['MINIMAL']), 403);
    scopeCheck('unknown role denied', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['OTHER']), 403);
    scopeCheck('empty actor denied', static fn () => Uc001HistoricalFullReadGate::assertAllowed('   ', ['FULL']), 401);
    scopeCheck('roles not an array of strings', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', [new stdClass()]), 503);
    scopeCheck('number role rejected', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', [1]), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=');
    scopeCheck('empty full config denies', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES');
    scopeCheck('missing full config denies', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=FULL,MINIMAL');
    scopeCheck('ambiguous full/minimal denies', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_MINIMAL_READ_ROLES');
    scopeCheck('full without optional minimal config', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']));
    putenv('SIF_INVOICE_FULL_READ_ROLES=' . str_repeat('A', 81));
    scopeCheck('long config role denies', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=' . str_repeat('A', 9000));
    scopeCheck('oversized config denies', static fn () => Uc001HistoricalFullReadGate::assertAllowed('actor', ['FULL']), 503);
} finally {
    if ($previousFull === false) putenv('SIF_INVOICE_FULL_READ_ROLES');
    else putenv('SIF_INVOICE_FULL_READ_ROLES=' . $previousFull);
    if ($previousMinimal === false) putenv('SIF_INVOICE_MINIMAL_READ_ROLES');
    else putenv('SIF_INVOICE_MINIMAL_READ_ROLES=' . $previousMinimal);
}

foreach ($failed as $error) fwrite(STDERR, "[FAIL] $error\n");
echo "UC-001 historical FULL local gate: $passed PASS / " . count($failed) . " FAIL\n";
exit($failed === [] ? 0 : 1);
