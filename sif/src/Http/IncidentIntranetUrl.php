<?php

declare(strict_types=1);

namespace Prisma\Sif\Http;

/**
 * Exact environment-bound intranet destination shared by the UC-008 and UC-010
 * panels. DEV and PRE are separate applications under one HTTPS origin.
 *
 * This class authorizes the configured return path, not the browser session,
 * deployment or an HMAC launch. No redirect to a different environment is
 * inferred from the user-supplied URL.
 */
final class IncidentIntranetUrl
{
    public static function forEnvironment(string $environment, string $baseUrl): string
    {
        [$requiredHost, $requiredPath] = match (strtolower(trim($environment))) {
            'production' => ['intranet.prisma.cat', ''],
            'preproduction' => ['intranet-pre.prisma.cat', '/intranet-pre'],
            'test' => ['intranet-test.prisma.cat', ''],
            'development', 'dev' => ['intranet-pre.prisma.cat', '/intranet-dev'],
            default => [null, null],
        };

        if ($requiredHost === null) {
            throw new \RuntimeException('SIF incident intranet environment is not configured');
        }

        $parts = parse_url(trim($baseUrl));
        $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';
        $allowedPaths = $requiredPath === ''
            ? ['', '/']
            : [$requiredPath, $requiredPath . '/'];
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $requiredHost
            || !in_array($path, $allowedPaths, true)
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \RuntimeException('SIF incident intranet URL does not match the configured environment');
        }

        return 'https://' . $requiredHost . $requiredPath;
    }
}
