<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Exception\SifException;

/** Initial single-operator gate. Never accept an actor from browser input. */
final class PrivatePaymentRecoveryAccess
{
    public static function allows(array $actor, ?int $now = null): bool
    {
        $owner = trim((string) getenv('SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID'));
        $id = $actor['actor_id'] ?? null;
        $authenticated = $actor['authenticated_at'] ?? null;
        $now ??= time();
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_PAYMENT_RECOVERY_ENABLED') === '1'
            && $owner !== '' && is_string($id) && hash_equals($owner, $id)
            && ($actor['source_channel'] ?? null) === 'SIF_PANEL'
            && is_int($authenticated) && $authenticated <= $now
            && $authenticated >= $now - 1800;
    }

    public static function assertAllowed(array $actor): void
    {
        if (!self::allows($actor)) throw SifException::forbidden('Private payment recovery unavailable');
    }
}
