<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Strictly parse the numeric enrollment identifier at the SIF cancellation HTTP boundary. */
final class EnrollmentCancellationInputValidator
{
    public static function positiveEnrollmentId(mixed $value, string $error): int
    {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }
            throw SifException::validation($error);
        }

        if (!is_string($value) || preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw SifException::validation($error);
        }

        $digits = ltrim($value, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === ''
            || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)
        ) {
            throw SifException::validation($error);
        }

        return (int) $digits;
    }
}
