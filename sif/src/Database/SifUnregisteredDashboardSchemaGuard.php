<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Guard a pre-existing, UNREGISTERED SIF dashboard install before the original
 * 2026-10-11 CREATE IF NOT EXISTS is allowed to enter the migration ledger.
 *
 * The 2026-10-28 sif_dev dump has five physically present panel tables with
 * correct columns/indexes but no eight canonical CHECK constraints. The latter
 * are added by a NEW additive migration, never by editing historical files.
 *
 * Any unknown/partial shape stops BEFORE a ledger record is written. This
 * guard has no write operation of its own.
 */
final class SifUnregisteredDashboardSchemaGuard
{
    public const MIGRATION = '2026_10_11_000001_add_sif_panel_dashboard.sql';
    public const RECONCILIATION_MIGRATION = '2026_10_29_000001_reconcile_existing_dashboard_checks.sql';
    private const RECONCILIATION_SHA256 = 'ef299382e3e851b58a48955726733a5b238a6bb10732db070afa060c075ac97d';
    private const SOURCE_SHA256 = 'fce9f310d1233f3931589b50bb0addf7fc6456bcc71b619d9c7786c20569c33a';
    private const CREATE_RANGES = [[7,32],[36,51],[54,70],[73,83],[86,105]];
    /** Per-file/PDO progress only; not an execution ledger or lab bypass. */
    private array $ordinaryProgress = [];

    // One closed CHECK catalog complements the existing table catalog. These
    // are native MySQL8 renderings of the exact immutable CREATE clauses.
    private const CHECKS = [
        'chk_sif_panel_notification_severity' => ['sif_panel_notification', "(`SEVERITY` in (_utf8mb4'INFO',_utf8mb4'LOW',_utf8mb4'MEDIUM',_utf8mb4'HIGH',_utf8mb4'CRITICAL'))"],
        'chk_sif_panel_notification_status' => ['sif_panel_notification', "(`STATUS` in (_utf8mb4'ACTIVE',_utf8mb4'RESOLVED',_utf8mb4'WITHDRAWN'))"],
        'chk_sif_panel_target_channel' => ['sif_panel_notification_target', "(`CHANNEL` in (_utf8mb4'SIF_PANEL',_utf8mb4'INTRANET'))"],
        'chk_sif_panel_target_type' => ['sif_panel_notification_target', "(`TARGET_TYPE` in (_utf8mb4'USER',_utf8mb4'ROLE',_utf8mb4'ALL'))"],
        'chk_sif_panel_target_all' => ['sif_panel_notification_target', "((`TARGET_TYPE` <> _utf8mb4'ALL') or (`TARGET_KEY` = _utf8mb4'*'))"],
        'chk_sif_panel_user_state_channel' => ['sif_panel_notification_user_state', "(`CHANNEL` in (_utf8mb4'SIF_PANEL',_utf8mb4'INTRANET'))"],
        'chk_sif_dashboard_alert_operator' => ['sif_dashboard_alert_rule', "(`COMPARISON_OPERATOR` in (_utf8mb4'>',_utf8mb4'>=',_utf8mb4'<',_utf8mb4'<=',_utf8mb4'=',_utf8mb4'!='))"],
        'chk_sif_dashboard_alert_severity' => ['sif_dashboard_alert_rule', "(`SEVERITY` in (_utf8mb4'INFO',_utf8mb4'LOW',_utf8mb4'MEDIUM',_utf8mb4'HIGH',_utf8mb4'CRITICAL'))"],
    ];

    private const INDEXES = [
        'sif_panel_notification' => [
            'PRIMARY' => ['UUID_NOTIFICATION'],
            'uq_sif_panel_notification_event' => ['EVENT_KEY'],
            'idx_sif_panel_notification_feed' => ['STATUS', 'SEVERITY', 'PUBLISHED_AT'],
            'idx_sif_panel_notification_resource' => ['RESOURCE_TYPE', 'RESOURCE_ID'],
            'idx_sif_panel_notification_correlation' => ['CORRELATION_ID'],
        ],
        'sif_panel_notification_target' => [
            'PRIMARY' => ['ID'],
            'uq_sif_panel_target' => ['UUID_NOTIFICATION', 'CHANNEL', 'TARGET_TYPE', 'TARGET_KEY'],
            'idx_sif_panel_target_feed' => ['CHANNEL', 'TARGET_TYPE', 'TARGET_KEY', 'UUID_NOTIFICATION'],
        ],
        'sif_panel_notification_user_state' => [
            'PRIMARY' => ['ID'],
            'uq_sif_panel_user_state' => ['UUID_NOTIFICATION', 'CHANNEL', 'ACTOR_SOURCE', 'ACTOR_ID'],
            'idx_sif_panel_user_unread' => ['CHANNEL', 'ACTOR_SOURCE', 'ACTOR_ID', 'READ_AT'],
        ],
        'sif_dashboard_user_preference' => [
            'PRIMARY' => ['ID'],
            'uq_sif_dashboard_user' => ['ACTOR_SOURCE', 'ACTOR_ID', 'DASHBOARD_CODE'],
        ],
        'sif_dashboard_alert_rule' => [
            'PRIMARY' => ['UUID_RULE'],
            'uq_sif_dashboard_alert_rule_code' => ['RULE_CODE'],
            'idx_sif_dashboard_alert_metric' => ['ENABLED', 'METRIC_CODE'],
        ],
    ];

