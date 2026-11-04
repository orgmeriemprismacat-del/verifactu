<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/MeetingPromotionPreview.php';

$tz = new DateTimeZone('Europe/Madrid');
$utc = new DateTimeZone('UTC');
$count = 0;
$check = static function (bool $valid, string $name) use (&$count): void {
    if (!$valid) throw new RuntimeException('FAIL ' . $name);
    ++$count;
};
// A UTC MySQL session may still be on the previous date when a Madrid
// DATETIME promotion starts. Both SQL prefilter and PHP validator must
// use the same Madrid clock, not independent time-zone assumptions.
$summer = new DateTimeImmutable('2026-07-01 00:30:00', $tz);
$check($summer->format('Y-m-d H:i:s') === '2026-07-01 00:30:00', 'summer Madrid SQL bound');
$check($summer->setTimezone($utc)->format('Y-m-d H:i:s') === '2026-06-30 22:30:00', 'UTC session lags by two hours');
$check(MeetingPromotionPreview::fromRow('CURS', 'SUM|2', 'CURS|15|07',
    '2026-07-01 00:15:00', $summer) === 'SUM|15|07', 'summer valid despite UTC previous day');
$check(MeetingPromotionPreview::fromRow('CURS', 'SUM|2', 'CURS|15|07',
    '2026-07-01 00:45:00', $summer) === null, 'summer future still refused');
$check(MeetingPromotionPreview::fromRow('CURS', 'SUM|1', 'CURS|15|07',
    '2026-06-30 23:59:59', $summer) === 'SUM|15|07', 'final day in Madrid');
$check(MeetingPromotionPreview::fromRow('CURS', 'SUM|1', 'CURS|15|07',
    '2026-06-28 00:00:00', $summer) === null, 'old entry expired');

$winter = new DateTimeImmutable('2026-01-17 00:30:00', $tz);
$check($winter->format('Y-m-d H:i:s') === '2026-01-17 00:30:00', 'winter Madrid SQL bound');
$check($winter->setTimezone($utc)->format('Y-m-d H:i:s') === '2026-01-16 23:30:00', 'UTC session lags by one hour');
$check(MeetingPromotionPreview::fromRow('CURS', 'WIN|1', 'CURS|25|01',
    '2026-01-17 00:15:00', $winter) === 'WIN|25|01', 'winter valid despite UTC previous day');
$check(MeetingPromotionPreview::fromRow('CURS', 'WIN|1', 'CURS|25|01',
    '2026-01-17 00:30:01', $winter) === null, 'one second future denied');

// The same timestamp is injected; on DST start the date is Madrid wall time.
$spring = new DateTimeImmutable('2026-03-29 03:30:00', $tz);
$check($spring->format('P') === '+02:00', 'summer offset begins at DST transition');
$check(MeetingPromotionPreview::fromRow('CURS', 'SPR|1', 'CURS|20|03',
    '2026-03-29 03:00:00', $spring) === 'SPR|20|03', 'valid after spring DST boundary');

echo "UC020dMeetingMadridClock: {$count} PASS\n";
