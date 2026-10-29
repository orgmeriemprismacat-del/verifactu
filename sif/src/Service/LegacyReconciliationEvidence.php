<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** V3 hashes ignore JSON object presentation, but preserve values and list order. */
final class LegacyReconciliationEvidence
{
    public const RULE = 'UC082-ENROLLMENT-3';

    public static function hash(array $value): string
    {
        return hash('sha256', json_encode(self::ordered($value), JSON_THROW_ON_ERROR));
    }

    private static function ordered(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $child) $value[$key] = self::ordered($child);
        return $value;
    }
}
