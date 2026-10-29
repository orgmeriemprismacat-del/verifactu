<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Strict HTTP document identifier at the SIF boundary.
 *
 * The intranet proxy already rejects malformed identifiers. SIF must enforce
 * the same rule independently for callers using the signed API directly.
 */
final class DocumentDownloadId
{
    public static function fromJson(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid document id');
        }

        $decimal = (string) $value;
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $decimal) !== 1
            || (strlen($decimal) === 10 && strcmp($decimal, '2147483647') > 0)) {
            throw SifException::validation('Invalid document id');
        }

        return (int) $decimal;
    }
}
