<?php
declare(strict_types=1);

/**
 * UC-117 / UC-020c: read-only preview for public meeting promotions.
 * Never authorizes a price, a reservation or consumption.
 * The checkout's server-side guard remains authoritative.
 */
final class MeetingPromotionPreview
{
    public static function fromRow(
        string $course,
        string $rawCode,
        string $rawScope,
        string $rawStart,
        ?DateTimeImmutable $now = null
    ): ?string {
        $codeParts = explode('|', $rawCode);
        $scopeParts = explode('|', $rawScope);
        if (count($codeParts) !== 2 || count($scopeParts) !== 3
            || $scopeParts[0] !== $course
            || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $codeParts[0])
            || !preg_match('/^[1-9][0-9]{0,3}$/D', $codeParts[1])
            || !preg_match('/^(0|[1-9][0-9]{0,2})$/D', $scopeParts[1])
            || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $scopeParts[2])
        ) {
            return null;
        }
        $percent = (int) $scopeParts[1];
        if ($percent < 1 || $percent > 100) {
            return null;
        }
        $tz = new DateTimeZone('Europe/Madrid');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawStart, $tz);
        if (!$start || $start->format('Y-m-d H:i:s') !== $rawStart) {
            return null;
        }
        $now ??= new DateTimeImmutable('now', $tz);
        $now = $now->setTimezone($tz);
        $expires = $start->modify('+' . (int) $codeParts[1] . ' days')->setTime(23, 59, 59);
        if ($now < $start || $now > $expires) {
            return null;
        }
        return $codeParts[0] . '|' . $percent . '|' . $scopeParts[2];
    }
}
