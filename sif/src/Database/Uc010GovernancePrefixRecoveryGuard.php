<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Closed UC010 recovery; destructive transitions require the lab-only context. */
final class Uc010GovernancePrefixRecoveryGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    private const SOURCES = [
        '2026_10_08_000001_harden_uc010_declaration_immutability.sql'=>'70bcc275ed71b714fbc7e56d4cdeee4345acf0bd8b6447d928442aa474af1bac',
        '2026_10_08_000002_harden_uc010_single_activation.sql'=>'da67c60c72140a96da4144ac03d3cf4fe5ab3038a2bd7fc2789304ce368ce249',
        '2026_10_08_000003_normalize_uc010_declaration_status.sql'=>'b5f49757b5a591b14f20ba5f6b0041a1b4332c60673921509d49e11ff2019b78',
        '2026_10_08_000004_harden_uc010_state_pointer.sql'=>'62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0',
        '2026_10_08_000005_harden_uc010_version_state_machine.sql'=>'89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d',
        '2026_10_08_000006_harden_uc010_authoritative_inserts.sql'=>'b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3',
        '2026_10_08_000007_harden_uc010_authoritative_clock.sql'=>'e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344',
        '2026_10_08_000009_harden_uc010_state_lock_version.sql'=>'c32b4d2b427da07c768e57ede2551200755f36b18cbaba1d82ccda4b69bebbb8',
        '2026_10_08_000010_harden_uc010_activation_chain.sql'=>'19b026e86a75e1208bc8f5993697957c3d2c01bba91a1f1922bf8d83455a8451',
        '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql'=>'9a732bb659557761605235c5ab6f15fd050cfd409af960ad779b99bdb86d4110',
        '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql'=>'e508180470093e8fb56552d0be292862dc7f36172972dae68be7f491542f9c0f',
    ];
    private const ORIGINAL_PREFIX = [
        '2026_10_02_000033_allow_usoc_course_change_execution.sql',
        '2026_10_04_000001_harden_uc010_version_governance.sql',
        '2026_10_04_000002_harden_uc010_singleton_state.sql',
        '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql',
        '2026_10_08_000001_add_aeat_attempt_release_id.sql',
        '2026_10_08_000001_add_debt_claim_case.sql',
        '2026_10_08_000001_guard_active_usoc_course_change.sql',
        '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql',
        '2026_10_08_000001_harden_uc010_declaration_immutability.sql',
        '2026_10_08_000002_add_notification_cancellation.sql',
        '2026_10_08_000002_harden_uc010_single_activation.sql',
        '2026_10_08_000003_normalize_uc010_declaration_status.sql',
        '2026_10_08_000004_harden_uc010_state_pointer.sql',
        '2026_10_08_000005_harden_uc010_version_state_machine.sql',
        '2026_10_08_000006_harden_uc010_authoritative_inserts.sql',
        '2026_10_08_000007_harden_uc010_authoritative_clock.sql',
        '2026_10_08_000008_add_seed_migration_ledger.sql',
        '2026_10_08_000009_harden_uc010_state_lock_version.sql',
        '2026_10_08_000010_harden_uc010_activation_chain.sql',
        '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql',
        '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql',
        '2026_10_09_000038_add_novice_secretary_decision_journal.sql',
        '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql',
        '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql',
        '2026_10_11_000001_add_sif_panel_dashboard.sql',
        '2026_10_11_000001_index_uc074_approval_lookup.sql',
        '2026_10_11_000002_add_commercial_course_invoice_coverage.sql',
        '2026_10_11_000002_add_redsys_course_balance_lock.sql',
        '2026_10_11_000002_course_redsys_fiscal_links.sql',
        '2026_10_11_000003_course_receipt_invoice_allocations.sql',
        '2026_10_12_000005_shared_receipt_fund_ownership.sql',
        '2026_10_12_000006_create_enrollment_payment_flow_lock.sql',
        '2026_10_12_000007_shared_verified_receipt_owner.sql',
        '2026_10_12_000008_manual_shared_receipt_payer_source.sql',
        '2026_10_12_000010_add_redsys_intent_revocation.sql',
        '2026_10_12_000011_add_payment_link_source_block.sql',
        '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql',
        '2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql',
        '2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql',
        '2026_10_12_000015_group_school_payer_assumption.sql',
        '2026_10_12_000016_group_school_administrative_evidence.sql',
        '2026_10_14_000000_prepare_web_invoice_relation_outbox.sql',
        '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql',
        '2026_10_14_000001_add_redsys_signed_callback_evidence.sql',
        '2026_10_14_000001_add_web_invoice_relation_outbox.sql',
        '2026_10_16_000001_add_verified_course_intent_retirement.sql',
        '2026_10_16_000044_add_fact_relation_maintenance_commands.sql',
        '2026_10_16_000047_add_legacy_summary_projection_journal.sql',
        '2026_10_16_000048_add_legacy_summary_revisions.sql',
        '2026_10_16_000116_add_discount_evidence_review_work.sql',
        '2026_10_17_000020_uc020b_operation_request_grant.sql',
        '2026_10_23_000001_uc023_independent_attested_receipt.sql',
        '2026_10_23_000002_uc023_human_bank_review.sql',
        '2026_10_24_000001_uc023_fiscal_approval.sql',
        '2026_10_24_000090_uc090_late_discount_customer_choice.sql',
        '2026_10_26_000001_add_atomic_incident_commands.sql',
        '2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql',
        '2026_10_26_000002_uc087_academic_participant_capacity.sql',
        '2026_10_26_000090_uc090_postpay_commercial_approval.sql',
        '2026_10_26_000091_uc090_postpay_coverage.sql',
        '2026_10_26_000092_uc090_canonical_outcome.sql',
        '2026_10_27_000001_add_legacy_reconciliation_commands.sql',
        '2026_10_27_000001_add_recipient_scoped_checkout.sql',
        '2026_10_27_000080_external_fiscal_document_grants.sql',
        '2026_10_27_000093_uc090_postpayment_request.sql',
        '2026_10_27_000094_uc090_grant_intake_link.sql',
        '2026_10_27_000095_uc090_commercial_authorities.sql',
        '2026_10_27_000096_uc090_approved_price.sql',
        '2026_10_27_000097_uc090_private_review.sql',
        '2026_10_27_000098_uc090_price_authority.sql',
        '2026_10_27_000099_uc090_postpayment_private_proof.sql',
        '2026_10_27_000100_uc090_notification_outbox.sql',
        '2026_10_27_000101_uc090_delivery_ack.sql',
        '2026_10_27_000102_uc090_payer_consent.sql',
        '2026_10_27_000103_uc090_independent_refund.sql',
        '2026_10_27_000104_uc090_refund_review_grant.sql',
        '2026_10_28_000035_add_fiscal_audit_grants.sql',
        '2026_10_28_000105_uc090_notification_recovery_grant.sql',
        '2026_10_28_000106_uc090_family_contract_scope.sql',
        '2026_10_28_000107_uc090_family_fiscal_allocation.sql',
        '2026_10_28_000108_uc090_family_payer_allocation.sql',
        '2026_10_28_000109_uc090_family_payer_lot_reservation.sql',
        '2026_10_28_000110_uc090_family_payer_consent.sql',
        '2026_10_28_000111_uc090_family_credit_settlement.sql',
        '2026_10_28_000112_uc090_family_refund_attestation.sql',
        '2026_10_28_000113_uc090_family_notification_contact.sql',
        '2026_10_28_000114_uc090_family_notification_reconciliation.sql',
        '2026_10_29_000001_reconcile_existing_dashboard_checks.sql',
        '2026_10_30_000001_widen_uc090_reviewer_action_code.sql',
        '2026_10_30_000002_reconcile_registered_baseline_checks.sql',
    ];
    private const BASE_SOURCES = [
        '2026_10_04_000001_harden_uc010_version_governance.sql'=>'600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92',
        '2026_10_04_000002_harden_uc010_singleton_state.sql'=>'704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a',
    ];

    public static function supports(string $name): bool { return isset(self::SOURCES[$name]); }

    /** Pure canonical context validation shared by the additive adapters. */
    public static function assertOriginalSelectedPrefix(array $names): void
    {
        (new self())->selected($names);
    }

    /**
     * Index26 must preserve, rather than ignore, the exact trace triggers21.
     * Future previews permit the qualified first-pending21 CREATE prefix;
     * once21 is registered all four trace contracts are mandatory.
     */
    public function assertSelectedAuditTraceTriggers(\PDO $db,array $selectedOriginalNames): void
    {
        $this->selected($selectedOriginalNames);
        $this->need(count($selectedOriginalNames)>=21,'audit trace qualification requires selected original source21');
        $this->transitionState($db,$selectedOriginalNames);
    }

    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames=[]): string
    {
        $actions=$this->actions($db,$file,$selectedOriginalNames);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
    }

    /** Closed chunks for the SAME canonical runner's per-pair revalidation. */
    public function executionStatements(\PDO $db,string $file,array $selectedOriginalNames=[]): array
    {
        return $this->actions($db,$file,$selectedOriginalNames,true);
    }

    public function assertAfter(\PDO $db, string $file, array $selectedOriginalNames=[]): void
    {
        $this->need($this->actions($db,$file,$selectedOriginalNames)===[],
            'complete physical contract is absent; no canonical ledger record permitted');
    }

    /**
     * The first-block guard delegates only unexpected rows here. A selected
     * name is never enough: qualify source bytes, whole governance state and
     * the native trigger body/order/creation context. Default context permits
     * nothing; ordinary first-block behavior remains unchanged.
     */
    public function assertSelectedExtraTrigger(\PDO $db, array $row, array $selectedOriginalNames): bool
    {
        if ($selectedOriginalNames===[]) return false;
        $this->selected($selectedOriginalNames);
        $contracts=$this->selectedContracts($selectedOriginalNames,$db);
        $name=$row['TRIGGER_NAME']??null;
        if (!is_string($name)||!isset($contracts[$name])) return false;
        $this->emptyGovernance($db);
        $this->triggerRow($row,$contracts[$name],$this->context($db));
        return true;
    }

    /** First-block calls this only for an explicitly extended selected prefix. */
    public function assertSelectedGovernance(\PDO $db, array $selectedOriginalNames): void
    {
        if ($selectedOriginalNames===[]) return;
        $this->selected($selectedOriginalNames);
        if (count($selectedOriginalNames)>14) $this->transitionState($db,$selectedOriginalNames);
        elseif (count($selectedOriginalNames)>=9) $this->emptyGovernance($db);
    }

    private function actions(\PDO $db, string $file, array $selected,bool $forExecution=false): array
    {
        $name=basename($file);
        $this->need(self::supports($name),'unsupported immutable source');
        $fragment=$this->source($file,self::SOURCES[$name]);
        $this->need(array_search($name,self::ORIGINAL_PREFIX,true)<14||count($selected)>14,
            'extended transition requires explicit original lab-only selection');
        if ($selected!==[]) {
            $this->selected($selected);
            $this->need(in_array($name,$selected,true),'source is outside selected original prefix');
        }
        $transition=count($selected)>14?$this->transitionState($db,$selected):null;
        if ($transition===null) $this->emptyGovernance($db);
        if (array_search($name,self::ORIGINAL_PREFIX,true)>=14) {
            $this->need(!$forExecution||array_search($name,self::ORIGINAL_PREFIX,true)<=$transition['registered'],
                'future transition is preview only; execution requires the first pending canonical file');
            return $this->transitionActions($db,$name,$selected,$transition);
        }
        $contracts=$transition['contracts']??$this->selectedContracts($selected===[]?[$name]:$selected);
        $actions=[];
        if ($name===self::ORIGINAL_PREFIX[10]) {
            $rows=$this->rows($db,"SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
                INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version_activation'
                  AND INDEX_NAME='uq_sif_version_activation_once' ORDER BY SEQ_IN_INDEX");
            $this->need($rows===[]||$rows===[['INDEX_NAME'=>'uq_sif_version_activation_once','NON_UNIQUE'=>0,
                'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'UUID_VERSION','SUB_PART'=>null,'COLLATION'=>'A',
                'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null]],
                'activation unique index definition differs');
            $this->need($this->count($db,"SELECT COUNT(*) FROM (SELECT UUID_VERSION FROM sif_version_activation
                GROUP BY UUID_VERSION HAVING COUNT(*)>1) AS duplicate_versions")===0,'duplicate activation versions require review');
            if ($rows===[]) $actions[]=$fragment(5,6);
        } elseif ($name===self::ORIGINAL_PREFIX[11]) {
            // Empty declaration history makes the original UPDATE provably
            // zero-effect. Do not execute it, and never remove immutable guards.
            $this->need($this->count($db,"SELECT COUNT(*) FROM sif_declaration WHERE STATUS='ACTIVE'")===0,
                'canonical declaration UPDATE is not proven zero-effect');
            $column=$this->columns($db,'sif_declaration')['STATUS'];
            $tableDefault=$this->table($db,'sif_declaration');
            $final=$column['COLUMN_DEFAULT']==='APPROVED';
            if ($final) $this->column($column,'varchar(30)','NO','APPROVED','',$tableDefault);
            else $this->column($column,'varchar(30)','NO','ACTIVE','','utf8mb4_unicode_ci');
            $check=$this->declarationChecks($db);
            $clauses=[];
            if (!$final) $clauses[]=rtrim($fragment(16,16),',');
            if ($check===[]) $clauses[]=rtrim($fragment(17,18),';');
            if ($clauses!==[]) $actions[]="ALTER TABLE sif_declaration\n    ".implode(",\n    ",$clauses).';';
        }
        $own=$this->contractsFor($name);
        // A later registered/qualified first-pending producer supersedes only
        // this named trigger. Unrelated predecessor postconditions remain.
        if ($transition!==null) foreach ($own as $trigger=>$contract) {
            if (isset($contracts[$trigger])) $own[$trigger]=$contracts[$trigger];
        }
        $tables=match($name) {
            self::ORIGINAL_PREFIX[8],self::ORIGINAL_PREFIX[11]=>['sif_declaration'],
            self::ORIGINAL_PREFIX[10]=>['sif_version_activation'],
            self::ORIGINAL_PREFIX[12]=>['sif_version_state'],
            default=>['sif_version'],
        };
        $allowed=$contracts+$this->baseContracts();
        $found=$this->triggers($db,$tables,$allowed);
        foreach ($own as $trigger=>$contract) if (!isset($found[$trigger])) $actions[]=$contract['sql'];
        foreach ($actions as $sql) $this->need(preg_match('/^(ALTER TABLE|CREATE TRIGGER)\b/',$sql)===1
            &&preg_match('/\b(?:DROP|TRUNCATE|INSERT INTO|REPLACE|GRANT|REVOKE)\b/',$sql)!==1,
            'generated effect is outside closed recovery');
        return $actions;
    }

    private function selected(array $names): void
    {
        $this->need(array_is_list($names)&&count($names)>=1&&count($names)<=90
            &&$names===array_slice(self::ORIGINAL_PREFIX,0,count($names)),
            'selected names are not an original bounded prefix');
    }

    /** Sources are closed SHA-bound line ranges, never an SQL parser. */
    private function source(string $path,string $sha): \Closure
    {
        $this->need(is_file($path)&&!is_link($path),'immutable source absent or symlinked');
        $raw=file_get_contents($path);
        $this->need(is_string($raw)&&hash_equals($sha,hash('sha256',$raw)),'immutable source changed');
        $lines=explode("\n",$raw);
        return static fn(int $first,int $last):string=>trim(implode("\n",array_slice($lines,$first-1,$last-$first+1)));
    }

    private function contractsFor(string $name): array
    {
        $fragment=$this->source(dirname(__DIR__,2).'/database/migrations/'.$name,self::SOURCES[$name]);
        $definitions=match($name) {
            self::ORIGINAL_PREFIX[8]=>[
                'trg_sif_declaration_no_update'=>['sif_declaration','UPDATE',11,15],
                'trg_sif_declaration_no_delete'=>['sif_declaration','DELETE',18,22]],
            self::ORIGINAL_PREFIX[11]=>[
                'trg_sif_declaration_no_update'=>['sif_declaration','UPDATE',20,24],
                'trg_sif_declaration_no_delete'=>['sif_declaration','DELETE',26,30]],
            self::ORIGINAL_PREFIX[12]=>['trg_sif_version_state_validate_pointer'=>['sif_version_state','UPDATE',8,36]],
            self::ORIGINAL_PREFIX[13]=>[
                'trg_sif_version_validate_insert'=>['sif_version','INSERT',10,18],
                'trg_sif_version_validate_update'=>['sif_version','UPDATE',21,61],
                'trg_sif_version_no_delete'=>['sif_version','DELETE',64,68]],
            self::ORIGINAL_PREFIX[14]=>[
                'trg_sif_version_validate_insert'=>['sif_version','INSERT',8,29],
                'trg_sif_declaration_validate_insert'=>['sif_declaration','INSERT',32,60],
                'trg_sif_version_activation_validate_insert'=>['sif_version_activation','INSERT',63,136]],
            self::ORIGINAL_PREFIX[15]=>[
                'trg_sif_version_validate_insert'=>['sif_version','INSERT',12,35],
                'trg_sif_version_validate_update'=>['sif_version','UPDATE',38,80],
                'trg_sif_declaration_validate_insert'=>['sif_declaration','INSERT',83,120],
                'trg_sif_version_activation_validate_insert'=>['sif_version_activation','INSERT',123,205]],
            self::ORIGINAL_PREFIX[17]=>[
                'trg_sif_version_state_validate_pointer'=>['sif_version_state','UPDATE',5,43]],
            self::ORIGINAL_PREFIX[18]=>[
                'trg_sif_version_activation_validate_chain'=>['sif_version_activation','INSERT',7,44]],
            self::ORIGINAL_PREFIX[19]=>[
                'trg_sif_version_state_validate_pointer'=>['sif_version_state','UPDATE',23,61]],
            self::ORIGINAL_PREFIX[20]=>[
                'trg_sif_audit_event_uc010_no_update'=>['sif_audit_event','UPDATE',5,15],
                'trg_sif_audit_event_uc010_no_delete'=>['sif_audit_event','DELETE',18,26],
                'trg_operational_event_uc010_no_update'=>['operational_event','UPDATE',29,39],
                'trg_operational_event_uc010_no_delete'=>['operational_event','DELETE',42,50]],
            default=>[],
        };
        $contracts=$this->contracts($fragment,$definitions);
        if ($name===self::ORIGINAL_PREFIX[18]) $contracts['trg_sif_version_activation_validate_chain']['order']=2;
        return $contracts;
    }

    private function selectedContracts(array $names,?\PDO $db=null): array
    {
        if (count($names)>14) {
            $this->need($db!==null,'transition context requires canonical ledger proof');
            return $this->transitionState($db,$names)['contracts'];
        }
        $result=[];
        foreach ($names as $name) if (self::supports($name)) {
            foreach ($this->contractsFor($name) as $key=>$contract) {
                $this->need(!isset($result[$key])||$result[$key]===$contract,'selected canonical trigger contracts disagree');
                $result[$key]=$contract;
            }
        }
        return $result;
    }

    /**
     * No shadow ledger: validate the original immutable plan, all canonical
     * source hashes, the 58 original records and one contiguous selected prefix.
     */
    private function transitionLedger(\PDO $db,array $selected): int
    {
        $planPath=dirname(__DIR__,3).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json';
        $this->need(is_file($planPath)&&!is_link($planPath),'original transition baseline absent');
        $raw=file_get_contents($planPath);
        $this->need(is_string($raw)&&hash_equals('c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5',hash('sha256',$raw)),
            'original transition baseline changed');
        $plan=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $pending=array_column($plan['files'],'migration_file');
        $this->need(count($pending)===88,'original transition baseline count changed');
        $extension='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
        $extensionPath=dirname(__DIR__,2).'/database/migrations/'.$extension;
        $hasExtension=is_file($extensionPath);
        if($hasExtension) {
            $this->need(!is_link($extensionPath)&&hash_equals('e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089',
                (string)hash_file('sha256',$extensionPath)),'reviewed capacity extension changed');
            $pending[]=$extension;
        }
        $checkExtension='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
        $checkPath=dirname(__DIR__,2).'/database/migrations/'.$checkExtension;
        $hasCheckExtension=is_file($checkPath);
        if($hasCheckExtension) {
            $this->need($hasExtension&&!is_link($checkPath)&&hash_equals('56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987',
                (string)hash_file('sha256',$checkPath)),'reviewed baseline reconciliation extension changed');
            $pending[]=$checkExtension;
        }
        $this->need(array_slice($pending,0,count($selected))===$selected,
            'transition selection differs from original plan');
        $canonical=[];$files=glob(dirname(__DIR__,2).'/database/migrations/*.sql')?:[];
        sort($files,SORT_STRING);
        foreach ($files as $file) {
            $this->need(!is_link($file),'canonical transition source symlinked');
            $hash=hash_file('sha256',$file);$this->need(is_string($hash),'canonical source unreadable');
            $canonical[basename($file)]=$hash;
        }
        // C43 is a separately qualified successor, never part of this
        // historical recovery prefix. Recognize only its exact immutable
        // source; any other extra file retains the original fail-closed count.
        $hold='2026_11_04_000001_add_historical_invoice_coexistence_hold.sql';
        if (isset($canonical[$hold])) {
            $this->need($canonical[$hold]==='ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c',
                'recognized C43 successor source changed');
            unset($canonical[$hold]);
        }
        $this->need(count($canonical)===(146+($hasExtension?1:0)+($hasCheckExtension?1:0)),'canonical transition inventory changed');
        foreach ($plan['files'] as $item) $this->need(($canonical[$item['migration_file']]??null)===$item['sha256'],
            'pending canonical transition source changed');
        $baseline=array_diff_key($canonical,array_flip($pending));
        $this->need(count($baseline)===58,'original transition ledger baseline changed');
        $rows=$this->rows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
        $applied=[];
        foreach ($rows as $row) {
            $this->need(array_keys($row)===['MIGRATION_FILE','SHA256']&&is_string($row['MIGRATION_FILE'])
                &&!isset($applied[$row['MIGRATION_FILE']])
                && (($canonical[$row['MIGRATION_FILE']]??null)===$row['SHA256']
                    || ($row['MIGRATION_FILE']===HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION
                        && $row['SHA256']===HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256)), 'canonical transition ledger differs');
            $applied[$row['MIGRATION_FILE']]=$row['SHA256'];
        }
        $applied=(new HistoricalInvoiceCoexistenceHoldMigrationGuard())->historicalPrefixLedger($db,$canonical,$applied);
        foreach ($baseline as $name=>$hash) $this->need(($applied[$name]??null)===$hash,'original baseline ledger record absent');
        if ($this->devTransitionAuthority?->permitsSchema('sif_dev') === true) {
            $applied = (new HistoricalInvoiceIdentityReconciliationGuard(dirname(__DIR__,2).'/database'))
                ->qualifiedPrefixPosition($db, $applied, $baseline, $selected);
        }
        $count=0;foreach ($selected as $name) {if(!isset($applied[$name]))break;++$count;}
        $this->need(count($applied)===58+$count,'transition ledger is not a contiguous selected prefix');
        return $count;
    }

    /** Whole physical vectors; only the first pending file may be partial. */
    private function transitionState(\PDO $db,array $selected): array
    {
        $this->selected($selected);
        $schema=$this->rows($db,'SELECT DATABASE() AS TRANSITION_LAB_SCHEMA');
        $this->need(count($schema)===1&&array_keys($schema[0])===['TRANSITION_LAB_SCHEMA']
            &&is_string($schema[0]['TRANSITION_LAB_SCHEMA'])
            &&(preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$schema[0]['TRANSITION_LAB_SCHEMA'])===1
                || $this->devTransitionAuthority?->permitsSchema($schema[0]['TRANSITION_LAB_SCHEMA']) === true),
            'destructive transition qualification is isolated-lab only');
        $this->emptyGovernance($db);
        $this->transitionColumns($db);
        if(count($selected)>=21)$this->traceColumns($db);
        $registered=$this->transitionLedger($db,$selected);
        $known=$this->baseContracts();
        foreach ($selected as $name) if(self::supports($name))$known=array_replace($known,$this->contractsFor($name));
        $tables=['sif_version','sif_version_activation','sif_version_state','sif_declaration'];
        if(count($selected)>=21)$tables=array_merge($tables,['sif_audit_event','operational_event']);
        $in=implode(',',array_fill(0,count($tables),'?'));$names=implode(',',array_fill(0,count($known),'?'));
        $rows=$this->rows($db,"SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT,ACTION_ORDER,
            ACTION_ORIENTATION,SQL_MODE,DEFINER,CHARACTER_SET_CLIENT,COLLATION_CONNECTION,DATABASE_COLLATION
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
              AND (EVENT_OBJECT_TABLE IN ($in) OR TRIGGER_NAME IN ($names)) ORDER BY TRIGGER_NAME",array_merge($tables,array_keys($known)));
        $context=$this->context($db);$first=$selected[$registered]??null;
        if ($registered<14) {
            // Preserve the qualified additive missing/exact states of1–14;
            // no15+ body is admitted merely because its file was selected.
            $contracts=$this->baseContracts();
            foreach(array_slice(self::ORIGINAL_PREFIX,0,14)as$name)if(self::supports($name))
                $contracts=array_replace($contracts,$this->contractsFor($name));
            foreach($rows as$row){$name=$row['TRIGGER_NAME']??null;
                $this->need(is_string($name)&&isset($contracts[$name]),'future or unknown transition trigger requires review');
                $this->triggerRow($row,$contracts[$name],$context);}
            return ['contracts'=>$contracts,'registered'=>$registered,'first_pending'=>$first,'completed_fragments'=>0];
        }
        $initial=$this->baseContracts();
        foreach(array_slice($selected,0,$registered)as$name)if(self::supports($name))
            $initial=array_replace($initial,$this->contractsFor($name));
        $vectors=[$initial];$candidate=$initial;
        if($first!==null&&self::supports($first)&&array_search($first,self::ORIGINAL_PREFIX,true)>=14) {
            foreach($this->contractsFor($first)as$name=>$contract){$candidate[$name]=$contract;$vectors[]=$candidate;}
        }
        foreach($vectors as$completed=>$contracts){
            if(count($rows)!==count($contracts))continue;
            $seen=[];$valid=true;
            foreach($rows as$row){$name=$row['TRIGGER_NAME']??null;
                if(!is_string($name)||!isset($contracts[$name])||isset($seen[$name])){$valid=false;break;}
                try{$this->triggerRow($row,$contracts[$name],$context);}catch(\RuntimeException){$valid=false;break;}
                $seen[$name]=true;
            }
            if($valid)return['contracts'=>$contracts,'registered'=>$registered,'first_pending'=>$first,'completed_fragments'=>$completed];
        }
        $this->need(false,'transition physical vector differs; absent registered predecessor cannot be auto-resumed');
        return [];
    }

    private function transitionActions(\PDO $db,string $name,array $selected,array $state): array
    {
        $index=array_search($name,self::ORIGINAL_PREFIX,true);
        if($index<$state['registered'])return[];
        if($index===19){
            $this->need($this->count($db,"SELECT COUNT(*) FROM sif_version_state AS state_row
                WHERE state_row.ID=1 AND state_row.LOCK_VERSION=0 AND state_row.ACTIVE_UUID_VERSION IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM sif_version_activation LIMIT 1)")===0,
                'legacy active lock UPDATE is not proven zero-effect');
            return[]; // exact18/20 producer already proved, no DROP or UPDATE
        }
        $first=$state['first_pending']===$name;
        $completed=$first?$state['completed_fragments']:0;
        $source=$this->source(dirname(__DIR__,2).'/database/migrations/'.$name,self::SOURCES[$name]);
        $dropLines=match($index){14=>[7,null,null],15=>[11,37,82,122],17=>[4],18=>[null],default=>[]};
        $actions=[];$i=0;
        foreach($this->contractsFor($name)as$trigger=>$contract){
            $drop=$dropLines[$i]??null;
            if($i++<$completed)continue;
            if($drop!==null){
                $dropSql=$source($drop,$drop);
                $this->need(in_array($index,[14,15,17],true)
                    &&$dropSql==='DROP TRIGGER IF EXISTS '.$trigger.';',
                    'DROP is outside the five exact authorized lab transitions');
                $actions[]=$dropSql."\n".$contract['sql'];
            }else $actions[]=$contract['sql'];
        }
        return$actions;
    }

    /** Every additional column referenced by15–20 must exist before any DROP. */
    private function transitionColumns(\PDO $db): void
    {
        $spec=[
            'sif_version'=>['ID'=>['bigint','NO',null,'auto_increment']],
            'sif_declaration'=>[
                'UUID_DECLARATION'=>['char(36)','NO',null,''],'UUID_VERSION'=>['char(36)','NO',null,''],
                'DECLARATION_VERSION'=>['varchar(40)','NO',null,''],'DOCUMENT_HASH'=>['char(64)','NO',null,''],
                'STORAGE_KEY'=>['varchar(255)','NO',null,''],'APPROVED_BY'=>['varchar(120)','NO',null,''],
                'APPROVED_AT'=>['datetime(6)','NO',null,''],
                'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
                'IDEMPOTENCY_KEY'=>['varchar(140)','YES',null,''],'IDEMPOTENCY_PAYLOAD_HASH'=>['char(64)','YES',null,'']],
            'sif_version_activation'=>[
                'PREVIOUS_UUID_VERSION'=>['char(36)','YES',null,''],'UUID_DECLARATION'=>['char(36)','NO',null,''],
                'UUID_BACKUP_EVIDENCE'=>['char(36)','YES',null,''],'ENVIRONMENT'=>['varchar(30)','NO',null,''],
                'RUNTIME_GIT_REVISION'=>['char(40)','NO',null,''],'RUNTIME_ARTIFACT_HASH'=>['char(64)','NO',null,''],
                'RUNTIME_CONFIG_HASH'=>['char(64)','NO',null,''],'RUNTIME_DATABASE_VERSION'=>['varchar(80)','NO',null,''],
                'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED']],
            'backup_restore_evidence'=>[
                'UUID_EVIDENCE'=>['char(36)','NO',null,''],'ENVIRONMENT'=>['varchar(20)','NO',null,'']],
        ];
        foreach($spec as$table=>$columns){$this->table($db,$table);$actual=$this->columns($db,$table);
            foreach($columns as$name=>[$type,$nullable,$default,$extra]){
                $this->need(isset($actual[$name]),'transition referenced column absent: '.$table.'.'.$name);
                $this->column($actual[$name],$type,$nullable,$default,$extra);
            }
        }
    }

    /** Existing audit/operational history is permitted and never read or changed. */
    private function traceColumns(\PDO $db): void
    {
        $tables=['sif_audit_event','operational_event'];
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$tables,true);
        foreach([
            'sif_audit_event'=>['ACTION'=>'varchar(80)','RESOURCE_TYPE'=>'varchar(50)'],
            'operational_event'=>['OPERATION_TYPE'=>'varchar(80)','SOURCE_TYPE'=>'varchar(50)'],
        ]as$table=>$spec){
            $this->table($db,$table);$columns=$this->columns($db,$table);
            foreach($spec as$name=>$type){
                $this->need(isset($columns[$name]),'activation trace referenced column absent: '.$table.'.'.$name);
                $this->column($columns[$name],$type,'NO',null,'');
            }
        }
    }

    private function baseContracts(): array
    {
        $result=[];
        foreach (self::BASE_SOURCES as $name=>$sha) {
            $f=$this->source(dirname(__DIR__,2).'/database/migrations/'.$name,$sha);
            $definitions=$name===self::ORIGINAL_PREFIX[1] ? [
                'trg_sif_version_activation_no_update'=>['sif_version_activation','UPDATE',23,27],
                'trg_sif_version_activation_no_delete'=>['sif_version_activation','DELETE',30,34],
            ]:['trg_sif_version_state_no_delete'=>['sif_version_state','DELETE',25,29]];
            $result+=$this->contracts($f,$definitions);
        }
        return $result;
    }

    private function contracts(\Closure $fragment,array $definitions): array
    {
        $result=[];
        foreach ($definitions as $name=>[$table,$event,$start,$end]) {
            $sql=$fragment($start,$end);$anchor="FOR EACH ROW\n";$offset=strpos($sql,$anchor);
            $this->need($offset!==false,'closed trigger body anchor changed');
            $result[$name]=['name'=>$name,'table'=>$table,'event'=>$event,'sql'=>$sql,
                'body'=>rtrim(substr($sql,$offset+strlen($anchor)),';'),'order'=>1];
        }
        return $result;
    }

    private function triggers(\PDO $db,array $tables,array $allowed): array
    {
        $context=$this->context($db);$in=implode(',',array_fill(0,count($tables),'?'));
        $names=implode(',',array_fill(0,count($allowed),'?'));
        $rows=$this->rows($db,"SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT,ACTION_ORDER,
            ACTION_ORIENTATION,SQL_MODE,DEFINER,CHARACTER_SET_CLIENT,COLLATION_CONNECTION,DATABASE_COLLATION
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
              AND (EVENT_OBJECT_TABLE IN ($in) OR TRIGGER_NAME IN ($names)) ORDER BY TRIGGER_NAME",array_merge($tables,array_keys($allowed)));
        $found=[];
        foreach ($rows as $row) {
            $name=$row['TRIGGER_NAME']??null;
            $this->need(is_string($name)&&isset($allowed[$name])&&!isset($found[$name]),'unknown trigger or name collision requires review');
            $this->triggerRow($row,$allowed[$name],$context);$found[$name]=true;
        }
        return $found;
    }

    private function triggerRow(array $row,array $contract,array $context): void
    {
        $this->need(array_keys($row)===['TRIGGER_NAME','EVENT_OBJECT_TABLE','ACTION_TIMING','EVENT_MANIPULATION','ACTION_STATEMENT',
            'ACTION_ORDER','ACTION_ORIENTATION','SQL_MODE','DEFINER','CHARACTER_SET_CLIENT','COLLATION_CONNECTION','DATABASE_COLLATION']
            &&$row['TRIGGER_NAME']===$contract['name']&&$row['EVENT_OBJECT_TABLE']===$contract['table']
            &&$row['ACTION_TIMING']==='BEFORE'&&$row['EVENT_MANIPULATION']===$contract['event']
            &&in_array($row['ACTION_STATEMENT'],[$contract['body'],$contract['body'].';'],true)
            &&in_array($row['ACTION_ORDER'],[$contract['order'],(string)$contract['order']],true)&&$row['ACTION_ORIENTATION']==='ROW',
            'trigger name/table/event/body/order differs');
        foreach ($context as $key=>$value) $this->need($row[$key]===$value,'trigger creation context differs: '.$key);
    }

    private function context(\PDO $db): array
    {
        $rows=$this->rows($db,'SELECT CURRENT_USER() AS DEFINER,@@SESSION.sql_mode AS SQL_MODE,
            @@SESSION.character_set_client AS CHARACTER_SET_CLIENT,@@SESSION.collation_connection AS COLLATION_CONNECTION,
            (SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=DATABASE()) AS DATABASE_COLLATION');
        $this->need(count($rows)===1&&array_keys($rows[0])===['DEFINER','SQL_MODE','CHARACTER_SET_CLIENT','COLLATION_CONNECTION','DATABASE_COLLATION'],
            'trigger creation context is not qualified');
        foreach ($rows[0] as $value) $this->need(is_string($value)&&$value!=='','trigger context value is not qualified');
        return $rows[0];
    }

    /** Original declaration DDL has no CHECKs; unknown restrictions require review. */
    private function declarationChecks(\PDO $db): array
    {
        $check=$this->rows($db,"SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND
              ((t.TABLE_NAME='sif_declaration' AND t.CONSTRAINT_TYPE='CHECK')
                OR t.CONSTRAINT_NAME='chk_sif_declaration_status_uc010')
            ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME");
        if ($check!==[]) {
            $this->need(count($check)===1&&array_keys($check[0])===['TABLE_NAME','CONSTRAINT_NAME','CONSTRAINT_TYPE','ENFORCED','CHECK_CLAUSE']
                &&$check[0]['TABLE_NAME']==='sif_declaration'&&$check[0]['CONSTRAINT_NAME']==='chk_sif_declaration_status_uc010'
                &&$check[0]['CONSTRAINT_TYPE']==='CHECK'&&$check[0]['ENFORCED']==='YES'
                &&in_array($check[0]['CHECK_CLAUSE'],[
                    "(`STATUS` = _utf8mb4'APPROVED')","(`STATUS` = _utf8mb4\\'APPROVED\\')"],true),
                'declaration CHECK definition, enforcement or name differs');
        }
        return $check;
    }

    private function emptyGovernance(\PDO $db): void
    {
        $tables=['sif_version','sif_version_activation','sif_version_state','sif_declaration','usoc_lifecycle_execution'];
        foreach ($tables as $table) $this->table($db,$table);
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$tables,true);
        $this->declarationChecks($db);
        foreach (['sif_version','sif_version_activation','sif_declaration','usoc_lifecycle_execution'] as $table) {
            $this->need($this->count($db,'SELECT COUNT(*) FROM '.$table)===0,'requires empty governance, declarations and USOC history');
        }
        $version=$this->columns($db,'sif_version');
        foreach ([
            'UUID_VERSION'=>['char(36)','NO',null,''], 'STATUS'=>['varchar(30)','NO','DRAFT',''],
            'VERSION_CODE'=>['varchar(80)','NO',null,''], 'GIT_REVISION'=>['char(40)','NO',null,''],
            'ARTIFACT_HASH'=>['char(64)','NO',null,''], 'CONFIG_HASH'=>['char(64)','NO',null,''],
            'DATABASE_VERSION'=>['varchar(80)','NO',null,''], 'CREATED_BY'=>['varchar(120)','NO',null,''],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'ACTIVATED_AT'=>['datetime(6)','YES',null,''], 'IDEMPOTENCY_KEY'=>['varchar(140)','YES',null,''],
            'IDEMPOTENCY_PAYLOAD_HASH'=>['char(64)','YES',null,''],
        ] as $name=>[$type,$nullable,$default,$extra]) {
            $this->need(isset($version[$name]),'referenced version column absent');
            $this->column($version[$name],$type,$nullable,$default,$extra);
        }
        $activation=$this->columns($db,'sif_version_activation');
        $this->need(isset($activation['UUID_VERSION'],$activation['STATUS']),'referenced activation column absent');
        $this->column($activation['UUID_VERSION'],'char(36)','NO',null,'');
        $this->column($activation['STATUS'],'varchar(30)','NO','ACTIVATED','');
        $state=$this->columns($db,'sif_version_state');
        foreach (['ID'=>['tinyint','NO',null], 'ACTIVE_UUID_VERSION'=>['char(36)','YES',null],
            'LOCK_VERSION'=>['bigint','NO','0']] as $name=>[$type,$nullable,$default]) {
            $this->need(isset($state[$name]),'referenced singleton column absent');$this->column($state[$name],$type,$nullable,$default,'');
        }
        $rows=$this->rows($db,'SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state');
        $this->need(count($rows)===1&&array_keys($rows[0])===['ID','ACTIVE_UUID_VERSION','LOCK_VERSION']
            &&in_array($rows[0]['ID'],[1,'1'],true)&&$rows[0]['ACTIVE_UUID_VERSION']===null
            &&in_array($rows[0]['LOCK_VERSION'],[0,'0'],true),'requires untouched initial singleton; no pointer adoption');
        $primary=$this->rows($db,"SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
            INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version_state' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
        $this->need($primary===[['INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'ID',
            'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,
            'INDEX_COMMENT'=>'','PACKED'=>null]],'singleton primary key differs');
        $declaration=$this->columns($db,'sif_declaration');$default=$this->table($db,'sif_declaration');
        $this->need(isset($declaration['STATUS']),'referenced declaration status absent');
        $status=$declaration['STATUS'];
        $this->need(in_array($status['COLUMN_DEFAULT'],['ACTIVE','APPROVED'],true),'declaration status default requires review');
        $this->column($status,'varchar(30)','NO',$status['COLUMN_DEFAULT'],'',
            $status['COLUMN_DEFAULT']==='ACTIVE'?'utf8mb4_unicode_ci':$default);
        $usoc=$this->columns($db,'usoc_lifecycle_execution');
        $this->need(isset($usoc['OPERATION']),'referenced USOC operation absent');
        $this->column($usoc['OPERATION'],'varchar(30)','NO',null,'');
    }

    private function table(\PDO $db,string $name): string
    {
        $rows=$this->rows($db,'SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$name]);
        $this->need(count($rows)===1&&array_keys($rows[0])===['TABLE_TYPE','ENGINE','TABLE_COLLATION']
            &&$rows[0]['TABLE_TYPE']==='BASE TABLE'&&$rows[0]['ENGINE']==='InnoDB'
            &&in_array($rows[0]['TABLE_COLLATION'],['utf8mb4_unicode_ci','utf8mb4_0900_ai_ci'],true),'table engine, kind or default differs');
        return $rows[0]['TABLE_COLLATION'];
    }

    private function columns(\PDO $db,string $table): array
    {
        $rows=$this->rows($db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION,COLUMN_COMMENT FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
        $result=[];
        foreach ($rows as $row) {
            $this->need(array_keys($row)===['COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA',
                'CHARACTER_SET_NAME','COLLATION_NAME','GENERATION_EXPRESSION','COLUMN_COMMENT']
                &&is_string($row['COLUMN_NAME'])&&!isset($result[$row['COLUMN_NAME']]),'column metadata is not qualified');
            $result[$row['COLUMN_NAME']]=$row;
        }
        return $result;
    }

    private function column(array $row,string $type,string $nullable,mixed $default,string $extra,?string $textCollation='utf8mb4_unicode_ci'): void
    {
        $text=str_starts_with($type,'varchar')||str_starts_with($type,'char');
        $this->need($row['COLUMN_TYPE']===$type&&$row['IS_NULLABLE']===$nullable&&$row['COLUMN_DEFAULT']===$default
            &&$row['EXTRA']===$extra&&$row['GENERATION_EXPRESSION']===''&&$row['COLUMN_COMMENT']===''
            &&$row['CHARACTER_SET_NAME']===($text?'utf8mb4':null)&&$row['COLLATION_NAME']===($text?$textCollation:null),
            'referenced column definition differs: '.($row['COLUMN_NAME']??'?'));
    }

    private function rows(\PDO $db,string $sql,array $params=[]): array
    {
        $q=$db->prepare($sql);$this->need($q instanceof \PDOStatement&&$q->execute($params)===true,'metadata query failed');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $this->need($q->errorCode()==='00000','metadata SQLSTATE is not qualified');
        $this->need(is_array($rows)&&array_is_list($rows),'metadata result is not qualified');
        foreach ($rows as $row) $this->need(is_array($row),'metadata row is not qualified');return $rows;
    }

    private function count(\PDO $db,string $sql): int
    {
        $rows=$this->rows($db,$sql);$this->need(count($rows)===1&&array_keys($rows[0])===['COUNT(*)'],'count shape is not qualified');
        $n=$rows[0]['COUNT(*)'];$this->need((is_int($n)&&$n>=0)||(is_string($n)&&preg_match('/^(0|[1-9][0-9]{0,17})$/D',$n)===1),'count value is not qualified');
        return(int)$n;
    }

    private function need(bool $ok,string $reason): void
    {if(!$ok)throw new \RuntimeException('UC010 governance prefix recovery blocked: '.$reason);}
}

