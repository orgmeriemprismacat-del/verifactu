<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-115: pure arithmetic invariant for an authoritative, locked resource.
 *
 * This is NOT a reservation service: it never reads availability, acquires a
 * database lock, chooses which states consume a seat, writes a reservation,
 * expires a hold, or coordinates an enrolment or a Redsys payment. A caller
 * MUST supply an approved limit and occupied quantity from the SAME locked
 * capacity resource and transaction before using this calculation to write.
 */
final class CapacityQuantityGuard
{
    /**
     * @throws \InvalidArgumentException For invalid/untrusted quantities.
     * @throws \DomainException When capacity is exhausted or inconsistent.
     */
    public function assertFits(int $authorizedLimit, int $lockedOccupied, int $requested): void
    {
        if ($authorizedLimit < 0 || $lockedOccupied < 0 || $requested <= 0) {
            throw new \InvalidArgumentException('UC115_INVALID_CAPACITY_QUANTITY');
        }

        if ($lockedOccupied > $authorizedLimit) {
            throw new \DomainException('UC115_CAPACITY_ALREADY_EXCEEDED');
        }

        // Subtraction avoids integer overflow when inputs approach PHP_INT_MAX.
        if ($requested > $authorizedLimit - $lockedOccupied) {
            throw new \DomainException('UC115_CAPACITY_EXHAUSTED');
        }
    }
}
