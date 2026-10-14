<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * MySQL session advisory lock shared by Redsys callback ingress and worker.
 * The same DS_ORDER cannot be journaled concurrently with fiscal processing.
 * Locks are connection scoped and survive independent journal commits.
 */
final class RedsysOrderCriticalSection
{
    public static function acquire(\PDO $db, string $order, int $timeout = 10): string
    {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new \RuntimeException('REDSYS_ORDER_LOCK_INVALID_ID');
        }
        $name = 'sif:redsys:order:' . substr(hash('sha256', $order), 0, 40);
        $stmt = $db->prepare('SELECT GET_LOCK(?, ?)');
        $stmt->execute([$name, $timeout]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new \RuntimeException('REDSYS_ORDER_LOCK_UNAVAILABLE');
        }
        return $name;
    }

    public static function release(\PDO $db, string $name): void
    {
        $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->execute([$name]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new \RuntimeException('REDSYS_ORDER_LOCK_RELEASE_FAILED');
        }
    }
}
