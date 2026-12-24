<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit TEST/DEV/PRE opt-in. PRE uses only its own physical database.
 * No environment is automatically enabled; production remains excluded.
 */
final class SharedReceiptRuntimePolicy
{
    public function assertDevelopmentDatabase(\PDO $db): void
    {
        $name = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!self::matchesDatabase($name)) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Shared PACK/GRUP settlement database does not match its isolated environment'
            );
        }
    }

    public static function matchesDatabase(string $name, string $prefix = 'sif'): bool
    {
        if (!in_array($prefix, ['sif', 'web', 'intra'], true)) {
            throw new \InvalidArgumentException('Unknown database channel');
        }
        if (getenv('SIF_ENV')==='production') return ManualLinkedRuntime::active() && $name===ManualLinkedRuntime::schema($prefix==='intra'?'intranet':$prefix);
        if (strtolower(trim((string) getenv('SIF_ENV'))) === 'preproduction') {
            return $name === $prefix . '_pre';
        }
        return preg_match('/^' . $prefix . '_(?:dev|test)(?:_[a-z0-9_]+)?$/D', $name) === 1;
    }

    public function enabled(): bool
    {
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        return (in_array($environment, ['TEST', 'TESTING', 'DEV', 'DEVELOPMENT', 'PREPRODUCTION'], true)||($environment==='PRODUCTION'&&ManualLinkedRuntime::active(null,true)))
            && (string) (getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') ?: '') === '1';
    }
}
