<?php
declare(strict_types=1);

/**
 * Regression model for MySQL TIMESTAMP session-zone interpretation.
 * The live guard uses SQL CURRENT_TIMESTAMP; this test documents why
 * comparing returned TIMESTAMP text as PHP Europe/Madrid is unsafe.
 * Does not replace a MySQL integration test.
 */
$nowMadrid = new DateTimeImmutable('2026-10-16 11:00:00', new DateTimeZone('Europe/Madrid'));
$sessionTimestamp = '2026-10-16 10:30:00';
$realInstant = new DateTimeImmutable($sessionTimestamp, new DateTimeZone('UTC'));
$oldPhpInterpretation = DateTimeImmutable::createFromFormat(
    '!Y-m-d H:i:s', $sessionTimestamp, new DateTimeZone('Europe/Madrid')
);
if (!$oldPhpInterpretation) {
    throw new RuntimeException('Invalid fixture date');
}
$startNowMadrid = new DateTimeImmutable('2026-10-16 12:00:00', new DateTimeZone('Europe/Madrid'));
$startRaw = '2026-10-16 11:30:00';
$startUtc = new DateTimeImmutable($startRaw, new DateTimeZone('UTC'));
$startMisread = DateTimeImmutable::createFromFormat(
    '!Y-m-d H:i:s', $startRaw, new DateTimeZone('Europe/Madrid')
);
if (!$startMisread) throw new RuntimeException('Invalid start fixture');
$checks = [
    'UTC expiry is later than now' => $realInstant > $nowMadrid,
    'PHP Madrid reinterpretation would falsely expire' => $oldPhpInterpretation < $nowMadrid,
    'UTC start is later than now' => $startUtc > $startNowMadrid,
    'PHP Madrid reinterpretation would falsely activate' => $startMisread < $startNowMadrid,
];
foreach ($checks as $label => $result) {
    if (!$result) throw new RuntimeException('FAIL: '.$label);
}
echo 'UC020dTimestampZoneModel: '.count($checks)." PASS\n";
