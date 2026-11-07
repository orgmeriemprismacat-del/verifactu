<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

/**
 * Finite candidate reconciliation of an already-complete canonical migration.
 * This guard never writes SQL. Adoption is pending a separate project decision.
 * The immutable identity physical/functional guard remains authoritative.
 */
final class HistoricalInvoiceIdentityReconciliationGuard
{
    public const DECISION = 'DEC-MIGRACIO-UC011-IDENTITAT-RECONCILIACIO-FINITA-2026-11-07-01';
    public const CONFIRMATION = 'REGISTER_VERIFIED_COMPLETE_UC011_IDENTITY_ONLY';
    private const LEDGER59 = '82582447a23277af861b92617a323801abbd9bf8a1b92f25c39386f464a57d5e';

    public function __construct(private string $databaseDir) {}

    public function assertProfile(array $profile): void
    {
        $this->need(($profile['format'] ?? null) === 'PRISMA_UC011_IDENTITY_RECONCILIATION_V1'
            && ($profile['schema'] ?? null) === 'sif_dev'
            && is_string($profile['server_uuid'] ?? null)
            && preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $profile['server_uuid']) === 1
            && is_int($profile['source_count'] ?? null) && $profile['source_count'] > 0
            && is_string($profile['source_sha256'] ?? null)
            && preg_match('/^[0-9a-f]{64}$/D', $profile['source_sha256']) === 1
            && ($profile['migration_sha256'] ?? null) === HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256
            && is_array($profile['ledger_before'] ?? null)
            && count($profile['ledger_before']) === 59, 'PROFILE_CHANGED');
        $canonical = (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))->canonicalFiles();
        $this->need(($profile['canonical_files_sha256'] ?? null) === $canonical, 'CANONICAL_SOURCES_CHANGED');
        $baseline = [];
        foreach ($profile['ledger_before'] as $row) {
            $this->need(array_keys($row) === ['MIGRATION_FILE','SHA256','APPLIED_AT']
                && !isset($baseline[$row['MIGRATION_FILE']])
                && ($canonical[$row['MIGRATION_FILE']] ?? null) === $row['SHA256']
                && is_string($row['APPLIED_AT'])
                && preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['APPLIED_AT']) === 1,
                'BASELINE_SOURCE_CHANGED');
            $baseline[$row['MIGRATION_FILE']] = $row['SHA256'];
        }
        $this->need(hash_equals(self::LEDGER59, $this->digest($baseline)), 'BASELINE_SOURCE_CHANGED');
    }

    public function profileDigest(array $profile): string { return $this->digest($profile); }

    public function assertApproval(array $profile, string $confirmation, ?array $approval): void
    {
        $this->need($confirmation === self::CONFIRMATION && is_array($approval)
            && ($approval['decision_id'] ?? null) === self::DECISION
            && ($approval['status'] ?? null) === 'APPROVED'
            && ($approval['profile_sha256'] ?? null) === $this->profileDigest($profile)
            && ($approval['scope'] ?? null) === 'ONE_COMPLETE_IDENTITY_MIGRATION_WITH_PREFIX_COMPATIBILITY'
            && ($approval['prefix_compatibility_included'] ?? null) === true,
            'EXPLICIT_EXCEPTION_APPROVAL_REQUIRED');
    }

    /** Preserve every previous ledger cell; only the exact identity row may exist additionally. */
    public function assertLedger(array $rows, array $profile): bool
    {
        $remaining = [];
        $identity = null;
        $previous = '';
        foreach ($rows as $row) {
            $this->need(is_array($row) && array_keys($row) === ['MIGRATION_FILE','SHA256','APPLIED_AT']
                && is_string($row['MIGRATION_FILE']) && strcmp($previous, $row['MIGRATION_FILE']) < 0,
                'LEDGER_SHAPE_OR_ORDER');
            $previous = $row['MIGRATION_FILE'];
            if ($row['MIGRATION_FILE'] === HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION) {
                $this->need($identity === null && $row['SHA256'] === HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256
                    && is_string($row['APPLIED_AT'])
                    && preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['APPLIED_AT']) === 1,
                    'IDENTITY_LEDGER_CHANGED');
                $identity = $row;
            } else $remaining[] = $row;
        }
        $this->need($remaining === $profile['ledger_before'], 'LEDGER_BASELINE_CHANGED');
        return $identity !== null;
    }

    public function assertPreflight(array $inspection, bool $registered): void
    {
        $this->need(($inspection['schema_state'] ?? null) === ($registered ? 'APPLIED' : 'PARTIAL_TABLE_WITHOUT_LEDGER')
            && ($inspection['already_applied'] ?? null) === $registered, 'PREFLIGHT_STATE_CHANGED');
        $counts = $inspection['blocking_group_counts'] ?? null;
        $this->need(($inspection['ok'] ?? null) === true && ($inspection['read_only'] ?? null) === true
            && ($inspection['blocking_count'] ?? null) === 0 && is_array($counts) && $counts !== [],
            'PREFLIGHT_INCOMPLETE_OR_BLOCKED');
        foreach (['invalid_source_id','invalid_relation_type','noncanonical_historical_relation_tokens',
            'noncanonical_historical_line_tokens','historical_line_source_mismatch_present',
            'historical_r_without_lineage_present','historical_r_lineage_inconsistent_present',
            'nonhistorical_target','historic_invoice_missing_legacy_origin','duplicate_relation_rows',
            'origin_multiple_invoices','invoice_multiple_origins','idempotency_multiple_origins',
            'unclaimed_legacy_sources','claim_relation_or_payload_mismatch'] as $name) {
            $this->need(array_key_exists($name, $counts) && $counts[$name] === 0,
                'PREFLIGHT_INCOMPLETE_OR_BLOCKED');
        }
        foreach ($counts as $count) $this->need($count === 0, 'PREFLIGHT_INCOMPLETE_OR_BLOCKED');
        if ($registered) $this->need(HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($inspection),
            'PREFLIGHT_INCOMPLETE_OR_BLOCKED');
    }

    /**
     * Preserve the original prefix position while recognizing ONLY a physically
     * complete identity already registered ahead of it. No other gap is allowed.
     * Once all earlier steps are registered the original position is unchanged.
     */
    public function qualifiedPrefixPosition(\PDO $db, array $applied, array $baseline, array $selected): array
    {
        $name = HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION;
        if (!isset($applied[$name]) || isset($baseline[$name])) return $applied;
        $position = array_search($name, $selected, true);
        $ahead = $position === false;
        if ($position !== false) {
            foreach (array_slice($selected, 0, $position) as $prior) {
                if (!isset($applied[$prior])) { $ahead = true; break; }
            }
        }
        if (!$ahead) return $applied;
        $target = MigrationReadOnlyPdo::rows($db, 'SELECT DATABASE() AS IDENTITY_RECONCILIATION_SCHEMA,@@server_uuid AS IDENTITY_RECONCILIATION_SERVER');
        $this->need($target === [['IDENTITY_RECONCILIATION_SCHEMA'=>'sif_dev',
            'IDENTITY_RECONCILIATION_SERVER'=>'3d870c36-e324-11e4-9158-002590e1d9aa']], 'PREFIX_TARGET_NOT_QUALIFIED');
        (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))->canonicalFiles();
        $this->need($applied[$name] === HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256,
            'PREFIX_IDENTITY_SHA_CHANGED');
        (new HistoricalInvoiceIdentityMigrationRecoveryGuard())->assertAfter($db, $this->databaseDir.'/migrations/'.$name);
        $inspection = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $this->need(HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($inspection),
            'PREFIX_IDENTITY_NOT_READY');
        unset($applied[$name]); // Position view only; never mutate/report a filtered real ledger.
        return $applied;
    }

    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
    private function need(bool $ok, string $code): void
    {
        if (!$ok) throw new \RuntimeException('UC011_RECONCILIATION_'.$code);
    }
}
