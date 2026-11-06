<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Closed read-only qualification of source1's already-present physical CHECK.
 * Execution remains in MigrationRunner; never write SQL or touch a ledger here.
 */
final class SifUsocStep1LedgerReconciliation
{
    public const SOURCE='2026_10_02_000033_allow_usoc_course_change_execution.sql';
    public const SOURCE_SHA256='6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980';
    public const ORIGINAL='2026_10_02_000032_add_usoc_lifecycle_execution.sql';
    public const ORIGINAL_SHA256='62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c';
    public const SCHEMA='sif_dev';
    public const UUID='3d870c36-e324-11e4-9158-002590e1d9aa';
    public const PLAN_SHA256='a76911700828701eb4f48d7b011a3765abda3d145c08c7a78a6c43f49cc03d0c';
    public const CONFIRMATION='RECONCILE_ONE_CANONICAL_USOC_STEP1_LEDGER_ONLY_NO_DDL';
    public const SCOPE='LEDGER_ONLY_EXACT_USOC_SOURCE1_NO_DDL_NO_OTHER_MIGRATIONS';
    public const APPROVAL_FORMAT='PRISMA_C51_USOC_STEP1_LEDGER_ONLY_APPROVAL_V1';
    public const BACKUP_OPERATOR_ATTESTATION='CURRENT_SIF_DEV_BACKUP_CONFIRMED_BY_OPERATOR_AFTER_2026_11_06_CHANGES';
    public const CLONE_OPERATOR_DECLINED='OPERATOR_DECLINES_NEW_MYSQL_DATABASE_FOR_LEDGER_ONLY_RECONCILIATION';
    public const FORMAT='PRISMA_C51_USOC_STEP1_LEDGER_ONLY_REVIEW_V1';

    private static function need(bool $ok,string $reason): void
    { if (!$ok) throw new \RuntimeException('C51_USOC_LEDGER_REVIEW_'.$reason); }

    public static function digest(array $object): string
    { return hash('sha256',json_encode($object,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)); }

