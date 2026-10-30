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

    /** Complete catalogue inspection; never executes any returned ADD. */
    public function inspect(\PDO $db): array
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
        $present=[];
        foreach ($actual as $row) {
            $name=$row['CONSTRAINT_NAME'];$check=$byName[$name]??null;
            $this->need(is_array($check)&&!isset($present[$name])
                &&$row['TABLE_NAME']===$check['table']&&$row['CONSTRAINT_TYPE']==='CHECK'
                &&$row['ENFORCED']==='YES', 'schema-wide name collision/type/enforcement differs: '.$name);
            $this->need($this->nativeClause($row['CHECK_CLAUSE'])===$this->nativeClause($check['native_check_clause']),
                'existing CHECK clause differs from latest producer: '.$check['table'].'.'.$name);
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
            if (isset($present[$name])) $presentNames[]=$name;else $missingNames[]=$name;
        }
        sort($presentNames,SORT_STRING);sort($missingNames,SORT_STRING);
        return ['format'=>'PRISMA_SIF_BASELINE_CHECK_INSPECTION_V1','read_only'=>true,
            'migration_file'=>self::MIGRATION,'source_sha256'=>self::SOURCE_SHA256,
            'catalogue_sha256'=>self::MANIFEST_SHA256,'expected_count'=>53,'expected_check_count'=>53,'checked_table_count'=>19,
            'present_names'=>$presentNames,'missing_names'=>$missingNames,
            'present_count'=>count($presentNames),'missing_count'=>count($missingNames),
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
        $state=$this->inspect($db);$missing=array_fill_keys($state['missing_names'],true);$groups=[];$actions=[];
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
        $path=__DIR__.'/sif-baseline-check-contracts.json';
        $this->need(is_file($path)&&!is_link($path)
            &&hash_equals(self::MANIFEST_SHA256,(string)hash_file('sha256',$path)), 'closed baseline catalogue SHA drift');
        $m=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $this->need(($m['format']??null)==='PRISMA_CLOSED_BASELINE_CHECK_RECONCILIATION_V1'
            &&($m['mysql_capture_version']??null)==='8.0.40'
            &&($m['migration_file']??null)===self::MIGRATION&&($m['migration_sha256']??null)===self::SOURCE_SHA256
            &&count($m['checks']??[])===53&&count($m['tables']??[])===19
            &&count($m['source_files_sha256']??[])===147
            &&count($m['original58_baseline_sources']??[])===58, 'closed baseline catalogue shape/identity differs');
        $seen=[];
        foreach ($m['checks'] as $check) {
            $this->identifier($check['name']);$this->identifier($check['table']);
            $this->need(!isset($seen[$check['name']])&&isset($m['tables'][$check['table']])
                &&$check['referenced_columns']!==[]&&$check['enforced']==='YES'
                &&is_string($check['native_check_clause'])&&is_string($check['predicate_sql'])
                &&!str_contains($check['predicate_sql'],'\\')
                &&$check['add_sql']==='ALTER TABLE `'.$check['table'].'` ADD CONSTRAINT `'.$check['name'].'` CHECK ('.$check['predicate_sql'].');',
                'closed baseline CHECK expression/add identity differs');
            $seen[$check['name']]=true;
        }
        foreach ($m['source_files_sha256'] as $name=>$hash) {
            $file=dirname(__DIR__,2).'/database/migrations/'.$name;
            $this->need(preg_match('/^[A-Za-z0-9_-]+\.sql$/D',$name)===1&&is_file($file)&&!is_link($file)
                &&is_string($hash)&&hash_equals($hash,(string)hash_file('sha256',$file)),
                'original baseline/successor source SHA differs: '.$name);
        }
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
