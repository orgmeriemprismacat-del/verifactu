<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Provisioned by the shared DEV channel owner, not by FAC044 or an operator.
 * A local FLOW/WEB row lock alone is NOT an all-channel lease.
 * Implementations must exclude every writer, including legacy writers, and
 * guarantee exclusion across the two commits until the lease is released.
 * A lease must not expire or be automatically released by the SIF/WEB
 * transaction or the projector's own CURS lock cleanup.
 */
interface PendingRefundRuntimeFence
{
    /** Open a fresh, strict, non-persistent web_dev session. Only recovery
     * needs permission to update inscripcions.PAGAMENT. Never open a transaction. */
    public function openWeb(bool $projectionWriter): PDO;

    /** Acquire the exact baseline rows (registration) or PREPARE manifest
     * (recovery). Must never grant on an unknown channel or on partial coverage. */
    public function acquire(PDO $sif,PDO $web,array $scope): bool;

    /** Verify the SAME continuous lease, never reacquire it. Recovery calls
     * this with both transactions open, then after WEB COMMIT, then after
     * SIF ACK COMMIT, before the projector releases its own locks. The check
     * must be read-only and preserve the original sessions and transaction state. */
    public function held(PDO $sif,PDO $web,array $scope): bool;

    /** Release only this invocation's lease, including an uncertain/failed
     * acquisition attempt. Called after both transactions have ended.
     * Return false for uncertain cleanup. Must never release a borrowed lease.
     * On transaction/session uncertainty the owning connections are discarded;
     * the provider must retain exclusion until safe cleanup, not grant it early. */
    public function release(PDO $sif,PDO $web): bool;
}
