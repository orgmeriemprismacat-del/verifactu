<?php
declare(strict_types=1);

/** UC-117: non-identifying preview, never a checkout authorization. */
final class PersonalPromotionPreview
{
    public static function render(array $row, string $document, string $course, string $hours, string $edition, ?DateTimeImmutable $now = null): string
    {
        $fail = '0';
        $holder = trim((string) ($row['DNI'] ?? ''));
        if ($holder !== '' && ($document === '' || !hash_equals(strtoupper($holder), strtoupper(trim($document))))) return $fail;
        if ((int) ($row['USED'] ?? 1) !== 0 || (int) ($row['ACUM'] ?? 1) !== 0) return $fail;
        if (!in_array((string) ($row['MES'] ?? ''), ['TOTS', $edition], true)
            || !in_array((string) ($row['CURS'] ?? ''), ['TOTS', $course, $hours], true)) return $fail;
        $tz = new DateTimeZone('Europe/Madrid');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) ($row['DATAI'] ?? ''), $tz);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) ($row['DATAF'] ?? ''), $tz);
        if (!$start || !$end || $start->format('Y-m-d H:i:s') !== $row['DATAI']
            || $end->format('Y-m-d H:i:s') !== $row['DATAF']) return $fail;
        $now = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        if ($now < $start || $now > $end) return $fail;
        $mode = (int) ($row['TIPUS_CALC'] ?? -1);
        if (!in_array($mode, [0, 1, 2], true)) return $fail;
        $percent = (int) ($row['PERCENTATGE'] ?? 0);
        if ($mode === 0 && ($percent < 1 || $percent > 100)) return $fail;
        $amount = (string) ($row['PREU'] ?? '');
        $fixed = (string) ($row['PREU_FIX'] ?? '');
        if (($mode === 1 && !self::money($amount)) || ($mode === 2 && !self::money($fixed))) return $fail;
        // Keep the eleven-slot response consumed by the existing browser.
        // Slot 3 (formerly DNI) is ALWAYS empty, including for eligible holders.
        return implode('|', ['1','1','0','',(string)$row['MES'],(string)$row['CURS'],
            (string)$percent,(string)$mode,$amount,$fixed,'0']);
    }
    private static function money(string $value): bool
    {
        return (bool) preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\\.[0-9]{1,2})?$/D', $value);
    }
}
