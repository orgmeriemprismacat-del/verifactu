<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Only the SMTP-accepted destination is displayed; never return its full address. */
final class PaymentAccessEmailMask
{
    public static function forDisplay(string $destination): string
    {
        if (filter_var($destination, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('PAYMENT_OTP_DESTINATION_INVALID');
        }
        // A quoted local part can contain @. Split at the actual domain.
        $separator = strrpos($destination, '@');
        $localPart = substr($destination, 0, $separator);
        $domain = substr($destination, $separator + 1);
        // Conceal at least one character for unusually short addresses.
        $visible = min(3, max(0, strlen($localPart) - 1));
        $prefix = substr($localPart, 0, $visible);
        // Unusual quoted addresses must not disclose extra local characters.
        if (preg_match('/^[^\s@]{0,3}$/D', $prefix) !== 1) $prefix = '';
        return $prefix . '****@' . $domain;
    }

    /** Accept only an already-masked value, never a raw recipient. */
    public static function isDisplayMask(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 258
            && preg_match('/^[^\s@]{0,3}\*{4}@[^\s@]+$/D', $value) === 1;
    }
}
