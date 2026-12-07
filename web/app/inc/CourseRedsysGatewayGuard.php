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
        return match (strtolower(trim($environment))) {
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
     * CURS-only diagnostic: explicitly allow the LIVE gateway from PAY-DEV
     * while Redsys sandbox is unavailable. This can charge REAL money.
     * TEST/PRE never inherit this exception, and the ordinary policy stays
     * sandbox by default. It does not override fiscal/payment safeguards.
     */
    public static function forCourseCheckout(): string
    {
        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        if ($environment !== 'development'
            || getenv('SIF_REDSYS_DIAGNOSTIC_LIVE') !== '1') {
            return self::fromEnvironment();
        }
        // Both the host and every explicitly configured gateway URL must agree.
        // A stale sandbox host or a different payment URL blocks the checkout.
        $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')));
        if (!hash_equals('sis.redsys.es', $expectedHost)) {
            throw new RuntimeException('REDSYS_DIAGNOSTIC_LIVE_HOST_NOT_CONFIRMED');
        }
        foreach (['REDSYS_GATEWAY_URL', 'SIF_REDSYS_PAYMENT_URL'] as $name) {
            $configured = trim((string) getenv($name));
            if ($configured !== '' && !hash_equals(self::LIVE_URL, $configured)) {
                throw new RuntimeException('REDSYS_DIAGNOSTIC_LIVE_URL_MISMATCH');
            }
        }
        return self::LIVE_URL;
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
