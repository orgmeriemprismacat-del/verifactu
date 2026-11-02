<?php

/** Project helper for the WEB/PAY boundary; shared by pages, emails and Redsys. */
final class PrismaPayUrls
{
    public static function base(): string
    {
        $environment = trim((string) getenv('SIF_ENV'));
        $hosts = [
            'development' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        ];
        if (!isset($hosts[$environment])) {
            throw new RuntimeException('PAY_URL_ENVIRONMENT_NOT_CONFIGURED');
        }
        return 'https://' . $hosts[$environment];
    }

    public static function url(string $path): string
    {
        self::assertPath($path);
        return self::base() . $path;
    }

    /** Public pages/assets remain on WEB in the same environment as PAY. */
    public static function webBase(): string
    {
        $hosts = [
            'development' => 'web-dev.prisma.cat',
            'preproduction' => 'web-pre.prisma.cat',
            'production' => 'www.prisma.cat',
        ];
        $environment = trim((string) getenv('SIF_ENV'));
        if (!isset($hosts[$environment])) {
            // No independent WEB TEST environment has been agreed.
            throw new RuntimeException('WEB_URL_ENVIRONMENT_NOT_CONFIGURED');
        }
        return 'https://' . $hosts[$environment];
    }

    public static function webUrl(string $path): string
    {
        self::assertPath($path);
        return self::webBase() . $path;
    }

    private static function assertPath(string $path): void
    {
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')
            || str_contains($path, '\\') || preg_match('/[\x00-\x20]/', $path)
        ) {
            throw new InvalidArgumentException('INVALID_PAY_URL_PATH');
        }
    }

    /**
     * Redsys must send signed server-to-server notifications to the single
     * current PAY ingestion route. A legitimate PAY host is not enough:
     * legacy custody routes and arbitrary PAY paths cannot settle SIF.
     */
    public static function assertSignedRedsysCallbackUrl(string $url): string
    {
        self::assertPayUrl($url);
        if (!hash_equals(self::url('/api/redsys/callback.php'), $url)) {
            throw new RuntimeException('REDSYS_SIGNED_CALLBACK_PATH_INVALID');
        }
        return $url;
    }

    /** Never send Redsys to www, another environment, credentials or a fragment. */
    public static function assertPayUrl(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== parse_url(self::base(), PHP_URL_HOST)
            || isset($parts['port'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)
        ) {
            throw new RuntimeException('REDSYS_URL_MUST_USE_CONFIGURED_PAY_ORIGIN');
        }
        return $url;
    }
}
