<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

/**
 * Narrow bridge between PAY's SIF-prefixed private INI and the existing WEB
 * checkout's WEB_DB_* configuration. It does not reuse the SIF fiscal or
 * SIF legacy-reader credentials, and is never loaded by the WEB host.
 */
final class PayCheckoutWebDatabaseEnvironment
{
    private const KEYS = ['HOST', 'NAME', 'USER', 'PASSWORD', 'PORT'];
    private const REQUIRED = ['HOST', 'NAME', 'USER', 'PASSWORD'];

    public static function apply(): void
    {
        $aliases = [];
        foreach (self::KEYS as $key) {
            $value = getenv('SIF_PAY_WEB_DB_' . $key);
            if ($value !== false) {
                $aliases[$key] = $value;
            }
        }
        if ($aliases === []) {
            // Existing externally provisioned WEB_DB_* variables are also
            // subject to the same commercial identity when both are configured.
            $externalName = getenv('WEB_DB_NAME');
            if ($externalName !== false) self::assertCommercialTarget(trim($externalName));
            return;
        }

        foreach (self::REQUIRED as $key) {
            if (!isset($aliases[$key]) || $aliases[$key] === ''
                || ($key !== 'PASSWORD' && trim($aliases[$key]) === '')) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_INCOMPLETE');
            }
        }
        foreach ($aliases as $key => $value) {
            if (str_contains($value, "\0") || str_contains($value, "\r") || str_contains($value, "\n")) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_INVALID');
            }
        }
        if (isset($aliases['PORT']) && (!ctype_digit($aliases['PORT'])
            || (int) $aliases['PORT'] < 1 || (int) $aliases['PORT'] > 65535)) {
            throw new \RuntimeException('PAY_WEB_DB_RUNTIME_INVALID');
        }

        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        $expected = [
            'development' => ['web_dev'],
            'preproduction' => ['web_pre'],
            'production' => ['gestio', 'web'],
        ];
        $allowed = isset($expected[$environment])
            && in_array(trim($aliases['NAME']), $expected[$environment], true);
        if ($environment === 'test') {
            $allowed = preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $aliases['NAME']) === 1
                && in_array(trim($aliases['HOST']), ['localhost', '127.0.0.1', '::1'], true);
        }
        if (!$allowed) {
            throw new \RuntimeException('PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH');
        }

        self::assertCommercialTarget(trim($aliases['NAME']));
        if ($environment === 'production') {
            if (str_starts_with(strtolower(trim($aliases['HOST'])), 'p:')) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_INVALID');
            }
            // Optional port belongs to the selected alias bundle; omission is
            // the standard MySQL port, never a field borrowed from WEB_DB_*.
            $aliases['PORT'] ??= '3306';
        }

        // Do not silently combine credentials from two conflicting sources.
        foreach ($aliases as $key => $value) {
            $existing = getenv('WEB_DB_' . $key);
            if ($existing !== false && $existing !== '' && !hash_equals($existing, $value)) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_CONFLICT');
            }
        }
        foreach ($aliases as $key => $value) {
            if (!putenv('WEB_DB_' . $key . '=' . $value)) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_INVALID');
            }
            if ($environment === 'production' && getenv('WEB_DB_' . $key) !== $value) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_CONFLICT');
            }
        }
    }

    private static function assertCommercialTarget(string $name): void
    {
        if (getenv('SIF_ENV') === 'production' && getenv('SIF_LEGACY_DB_DSN') !== false) {
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            if ($name !== \SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db')) {
                throw new \RuntimeException('PAY_WEB_DB_RUNTIME_CONFLICT');
            }
        }
    }
}
