<?php
declare(strict_types=1);

/**
 * UC-118: one authoritative academic-edition read for group confirmation.
 * The commercial ID_PREU is already validated by the price guard; this read
 * must not silently select an unrelated, closed or duplicated edition row.
 * It has no INSERT, IDPAG, SMTP, payment, or transaction ownership.
 */
final class Uc118GroupEditionDetailsReader
{
    /** @return array{0:string,1:string,2:int|float|string,3:?string} */
    public static function read(mysqli $db, string $course, int $year, string $edition, int $priceId): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $course) !== 1
            || $year < 2000 || $year > 2199
            || preg_match('/^[A-Za-z0-9]{1,2}$/D', $edition) !== 1
            || $priceId <= 0) {
            throw new InvalidArgumentException('UC118_GROUP_EDITION_SCOPE_INVALID');
        }
        $stmt = $db->prepare(
            'SELECT DATAI, DATAF, HORES, DATA_RESOL FROM curs '
            . "WHERE CURS = ? AND ANY = ? AND MES = ? AND ID_PREU = ? "
            . "AND PUBLIC = 1 AND ESTAT NOT IN ('0','T') LIMIT 2"
        );
        if (!$stmt) {
            throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_UNAVAILABLE');
        }
        try {
            if (!$stmt->bind_param('sisi', $course, $year, $edition, $priceId)
                || !$stmt->execute()
                || !$stmt->bind_result($from, $to, $hours, $resolution)) {
                throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_UNAVAILABLE');
            }
            if ($stmt->fetch() !== true || $stmt->errno !== 0) {
                throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_UNAVAILABLE');
            }
            $fromDate = self::date($from);
            $toDate = self::date($to);
            if ($fromDate > $toDate
                || !(is_string($hours) || is_int($hours) || is_float($hours))
                || preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', (string) $hours) !== 1
                || ($resolution !== null && !is_string($resolution))) {
                throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_INVALID');
            }
            // false on an incomplete mysqli read is NOT a clean EOF,
            // including when the driver leaves errno at zero.
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_UNAVAILABLE');
            }
            return [$from, $to, $hours, $resolution];
        } finally {
            $stmt->close();
        }
    }

    private static function date(mixed $raw): DateTimeImmutable
    {
        if (!is_string($raw)) {
            throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_INVALID');
        }
        $format = strlen($raw) === 10 ? '!Y-m-d' : '!Y-m-d H:i:s';
        $validPattern = strlen($raw) === 10
            ? '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D'
            : '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D';
        if (preg_match($validPattern, $raw) !== 1) {
            throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_INVALID');
        }
        $parsed = DateTimeImmutable::createFromFormat($format, $raw, new DateTimeZone('UTC'));
        $plainFormat = substr($format, 1);
        if (!$parsed || $parsed->format($plainFormat) !== $raw) {
            throw new RuntimeException('UC118_GROUP_EDITION_DETAILS_INVALID');
        }
        return $parsed;
    }
}
