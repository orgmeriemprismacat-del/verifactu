<?php
declare(strict_types=1);
namespace Prisma\Sif\Database;

/** Finite, explicitly reviewed schema-object exception; never a writer or approval service. */
final class StructureDevTransitionAuthority
{
    public const DECISION = 'EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51';
    public const USOC_CHECK_DECISION = 'DEC-MIGRACIO-SIF-DEV-USOC-CHECK-2026-11-06-01';
    public const CONFIRMATION = 'APPLY_REVIEWED_DEV_SIF_STRUCTURE_WITH_APPROVED_OBJECT_REPLACEMENTS';
    private const FORMAT = 'PRISMA_DEV_STRUCTURE_OBJECT_REPLACEMENT_PERMIT_V1';
    private const TRIGGERS = [
        'trg_sif_version_validate_insert', 'trg_sif_version_validate_update',
        'trg_sif_declaration_validate_insert', 'trg_sif_version_activation_validate_insert',
        'trg_sif_version_state_validate_pointer',
    ];
    private const CHECKS = ['chk_withdrawn_auth_state', 'chk_uc090_review_action',
        'chk_usoc_lifecycle_operation'];
    private function __construct(private string $schema, private string $uuid, private int $limit,
        private string $planSha, private ?array $approvedPermit = null) {}

