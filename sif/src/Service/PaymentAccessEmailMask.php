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
        [$localPart, $domain] = explode('@', $destination, 2);
        // Conceal at least one character for unusually short addresses.
        $visible = min(3, max(0, strlen($localPart) - 1));
        return substr($localPart, 0, $visible) . '****@' . $domain;
    }
}
