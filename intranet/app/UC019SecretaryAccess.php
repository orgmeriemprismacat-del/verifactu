<?php

declare(strict_types=1);

/**
 * Reuse the credential-rechecking DEV session bootstrap. Do not trust a
 * serialized role or browser-supplied actor without current DB authentication.
 */
final class UC019SecretaryAccess
{
    public static function assertEnabled(): void
    {
        // The feature gate must see the private config before the session bootstrap.
        // This loads no grants and never makes the feature enabled by default.
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        require_once __DIR__ . '/TransitionalBusinessRuntime.php';
        if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC019_SECRETARIA_DEV_ENABLED')==='1')
            && !TransitionalBusinessRuntime::enabled('USOC')) {
            throw new RuntimeException('UC-019 secretaria no habilitada en aquest entorn', 503);
        }
    }

    /** @return array{0:string,1:list<string>} */
    public static function actor(bool $configOk, string $permission = 'READ'): array
    {
        // The only staff role policy is intra_dev.apartats. SIF deployment
        // switches remain operational gates, not role configuration.
        require_once __DIR__ . '/IntranetDiscountSectionAccess.php';
        return IntranetDiscountSectionAccess::actor($configOk, $permission);
    }

    public static function enrollmentId(mixed $raw): int
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,11}$/D', $raw) !== 1
            || (int) $raw > PHP_INT_MAX) {
            throw new RuntimeException('Identificador d inscripcio invalid', 422);
        }
        return (int) $raw;
    }

    public static function decision(mixed $raw): int
    {
        return match ($raw) {
            '1' => 1,
            '0' => 2,
            default => throw new RuntimeException('Decisio de secretaria invalida', 422),
        };
    }

    public static function requestId(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $raw) !== 1) {
            throw new RuntimeException('Identificador de reintent invalid', 422);
        }
        return strtolower($raw);
    }
}

