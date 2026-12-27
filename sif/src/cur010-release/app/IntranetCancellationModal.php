<?php
declare(strict_types=1);
// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.
final class IntranetCancellationModal
{
    public static function cents(mixed $v): ?int
    {
        if (!preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2})0*)?$/D', trim((string)$v), $m)) return null;
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    public static function day(string $raw): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($raw,0,10), new DateTimeZone('Europe/Madrid'));
        return $day && $day->format('Y-m-d') === substr($raw,0,10) && $day->format('Y') !== '0000' ? $day : null;
    }
}
