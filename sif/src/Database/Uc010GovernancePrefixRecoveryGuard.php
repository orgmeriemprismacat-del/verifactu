<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Closed additive recovery of UC010 steps9/11/12/13/14; SELECT-only planner. */
final class Uc010GovernancePrefixRecoveryGuard
{
    private const SOURCES = [
        '2026_10_08_000001_harden_uc010_declaration_immutability.sql'=>'70bcc275ed71b714fbc7e56d4cdeee4345acf0bd8b6447d928442aa474af1bac',
        '2026_10_08_000002_harden_uc010_single_activation.sql'=>'da67c60c72140a96da4144ac03d3cf4fe5ab3038a2bd7fc2789304ce368ce249',
        '2026_10_08_000003_normalize_uc010_declaration_status.sql'=>'b5f49757b5a591b14f20ba5f6b0041a1b4332c60673921509d49e11ff2019b78',
        '2026_10_08_000004_harden_uc010_state_pointer.sql'=>'62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0',
        '2026_10_08_000005_harden_uc010_version_state_machine.sql'=>'89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d',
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
    ];
    private const BASE_SOURCES = [
        '2026_10_04_000001_harden_uc010_version_governance.sql'=>'600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92',
        '2026_10_04_000002_harden_uc010_singleton_state.sql'=>'704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a',
    ];

    public static function supports(string $name): bool { return isset(self::SOURCES[$name]); }

    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames=[]): string
    {
        $actions=$this->actions($db,$file,$selectedOriginalNames);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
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
        $contracts=$this->selectedContracts($selectedOriginalNames);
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
        if (count($selectedOriginalNames)>=9) $this->emptyGovernance($db);
    }

    private function actions(\PDO $db, string $file, array $selected): array
    {
        $name=basename($file);
        $this->need(self::supports($name),'unsupported immutable source');
        $fragment=$this->source($file,self::SOURCES[$name]);
        if ($selected!==[]) {
            $this->selected($selected);
            $this->need(in_array($name,$selected,true),'source is outside selected original prefix');
        }
        $this->emptyGovernance($db);
        $contracts=$this->selectedContracts($selected===[]?[$name]:$selected);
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
        $this->need(array_is_list($names)&&count($names)>=1&&count($names)<=14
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
            default=>[],
        };
        return $this->contracts($fragment,$definitions);
    }

    private function selectedContracts(array $names): array
    {
        $result=[];
        foreach ($names as $name) if (self::supports($name)) {
            foreach ($this->contractsFor($name) as $key=>$contract) {
                $this->need(!isset($result[$key])||$result[$key]===$contract,'selected canonical trigger contracts disagree');
                $result[$key]=$contract;
            }
        }
        return $result;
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
                'body'=>rtrim(substr($sql,$offset+strlen($anchor)),';')];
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
            &&in_array($row['ACTION_ORDER'],[1,'1'],true)&&$row['ACTION_ORIENTATION']==='ROW',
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
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);$this->need(is_array($rows)&&array_is_list($rows),'metadata result is not qualified');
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
