<?php
declare(strict_types=1);

/**
 * Single WEB/PAY redirect gateway policy for CURS, PACK/GRUP, REGAL and TALLER.
 * The SIF remains authoritative for intents, amounts, DS_ORDER, fiscal state
 * and signed callbacks; this class only selects the external Redsys endpoint.
 *
 * Official URLs (retain both in source for future activation):
 *   // PRODUCCIÓ: https://sis.redsys.es/sis/realizarPago
 *   // PROVES:    https://sis-t.redsys.es:25443/sis/realizarPago
 *
 * No URL selected by the browser is ever accepted.
 */
final class CourseRedsysGatewayGuard
{
    public const TEST_URL = 'https://sis-t.redsys.es:25443/sis/realizarPago';
    public const LIVE_URL = 'https://sis.redsys.es/sis/realizarPago';

    public static function expected(string $environment): string
    {
        $environment = strtolower(trim($environment));
        // Temporary break-glass only on PAY-DEV. The flag alone cannot send
        // a live charge: host and explicit destination must also match.
        if ($environment === 'development' && getenv('SIF_REDSYS_DIAGNOSTIC_LIVE') === '1') {
            $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
            if ($host !== 'pay-dev.prisma.cat'
                || trim((string) getenv('REDSYS_GATEWAY_URL')) !== self::LIVE_URL
                || strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST'))) !== 'sis.redsys.es') {
                throw new RuntimeException('REDSYS_DIAGNOSTIC_LIVE_DEV_CONFIG_INVALID');
            }
            return self::LIVE_URL;
        }
        return match ($environment) {
            'development', 'test', 'preproduction' => self::TEST_URL,
            'production' => self::LIVE_URL,
            default => throw new RuntimeException('REDSYS_ENVIRONMENT_NOT_CONFIGURED'),
        };
    }

    public static function assertTrusted(string $url, string $environment, string $expectedHost = ''): string
    {
        $allowed = self::expected($environment);
        if (!hash_equals($allowed, $url)) {
            throw new RuntimeException('REDSYS_ENVIRONMENT_GATEWAY_MISMATCH');
        }
        $expectedHost = strtolower(trim($expectedHost));
        $actualHost = (string) parse_url($allowed, PHP_URL_HOST);
        if ($expectedHost !== '' && !hash_equals($actualHost, $expectedHost)) {
            throw new RuntimeException('REDSYS_EXPECTED_HOST_MISMATCH');
        }
        return $allowed;
    }

    /**
     * Use on the WEB server, after SIF authorized intent creation.
     * Either legacy configuration variable is checked when provided; if both
     * exist they must agree. No stale real payment URL may survive in DEV.
     */
    public static function fromEnvironment(): string
    {
        $environment = (string) getenv('SIF_ENV');
        $allowed = self::expected($environment);
        foreach (['REDSYS_GATEWAY_URL', 'SIF_REDSYS_PAYMENT_URL'] as $key) {
            $configured = trim((string) getenv($key));
            if ($configured !== '') {
                self::assertTrusted($configured, $environment);
            }
        }
        $expectedHost = trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST'));
        return self::assertTrusted($allowed, $environment, $expectedHost);
    }
}
