<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\TransitionalCronEnvironment;

/** Same read-only admission for PREFLIGHT and RUN, before the first queue claim. */
final class RedsysProductionWriters
{
    public static function requested(array $config): bool
    {
        return ($config['env'] ?? null) === 'production'
            && (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1' || ManualLinkedRuntime::fenceRequested()
                || self::shared());
    }

    private static function shared(): bool
    {
        return getenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED') === '1';
    }

    /** Only the destination may be inherited. Never inherit reader credentials. */
    public static function settings(array $config, string $prefix): array
    {
        if (!in_array($prefix, ['SIF_REDSYS_WEB_WRITER', 'SIF_UC047_WEB_WRITE'], true)) {
            throw new \InvalidArgumentException('Unknown payment writer');
        }
        $dsn = getenv($prefix.'_DSN');
        return [
            'dsn' => $dsn === false ? ($config['legacy_db']['dsn'] ?? '') : $dsn,
            'user' => (string)getenv($prefix.'_USER'),
            'password' => (string)getenv($prefix.'_PASSWORD'),
        ];
    }

    /** No credentials or raw driver messages in the private cron report. */
    public static function checks(array $config): array
    {
        $checks = [
            'projection_fence_requested' => getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED') === '1',
            'projection_fence_qualified' => getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED') === '1',
            'uc047_enabled' => getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1',
            'production_transitional' => false,
        ];
        try {
            TransitionalCronEnvironment::assertTransitional($config);
            $checks['production_transitional'] = TransitionalCronEnvironment::environment($config) === 'production'
                && TransitionalCronEnvironment::runtimeTransitional();
        } catch (\Throwable) {}
        if (self::shared()) {
            unset($checks['projection_fence_requested'], $checks['projection_fence_qualified']);
            $checks['shared_cli_only'] = PHP_SAPI === 'cli';
            // The transversal fence remains ON for the other channels. For
            // this private CLI only, a coherent fence can coexist with the
            // existing SQL-allowlisted shared payment/summary sessions.
            $checks['shared_fence_coherent'] = !ManualLinkedRuntime::fenceRequested()
                || ManualLinkedRuntime::fenceEnabled();
            $checks['shared_mode_exclusive'] = true;
            foreach (['SIF_REDSYS_WEB_WRITER','SIF_UC047_WEB_WRITE'] as $prefix) {
                foreach (['_DSN','_USER','_PASSWORD'] as $suffix) {
                    if ((string)getenv($prefix.$suffix) !== '') $checks['shared_mode_exclusive'] = false;
                }
            }
            $checks['shared_web_account'] = false;
            try {
                require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
                \SifDatabaseCredentialBoundary::assertSafe($config);
                $web = $config['legacy_db'];
                $checks['shared_web_account'] = ($config['legacy_db_profile'] ?? 'reader') === 'reader'
                    && \SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db')
                        === \SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db')
                    && $web['dsn'] === getenv('SIF_LEGACY_DB_DSN')
                    && $web['user'] === getenv('SIF_LEGACY_DB_USER')
                    && $web['password'] === getenv('SIF_LEGACY_DB_PASSWORD');
            } catch (\Throwable) {}
            return $checks;
        }
        $payment = self::settings($config, 'SIF_REDSYS_WEB_WRITER');
        $summary = self::settings($config, 'SIF_UC047_WEB_WRITE');
        foreach (['redsys_writer_config'=>$payment, 'uc047_writer_config'=>$summary] as $key=>$writer) {
            $checks[$key] = false;
            try {
                ConnectionFactory::assertDedicatedWebWriter($config, $writer);
                $checks[$key] = trim($writer['user']) !== '' && trim($writer['user']) === $writer['user'];
            } catch (\Throwable) {}
        }
        $checks['independent_web_writers'] = strcasecmp($payment['user'], $summary['user']) !== 0
            && $payment['password'] !== $summary['password'];
        return $checks;
    }

    /** The dedicated path never falls back to the shared account. */
    public static function open(array $config, \PDO $reader, \PDO $sif, array &$checks): array
    {
        $checks = self::checks($config);
        if (in_array(false, $checks, true) || (!self::shared() && !ManualLinkedRuntime::fenceEnabled())) {
            throw new \RuntimeException('REDSYS_PRODUCTION_WRITERS_NOT_CONFIGURED');
        }
        if ($reader->inTransaction() || $sif->inTransaction() || $reader === $sif) {
            throw new \RuntimeException('REDSYS_WRITER_CONTEXT_INVALID');
        }
        $checks['redsys_writer_session'] = false;
        $payment = self::shared() ? RedsysSharedWebSession::openProjection($config, 'payment')
            : ConnectionFactory::makeRedsysProjectionWriter($config);
        $checks['redsys_writer_session'] = true;
        $checks['uc047_writer_session'] = false;
        $summary = self::shared() ? RedsysSharedWebSession::openProjection($config, 'summary')
            : Uc047LegacyWebWriterConnection::open($config, $reader);
        $checks['uc047_writer_session'] = true;
        foreach (['sif'=>[$sif, ['revision','projection','projection_item','projection_event']],
                  'web'=>[$summary, ['state','history']]] as $role=>[$db,$names]) {
            foreach ($names as $name) {
                $key = 'uc047_'.$role.'_'.$name;
                $checks[$key] = false;
                $q = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                    AND BINARY TABLE_NAME=BINARY ? AND TABLE_TYPE='BASE TABLE' LIMIT 1");
                $checks[$key] = $q && $q->execute(['sif_legacy_summary_'.$name]) && (int)$q->fetchColumn() === 1;
            }
        }
        if (in_array(false, $checks, true)) throw new \RuntimeException('UC047_SCHEMA_INCOMPLETE');
        return [$payment, $summary];
    }
}
