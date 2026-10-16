<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-087: XML 1.0 character safety for REQUIRED fiscal recipient text.
 *
 * Reject malformed UTF-8, forbidden XML characters and text consisting only
 * of Unicode separators/controls. Keep legitimate Unicode letters, accents,
 * combining marks and XML-legal whitespace intact. This guard does not
 * classify NIF/IDOtro, decide tax residence or approve any fiscal regime.
 */
final class FiscalTextXmlGuard
{
    public static function hasMeaningfulXmlCharacters(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/[^\p{Z}\p{C}]/u', $value) === 1
            && preg_match(
                '/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',
                $value
            ) === 1;
    }
}
