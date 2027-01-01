<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Non-public recovery, pinned to DEV or qualified transitional PROD. Never impersonate the SIF panel. */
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

    public static function environment(): string
    {
        $env = getenv('SIF_ENV');
        if (!in_array($env, ['development','production'], true)) {
            throw new \RuntimeException('RECOVERY_ENVIRONMENT_MISMATCH');
        }
        if ($env === 'production' && !TransitionalCronEnvironment::runtimeTransitional()) {
            throw new \RuntimeException('RECOVERY_TRANSITIONAL_REQUIRED');
        }
        return $env;
    }

    public static function assertConfig(array $config): string
    {
        $env = self::environment();
        if (($config['env'] ?? null) !== $env) throw new \RuntimeException('RECOVERY_ENVIRONMENT_MISMATCH');
        if ($env === 'production') TransitionalCronEnvironment::assertTransitional($config);
        return $env;
    }

    public static function sourceEnabled(string $source): bool
    {
        self::owner($source);
        if (self::environment() === 'development') return true;
        if (!ManualLinkedRuntime::fenceEnabled()) return false;
        return match ($source) {
            'CURS','USOC_ALUMNE' => PaymentAccessOtpService::courseProductionEnabled(),
            'PACK','GRUP' => GroupedPaymentAccessOtpService::productionSource($source),
            'REGAL' => SignedDeniedGiftIntentRetirement::enabled(),
        };
    }

    public static function assertProof(ExpiredRedsysRecoveryProof $proof): void
    {
        $proof->assertEnvironment(self::environment());
        if (!self::sourceEnabled($proof->sourceType())) {
            throw \Prisma\Sif\Exception\SifException::forbidden('Recovery source not qualified');
        }
    }

    public static function assertCli(\PDO $db, string $actor, bool $apply): void
    {
        if (PHP_SAPI !== 'cli' || ($apply && self::mode() !== 'APPLY') || $actor !== self::actor()) {
            throw new \RuntimeException('RECOVERY_CLI_NOT_AUTHORIZED');
        }
        $env = self::environment();
        if ($apply && $env === 'production' && !ManualLinkedRuntime::fenceEnabled()) {
            throw new \RuntimeException('RECOVERY_PRODUCTION_FENCE_REQUIRED');
        }
        $stmt = $db->query('SELECT DATABASE()');
        if (!$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== ($env === 'production' ? 'factures' : 'sif_dev')) throw new \RuntimeException('RECOVERY_SCHEMA_MISMATCH');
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
