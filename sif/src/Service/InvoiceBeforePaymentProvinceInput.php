<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-069: normalize an operator-declared province before adding it to
 * a server-built preview. This is a format guard, NOT postal verification.
 */
final class InvoiceBeforePaymentProvinceInput
{
    public static function normalize(mixed $value): string
    {
        if (!is_string($value)) {
            throw SifException::validation('UC069 fiscal province must be a string');
        }

        $province = trim($value);
        $length = function_exists('mb_strlen')
            ? mb_strlen($province, 'UTF-8')
            : preg_match_all('/./us', $province);

        if (!is_int($length) || $length < 2 || $length > 100
            || preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1
            || preg_match('/\p{Cf}/u', $province) === 1
            // Reject Unicode noncharacters before preview/signing/freeze.
            || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $province) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $province) === 1) {
            throw SifException::validation('UC069 fiscal province is not valid');
        }

        return $province;
    }
}
