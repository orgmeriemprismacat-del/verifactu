<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/MeetingPromotionPreview.php';

$time = new DateTimeImmutable('2026-10-16 12:00:00', new DateTimeZone('Europe/Madrid'));
$check = static function (?string $actual, ?string $expected, string $label): void {
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
};
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|20|10', '2026-10-15 10:00:00', $time), 'PROMO|20|10', 'valid');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'OTHER|20|10', '2026-10-15 10:00:00', $time), null, 'foreign course');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|120|10', '2026-10-15 10:00:00', $time), null, 'invalid percentage');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|20|10', '2026-10-17 10:00:00', $time), null, 'not started');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|1', 'CURS|20|10', '2026-10-14 10:00:00', $time), null, 'expired');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|20|10', 'not a date', $time), null, 'invalid date');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7x', 'CURS|20|10', '2026-10-15 10:00:00', $time), null, 'bad days');
$check(MeetingPromotionPreview::fromRow('CURS', 'PRO,MO|7', 'CURS|20|10', '2026-10-15 10:00:00', $time), null, 'delimiter injection');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|20|10', '2026-10-16 12:00:00', $time), 'PROMO|20|10', 'start inclusive');
$check(MeetingPromotionPreview::fromRow('CURS', 'PROMO|7', 'CURS|20|10', '2026-10-09 13:00:00', $time), 'PROMO|20|10', 'final day inclusive');
echo "PASS 10 UC117 meeting preview checks\n";
