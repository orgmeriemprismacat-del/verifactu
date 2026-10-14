<?php
declare(strict_types=1);

/**
 * UC-014: choose the exact Redsys hosted-payment endpoint for each
 * environment, including the official sandbox :25443 port.
 * Never send development data to live and never send production data to test.
 */
final class CourseRedsysGatewayGuard
{
    public static function assertTrusted(string $url, string $environment, string $expectedHost = ''): string
    {
        $sandbox = 'https://sis-t.redsys.es:25443/sis/realizarPago';
        $live = 'https://sis.redsys.es/sis/realizarPago';

        $allowed = match ($environment) {
            'development', 'test', 'preproduction' => $sandbox,
            'production' => $live,
            default => throw new RuntimeException('REDSYS_ENVIRONMENT_NOT_CONFIGURED'),
        };
        // Exact string match blocks username/password, redirects, query,
        // fragments, alternate ports, path confusion and homologous domains.
        if (!hash_equals($allowed, $url)) {
            throw new RuntimeException('REDSYS_ENVIRONMENT_GATEWAY_MISMATCH');
        }
        $expectedHost = strtolower(trim($expectedHost));
        $actualHost = (string) parse_url($allowed, PHP_URL_HOST);
        if ($expectedHost !== '' && !hash_equals($actualHost, $expectedHost)) {
            throw new RuntimeException('REDSYS_EXPECTED_HOST_MISMATCH');
        }
        return $url;
    }
}
