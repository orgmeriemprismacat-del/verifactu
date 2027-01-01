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

    /** Explicit UC047 OFF is supported only by the already authorized
     * shared PROD cron, with the qualified cross-channel fence still ON. */
    public static function legacySummaryRequested(): bool
    {
        return getenv('SIF_ENV') === 'production' && self::shared()
            && getenv('SIF_UC047_WEB_WRITE_ENABLED') === '0'
            && ManualLinkedRuntime::fenceEnabled()
            && TransitionalCronEnvironment::runtimeTransitional();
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
            if (self::legacySummaryRequested()) {
                // Optional feature OFF, not a failed writer check.
                unset($checks['uc047_enabled']);
                $checks['shared_legacy_summary_mode'] = true;
            }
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

    // Exact schema contract from the original UC047 migrations. These are
    // operational journals, not historical fiscal records to be copied from DEV.
    private const SCHEMA = [
        'sif' => [
            'revision' => ['UUID_FACTURA','VERSION_NO','SNAPSHOT_HASH','LAST_CHECKED_AT'],
            'projection' => ['PROJECTION_KEY','UUID_FACTURA','UUID_PAYMENT','PAYLOAD_JSON','STATUS','ATTEMPTS','LAST_ERROR_CODE','CREATED_AT','UPDATED_AT','SUPERSEDED_BY'],
            'projection_item' => ['PROJECTION_KEY','SOURCE_TYPE','SOURCE_ID','RESULT','LAST_ERROR_CODE','UPDATED_AT'],
            'projection_event' => ['ID','PROJECTION_KEY','ACTION','ACTOR_ID','REASON_CODE','OUTCOMES_JSON','CREATED_AT'],
        ],
        'web' => [
            'state' => ['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY','UPDATED_AT'],
            'history' => ['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY','RECORDED_AT'],
        ],
    ];

    /** Read-only metadata; populate every fixed check even if the driver fails. */
    public static function schemaChecks(\PDO $db, string $role, array &$checks): void
    {
        if (!isset(self::SCHEMA[$role])) throw new \InvalidArgumentException('Unknown UC047 schema role');
        foreach (self::SCHEMA[$role] as $name => $columns) {
            $key = 'uc047_'.$role.'_'.$name;
            $checks[$key] = false;
            $checks[$key.'_columns'] = false;
        }
        foreach (self::SCHEMA[$role] as $name => $columns) {
            $key = 'uc047_'.$role.'_'.$name;
            $table = 'sif_legacy_summary_'.$name;
            $q = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND BINARY TABLE_NAME=BINARY ? AND TABLE_TYPE='BASE TABLE' LIMIT 1");
            $checks[$key] = $q && $q->execute([$table]) && (int)$q->fetchColumn() === 1;
            if ($q) $q->closeCursor();
            if (!$checks[$key]) continue;
            $q = $db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ?");
            if (!$q || !$q->execute([$table])) continue;
            $actual = array_map('strtoupper', $q->fetchAll(\PDO::FETCH_COLUMN));
            $q->closeCursor();
            $checks[$key.'_columns'] = array_diff($columns, $actual) === [];
        }
    }

    /** Fixed safe fields only; never output a SQL exception or arbitrary key. */
    public static function diagnosticKeys(): array
    {
        $keys = ['redsys_writer_session','uc047_writer_session','legacy_summary_writer_session'];
        foreach (self::SCHEMA as $role => $tables) {
            foreach ($tables as $name => $columns) {
                $key = 'uc047_'.$role.'_'.$name;
                $keys[] = $key;
                $keys[] = $key.'_columns';
            }
        }
        return $keys;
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
        $legacySummary = self::legacySummaryRequested();
        // UC047 ON retains the full admission. In explicit OFF mode the
        // commercial projection does not reference any UC047 journal table.
        if (!$legacySummary) {
            self::schemaChecks($sif, 'sif', $checks);
            if (self::shared()) self::schemaChecks($reader, 'web', $checks);
            if (in_array(false, $checks, true)) throw new \RuntimeException('UC047_SCHEMA_INCOMPLETE');
        }

        $checks['redsys_writer_session'] = false;
        $payment = self::shared() ? RedsysSharedWebSession::openProjection($config, 'payment')
            : ConnectionFactory::makeRedsysProjectionWriter($config);
        $checks['redsys_writer_session'] = true;
        if ($legacySummary) {
            $checks['legacy_summary_writer_session'] = false;
            $summary = RedsysSharedWebSession::openProjection($config, 'legacy_summary');
            $checks['legacy_summary_writer_session'] = true;
            return [$payment, $summary];
        }
        $checks['uc047_writer_session'] = false;
        $summary = self::shared() ? RedsysSharedWebSession::openProjection($config, 'summary')
            : Uc047LegacyWebWriterConnection::open($config, $reader);
        $checks['uc047_writer_session'] = true;
        // The dedicated reader may not have visibility of the writer tables.
        // Verify them on the actual writer, as before, without issuing DML.
        self::schemaChecks($summary, 'web', $checks);
        if (in_array(false, $checks, true)) throw new \RuntimeException('UC047_SCHEMA_INCOMPLETE');
        return [$payment, $summary];
    }
}
