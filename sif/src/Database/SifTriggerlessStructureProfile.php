<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Source-level qualification for the alternate no-trigger schema profile.
 *
 * IMPORTANT: This is NOT a migration executor and NEVER reports success for
 * canonical 149/149. The original ledger remains untouched. Physical DDL
 * approval requires a separate, dependency-qualified schema-only plan.
 */
final class SifTriggerlessStructureProfile
{
    public const FORMAT='PRISMA_C51_SIF_DEV_TRIGGERLESS_SOURCE_PLAN_V1';
    public const HOLD91='2026_11_04_000001_add_historical_invoice_coexistence_hold.sql';
    public const HOLD91_SHA256='ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c';
    public const REVIEW_SHA256='e384bb74a1a4074041dd165f0d1a94b5aa427ef8c3c2c30375bee3fe8353ad3d';
    public const TARGET_SCHEMA='sif_dev';
    public const TARGET_SERVER='3d870c36-e324-11e4-9158-002590e1d9aa';

    /** Original SHA-pinned files that must NOT be silently declared applied. */
    private const TRIGGER_SOURCES=[
        '2026_10_04_000001_harden_uc010_version_governance.sql' => '600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92',
        '2026_10_04_000002_harden_uc010_singleton_state.sql' => '704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a',
        '2026_10_08_000001_harden_uc010_declaration_immutability.sql' => '70bcc275ed71b714fbc7e56d4cdeee4345acf0bd8b6447d928442aa474af1bac',
        '2026_10_08_000003_normalize_uc010_declaration_status.sql' => 'b5f49757b5a591b14f20ba5f6b0041a1b4332c60673921509d49e11ff2019b78',
        '2026_10_08_000004_harden_uc010_state_pointer.sql' => '62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0',
        '2026_10_08_000005_harden_uc010_version_state_machine.sql' => '89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d',
        '2026_10_08_000006_harden_uc010_authoritative_inserts.sql' => 'b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3',
        '2026_10_08_000007_harden_uc010_authoritative_clock.sql' => 'e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344',
        '2026_10_08_000009_harden_uc010_state_lock_version.sql' => 'c32b4d2b427da07c768e57ede2551200755f36b18cbaba1d82ccda4b69bebbb8',
        '2026_10_08_000010_harden_uc010_activation_chain.sql' => '19b026e86a75e1208bc8f5993697957c3d2c01bba91a1f1922bf8d83455a8451',
        '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql' => '9a732bb659557761605235c5ab6f15fd050cfd409af960ad779b99bdb86d4110',
        '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql' => 'e508180470093e8fb56552d0be292862dc7f36172972dae68be7f491542f9c0f',
    ];

    public static function assertNoTriggerSql(string $sql): void
    {
        if (preg_match('/\b(?:CREATE|DROP|ALTER)\s+TRIGGER\b/i',$sql)===1)
            throw new \RuntimeException('C51_TRIGGERLESS_TRIGGER_DDL_FORBIDDEN');
    }