    // Canonical 2026-10-11 definitions, independently matched to the initial
    // five-table dump metadata. Tuple: type, nullable, default, EXTRA, charset, collation.
    private const COLUMNS = [
        'sif_panel_notification' => [
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'EVENT_KEY' => ['varchar(160)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SOURCE_COMPONENT' => ['varchar(60)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CATEGORY' => ['varchar(50)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SEVERITY' => ['varchar(20)', 'NO', 'INFO', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'STATUS' => ['varchar(20)', 'NO', 'ACTIVE', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TITLE' => ['varchar(180)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SUMMARY' => ['varchar(500)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RESOURCE_TYPE' => ['varchar(50)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RESOURCE_ID' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ROUTE_CODE' => ['varchar(80)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CORRELATION_ID' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'PUBLISHED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'RESOLVED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'EXPIRES_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_panel_notification_target' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CHANNEL' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TARGET_TYPE' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'TARGET_KEY' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
        ],
        'sif_panel_notification_user_state' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'UUID_NOTIFICATION' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CHANNEL' => ['varchar(20)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_SOURCE' => ['varchar(40)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_ID' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'READ_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'ACKNOWLEDGED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'DISMISSED_AT' => ['datetime(6)', 'YES', null, '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_dashboard_user_preference' => [
            'ID' => ['bigint unsigned', 'NO', null, 'auto_increment', null, null],
            'ACTOR_SOURCE' => ['varchar(40)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ACTOR_ID' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'DASHBOARD_CODE' => ['varchar(60)', 'NO', 'SIF_MAIN', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'SETTINGS_JSON' => ['json', 'NO', null, '', null, null],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
        'sif_dashboard_alert_rule' => [
            'UUID_RULE' => ['char(36)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'RULE_CODE' => ['varchar(80)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'METRIC_CODE' => ['varchar(80)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'COMPARISON_OPERATOR' => ['varchar(4)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'THRESHOLD_VALUE' => ['decimal(18,4)', 'NO', null, '', null, null],
            'WINDOW_MINUTES' => ['int unsigned', 'NO', '15', '', null, null],
            'SEVERITY' => ['varchar(20)', 'NO', 'HIGH', '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'ENABLED' => ['tinyint(1)', 'NO', '0', '', null, null],
            'COOLDOWN_MINUTES' => ['int unsigned', 'NO', '60', '', null, null],
            'CREATED_BY' => ['varchar(120)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'UPDATED_BY' => ['varchar(120)', 'YES', null, '', 'utf8mb4', 'utf8mb4_unicode_ci'],
            'CREATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', '', null, null],
            'UPDATED_AT' => ['datetime(6)', 'NO', 'CURRENT_TIMESTAMP(6)', 'on update CURRENT_TIMESTAMP(6)', null, null],
        ],
    ];

    /** Only the canonical prefix runner may supply finite DEV review authority. */
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    public static function supports(string $name): bool
    { return in_array($name,[self::MIGRATION,self::RECONCILIATION_MIGRATION],true); }

    /** Read-only preview; only the canonical runner can execute or record25. */
    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames = []): string
    {
        $actions = $this->executionStatements($db, $file, $selectedOriginalNames);
        return $actions === [] ? 'DO 0' : implode("\n\n", $actions);
    }

    /** Five SHA-bound CREATE chunks, with no parser, DROP, DML or ledger writes. */
    public function executionStatements(\PDO $db, string $file, array $selectedOriginalNames = []): array
    {
        if (basename($file) === self::RECONCILIATION_MIGRATION) {
            return $this->reconciliationStatements($db, $file, $selectedOriginalNames);
        }
        $state = $this->recoveryState($db, $file, $selectedOriginalNames);
        $lines = explode("\n", (string) file_get_contents($file));
        $actions = [];
        foreach (array_slice(self::CREATE_RANGES, count($state['present_tables'])) as [$first,$last]) {
            $actions[] = trim(implode("\n", array_slice($lines, $first-1, $last-$first+1)));
        }
        return $actions;
    }

    public function assertAfter(\PDO $db, string $file, array $selectedOriginalNames = []): void
    {
        $isReconciliation = basename($file) === self::RECONCILIATION_MIGRATION;
        if ($isReconciliation) $this->reconciliationSource($file);
        $state = $this->recoveryState($db, $isReconciliation ? dirname($file).'/'.self::MIGRATION : $file, $selectedOriginalNames);
        if ($isReconciliation && ($state['canonical_check_count'] !== 8 || !$state['reconciliation_ready'])) {
            throw new \RuntimeException('Dashboard88 incomplete or predecessor ledger not accredited');
        }
        if (count($state['present_tables']) !== count(self::COLUMNS)) {
            throw new \RuntimeException('Dashboard25 incomplete; no canonical ledger record permitted');
        }
    }

    /** Ordinary ADD/CREATE only; this never calls a laboratory transition API. */
    public function ordinaryExecutionStatements(\PDO $db,string $file): array
    {
        $state=$this->ordinaryState($db,$file,false);
        if (basename($file)===self::RECONCILIATION_MIGRATION) {
            $found=array_fill_keys($state['canonical_check_names'],true);$actions=[];
            foreach(self::CHECKS as$name=>[$table,$clause]) if(!isset($found[$name])) {
                $actions[]='ALTER TABLE `'.$table.'` ADD CONSTRAINT `'.$name.'` CHECK '.$clause;
            }
            return $actions;
        }
        $lines=explode("\n",(string)file_get_contents($file));$actions=[];
        foreach(array_slice(self::CREATE_RANGES,count($state['present_tables'])) as[$first,$last]) {
            $actions[]=trim(implode("\n",array_slice($lines,$first-1,$last-$first+1)));
        }
        return $actions;
    }

    /** Complete effects before the canonical runner records the source. */
    public function assertAfterOrdinary(\PDO $db,string $file): void
    {
        $this->ordinaryPostcondition($this->ordinaryState($db,$file,false),basename($file));
    }

    /** A stale runner snapshot cannot conceal removal of the actual record. */
    public function assertRegisteredOrdinary(\PDO $db,string $file): void
    {
        $this->ordinaryPostcondition($this->ordinaryState($db,$file,true),basename($file));
    }

    private function ordinaryPostcondition(array $state,string $name): void
    {
        if(count($state['present_tables'])!==5
            ||($name===self::RECONCILIATION_MIGRATION&&$state['canonical_check_count']!==8)) {
            throw new \RuntimeException('Dashboard ordinary complete physical postcondition absent');
        }
    }

    private function ordinaryState(\PDO $db,string $file,bool $requireRegistered): array
    {
        $name=basename($file);
        if(!self::supports($name)||!is_file($file)||is_link($file)
            ||!hash_equals($name===self::MIGRATION?self::SOURCE_SHA256:self::RECONCILIATION_SHA256,
                (string)hash_file('sha256',$file))) {
            throw new \RuntimeException('Dashboard ordinary immutable source differs');
        }
        $manifest=SifBaselineCheckContractManifest::load();$known=$manifest['source_files_sha256'];
        $predecessors=array_filter($known,static fn(string $key):bool=>strcmp($key,$name)<0,ARRAY_FILTER_USE_KEY);
        if(count($predecessors)!==($name===self::MIGRATION?82:145)) {
            throw new \RuntimeException('Dashboard ordinary closed predecessor catalogue differs');
        }
        $version=MigrationReadOnlyPdo::rows($db,'SELECT VERSION() AS DASHBOARD_MYSQL_VERSION');
        if($version!==[['DASHBOARD_MYSQL_VERSION'=>'8.0.40']]) {
            throw new \RuntimeException('Dashboard ordinary reviewed MySQL8.0.40 contract required');
        }
        $rows=MigrationReadOnlyPdo::rows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
        $applied=[];
        foreach($rows as$row){
            if(array_keys($row)!==['MIGRATION_FILE','SHA256']||!is_string($row['MIGRATION_FILE'])
                ||!is_string($row['SHA256'])||preg_match('/^[A-Za-z0-9_-]+\.sql$/D',$row['MIGRATION_FILE'])!==1
                ||preg_match('/^[a-f0-9]{64}$/D',$row['SHA256'])!==1||isset($applied[$row['MIGRATION_FILE']])) {
                throw new \RuntimeException('Dashboard ordinary canonical ledger row differs');
            }
            $key=$row['MIGRATION_FILE'];$hash=$row['SHA256'];
            if(isset($known[$key])){
                if(!hash_equals($known[$key],$hash)) throw new \RuntimeException('Dashboard ordinary canonical ledger SHA differs');
            }else{
                $path=dirname(__DIR__,2).'/database/migrations/'.$key;
                if(strcmp($key,'2026_10_30_000001_widen_uc090_reviewer_action_code.sql')<=0
                    ||!is_file($path)||is_link($path)||!hash_equals($hash,(string)hash_file('sha256',$path))
                    ||($key===$manifest['migration_file']&&!hash_equals($manifest['migration_sha256'],$hash))) {
                    throw new \RuntimeException('Dashboard ordinary unknown or changed successor source');
                }
            }
            $applied[$key]=$hash;
        }
        foreach($predecessors as$key=>$hash) if(($applied[$key]??null)!==$hash) {
            throw new \RuntimeException('Dashboard ordinary canonical predecessor absent or changed: '.$key);
        }
        $registered=isset($applied[$name]);
        if($requireRegistered&&!$registered) throw new \RuntimeException('Dashboard ordinary actual source record absent');
        if(!$registered) foreach($applied as$key=>$hash) if(strcmp($key,$name)>0) {
            throw new \RuntimeException('Dashboard ordinary successor cannot bridge a missing predecessor');
        }
        $ready=true;
        foreach($known as$key=>$hash) if(strcmp($key,self::RECONCILIATION_MIGRATION)<0&&($applied[$key]??null)!==$hash) $ready=false;
        $registered88=isset($applied[self::RECONCILIATION_MIGRATION]);
        if($registered88&&!$ready) throw new \RuntimeException('Dashboard ordinary registered88 predecessor gap');
        $state=$this->physicalState($db,['ready'=>$ready,'registered'=>$registered88]);
        if(($name===self::RECONCILIATION_MIGRATION&&!$ready)
            ||($registered&&count($state['present_tables'])!==5)) {
            throw new \RuntimeException('Dashboard ordinary physical predecessor is incomplete');
        }
        $key=spl_object_id($db).':'.$name;$prior=$this->ordinaryProgress[$key]??null;
        if($prior!==null&&($prior['table_definition_profile']!==$state['table_definition_profile']
            ||array_diff($prior['present_tables'],$state['present_tables'])!==[]
            ||array_diff($prior['canonical_check_names'],$state['canonical_check_names'])!==[])) {
            throw new \RuntimeException('Dashboard ordinary physical progress regressed');
        }
        $this->ordinaryProgress[$key]=$state;
        return $state;
    }

    /** Aggregate metadata only: never implies25 added CHECKs to existing tables. */
    public function inspectRecovery(\PDO $db, string $file, array $selectedOriginalNames = []): array
    { return $this->recoveryState($db, $file, $selectedOriginalNames); }

    private function recoveryState(\PDO $db, string $file, array $selected): array
    {
        if (basename($file) !== self::MIGRATION || is_link($file) || !is_file($file)
            || !hash_equals(self::SOURCE_SHA256, (string) hash_file('sha256', $file))) {
            throw new \RuntimeException('Dashboard25 immutable source changed');
        }
        if ($selected !== []) {
            $path = dirname(__DIR__,3).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json';
            if (is_link($path) || !is_file($path)
                || !hash_equals('c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5', (string) hash_file('sha256',$path))) {
                throw new \RuntimeException('Dashboard25 original plan changed');
            }
            $plan = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
            if (count($selected)<25) throw new \RuntimeException('Dashboard25 original prefix too short');
        }
        $schema = $db->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($schema) || (preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1
            && $this->devTransitionAuthority?->permitsSchema($schema) !== true)) {
            throw new \RuntimeException('Dashboard25 recovery is isolated-lab only');
        }
        $reconciliation = $this->reconciliationContext($db,$selected);
        return $this->physicalState($db,$reconciliation);
    }

    /** Same closed physical/data catalogue for bounded and ordinary callers. */
    private function physicalState(\PDO $db,array $reconciliation): array
    {
        $names = array_keys(self::COLUMNS);
        // Prove schema-wide visibility before interpreting absent table/CHECK
        // names. Ordinary assertBefore keeps its original narrower contract.
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$names,true);
        $in = implode(',',array_fill(0,count($names),'?'));
        $rows = $this->recoveryRows($db,"SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)",$names);
        $engines=[];
        foreach($rows as$row){
            if(array_keys($row)!==['TABLE_NAME','TABLE_TYPE','ENGINE','TABLE_COLLATION','CREATE_OPTIONS','TABLE_COMMENT'] || !in_array($row['TABLE_NAME'],$names,true)
                || isset($engines[$row['TABLE_NAME']]) || $row['TABLE_TYPE']!=='BASE TABLE' || $row['ENGINE']!=='InnoDB'
                || $row['CREATE_OPTIONS']!=='' || $row['TABLE_COMMENT']!=='') {
                throw new \RuntimeException('Dashboard25 table metadata differs');
            }
            $engines[$row['TABLE_NAME']]=$row['TABLE_COLLATION'];
        }
        $present=array_values(array_filter($names,static fn(string $n):bool=>isset($engines[$n])));
        if($present!==array_slice($names,0,count($present))) {
            throw new \RuntimeException('Dashboard25 nonprefix partial installation requires review');
        }
        $canonical=true;$legacy=count($present)===5;
        foreach($present as$name){
            $canonical=$canonical&&$engines[$name]==='utf8mb4_unicode_ci';
            $expectedLegacy=$name==='sif_dashboard_user_preference'?'utf8mb4_unicode_ci':'utf8mb4_0900_ai_ci';
            $legacy=$legacy&&$engines[$name]===$expectedLegacy;
        }
        if(!$canonical&&!$legacy) throw new \RuntimeException('Dashboard table default collation profile differs');
        $tableProfile=$canonical?'CANONICAL_CREATE':'LEGACY_INITIAL95';
        foreach($present as$name){
            $this->assertColumns($db,$name,self::COLUMNS[$name]);
            $this->assertIndexes($db,$name,self::INDEXES[$name]);
        }
        if($present!==[]) $this->assertForeignKeys($db,$present);
        $this->assertTriggersAbsent($db);
        $checkNames=array_keys(self::CHECKS);$checksIn=implode(',',array_fill(0,count($checkNames),'?'));
        $checkRows=$this->recoveryRows($db,"SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND ((t.TABLE_NAME IN ($in) AND t.CONSTRAINT_TYPE='CHECK')
              OR t.CONSTRAINT_NAME IN ($checksIn)) ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME",array_merge($names,$checkNames));
        $found=[];
        foreach($checkRows as$row){
            $name=$row['CONSTRAINT_NAME']??null;$spec=is_string($name)?(self::CHECKS[$name]??null):null;
            if(array_keys($row)!==['TABLE_NAME','CONSTRAINT_NAME','CONSTRAINT_TYPE','ENFORCED','CHECK_CLAUSE']
                || $spec===null || isset($found[$name]) || $row['TABLE_NAME']!==$spec[0]
                || !in_array($row['TABLE_NAME'],$present,true) || $row['CONSTRAINT_TYPE']!=='CHECK'
                || $row['ENFORCED']!=='YES' || !in_array($row['CHECK_CLAUSE'],[$spec[1],str_replace("'","\\'",$spec[1])],true)) {
                throw new \RuntimeException('Dashboard25 CHECK clause, name, scope or enforcement differs');
            }
            $found[$name]=true;
        }
        $expected=[];
        foreach(self::CHECKS as$name=>[$table]) if(in_array($table,$present,true))$expected[$name]=true;
        $legacy=count($present)===5&&$found===[];
        $reconciling=false;
        if(count($present)===5 && $reconciliation['ready'] && !$reconciliation['registered']) {
            $prefix=array_fill_keys(array_slice(array_keys(self::CHECKS),0,count($found)),true);
            $reconciling=array_diff_key($found,$prefix)===[] && array_diff_key($prefix,$found)===[];
        }
        if(!$legacy && !$reconciling && array_diff_key($expected,$found)!==[]) {
            throw new \RuntimeException('Dashboard25 mixed or incomplete CHECK profile requires review');
        }
        if($reconciliation['registered'] && (count($present)!==5 || count($found)!==8)) {
            throw new \RuntimeException('Dashboard88 registered CHECK contract regressed');
        }
        $this->assertCompatibleRows($db,$present);
        return ['table_definition_profile'=>$tableProfile,'profile'=>$legacy?'LEGACY_ZERO_CHECKS_DEFERRED_TO_88':(count($present)===5?'CANONICAL_COMPLETE'
                :($present===[]?'FRESH_NOT_CREATED':'FRESH_CANONICAL_PREFIX')),
            // Stable throughout a fresh CREATE prefix and its replay. An
            // all-zero legacy profile must never replace a reviewed fresh
            // installation merely because every CHECK disappeared later.
            'review_binding_profile'=>($legacy || ($reconciling && count($found)<8))?'LEGACY_ZERO_CHECKS':'CANONICAL_CREATION_OR_COMPLETE',
            'present_tables'=>$present,'canonical_check_count'=>count($found),
            'deferred_check_count'=>$legacy?8:0,'source25_creates_checks_on_existing_tables'=>false,
            'later88_integrated_or_applied'=>$reconciliation['registered'],
            'reconciliation_ready'=>$reconciliation['ready'], 'reconciliation_registered'=>$reconciliation['registered'],
            'canonical_check_names'=>array_keys($found),'application_allowed'=>false];
    }

    /** Source88 is ADD-only; its eight fixed effects are compared by clause, not name. */
    private function reconciliationSource(string $file): void
    {
        if (basename($file)!==self::RECONCILIATION_MIGRATION || is_link($file) || !is_file($file)
            || !hash_equals(self::RECONCILIATION_SHA256,(string)hash_file('sha256',$file))) {
            throw new \RuntimeException('Dashboard88 immutable source changed');
        }
    }

    private function reconciliationContext(\PDO $db,array $selected): array
    {
        $none=['ready'=>false,'registered'=>false];
        if (!in_array(self::RECONCILIATION_MIGRATION,$selected,true)) return $none;
        $this->reconciliationSource(dirname(__DIR__,2).'/database/migrations/'.self::RECONCILIATION_MIGRATION);
        $rows=$this->recoveryRows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration',[]);
        $applied=[];
        foreach($rows as$row){
            if(array_keys($row)!==['MIGRATION_FILE','SHA256'] || !is_string($row['MIGRATION_FILE'])
                || !is_string($row['SHA256']) || isset($applied[$row['MIGRATION_FILE']])) {
                throw new \RuntimeException('Dashboard88 ledger metadata invalid');
            }
            $applied[$row['MIGRATION_FILE']]=$row['SHA256'];
        }
        $ready=true;
        foreach(array_slice($selected,0,87) as$name){
            $source=dirname(__DIR__,2).'/database/migrations/'.$name;
            if(isset($applied[$name])){
                if(is_link($source)||!is_file($source)||!hash_equals((string)hash_file('sha256',$source),$applied[$name])) {
                    throw new \RuntimeException('Dashboard88 predecessor source SHA drift');
                }
            }else $ready=false;
        }
        $registered=isset($applied[self::RECONCILIATION_MIGRATION]);
        if($registered && (!hash_equals(self::RECONCILIATION_SHA256,$applied[self::RECONCILIATION_MIGRATION]) || !$ready)) {
            throw new \RuntimeException('Dashboard88 ledger producer invalid');
        }
        return ['ready'=>$ready,'registered'=>$registered];
    }

    private function reconciliationStatements(\PDO $db,string $file,array $selected): array
    {
        $this->reconciliationSource($file);
        if(!in_array(self::RECONCILIATION_MIGRATION,$selected,true)) throw new \RuntimeException('Dashboard88 not selected');
        $state=$this->recoveryState($db,dirname($file).'/'.self::MIGRATION,$selected);
        if(!$state['reconciliation_ready']) {
            // Forecast only: source25 may create canonical CHECKs first. The
            // runner requalifies every predecessor and complete file at use.
            return [];
        }
        if(count($state['present_tables'])!==5) throw new \RuntimeException('Dashboard88 tables missing');
        $found=array_fill_keys($state['canonical_check_names'],true);$actions=[];
        foreach(self::CHECKS as$name=>[$table,$clause]) {
            if(!isset($found[$name])) $actions[]='ALTER TABLE `'.$table.'` ADD CONSTRAINT `'.$name.'` CHECK '.$clause;
        }
        return $actions;
    }

    private function recoveryRows(\PDO $db,string $sql,array $params): array
    {
        return MigrationReadOnlyPdo::rows($db,$sql,$params);
    }

    public function assertBefore(\PDO $db): void
    {
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)"
        );
        $statement->execute($names);
        $engineByTable = $statement->fetchAll(\PDO::FETCH_KEY_PAIR);

        // Fresh install: the original CREATE statement supplies all 5 tables.
        if ($engineByTable === []) {
            return;
        }
        if (count($engineByTable) !== count($names)) {
            throw new \RuntimeException('SIF dashboard is partially installed; reconcile manually before migration');
        }
        $this->assertTriggerVisibility($db);
        foreach ($names as $name) {
            if (strcasecmp((string) ($engineByTable[$name] ?? ''), 'InnoDB') !== 0) {
                throw new \RuntimeException('SIF dashboard table is not InnoDB: ' . $name);
            }
            $this->assertColumns($db, $name, self::COLUMNS[$name]);
            $this->assertIndexes($db, $name, self::INDEXES[$name]);
        }
        $this->assertForeignKeys($db);
        $this->assertTriggersAbsent($db);
        // The DEV source had no CHECKs. If another environment has an
        // unregistered, divergent set, stop; never silently treat it as applied.
        if (MigrationReadOnlyPdo::count($db,
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)
               AND CONSTRAINT_TYPE='CHECK'",$names) !== 0) {
            throw new \RuntimeException('Unregistered SIF dashboard has CHECKs requiring manual clause reconciliation');
        }
        $this->assertCompatibleRows($db,array_keys(self::COLUMNS));
    }

    private function assertCompatibleRows(\PDO $db,array $tables): void
    {
        $invalid = [
            'sif_panel_notification'=>"SELECT COUNT(*) FROM sif_panel_notification WHERE
              SEVERITY NOT IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')
              OR STATUS NOT IN ('ACTIVE','RESOLVED','WITHDRAWN')",
            'sif_panel_notification_target'=>"SELECT COUNT(*) FROM sif_panel_notification_target WHERE
              CHANNEL NOT IN ('SIF_PANEL','INTRANET')
              OR TARGET_TYPE NOT IN ('USER','ROLE','ALL')
              OR (TARGET_TYPE='ALL' AND TARGET_KEY<>'*')",
            'sif_panel_notification_user_state'=>"SELECT COUNT(*) FROM sif_panel_notification_user_state
              WHERE CHANNEL NOT IN ('SIF_PANEL','INTRANET')",
            'sif_dashboard_alert_rule'=>"SELECT COUNT(*) FROM sif_dashboard_alert_rule WHERE
              COMPARISON_OPERATOR NOT IN ('>','>=','<','<=','=','!=')
              OR SEVERITY NOT IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')",
        ];
        foreach ($invalid as $table=>$sql) {
            if(!in_array($table,$tables,true))continue;
            if (MigrationReadOnlyPdo::count($db,$sql) !== 0) {
                throw new \RuntimeException('Pre-existing SIF dashboard contains invalid rows');
            }
        }
        // A physically present FK does not prove old rows were checked when
        // they were loaded. Never infer historical integrity from its name.
        foreach (['sif_panel_notification_target','sif_panel_notification_user_state'] as $child) {
            if (!in_array($child,$tables,true)) continue;
            $sql='SELECT COUNT(*) FROM '.$child.' AS child_row WHERE NOT EXISTS '
                .'(SELECT 1 FROM sif_panel_notification AS parent_row '
                .'WHERE parent_row.UUID_NOTIFICATION=child_row.UUID_NOTIFICATION)';
            if (MigrationReadOnlyPdo::count($db,$sql) !== 0) {
                throw new \RuntimeException('Pre-existing SIF dashboard contains FK orphans: '.$child);
            }
        }
    }

    private function assertColumns(\PDO $db, string $table, array $expected): void
    {
        $s = $db->prepare(
            'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
                    CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION,COLUMN_COMMENT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION'
        );
        $s->execute([$table]);
        $actual = $s->fetchAll(\PDO::FETCH_ASSOC);
        if (array_column($actual, 'COLUMN_NAME') !== array_keys($expected)) {
            throw new \RuntimeException('Dashboard column names/order drift: ' . $table);
        }
        foreach ($actual as $column) {
            [$type, $nullable, $default, $extra, $charset, $collation] = $expected[$column['COLUMN_NAME']];
            foreach (['COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA',
                'CHARACTER_SET_NAME','COLLATION_NAME','GENERATION_EXPRESSION','COLUMN_COMMENT'] as $property) {
                if (!array_key_exists($property, $column)) {
                    throw new \RuntimeException('Dashboard column metadata missing: ' . $table);
                }
            }
            if ($this->columnType($column['COLUMN_TYPE']) !== $this->columnType($type)
                || $column['IS_NULLABLE'] !== $nullable
                || !$this->sameDefault($column['COLUMN_DEFAULT'], $default)
                || $this->columnExtra($column['EXTRA'], $default) !== $extra
                || $column['CHARACTER_SET_NAME'] !== $charset
                || $column['COLLATION_NAME'] !== $collation
                || $column['GENERATION_EXPRESSION'] !== '' || $column['COLUMN_COMMENT'] !== ''
            ) {
                throw new \RuntimeException('Dashboard column definition drift: ' . $table . '.' . $column['COLUMN_NAME']);
            }
        }
    }

    /** Ignore integer display width only; storage type/range and unsigned remain exact. */
    private function columnType(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        $value = preg_replace(['/\s*\(\s*/', '/\s*,\s*/', '/\s*\)/'], ['(', ',', ')'], $value) ?? '';
        if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?( unsigned)?$/D', $value, $match) === 1) {
            return $match[1] . ($match[2] ?? '');
        }
        return $value;
    }

    private function sameDefault(mixed $actual, ?string $expected): bool
    {
        if ($expected === 'CURRENT_TIMESTAMP(6)') {
            return is_string($actual)
                && preg_match('/^current_timestamp\s*\(\s*6\s*\)$/iD', $actual) === 1;
        }
        return $actual === $expected;
    }

    /** DEFAULT_GENERATED is a MySQL metadata marker, not another default or effect. */
    private function columnExtra(mixed $value, ?string $default): ?string
    {
        if (!is_string($value)) return null;
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        if ($default === 'CURRENT_TIMESTAMP(6)') {
            if (substr_count($value, 'default_generated') > 1) return null;
            $value = trim(preg_replace('/\bdefault_generated\b/', '', $value) ?? '');
        }
        $value = preg_replace('/current_timestamp\s*\(\s*6\s*\)/', 'CURRENT_TIMESTAMP(6)', $value) ?? '';
        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    private function assertForeignKeys(\PDO $db,?array $tables=null): void
    {
        $names = $tables??array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        $statement = $db->prepare(
            "SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,
                    k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
                    (BINARY k.REFERENCED_TABLE_SCHEMA=BINARY DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME
              AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
             WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME IN ($in)
               AND k.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION"
        );
        $statement->execute($names);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            if ((int) ($row['SAME_SCHEMA'] ?? 0) !== 1
                || !in_array($row['UPDATE_RULE'] ?? null, ['RESTRICT','NO ACTION'], true)
                || !in_array($row['DELETE_RULE'] ?? null, ['RESTRICT','NO ACTION'], true)
                || (int) ($row['ORDINAL_POSITION'] ?? 0) !== 1
            ) {
                throw new \RuntimeException('Pre-existing SIF dashboard foreign-key scope/rule drift');
            }
            $actual[] = [$row['TABLE_NAME'], $row['CONSTRAINT_NAME'], $row['COLUMN_NAME'],
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME']];
        }
        $expected = array_values(array_filter([
            ['sif_panel_notification_target','fk_sif_panel_target_notification',
                'UUID_NOTIFICATION','sif_panel_notification','UUID_NOTIFICATION'],
            ['sif_panel_notification_user_state','fk_sif_panel_user_state_notification',
                'UUID_NOTIFICATION','sif_panel_notification','UUID_NOTIFICATION'],
        ],static fn(array $row):bool=>in_array($row[0],$names,true)));
        if ($actual !== $expected) {
            throw new \RuntimeException('Pre-existing SIF dashboard foreign-key drift');
        }
    }

    private function assertIndexes(\PDO $db, string $table, array $expected): void
    {
        $s = $db->prepare(
            'SELECT INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART,INDEX_TYPE,
                    COLLATION,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX'
        );
        $s->execute([$table]);
        $found = [];
        foreach ($s->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $indexName = (string) $row['INDEX_NAME'];
            $shouldBeUnique = $indexName === 'PRIMARY' || str_starts_with($indexName, 'uq_');
            if (((int) $row['NON_UNIQUE'] === 0) !== $shouldBeUnique) {
                throw new \RuntimeException('Dashboard index uniqueness drift: ' . $table);
            }
            if (!array_key_exists('SUB_PART', $row) || $row['SUB_PART'] !== null
                || ($row['INDEX_TYPE'] ?? null) !== 'BTREE' || ($row['COLLATION'] ?? null) !== 'A'
                || ($row['IS_VISIBLE'] ?? null) !== 'YES'
                || !array_key_exists('EXPRESSION', $row) || $row['EXPRESSION'] !== null
                || (int) ($row['SEQ_IN_INDEX'] ?? 0) !== count($found[$indexName] ?? []) + 1
            ) {
                throw new \RuntimeException('Dashboard index physical definition drift: ' . $table);
            }
            $found[$indexName][] = $row['COLUMN_NAME'];
        }
        ksort($found);
        ksort($expected);
        if ($found !== $expected) {
            throw new \RuntimeException('Dashboard index structure drift: ' . $table);
        }
    }

    private function assertTriggersAbsent(\PDO $db): void
    {
        $names = array_keys(self::COLUMNS);
        $in = implode(',', array_fill(0, count($names), '?'));
        if (MigrationReadOnlyPdo::count($db,
            "SELECT COUNT(*) FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($in)",$names) !== 0) {
            throw new \RuntimeException('Unregistered SIF dashboard has unexpected triggers');
        }
    }

    /** Shared direct-grant policy; role-only and unknown visibility stay blocked. */
    private function assertTriggerVisibility(\PDO $db): void
    {
        (new DirectTriggerMetadataVisibility())->assertForTables($db, array_keys(self::COLUMNS));
    }
}