    /** Verify the ENTIRE original selected90 review, not only first file status. */
    public static function inspectPrefixReview(array $review,?string $schema=null,?string $serverUuid=null): array
    {
        $schema ??= self::SCHEMA;
        $serverUuid ??= self::UUID;
        // An independent laboratory may have its own schema and server UUID.
        // Never accept the real production name on an unreviewed server or
        // the real server UUID under a laboratory alias.
        $real=$schema===self::SCHEMA && $serverUuid===self::UUID;
        $lab=preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$schema)===1
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$serverUuid)===1
            &&$serverUuid!==self::UUID;
        self::need($real||$lab,'TARGET_NOT_REVIEWED_SIF_DEV_OR_ISOLATED_LAB');
        $binding=$review['review_binding']??null;
        self::need(is_array($binding),'BINDING_MISSING');
        self::need(($review['format']??null)==='PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1'
            &&($review['read_only']??null)===true
            &&($review['sql_writes_performed']??null)===false
            &&($review['seeds_executed']??null)===false
            &&($review['application_allowed']??null)===false
            &&($review['selected_count']??null)===90
            &&($review['remaining_selected_count']??null)===90
            &&($review['remaining_unselected_count']??null)===1,
            'SELECTED90_STATE_NOT_QUALIFIED');
        self::need(($binding['format']??null)==='PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_BINDING_V1'
            &&($binding['reviewed_plan_file_sha256']??null)===self::PLAN_SHA256
            &&($binding['target']??null)===['schema'=>$schema,'server_uuid'=>$serverUuid]
            &&($binding['limit']??null)===90
            &&hash_equals(self::digest($binding),(string)($review['review_binding_sha256']??'')),
            'CANONICAL_BINDING_NOT_QUALIFIED');
        $selected=$binding['selected_files']??null;
        $baseline=$binding['baseline_applied_sha256']??null;
        self::need(is_array($selected)&&count($selected)===90&&array_key_first($selected)===self::SOURCE
            &&($selected[self::SOURCE]??null)===self::SOURCE_SHA256
            &&is_array($baseline)&&count($baseline)===58
            &&($baseline[self::ORIGINAL]??null)===self::ORIGINAL_SHA256,
            'SOURCE58_OR_SELECTED90_NOT_QUALIFIED');
        self::need(($binding['canonical_files_sha256'][self::SOURCE]??null)===self::SOURCE_SHA256
            &&($binding['canonical_files_sha256'][self::ORIGINAL]??null)===self::ORIGINAL_SHA256
            &&($binding['session_contract']['database_collation']??null)==='utf8mb4_0900_ai_ci'
            &&($binding['session_contract']['foreign_key_checks']??null)===1
            &&($binding['session_contract']['unique_checks']??null)===1,
            'SOURCE_AND_SESSION_CONTRACT_CHANGED');
        $files=$review['files']??null;
        self::need(is_array($files)&&array_is_list($files)&&count($files)===90
            &&count(array_filter($files,static fn($f)=>is_array($f)&&($f['already_registered']??null)===false))===90
            &&array_column($files,'migration_file')===array_keys($selected),
            'OTHER_SELECTED_MIGRATION_CHANGED');
        $first=$files[0];
        self::need(($first['migration_file']??null)===self::SOURCE
            &&($first['canonical_sha256']??null)===self::SOURCE_SHA256
            &&($first['prepared_sql_sha256']??null)===hash('sha256','DO 0')
            &&($first['recovery_action']??null)==='EXACT_COMPLETE_NO_DDL',
            'USOC_STEP1_NOT_EXACT_NO_DDL');
        $baselineProgress=$review['baseline90_progress']??null;
        self::need(is_array($baselineProgress)
            &&($baselineProgress['check_count']??null)===53
            &&($baselineProgress['expected_count']??null)===53
            &&count($baselineProgress['present_names']??[])===53
            &&in_array('chk_usoc_lifecycle_operation',$baselineProgress['present_names'],true)
            &&in_array('chk_usoc_lifecycle_state',$baselineProgress['present_names'],true),
            'FINAL_BASELINE_CHECK_NOT_QUALIFIED');
        return ['format'=>self::FORMAT,'schema'=>$schema,'server_uuid'=>$serverUuid,
            'source'=>self::SOURCE,'canonical_sha256'=>self::SOURCE_SHA256,
            'reviewed_plan_sha256'=>self::PLAN_SHA256,
            'prefix90_review_binding_sha256'=>$review['review_binding_sha256'],
            'prefix90_entire_review_sha256'=>self::digest($review),
            'observed_source1_sql'=>'DO 0',
            'ledger_record_already_present'=>false,
            'other_selected90_migrations_to_execute'=>89,
            'check_count'=>53,'read_only'=>true,'schema_writes_performed'=>false,
            'provenance_of_preexisting_check'=>'NOT_ESTABLISHED',
            'execution_authorized'=>false,'requires_separate_permit'=>true];
    }

    public static function permitProposal(array $candidate): array
    {
        self::need(($candidate['format']??null)===self::FORMAT
            &&($candidate['execution_authorized']??null)===false,'CANDIDATE_INVALID');
        return ['format'=>self::APPROVAL_FORMAT,'status'=>'PENDING_EXPLICIT_APPROVAL',
            'candidate_sha256'=>self::digest($candidate),'source'=>self::SOURCE,
            'source_sha256'=>self::SOURCE_SHA256,'scope'=>self::SCOPE,
            'approval'=>['approved_by'=>'','approved_at'=>'','source_reference'=>'','scope_statement'=>''],
            'evidence'=>['current_backup_operator_attestation'=>'',
                'no_clone_operator_directive'=>'','physical_change_origin_note'=>'']];
    }

    public static function assertApproved(array $permit,array $candidate): void
    {
        $expected=self::permitProposal($candidate);
        self::need(($permit['status']??null)==='APPROVED'
            &&isset($permit['approval'])&&is_array($permit['approval'])
            &&isset($permit['evidence'])&&is_array($permit['evidence']),
            'EXPLICIT_APPROVAL_MISSING');
        foreach ($expected['approval'] as $k=>$_) {
            self::need(is_string($permit['approval'][$k]??null)
                &&strlen(trim($permit['approval'][$k]))>0&&strlen($permit['approval'][$k])<=2000,
                'APPROVAL_ATTRIBUTION_REQUIRED');
        }
        foreach ($expected['evidence'] as $k=>$_) {
            self::need(is_string($permit['evidence'][$k]??null)
                &&strlen(trim($permit['evidence'][$k]))>0&&strlen($permit['evidence'][$k])<=2000,
                'BACKUP_ATTESTATION_AND_PROVENANCE_REQUIRED');
        }
        self::need($permit['evidence']['current_backup_operator_attestation']===self::BACKUP_OPERATOR_ATTESTATION
            &&$permit['evidence']['no_clone_operator_directive']===self::CLONE_OPERATOR_DECLINED,
            'EXPLICIT_BACKUP_AND_NO_CLONE_DECISION_REQUIRED');
        self::need($permit['approval']['scope_statement']===self::SCOPE,
            'LEDGER_ONLY_SCOPE_REQUIRED');
        $expected['status']='APPROVED';$expected['approval']=$permit['approval'];$expected['evidence']=$permit['evidence'];
        self::need($permit===$expected,'PERMIT_BINDING_CHANGED');
    }
}
