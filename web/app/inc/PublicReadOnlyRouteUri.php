<?php
declare(strict_types=1);

/**
 * Extract a safe, origin-form public WEB route from REQUEST_URI.
 *
 * The public staged pages are read-only. Only explicit harmless UTM parameters
 * are ignored for route matching; sensitive/unknown query keys remain denied,
 * including old payment tokens. No URL-decoding, redirect or token promotion.
 */
final class PublicReadOnlyRouteUri
{
    /** Public reads: production is live; DEV/PRE retain their exact host and preview flag. */
    public static function audience(string $environment, string $host, string $previewFlag): ?string
    {
        $host = strtolower($host);
        if ($environment === 'production' && in_array($host, ['www.prisma.cat', 'prisma.cat'], true)) {
            return 'production';
        }
        if ($previewFlag === '1' && (
            ($environment === 'development' && $host === 'web-dev.prisma.cat')
            || ($environment === 'preproduction' && $host === 'web-pre.prisma.cat')
        )) {
            return 'preview';
        }
        return null;
    }

    /** This does not authorize POST, mail, payment, checkout or data migration. */
    public static function configuredAudience(string $flag): ?string
    {
        return self::audience((string) getenv('SIF_ENV'),
            (string) ($_SERVER['HTTP_HOST'] ?? ''), (string) getenv($flag));
    }

    public static function path(string $requestUri): ?string
    {
        if ($requestUri === '' || strlen($requestUri) > 1024 || $requestUri[0] !== '/'
            || str_contains($requestUri, '#')) {
            return null;
        }
        $parts = explode('?', $requestUri, 2);
        $path = $parts[0];
        if ($path === '' || str_starts_with($path, '//') || strlen($path) > 250
            || preg_match('/[%\\\\\x00-\x20\x7f]/', $path) === 1) {
            return null;
        }
        if (count($parts) === 1) {
            return $path;
        }
        $query = $parts[1];
        if ($query === '' || strlen($query) > 512) {
            return null;
        }
        $params = explode('&', $query);
        if (count($params) > 5) {
            return null;
        }
        $seen = [];
        foreach ($params as $item) {
            if (!preg_match('/^(utm_(?:source|medium|campaign|term|content))=([A-Za-z0-9._~-]{1,64})$/D', $item, $match)
                || isset($seen[$match[1]])) {
                return null;
            }
            $seen[$match[1]] = true;
        }
        return $path;
    }
}
