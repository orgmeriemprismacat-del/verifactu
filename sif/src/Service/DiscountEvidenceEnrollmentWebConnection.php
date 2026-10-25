<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Trusted WEB enrollment locking account; never escalate SIF_LEGACY_DB read-only access. */
final class DiscountEvidenceEnrollmentWebConnection
{
    public static function make(): \PDO
    {
        $environment = trim((string) getenv('SIF_ENV'));
        if (!in_array($environment, ['development', 'test', 'preproduction'], true)
            || getenv('SIF_UC116_ENROLLMENT_ENABLED') !== '1') {
            throw new \RuntimeException('UC116_ENROLLMENT_WRITER_DISABLED');
        }
        $dsn = trim((string) getenv('SIF_UC116_WEB_ENROLLMENT_DSN'));
        $user = trim((string) getenv('SIF_UC116_WEB_ENROLLMENT_USER'));
        $secret = (string) getenv('SIF_UC116_WEB_ENROLLMENT_PASSWORD');
        if ($dsn === '' || $user === '' || $secret === ''
            || !str_starts_with($dsn, 'mysql:')
            || !preg_match('/(?:^|;)charset=utf8mb4(?:;|$)/i', $dsn)) {
            throw new \RuntimeException('UC116_ENROLLMENT_WRITER_NOT_CONFIGURED');
        }
        return new \PDO($dsn, $user, $secret, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}