<?php
declare(strict_types=1);

/**
 * UC-020d — Public promotion preview. A code is not proof of its holder's
 * identity. Never disclose the holder document or another private field.
 * This is a read-only preview; the enrollment price/claim guards remain final.
 */
final class CoursePromotionPreviewPolicy
{
    public static function response(
        array $promotion,
        string $code,
        string $course,
        string $hours,
        string $edition,
        string $document,
        ?DateTimeImmutable $now = null
    ): string {
        if (!preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code)
            || !preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $course)
            || !preg_match('/^[0-9]{1,5}$/D', $hours)
            || !preg_match('/^[A-Za-z0-9_-]{1,20}$/D', $edition)
            || strlen($document) > 40
            || strcasecmp($code, (string) ($promotion['CODI_DESCOMPTE'] ?? '')) !== 0
            || (string) ($promotion['USED'] ?? '') !== '0'
            || (string) ($promotion['ACUM'] ?? '') !== '0') {
            return '0';
        }

        $holder = trim((string) ($promotion['DNI'] ?? ''));
        if ($holder !== '' && ($document === '' || strcasecmp($holder, $document) !== 0)) {
            return '0';
        }
        $month = (string) ($promotion['MES'] ?? '');
        $scope = (string) ($promotion['CURS'] ?? '');
        if (!in_array($month, ['TOTS', $edition], true)
            || !in_array($scope, ['TOTS', $course, $hours], true)) {
            return '0';
        }

        $timezone = new DateTimeZone('Europe/Madrid');
        $fromRaw = (string) ($promotion['DATAI'] ?? '');
        $untilRaw = (string) ($promotion['DATAF'] ?? '');
        $from = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fromRaw, $timezone);
        $until = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $untilRaw, $timezone);
        if (!$from || !$until
            || $from->format('Y-m-d H:i:s') !== $fromRaw
            || $until->format('Y-m-d H:i:s') !== $untilRaw) {
            return '0';
        }
        $now ??= new DateTimeImmutable('now', $timezone);
        if ($from > $now || $until < $now) {
            return '0';
        }

        $mode = (string) ($promotion['TIPUS_CALC'] ?? '');
        $pct = (string) ($promotion['PERCENTATGE'] ?? '');
        $amount = (string) ($promotion['PREU'] ?? '');
        $fixed = (string) ($promotion['PREU_FIX'] ?? '');
        if (!in_array($mode, ['0', '1', '2'], true)
            || !preg_match('/^(0|[1-9][0-9]{0,2})$/D', $pct)
            || (int) $pct > 100
            || !self::validMoney($amount) || !self::validMoney($fixed)
            || ($mode === '0' && (int) $pct === 0)
            || ($mode === '1' && (float) $amount <= 0)) {
            return '0';
        }

        // Field 3 is intentionally empty. Legacy JS expects eleven columns,
        // but the holder's DNI must NEVER leave the WEB backend.
        return implode('|', ['1', '1', '0', '', $month, $scope, $pct, $mode, $amount, $fixed, '0']);
    }

    private static function validMoney(string $amount): bool
    {
        return (bool) preg_match('/^(0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $amount);
    }
}
