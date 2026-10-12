<?php
declare(strict_types=1);

/**
 * WWW may use consent-controlled marketing analytics. Transactional PAY never does.
 * Fail closed for unknown hosts or environments, even with an old consent cookie.
 */
final class PayTrackingPolicy
{
    public static function marketingAnalyticsAllowed(): bool
    {
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        $environment = trim((string) getenv('SIF_ENV'));
        $webHosts = [
            'development' => ['web-dev.prisma.cat'],
            'preproduction' => ['web-pre.prisma.cat'],
            'production' => ['www.prisma.cat', 'prisma.cat'],
        ];

        return isset($webHosts[$environment])
            && in_array($host, $webHosts[$environment], true);
    }
}
