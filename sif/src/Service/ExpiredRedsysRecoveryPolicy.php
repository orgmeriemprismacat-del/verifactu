<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Non-public autonomous recovery is DEV-only. Never impersonate the SIF panel. */
final class ExpiredRedsysRecoveryPolicy
{
    public static function mode(): string
    {
        $mode = getenv('SIF_REDSYS_EXPIRED_RECOVERY_MODE');
        return $mode === false || $mode === '' ? 'PREFLIGHT' : (in_array($mode, ['PREFLIGHT','APPLY'], true) ? $mode : throw new \RuntimeException('RECOVERY_MODE_INVALID'));
    }

    public static function actor(): string
    {
        $actor = (string) getenv('SIF_RECONCILIATION_ACTOR');
        if ($actor === '' || $actor !== trim($actor) || strlen($actor)>80 || preg_match('/[\x00-\x1f\x7f]/', $actor)) {
            throw new \RuntimeException('RECOVERY_ACTOR_UNAVAILABLE');
        }
        return 'AUTO_EXPIRED:'.$actor;
    }

    public static function assertCli(\PDO $db, string $actor, bool $apply): void
    {
        if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'development' || ($apply && self::mode() !== 'APPLY') || $actor !== self::actor()) {
            throw new \RuntimeException('RECOVERY_CLI_NOT_AUTHORIZED');
        }
        $stmt = $db->query('SELECT DATABASE()');
        if (!$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== 'sif_dev') throw new \RuntimeException('RECOVERY_SCHEMA_MISMATCH');
    }

    public static function owner(string $source): string
    {
        return match ($source) {
            'CURS','USOC_ALUMNE' => VerifiedCourseIntentRetirementService::class,
            'PACK','GRUP' => VerifiedSharedIntentRetirementService::class,
            'REGAL' => SignedDeniedGiftIntentRetirement::class,
            default => throw new \RuntimeException('RECOVERY_SOURCE_UNSUPPORTED'),
        };
    }
}
