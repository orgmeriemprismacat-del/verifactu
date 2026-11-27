<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Independent runtime switches. Existing release gates remain mandatory. */
final class FiscalRuntimeFlags
{
    public static function aeatEnabled(): bool
    {
        return self::read('SIF_AEAT_ENABLED');
    }

    public static function qrEnabled(): bool
    {
        return self::read('SIF_FISCAL_QR_ENABLED');
    }

    public static function qrForFrozenPayload(array $payload): bool
    {
        if (!array_key_exists('fiscal_qr_enabled', $payload)) {
            return true;
        }
        if (!is_bool($payload['fiscal_qr_enabled'])) {
            throw new \UnexpectedValueException('Invalid frozen fiscal QR flag.');
        }
        return $payload['fiscal_qr_enabled'];
    }

    private static function read(string $name): bool
    {
        // Preserve the deployed behavior until a switch is explicitly configured.
        // This is an extra stop switch, not an authorization to contact AEAT.
        $value = getenv($name);
        return match ($value) {
            false, '1' => true,
            '0' => false,
            default => throw new \InvalidArgumentException('Invalid fiscal runtime flag: ' . $name),
        };
    }
}