    public static function preview(string $schema, string $uuid, int $limit, string $planSha): self
    {
        if (($schema !== 'sif_dev' && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1)
            || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $uuid) !== 1
            || $limit < 15 || $limit > 90 || preg_match('/^[a-f0-9]{64}$/D', $planSha) !== 1)
            throw new \InvalidArgumentException('EXPLICIT_DEV_STRUCTURE_TARGET_AND_PLAN_REQUIRED');
        return new self($schema, $uuid, $limit, $planSha);
    }

    /** The caller must verify the private permit file's external SHA before calling. */
    public static function approved(array $permit, array $review, string $schema, string $uuid,
        int $limit, string $planSha): self
    {
        $context = self::preview($schema, $uuid, $limit, $planSha);
        $proposal = $context->proposal($review);
        $approval = $permit['approval'] ?? null;
        if (($permit['status'] ?? null) !== 'APPROVED' || !is_array($approval)
            || array_keys($approval) !== ['approved_by', 'approved_at', 'source_reference', 'scope_statement'])
            throw new \InvalidArgumentException('EXPLICIT_APPROVED_DEV_TRANSITION_PERMIT_REQUIRED');
        foreach ($approval as $value) if (!is_string($value) || trim($value) === '' || strlen($value) > 2000)
            throw new \InvalidArgumentException('DEV_TRANSITION_APPROVAL_ATTRIBUTION_REQUIRED');
        if ($approval['scope_statement'] !== 'ALLOW_ONLY_LISTED_TRIGGER_AND_CHECK_REPLACEMENTS_WITHOUT_DATA_DELETION_OR_HISTORICAL_INVOICE_OR_FISCAL_EFFECTS')
            throw new \InvalidArgumentException('FINITE_SCHEMA_OBJECT_APPROVAL_REQUIRED');
        $expected = $proposal; $expected['status'] = 'APPROVED'; $expected['approval'] = $approval;
        if ($permit !== $expected) throw new \InvalidArgumentException('DEV_TRANSITION_PERMIT_BINDING_CHANGED');
        return new self($schema, $uuid, $limit, $planSha, $permit);
    }

    public function assertRequest(string $schema, string $uuid, int $limit, string $planSha): void
    {
        if ($schema !== $this->schema || $uuid !== $this->uuid || $limit !== $this->limit || $planSha !== $this->planSha)
            throw new \RuntimeException('DEV_TRANSITION_TARGET_OR_PLAN_CHANGED');
    }
    public function permitsSchema(string $schema): bool { return $schema === $this->schema; }
    public function descriptor(): array
    {
        return ['decision' => self::DECISION, 'additional_usoc_check_decision'=>self::USOC_CHECK_DECISION,
            'scope' => 'EXPLICIT_FINITE_SCHEMA_OBJECT_REVIEW',
            'schema' => $this->schema, 'server_uuid' => $this->uuid, 'limit' => $this->limit,
            'reviewed_plan_sha256' => $this->planSha, 'trigger_names' => self::TRIGGERS,
            'check_names' => self::CHECKS, 'execution_requires_separate_explicit_approved_permit' => true,
            'drop_table_data_column_index_fk_or_fiscal_effects_allowed' => false];
    }
    private static function digest(array $value): string
    { return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)); }
    public function proposal(array $review): array
    {
        $binding = $review['review_binding'] ?? null;
        if (!is_array($binding) || ($review['review_binding_sha256'] ?? '') !== self::digest($binding)
            || ($binding['dev_transition_review'] ?? null) !== $this->descriptor()
            || !is_array($review['files'] ?? null))
            throw new \InvalidArgumentException('QUALIFIED_DEV_STRUCTURE_REVIEW_REQUIRED');
        return ['format' => self::FORMAT, 'decision' => self::DECISION,
            'status' => 'PENDING_EXPLICIT_APPROVAL', 'authority' => $this->descriptor(),
            'review_binding_sha256' => $review['review_binding_sha256'],
            'initial_selected_file_states_sha256' => self::digest($review['files']),
            'canonical_files_sha256' => $binding['canonical_files_sha256'],
            'implementation_sha256' => $binding['implementation_sha256'],
            'baseline_applied_sha256' => $binding['baseline_applied_sha256'],
            'selected_files' => $binding['selected_files'], 'session_contract' => $binding['session_contract'],
            'approval' => ['approved_by' => '', 'approved_at' => '', 'source_reference' => '', 'scope_statement' => '']];
    }
    public function assertExecution(array $review): void
    {
        if ($this->approvedPermit === null) throw new \RuntimeException('APPROVED_DEV_TRANSITION_PERMIT_REQUIRED_BEFORE_WRITES');
        // Rechecking the supplied original review preserves a resumable, fixed window.
        self::approved($this->approvedPermit, $review, $this->schema, $this->uuid, $this->limit, $this->planSha);
    }
    public function permitSha256(): ?string
    { return $this->approvedPermit === null ? null : self::digest($this->approvedPermit); }

    /** The existing owner guards already qualified exact source bytes and physical predecessors. */
    public function assertStatement(string $source, string $sql): void
    {
        if ($this->approvedPermit === null) throw new \RuntimeException('APPROVED_DEV_TRANSITION_PERMIT_REQUIRED_BEFORE_WRITES');
        if (!isset($this->approvedPermit['selected_files'][$source]))
            throw new \RuntimeException('DEV_TRANSITION_SOURCE_OUTSIDE_REVIEWED_SELECTION');
        $code = preg_replace('/\A(?:\s+|--[^\n]*(?:\n|$)|\/\*.*?\*\/)+/s', '', $sql);
        if (!is_string($code)) throw new \RuntimeException('DEV_TRANSITION_STATEMENT_NOT_QUALIFIED');
        if ($code !== 'DO 0' && preg_match('/^(?:CREATE (?:TABLE|TRIGGER|(?:UNIQUE )?INDEX)\b|ALTER TABLE\b|DROP TRIGGER\b)/D', $code) !== 1) {
            // This existing canonical technical identity backfill is the only
            // data projection of the structure route; it never imports invoices.
            $identity = dirname(__DIR__,2).'/database/migrations/'.HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION;
            $raw = is_file($identity) && !is_link($identity) ? file_get_contents($identity) : false;
            if ($source !== HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION || !is_string($raw)
                || hash('sha256', $raw) !== HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256)
                throw new \RuntimeException('DEV_TRANSITION_DIRECT_DML_NOT_AUTHORIZED');
            $start = strpos($raw, 'INSERT INTO historical_invoice_legacy_coverage (');
            $insert = $start === false ? '' : substr($raw, $start);
            $missingOnly = substr(rtrim($insert),0,-1)
                ."\n  AND NOT EXISTS (SELECT 1 FROM historical_invoice_legacy_coverage AS existing_claim\n"
                ."      WHERE existing_claim.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'\n"
                ."        AND existing_claim.SOURCE_ID = fr.SOURCE_ID);";
            if ($sql !== $missingOnly && $sql !== $raw)
                throw new \RuntimeException('DEV_TRANSITION_DIRECT_DML_NOT_AUTHORIZED');
        }
        if (preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i', $sql) === 1
            || preg_match('/\bDROP\s+(?:TABLE|DATABASE|SCHEMA|COLUMN|INDEX|FOREIGN|VIEW|PROCEDURE|FUNCTION)\b/i', $sql) === 1)
            throw new \RuntimeException('DEV_TRANSITION_STATEMENT_OUTSIDE_FINITE_SCOPE');
        preg_match_all('/\bDROP\s+(TRIGGER|CHECK)\s+(?:IF\s+EXISTS\s+)?([A-Za-z0-9_]+)/i', $sql, $drops, PREG_SET_ORDER);
        if (preg_match_all('/\bDROP\b/i', $sql) !== count($drops))
            throw new \RuntimeException('DEV_TRANSITION_UNRECOGNIZED_DROP');
        $triggerSources = [
            '2026_10_08_000006_harden_uc010_authoritative_inserts.sql' => ['trg_sif_version_validate_insert'],
            '2026_10_08_000007_harden_uc010_authoritative_clock.sql' => ['trg_sif_version_validate_insert','trg_sif_version_validate_update','trg_sif_declaration_validate_insert','trg_sif_version_activation_validate_insert'],
            '2026_10_08_000009_harden_uc010_state_lock_version.sql' => ['trg_sif_version_state_validate_pointer'],
        ];
        $checkSources = [
            '2026_10_02_000033_allow_usoc_course_change_execution.sql' => 'chk_usoc_lifecycle_operation',
            '2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql' => 'chk_withdrawn_auth_state',
            '2026_10_28_000105_uc090_notification_recovery_grant.sql' => 'chk_uc090_review_action',
            '2026_10_28_000107_uc090_family_fiscal_allocation.sql' => 'chk_uc090_review_action',
            '2026_10_28_000111_uc090_family_credit_settlement.sql' => 'chk_uc090_review_action',
            '2026_10_28_000112_uc090_family_refund_attestation.sql' => 'chk_uc090_review_action',
            '2026_10_28_000113_uc090_family_notification_contact.sql' => 'chk_uc090_review_action',
            '2026_10_28_000114_uc090_family_notification_reconciliation.sql' => 'chk_uc090_review_action',
        ];
        foreach ($drops as $drop) {
            $kind = strtoupper($drop[1]); $name = $drop[2];
            $valid = $kind === 'TRIGGER'
                ? in_array($name, $triggerSources[$source] ?? [], true)
                    && str_starts_with($sql, 'DROP TRIGGER IF EXISTS '.$name.';')
                    && preg_match('/\bCREATE TRIGGER '.preg_quote($name, '/').'\b/', $sql) === 1
                : ($checkSources[$source] ?? null) === $name && ($name==='chk_usoc_lifecycle_operation'
                    ? $this->isExactUsocSourceStatement($source,$sql)
                    : (str_starts_with($sql, 'ALTER TABLE '.($name === 'chk_withdrawn_auth_state' ? 'withdrawn_course_debt_authorization' : 'uc090_postpayment_reviewer_grant')."\n")
                        && str_contains($sql, 'ADD CONSTRAINT '.$name.' CHECK')));
            if (!$valid) throw new \RuntimeException('DEV_TRANSITION_REPLACEMENT_OUTSIDE_FINITE_SCOPE');
        }
    }

    /** Step1 is the only newly approved CHECK replacement; all bytes pinned. */
    private function isExactUsocSourceStatement(string $source,string $sql): bool
    {
        if ($source!=='2026_10_02_000033_allow_usoc_course_change_execution.sql') return false;
        $path=dirname(__DIR__,2).'/database/migrations/'.$source;
        return is_file($path)&&!is_link($path)
            &&hash_equals('6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980',
                (string)hash_file('sha256',$path))
            &&file_get_contents($path)===$sql;
    }
}
