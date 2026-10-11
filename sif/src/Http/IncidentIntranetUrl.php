<?php

declare(strict_types=1);

namespace Prisma\Sif\Http;

/**
 * Resolves the sole permitted intranet origin for the UC-008 incident panel.
 *
 * Neither an unknown environment nor a supplied cross-environment URL may
 * silently redirect an operator from preproduction to production.
 */
final class IncidentIntranetUrl
{
    public static function forEnvironment(string $environment, string $baseUrl): string
    {
        $requiredHost = match (strtolower(trim($environment))) {
            'production' => 'intranet.prisma.cat',
            'preproduction' => 'intranet-pre.prisma.cat',
            'test' => 'intranet-test.prisma.cat',
            'development', 'dev' => 'intranet-dev.prisma.cat',
            default => null,
        };

        if ($requiredHost === null) {
            throw new \RuntimeException('SIF incident intranet environment is not configured');
        }

        $url = rtrim(trim($baseUrl), '/');
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $requiredHost
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \RuntimeException('SIF incident intranet URL does not match the configured environment');
        }

        return 'https://' . $requiredHost;
    }
}
