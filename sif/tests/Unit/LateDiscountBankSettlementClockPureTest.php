<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountBankSettlementClock as Clock;

$n = 0;
$ok = static function (bool $valid, string $description) use (&$n): void {
    if (!$valid) throw new RuntimeException('UC090 UTC conversion: '.$description);
    ++$n;
};
$deny = static function (callable $call, string $description) use ($ok): void {
    try {$call();} catch (DomainException $error) { $ok(true, $description); return; }
    throw new RuntimeException('UC090 UTC date must reject '.$description);
};
putenv('SIF_BUSINESS_TIMEZONE=Europe/Madrid');
$ok(Clock::localMovementDate('2026-01-20 14:10:00') === '2026-01-20 15:10:00', 'winter CET');
$ok(Clock::localMovementDate('2026-07-20 14:10:00') === '2026-07-20 16:10:00', 'summer CEST');
$ok(Clock::localMovementDate('2026-10-25 00:30:00') === '2026-10-25 02:30:00', 'DST fold first instant');
$ok(Clock::localMovementDate('2026-10-25 01:30:00') === '2026-10-25 02:30:00', 'DST fold second instant, signed UTC retained');
$ok(Clock::localMovementDate('2026-03-29 00:30:00') === '2026-03-29 01:30:00', 'DST spring before');
$ok(Clock::localMovementDate('2026-03-29 01:30:00') === '2026-03-29 03:30:00', 'DST spring after');
$ok(Clock::localMovementDate('2026-10-27 23:45:00') === '2026-10-28 00:45:00', 'UTC date crossing in Europe');
Clock::assertSamePostedTime('2026-07-20 16:10:00','2026-07-20 14:10:00');
$ok(true, 'signed UTC/local comparison accepted');
$deny(fn()=>Clock::assertSamePostedTime('2026-07-20 14:10:00','2026-07-20 14:10:00'), 'unconverted UTC');
$deny(fn()=>Clock::assertSamePostedTime('2026-07-20 16:10:01','2026-07-20 14:10:00'), 'one second drift');
$deny(fn()=>Clock::assertSamePostedTime('2026-07-20 16:10:00Z','2026-07-20 14:10:00'), 'unexpected ISO suffix');
$deny(fn()=>Clock::assertSamePostedTime(null,'2026-07-20 14:10:00'), 'missing posted time');
$deny(fn()=>Clock::localMovementDate('2026-02-30 10:00:00'), 'nonexistent UTC day');
$deny(fn()=>Clock::localMovementDate('2026-07-20T14:10:00Z'), 'non-canonical signed timestamp');
putenv('SIF_BUSINESS_TIMEZONE=not-a-time-zone');
$deny(fn()=>Clock::localMovementDate('2026-07-20 14:10:00'), 'unknown zone');
putenv('SIF_BUSINESS_TIMEZONE=Europe/Madrid');
echo "$n PASS / 0 FAIL\n";
