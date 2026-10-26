<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Reject ambiguous browser/API queue identifiers before any fiscal lookup. */
final class AeatQueueIdInput
{
    public static function parse(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid AEAT queue id');
        }
        $raw = trim((string) $value);
        if ($raw === '' || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            throw SifException::validation('Invalid AEAT queue id');
        }
        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)
        ) {
            throw SifException::validation('Invalid AEAT queue id');
        }
        return (int) $digits;
    }
}
