<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;

/** Additional environment fence for promoted private cron entrypoints. */
final class TransitionalCronEnvironment
{
    private const SCHEMAS = [
        'development' => ['sif_dev', 'web_dev'],
        'preproduction' => ['sif_pre', 'web_pre'],
        'production' => ['factures', null],
    ];

    public static function environment(array $config): string
    {
        $env = $config['env'] ?? null;
        if (!is_string($env) || !isset(self::SCHEMAS[$env]) || getenv('SIF_ENV') !== $env) {
            throw new \RuntimeException('CRON_ENVIRONMENT_MISMATCH');
        }
        return $env;
    }

    /** New non-DEV execution is restricted to the explicitly selected transitional mode. */
    public static function assertTransitional(array $config): void
    {
        if (getenv('SIF_AEAT_ENABLED') !== '0' || getenv('SIF_FISCAL_QR_ENABLED') !== '0'
            || ($config['aeat']['send_enabled'] ?? null) !== false
            || ($config['documents']['fiscal_qr_enabled'] ?? null) !== false) {
            throw new \RuntimeException('CRON_TRANSITIONAL_FLAGS_REQUIRED');
        }
    }

    /** Read-only identity probe, before worker setup, claim or network transport. */
    public static function assertDatabases(array $config, bool $withWeb = false): void
    {
        self::environment($config);
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        $sif = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'db');
        self::assertSchema(ConnectionFactory::make($config), $sif);
        if ($withWeb) {
            $web = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'legacy_db');
            self::assertSchema(ConnectionFactory::makeLegacy($config), $web);
        }
    }

    /** Separate narrow path for the approved private cron readers only. */
    public static function assertCronDatabases(array $config, bool $withWeb = false): void
    {
        self::assertDatabases($config);
        if ($withWeb) {
            $web = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'legacy_db');
            self::assertSchema(ConnectionFactory::makeCronWebReader($config), $web);
        }
    }

    /** Separate opt-ins; no generic production SMTP authorization widens a scope. */
    private const MAIL_FLAGS = [
        'MANUAL' => 'SIF_CRON_MANUAL_MAIL',
        'RECEIPT' => 'SIF_CRON_PACK_GROUP_MAIL',
        'LEGACY_COURSE' => 'SIF_CRON_LEGACY_COURSE_MAIL',
        'DENIED' => 'SIF_CRON_DENIED_MAIL',
        'DISCOUNT' => 'SIF_CRON_DISCOUNT_MAIL',
        'USOC' => 'SIF_CRON_USOC_MAIL',
        'NOVICE' => 'SIF_CRON_NOVICE_MAIL',
    ];

    public static function runtimeTransitional(): bool
    {
        return getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0';
    }

    public static function productionMailReady(string $scope, bool $send = true): bool
    {
        return self::productionMailBlockReason($scope, $send) === null;
    }

    /** Explain exactly the existing PROD gate without widening its authorization. */
    public static function productionMailBlockReason(string $scope, bool $send = true): ?string
    {
        $prefix = self::MAIL_FLAGS[$scope] ?? null;
        if ($prefix === null || getenv('SIF_ENV') !== 'production') return 'MAIL_PROD_ENVIRONMENT_MISMATCH';
        if (!self::runtimeTransitional()) return 'MAIL_PROD_TRANSITIONAL_REQUIRED';
        if (getenv($prefix . '_PROD_ENABLED') !== '1') return 'MAIL_PROD_SCOPE_DISABLED';
        if (getenv($prefix . '_PROD_LEGACY_DRAIN_CONFIRMED') !== '1') return 'MAIL_PROD_LEGACY_DRAIN_REQUIRED';
        if (getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') return 'MAIL_PROD_RECIPIENT_POLICY_DISABLED';
        if ($send && getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return 'MAIL_PROD_GLOBAL_SMTP_DISABLED';
        return null;
    }

    /** Exact non-secret blocker for the manual cron; same gate as mailReady. */
    public static function manualMailBlockReason(): ?string
    {
        $env = getenv('SIF_ENV');
        if (!in_array($env, ['development', 'preproduction', 'production'], true))
            return 'MANUAL_SMTP_ENVIRONMENT_MISMATCH';
        if ($env === 'development') {
            // DEV bootstrap derives the global SMTP flag from the QA address.
            // Report the recipient failure first, not an unexplained disabled flag.
            if (!CourseLegacyNoticePolicy::smtpRecipientPolicyReady())
                return 'MANUAL_SMTP_QA_NOT_READY';
            if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1')
                return 'MANUAL_SMTP_GLOBAL_DISABLED';
            return getenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED') === '1'
                ? null : 'MANUAL_SMTP_DEV_DISABLED';
        }
        if (!self::runtimeTransitional()) return 'MANUAL_SMTP_TRANSITIONAL_REQUIRED';
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return 'MANUAL_SMTP_GLOBAL_DISABLED';
        if (getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') return 'MANUAL_SMTP_RECIPIENT_POLICY_DISABLED';
        if ($env === 'preproduction')
            return getenv('SIF_CRON_MANUAL_MAIL_PRE_ENABLED') === '1' ? null : 'MANUAL_SMTP_PRE_DISABLED';
        if (getenv('SIF_CRON_MANUAL_MAIL_PROD_ENABLED') !== '1') return 'MANUAL_SMTP_PROD_DISABLED';
        if (getenv('SIF_CRON_MANUAL_MAIL_PROD_LEGACY_DRAIN_CONFIRMED') !== '1') return 'MANUAL_SMTP_PROD_DRAIN_REQUIRED';
        return null;
    }

    public static function mailReady(string $scope): bool
    {
        if (!isset(self::MAIL_FLAGS[$scope])) return false;
        if ($scope === 'MANUAL') return self::manualMailBlockReason() === null;
        $env = getenv('SIF_ENV');
        if ($env === 'production') return self::productionMailReady($scope);
        if (!in_array($env, ['development', 'preproduction'], true)
            || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || !CourseLegacyNoticePolicy::smtpRecipientPolicyReady()) return false;
        return true;
    }

    public static function expectedSchema(string $kind): string
    {
        $env = getenv('SIF_ENV');
        if (!isset(self::SCHEMAS[$env]) || !in_array($kind, ['sif','web'], true)) {
            throw new \RuntimeException('CRON_ENVIRONMENT_MISMATCH');
        }
        return TransitionalBusinessRuntime::schema($kind);
    }

    public static function assertConnectedSif(\PDO $sif): void
    {
        self::assertSchema($sif, self::expectedSchema('sif'));
    }

    public static function assertConnectedDatabases(\PDO $sif, \PDO $web): void
    {
        self::assertConnectedSif($sif);
        self::assertSchema($web, self::expectedSchema('web'));
    }

    private static function assertSchema(\PDO $db, string $expected): void
    {
        $stmt = $db->query('SELECT DATABASE()');
        if (!$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== $expected) {
            throw new \RuntimeException('CRON_DATABASE_MISMATCH');
        }
    }
}
