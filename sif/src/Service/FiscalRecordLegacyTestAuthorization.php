<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit test-only capability for invoking old fiscal record mutators.
 * Obtain only after verifying TEST environment and localhost sif_test* DSN.
 *
 * This is never needed by the UC-074-approved production path.
 */
final class FiscalRecordLegacyTestAuthorization
{
    private function __construct()
    {
    }

    /**
     * Defense in depth: a TEST capability must not be re-used with a PDO
     * connection to any other database. No write occurs before this SELECT.
     */
    public function assertConnection(\PDO $db): void
    {
        if (strtolower(trim((string) getenv('SIF_ENV'))) !== 'test') {
            throw \Prisma\Sif\Exception\SifException::forbidden(
                'Legacy fiscal record connection is not running in TEST'
            );
        }
        $actual = $db->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($actual)
            || preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $actual) !== 1
        ) {
            throw \Prisma\Sif\Exception\SifException::forbidden(
                'Legacy fiscal record connection is not an isolated sif_test database'
            );
        }
    }

    public static function forIsolatedTest(string $environment, string $dsn): self
    {
        // Do not trust a caller-supplied 'test' label from code running in
        // another process environment (especially production).
        if (strtolower(trim((string) getenv('SIF_ENV'))) !== 'test') {
            throw \Prisma\Sif\Exception\SifException::forbidden(
                'Legacy fiscal records require the actual SIF_ENV=test runtime'
            );
        }
        (new FiscalRecordLegacyCliWriteGate())->assertAllowed(
            $environment, '1', $dsn
        );
        return new self();
    }
}
