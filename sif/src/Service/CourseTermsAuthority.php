<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Trusted read/lock adapter only. No commit, release, side effects or browser evidence. */
interface CourseTermsAuthority
{
    /**
     * Require actor WRITE, individual ownership, active PAY/OTP scope, exclusion of stale
     * checkout snapshots, no competing intent, discount or fiscal conflicts, and complete
     * #1986 attribution and #2178 reservations. Validate exact proposed terms including
     * tariff acknowledgement and safe public agreement against the signed preview.
     * Refuse missing evidence. Return authoritative integer confirmed_cents, tariff_cents,
     * approved=true and, for mail only, recipient and agreement.
     */
    public function verifyLocked(\PDO $sif, \PDO $web, string $actor, array $context, array $row, array $command): array;
}
