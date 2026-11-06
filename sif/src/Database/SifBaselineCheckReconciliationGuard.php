<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * SELECT-only qualification of the final CHECK contracts from registered58.
 *
 * Reuses the original producer history rather than restoring superseded
 * clauses. Only missing exact-name constraints produce ADD-only statements.
 * MigrationRunner owns authorization, serialization, progress and its ledger.
 * No row repair, DROP, permissive state, grant, trigger or fiscal service.
 */
final class SifBaselineCheckReconciliationGuard
{
    public const MIGRATION='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
    public const SOURCE_SHA256='56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987';
    private const MANIFEST_SHA256='9edfd317f49d57bd01a5cf869fe9132848b19336f009d1e90edd01c6602ec722';

    public static function supports(string $name): bool { return $name===self::MIGRATION; }

    /**
     * The selected90 read-only review may observe exactly one predecessor CHECK
     * produced by registered source58 and replaced by selected step1. This is
     * NOT permission to adopt it as the final CHECK or to execute any SQL.
     */
    public function inspectSelectedPrefix(\PDO $db, array $selected): array
    {
        $this->selected($selected);
        return $this->inspect($db, true);
    }

    /** Complete catalogue inspection; never executes any returned ADD. */
    public function inspect(\PDO $db, bool $selectedPrefixReview = false): array
    {
        $manifest=$this->manifest();
        $version=$this->rows($db,'SELECT VERSION() AS BASELINE_CHECK_MYSQL_VERSION');
        $this->need($version===[['BASELINE_CHECK_MYSQL_VERSION'=>'8.0.40']],
            'native CHECK contracts require reviewed MySQL8.0.40');
        $tables=array_keys($manifest['tables']);
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$tables,true);
        $marks=implode(',',array_fill(0,count($tables),'?'));
        $this->need($this->rows($db,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($marks)",$tables)===[],
            'baseline CHECK target trigger requires separate qualification');
        foreach ($manifest['tables'] as $table=>$profile) {
            $this->identifier($table);
            $actual=$this->rows($db,'SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT
                FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            $this->need($actual===[$profile['table']], 'table engine/default/options/comment differs: '.$table);
            $columns=[];
            foreach ($this->rows($db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
                GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]) as $row) {
                if (isset($profile['columns'][$row['COLUMN_NAME']])) $columns[$row['COLUMN_NAME']]=$row;
            }
            $this->need($columns===$profile['columns'], 'referenced columns absent or divergent: '.$table);
        }
        $byName=[];
        foreach ($manifest['checks'] as $check) $byName[$check['name']]=$check;
        $names=array_keys($byName);$marks=implode(',',array_fill(0,count($names),'?'));
        $actual=$this->rows($db,"SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.CONSTRAINT_NAME IN ($marks)
            ORDER BY t.CONSTRAINT_NAME,t.TABLE_NAME",$names);
        $present=[];$predecessors=[];
        foreach ($actual as $row) {
            $name=$row['CONSTRAINT_NAME'];$check=$byName[$name]??null;
            $this->need(is_array($check)&&!isset($present[$name])&&!isset($predecessors[$name])
                &&$row['TABLE_NAME']===$check['table']&&$row['CONSTRAINT_TYPE']==='CHECK'
                &&$row['ENFORCED']==='YES', 'schema-wide name collision/type/enforcement differs: '.$name);
            if ($this->nativeClause($row['CHECK_CLAUSE'])!==$this->nativeClause($check['native_check_clause'])) {
                $this->need($selectedPrefixReview
                    && $this->qualifiedOriginalUsocPredecessor($db,$row,$check,$manifest),
                    'existing CHECK clause differs from latest producer: '.$check['table'].'.'.$name);
                $predecessors[$name]=true;
                continue;
            }
            $present[$name]=true;
        }
        $this->qualifyExistingFundScope($db,$tables,$names,$manifest);
        $presentNames=[];$missingNames=[];$violations=[];
        // Qualify ALL53 predicates before exposing the first ALTER. In
        // particular pre-existing historical fund/provenance rows are scanned.
        foreach ($manifest['checks'] as $check) {
            $table=$this->identifier($check['table']);$name=$this->identifier($check['name']);
            $predicate=$check['predicate_sql'];
            $count=$this->rows($db,"SELECT COUNT(*) AS VIOLATING_ROWS FROM `$table` WHERE NOT ($predicate)");
            $this->need(count($count)===1&&array_keys($count[0])===['VIOLATING_ROWS']
                &&is_int($count[0]['VIOLATING_ROWS'])&&$count[0]['VIOLATING_ROWS']>=0,
                'CHECK data visibility/count is not qualified');
            $violations[$name]=$count[0]['VIOLATING_ROWS'];
            $this->need($count[0]['VIOLATING_ROWS']===0,
                'pre-existing data violates CHECK: '.$table.'.'.$name.'; leave in REVIEW without overwriting');
            if (isset($present[$name])) $presentNames[]=$name;
            elseif (!isset($predecessors[$name])) $missingNames[]=$name;
        }
        sort($presentNames,SORT_STRING);sort($missingNames,SORT_STRING);
        $predecessorNames=array_keys($predecessors);sort($predecessorNames,SORT_STRING);
        return ['format'=>'PRISMA_SIF_BASELINE_CHECK_INSPECTION_V1','read_only'=>true,
            'migration_file'=>self::MIGRATION,'source_sha256'=>self::SOURCE_SHA256,
            'catalogue_sha256'=>self::MANIFEST_SHA256,'expected_count'=>53,'expected_check_count'=>53,'checked_table_count'=>19,
            'present_names'=>$presentNames,'missing_names'=>$missingNames,
            'present_count'=>count($presentNames),'missing_count'=>count($missingNames),
            'qualified_predecessor_names'=>$predecessorNames,'qualified_predecessor_count'=>count($predecessorNames),
            'violation_counts'=>$violations,'sql_writes_performed'=>false,'ledger_written'=>false];
    }

    public function executionSql(\PDO $db,string $file,array $selected=[]): string
    {
        $actions=$this->executionStatements($db,$file,$selected);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
    }

    /** Missing CHECKs are grouped into one atomic ADD-only ALTER per table. */
    public function executionStatements(\PDO $db,string $file,array $selected=[]): array
    {
        $this->source($file);$this->selected($selected);
        $state=$selected===[]?$this->inspect($db):$this->inspectSelectedPrefix($db,$selected);
        $missing=array_fill_keys($state['missing_names'],true);$groups=[];$actions=[];
        foreach ($this->manifest()['checks'] as $check) if (isset($missing[$check['name']])) {
            $prefix='ALTER TABLE `'.$check['table'].'` ';
            // manifest() already proves the complete literal identity. Strip
            // only this known prefix and its terminal semicolon; no SQL parser
            // or expression rewriting is introduced by table grouping.
            $groups[$check['table']][]=substr($check['add_sql'],strlen($prefix),-1);
        }
        foreach ($groups as $table=>$clauses) $actions[]='ALTER TABLE `'.$table.'` '.implode(",\n    ",$clauses).';';
        return $actions;
    }

    public function assertAfter(\PDO $db,string $file,array $selected=[]): void
    {
        $this->source($file);$this->selected($selected);$state=$this->inspect($db);
        $this->need($state['missing_count']===0&&$state['present_count']===53,
            'complete latest-producer CHECK contract absent; canonical ledger must not advance');
    }

    /**
     * Only the USOC CHECK from registered source58 can be a selected90
     * predecessor. Its successor is step1 and must NOT be in the ledger yet.
     * An interrupted DDL, an unknown CHECK, or missing source58 is REVIEW.
     */
    private function qualifiedOriginalUsocPredecessor(\PDO $db,array $row,array $check,array $manifest): bool
    {
        $previous='2026_10_02_000032_add_usoc_lifecycle_execution.sql';
        $successor='2026_10_02_000033_allow_usoc_course_change_execution.sql';
        $previousHash='62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c';
        $successorHash='6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980';
        if ($row['TABLE_NAME']!=='usoc_lifecycle_execution'
            ||$row['CONSTRAINT_NAME']!=='chk_usoc_lifecycle_operation'
            ||$check['name']!=='chk_usoc_lifecycle_operation'
            ||($check['final_producer']['migration_file']??null)!==$successor
            ||($check['final_producer']['sha256']??null)!==$successorHash
            ||($manifest['source_files_sha256'][$previous]??null)!==$previousHash
            ||($manifest['source_files_sha256'][$successor]??null)!==$successorHash
            ||$this->nativeClause($row['CHECK_CLAUSE'])!=="(`OPERATION` = _utf8mb4'CANCELLATION')") return false;
        $ledger=$this->rows($db,
            'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE IN (?,?) ORDER BY MIGRATION_FILE',
            [$previous,$successor]);
        $this->need($ledger===[['MIGRATION_FILE'=>$previous,'SHA256'=>$previousHash]],
            'USOC predecessor requires registered source58 and pending successor1');
        // Reuse the original source1 predecessor guard for its closed native
        // serialization, OPERATION column contract, and empty USOC history.
        (new Uc010MigrationSafetyGuard())->assertBefore($db,$successor);
        return true;
    }

    /** The one unrelated CHECK on these19 tables belongs to source57. */
    private function qualifyExistingFundScope(\PDO $db,array $tables,array $baselineNames,array $manifest): void
    {
        $tableMarks=implode(',',array_fill(0,count($tables),'?'));
        $nameMarks=implode(',',array_fill(0,count($baselineNames),'?'));
        $extra=$this->rows($db,"SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' AND TABLE_NAME IN ($tableMarks)
              AND CONSTRAINT_NAME NOT IN ($nameMarks) ORDER BY TABLE_NAME,CONSTRAINT_NAME",[...$tables,...$baselineNames]);
        foreach ($extra as $row) {
            $this->need($row===['TABLE_NAME'=>'enrollment_fund_movement','CONSTRAINT_NAME'=>'chk_fund_transfer_invoice_scope'],
                'unrelated CHECK on baseline target requires separate qualification');
        }
        $source57=UsocFundScopeMigrationGuard::MIGRATION;
        $registered=$this->rows($db,'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?',[$source57]);
        $this->need($registered===[]||(count($registered)===1
            &&($manifest['source_files_sha256'][$source57]??null)===$registered[0]['SHA256']),
            'known source57 ledger hash differs');
        $columns=$this->rows($db,"SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement'
              AND COLUMN_NAME IN ('SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA') ORDER BY ORDINAL_POSITION");
        if ($extra===[]&&$registered===[]&&$columns===[]) return; // initial95 planning only
        // A name alone is never adoption authority: reuse the complete source57
        // physical adapter for columns, parent key, indexes, FKs and CHECK.
        (new UsocFundScopeMigrationGuard())->assertAfter($db);
        $predicate="(SOURCE_UUID_FACTURA IS NULL AND DESTINATION_UUID_FACTURA IS NULL)
            OR (MOVEMENT_TYPE='INTERNAL_TRANSFER' AND SOURCE_UUID_FACTURA IS NOT NULL AND DESTINATION_UUID_FACTURA IS NOT NULL)";
        $this->zero($db,"SELECT COUNT(*) AS VIOLATING_ROWS FROM enrollment_fund_movement WHERE NOT ($predicate)",
            'known source57 CHECK data differs');
        foreach (['SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $column) {
            $this->zero($db,"SELECT COUNT(*) AS VIOLATING_ROWS FROM enrollment_fund_movement c
                WHERE c.`$column` IS NOT NULL AND NOT EXISTS(SELECT 1 FROM factura p WHERE p.UUID_FACTURA=c.`$column`)",
                'known source57 invoice scope orphan');
        }
    }

    private function zero(\PDO $db,string $sql,string $reason): void
    {
        $rows=$this->rows($db,$sql);
        $this->need($rows===[['VIOLATING_ROWS'=>0]],$reason);
    }

    private function selected(array $selected): void
    {
        if ($selected!==[]) {
            Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
            $this->need(count($selected)===90&&$selected[89]===self::MIGRATION,
                'baseline reconciliation requires exact selected90 prefix');
        }
    }

    private function manifest(): array
    {
        $m=SifBaselineCheckContractManifest::load();
        $this->source(dirname(__DIR__,2).'/database/migrations/'.self::MIGRATION);
        return $m;
    }

    private function source(string $file): void
    {
        $this->need(basename($file)===self::MIGRATION&&is_file($file)&&!is_link($file)
            &&hash_equals(self::SOURCE_SHA256,(string)hash_file('sha256',$file)),
            'immutable reconciliation source SHA differs');
    }

    private function nativeClause(mixed $value): string
    {
        $this->need(is_string($value),'CHECK clause is not visible');
        // Only native INFORMATION_SCHEMA quote-boundary serialization is
        // decoded. The53 source expressions contain no literal backslashes.
        // One native quote-boundary escape is a serialization variant. Repeated
        // decoding would erase a literal trailing backslash and adopt a
        // materially different CHECK. The closed catalogue contains none.
        $value=str_replace("\\'","'",$value);
        $this->need(!str_contains($value,'\\'),'unsupported CHECK quote serialization');
        return $value;
    }

    private function identifier(mixed $name): string
    {
        $this->need(is_string($name)&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)===1,'invalid closed baseline identifier');return $name;
    }

    private function rows(\PDO $db,string $sql,array $params=[]): array
    {
        $s=$db->prepare($sql);$this->need($s instanceof \PDOStatement&&$s->execute($params)===true,'SELECT-only baseline metadata query failed');
        $r=$s->fetchAll(\PDO::FETCH_ASSOC);$this->need(is_array($r)&&array_is_list($r),'baseline metadata result is not qualified');return $r;
    }

    private function need(bool $ok,string $reason): void
    { if (!$ok) throw new \RuntimeException('SIF baseline CHECK reconciliation REVIEW: '.$reason); }
}