    /** Read-only immutable-source audit. This intentionally has no PDO or writer. */
    public static function inspect(array $review,string $migrationsDir): array
    {
        $need=static function(bool $condition,string $code):void {
            if(!$condition)throw new \RuntimeException('C51_TRIGGERLESS_'.$code);
        };
        $binding=$review['review_binding']??null;
        $need(is_array($binding),'PREFIX_BINDING_ABSENT');
        $need(($review['format']??null)==='PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1'
            &&($review['read_only']??null)===true
            &&($review['sql_writes_performed']??null)===false
            &&($review['application_allowed']??null)===false
            &&($review['selected_count']??null)===90
            &&($review['remaining_selected_count']??null)===89
            &&($review['remaining_unselected_count']??null)===1,'EXACT_REVIEW_STATE_REQUIRED');
        $need(($binding['target']??null)===[
            'schema'=>self::TARGET_SCHEMA,'server_uuid'=>self::TARGET_SERVER]
            &&($binding['limit']??null)===90
            &&hash('sha256',json_encode($binding,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))
                ===($review['review_binding_sha256']??null),'REVIEW_TARGET_OR_BINDING_CHANGED');
        $selected=$binding['selected_files']??null;
        $files=$review['files']??null;
        $need(is_array($selected)&&count($selected)===90
            &&is_array($files)&&array_is_list($files)&&count($files)===90
            &&array_column($files,'migration_file')===array_keys($selected)
            &&($files[0]['already_registered']??null)===true
            &&count(array_filter($files,static fn($row):bool=>
                is_array($row)&&($row['already_registered']??null)===false))===89,
            'PREFIX_AND_LEDGER_POSITION_CHANGED');
        $need(($binding['canonical_files_sha256']??null)!==null
            &&count($binding['canonical_files_sha256'])===149
            &&($binding['canonical_files_sha256'][self::HOLD91]??null)===self::HOLD91_SHA256,
            'ORIGINAL_149_SOURCE_INVENTORY_CHANGED');
        $blocked=[];$candidates=[];
        foreach ($selected as $name=>$sha) {
            $need(is_string($name)&&is_string($sha)&&preg_match('/^[a-f0-9]{64}$/D',$sha)===1
                &&($binding['canonical_files_sha256'][$name]??null)===$sha
                &&preg_match('/^[A-Za-z0-9_]+\.sql$/D',$name)===1,
                'CANONICAL_SOURCE_NAME_OR_SHA_CHANGED');
            $path=rtrim($migrationsDir,'/').'/'.$name;
            $need(is_file($path)&&!is_link($path)&&hash_file('sha256',$path)===$sha,
                'IMMUTABLE_SOURCE_DIFFERENT');
            $raw=file_get_contents($path);
            $need(is_string($raw),'IMMUTABLE_SOURCE_UNREADABLE');
            $hasTrigger=preg_match('/\b(?:CREATE|DROP|ALTER)\s+TRIGGER\b/i',$raw)===1;
            if($name===array_key_first($selected)) {
                $need(!$hasTrigger&&($files[0]['already_registered']??null)===true,
                    'ALREADY_REGISTERED_SOURCE_CHANGED');
                continue;
            }
            if($hasTrigger) {
                $need((self::TRIGGER_SOURCES[$name]??null)===$sha,'UNEXPECTED_TRIGGER_SOURCE');
                $blocked[]=$name;
            } else {
                $need(!isset(self::TRIGGER_SOURCES[$name]),'MISSING_EXPECTED_TRIGGER_SOURCE');
                $candidates[]=$name;
            }
        }
        $need(count($blocked)===12&&count($candidates)===77
            &&count(array_diff(array_keys(self::TRIGGER_SOURCES),$blocked))===0,
            'SOURCE_CATEGORIZATION_CHANGED');
        $last=rtrim($migrationsDir,'/').'/'.self::HOLD91;
        $need(is_file($last)&&!is_link($last)&&hash_file('sha256',$last)===self::HOLD91_SHA256
            &&preg_match('/\bCREATE\s+TRIGGER\b/i',(string)file_get_contents($last))===1,
            'HOLD91_SOURCE_CHANGED');
        return [
            'format'=>self::FORMAT,'schema'=>self::TARGET_SCHEMA,
            'server_uuid'=>self::TARGET_SERVER,
            'canonical_ledger_rows_before'=>59,
            'original_canonical_migrations_total'=>149,
            'nontrigger_source_candidates_for_independent_physical_review'=>$candidates,
            'trigger_dependent_canonical_sources_blocked'=>$blocked,
            'hold91_blocked'=>self::HOLD91,
            'candidates_count'=>77,'blocked_count'=>13,
            'new_database_required'=>false,'read_only'=>true,
            'ddl_executed'=>0,'canonical_ledger_modified'=>false,
            'original_149_can_be_certified_complete'=>false,
            'schema_only_application_ready'=>false,
            'requires_separate_declarative_schema_contract'=>true,
            'requires_application_level_immutability_controls'=>true,
            'reason'=>'TRIGGERLESS_PROFILE_NOT_EQUIVALENT_TO_CANONICAL_VERIFACTU_SCHEMA'
        ];
    }
}
