<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard as Guard;

/** Scripted SELECT results. No database, credentials or ledger entries. */
function identityFixture(bool $present=false, int $missing=0): array
{
    $sourceColumns = [];
    foreach ([
        'factura'=>[['UUID_FACTURA','char(36)','NO'],['IDEMPOTENCY_KEY','varchar(100)','NO'],
            ['ESTAT_FACTURA','varchar(20)','NO'],['SOURCE_CHANNEL','varchar(30)','NO']],
        'fact_rels'=>[['UUID_FACTURA','char(36)','NO'],['SOURCE_TYPE','varchar(30)','NO'],
            ['SOURCE_ID','bigint','YES'],['RELATION_TYPE','varchar(30)','NO']],
        'factura_linia'=>[['UUID_FACTURA','char(36)','NO'],['SOURCE_TYPE','varchar(30)','YES']],
    ] as $table=>$columns) {
        foreach ($columns as [$name,$type,$nullable]) $sourceColumns[$table][] = [
            'COLUMN_NAME'=>$name,'COLUMN_TYPE'=>$type,'IS_NULLABLE'=>$nullable,'EXTRA'=>'',
            'GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>$type==='bigint'?null:'utf8mb4',
            'COLLATION_NAME'=>$type==='bigint'?null:'utf8mb4_unicode_ci'];
    }
    $columns = [];
    foreach ([['ID','bigint','auto_increment',null,null],
        ['SOURCE_TYPE','varchar(30)','','utf8mb4','utf8mb4_unicode_ci'],
        ['SOURCE_ID','bigint','',null,null],['UUID_FACTURA','char(36)','','utf8mb4','utf8mb4_unicode_ci'],
        ['IDEMPOTENCY_KEY','varchar(100)','','utf8mb4','utf8mb4_unicode_ci'],
        ['CREATED_AT','datetime','DEFAULT_GENERATED',null,null]] as $i=>[$name,$type,$extra,$charset,$collation]) {
        $columns[] = ['COLUMN_NAME'=>$name,'COLUMN_TYPE'=>$type,'IS_NULLABLE'=>'NO',
            'COLUMN_DEFAULT'=>$name==='CREATED_AT'?'CURRENT_TIMESTAMP':null,'EXTRA'=>$extra,
            'GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>$charset,'COLLATION_NAME'=>$collation,
            'ORDINAL_POSITION'=>$i+1,'COLUMN_COMMENT'=>''];
    }
    $indexes = [];
    foreach (['PRIMARY'=>['ID'],'uq_historical_invoice_legacy_source'=>['SOURCE_TYPE','SOURCE_ID'],
        'uq_historical_invoice_legacy_uuid'=>['UUID_FACTURA'],
        'uq_historical_invoice_legacy_idempotency'=>['IDEMPOTENCY_KEY']] as $name=>$parts) {
        foreach ($parts as $i=>$column) $indexes[] = ['INDEX_NAME'=>$name,'NON_UNIQUE'=>0,
            'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$column,'SUB_PART'=>null,'COLLATION'=>'A',
            'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null];
    }
    $constraints = [];
    foreach (['PRIMARY'=>'PRIMARY KEY','uq_historical_invoice_legacy_source'=>'UNIQUE',
        'uq_historical_invoice_legacy_uuid'=>'UNIQUE','uq_historical_invoice_legacy_idempotency'=>'UNIQUE',
        'fk_historical_invoice_legacy_factura'=>'FOREIGN KEY',
        'chk_historical_invoice_legacy_source_type'=>'CHECK','chk_historical_invoice_legacy_source_id'=>'CHECK'] as $name=>$type) {
        $constraints[] = ['CONSTRAINT_NAME'=>$name,'CONSTRAINT_TYPE'=>$type,'ENFORCED'=>'YES',
            'CHECK_CLAUSE'=>match($name) {
                'chk_historical_invoice_legacy_source_type'=>"(`SOURCE_TYPE` = _utf8mb4'HISTORIC_WEB_FACTURES')",
                'chk_historical_invoice_legacy_source_id'=>'(`SOURCE_ID` > 0)',default=>null}];
    }
    $parentIndexes = [];
    foreach (['UUID_FACTURA','IDEMPOTENCY_KEY'] as $name) $parentIndexes[] = ['INDEX_NAME'=>$name,
        'NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>$name,'SUB_PART'=>null,'COLLATION'=>'A',
        'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null];
    return ['present'=>$present,'missing'=>$missing,'source_columns'=>$sourceColumns,
        'target_columns'=>$columns,'target_indexes'=>$indexes,'parent_indexes'=>$parentIndexes,
        'constraints'=>$constraints,'triggers'=>[],'collisions'=>[],
        'foreign'=>[['CONSTRAINT_NAME'=>'fk_historical_invoice_legacy_factura','COLUMN_NAME'=>'UUID_FACTURA',
            'REFERENCED_TABLE_NAME'=>'factura','REFERENCED_COLUMN_NAME'=>'UUID_FACTURA','SAME_SCHEMA'=>1,
            'UPDATE_RULE'=>'RESTRICT','DELETE_RULE'=>'RESTRICT']],
        'table'=>[['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci',
            'CREATE_OPTIONS'=>'','TABLE_COMMENT'=>'']],
        'blocking'=>0,'literal_mismatch'=>0,'claim_mismatch'=>0,
        'grants'=>[['GRANT_SCOPE'=>'GLOBAL','TABLE_NAME'=>null]],'partial_revokes'=>0,
        'fail_prepare'=>null,'fail_execute'=>null,'fail_query'=>null,'count_override'=>null,
        'r_missing'=>0,'r_inconsistent'=>0,'line_mismatch'=>0,'read_sqlstate'=>'00000',
        'read_sqlstate_target'=>null];
}

final class IdentityStatement extends PDOStatement
{
    private array $rows=[];
    private mixed $scalar=null;
    public function __construct(private IdentityPdo $db, private string $sql) {}
    public function execute(?array $params=null): bool
    {
        if ($this->db->fails('fail_execute',$this->sql)) return false;
        [$this->rows,$this->scalar] = $this->db->read($this->sql,$params??[]);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed { return $this->scalar; }
    public function errorCode(): ?string
    {
        $target = $this->db->fixture['read_sqlstate_target'] ?? null;
        if ($target !== null && !str_contains($this->sql, $target)) return '00000';
        return $this->db->fixture['read_sqlstate'];
    }
}

final class IdentityPdo extends PDO
{
    public int $writes=0;
    public int $reads=0;
    public function __construct(public array $fixture) {}
    public function fails(string $key, string $sql): bool
    { return is_string($this->fixture[$key]) && str_contains($sql,$this->fixture[$key]); }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    { return $this->fails('fail_prepare',$query) ? false : new IdentityStatement($this,$query); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false
    {
        if ($this->fails('fail_query',$query)) return false;
        $statement = new IdentityStatement($this,$query);
        return $statement->execute() ? $statement : false;
    }
    public function exec(string $statement): int|false { ++$this->writes; throw new LogicException('Planner cannot write'); }
    public function read(string $sql, array $params): array
    {
        if (preg_match('/^SELECT\b/',ltrim($sql)) !== 1) { ++$this->writes; throw new LogicException('Planner can only SELECT'); }
        ++$this->reads; $f=$this->fixture;
        if ($sql==='SELECT CURRENT_USER()') return [[], 'guard@localhost'];
        if ($sql==='SELECT @@partial_revokes') return [[], $f['partial_revokes']];
        if (str_contains($sql,'information_schema.USER_PRIVILEGES')) return [$f['grants'],null];
        if (str_contains($sql,'SELECT SHA256 FROM sif_schema_migration')) return [[], false];
        if (str_contains($sql,'information_schema.TABLES')) {
            $name=$params[0]??null;
            if (str_contains($sql,'SELECT COUNT(*)')) return [[], $name==='historical_invoice_legacy_coverage'?(int)$f['present']:1];
            if ($name==='historical_invoice_legacy_coverage') return [$f['present']?$f['table']:[],null];
            return [[['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB']],null];
        }
        if (str_contains($sql,'information_schema.COLUMNS')) return [
            $params[0]==='historical_invoice_legacy_coverage'?$f['target_columns']:$f['source_columns'][$params[0]],null];
        if (str_contains($sql,'information_schema.STATISTICS')) return [
            str_contains($sql,"TABLE_NAME='factura'")?$f['parent_indexes']:$f['target_indexes'],null];
        if (str_contains($sql,'information_schema.TRIGGERS')) return [$f['triggers'],null];
        if (str_contains($sql,'information_schema.TABLE_CONSTRAINTS')) return [
            str_contains($sql,'CONSTRAINT_NAME IN')?$f['collisions']:$f['constraints'],null];
        if (str_contains($sql,'information_schema.KEY_COLUMN_USAGE')) return [$f['foreign'],null];
        if (str_starts_with($sql,'SELECT EXISTS')) {
            $value = match(true) {
                str_contains($sql, 'rr.MODE_RECTIFICACIO') => $f['r_inconsistent'],
                str_contains($sql, "AND r.TIPUS_SERIE = 'R'") => $f['r_missing'],
                str_contains($sql, 'FROM factura_linia l') => $f['line_mismatch'],
                default => 0,
            };
            return [[], $value];
        }
        if (str_starts_with($sql,'SELECT COUNT(*)')) {
            $count = match(true) {
                str_contains($sql,'UPPER(TRIM(fr.SOURCE_TYPE))=')=>$f['literal_mismatch'],
                str_starts_with($sql,'SELECT COUNT(*) FROM historical_invoice_legacy_coverage AS claim')=>$f['claim_mismatch'],
                str_starts_with($sql,'SELECT COUNT(*) FROM fact_rels AS fr')=>$f['missing'],
                str_contains($sql,'AND (SOURCE_ID IS NULL')=>$f['blocking'],
                default=>0,
            };
            return [[['COUNT(*)'=>$f['count_override']??$count]],$count];
        }
        throw new LogicException('Unknown scripted query');
    }
}

$passed=0; $failed=[];
$source=dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION;
function identityCase(string $label, bool $present=false, int $missing=0, ?callable $change=null,
    ?string $expectedError=null, bool $after=false): void
{
    global $passed,$failed,$source;
    try {
        $fixture=identityFixture($present,$missing);
        if ($change!==null) $change($fixture);
        $before=json_encode($fixture,JSON_THROW_ON_ERROR); $db=new IdentityPdo($fixture); $guard=new Guard();
        $caught=null; $sql=null;
        try { if ($after) $guard->assertAfter($db,$source); else $sql=$guard->executionSql($db,$source); }
        catch (RuntimeException $error) { $caught=$error->getMessage(); }
        if ($expectedError===null && $caught!==null) throw new LogicException($caught);
        if ($expectedError!==null && ($caught===null || !str_contains($caught,$expectedError))) {
            throw new LogicException('Expected '.$expectedError.'; got '.($caught??'success'));
        }
        if ($db->writes!==0 || json_encode($db->fixture,JSON_THROW_ON_ERROR)!==$before) throw new LogicException('Read-only contract changed');
        if ($sql!==null) {
            if (preg_match('/\b(?:DROP|TRUNCATE|UPDATE|DELETE|REPLACE|GRANT|REVOKE|IGNORE|DISTINCT)\b/',
                preg_replace('/--[^\n]*/','',$sql))===1) throw new LogicException('Recovery emitted prohibited effects');
            if (str_contains($sql,'sif_schema_migration')) throw new LogicException('Recovery emitted ledger SQL');
            if (!$present && $sql!==file_get_contents($source)) throw new LogicException('Fresh path must retain whole immutable source');
            if ($present && $missing===0 && $sql!=='DO 0') throw new LogicException('Complete set should no-op');
            if ($present && $missing>0 && (str_contains($sql,'CREATE TABLE') || !str_contains($sql,'NOT EXISTS')
                || !str_contains($sql,'LEFT JOIN factura'))) throw new LogicException('Partial path must preserve canonical projection');
        }
        ++$passed; echo 'PASS '.$label."\n";
    } catch (Throwable $error) { $failed[]=$label.': '.$error->getMessage(); }
}

identityCase('absent table retains canonical CREATE and backfill');
identityCase('partial DDL resumes canonical missing-only backfill',true,2);
identityCase('partial claim set plans only absent sources',true,1);
identityCase('exact complete claim set is a no-op',true);
identityCase('exact completed set passes postflight',true,0,null,null,true);
identityCase('postflight rejects absent target',false,0,null,'table remains absent',true);
identityCase('postflight rejects missing claim',true,1,null,'remains incomplete',true);
foreach ([false,true] as $present) {
    identityCase('source blocking groups rejected '.(int)$present,$present,0,
        static function(array &$f):void{$f['blocking']=1;},'blocking groups');
    identityCase('literal source bytes rejected '.(int)$present,$present,0,
        static function(array &$f):void{$f['literal_mismatch']=1;},'source identity literal bytes');
    identityCase('unqualified trigger visibility rejected '.(int)$present,$present,0,
        static function(array &$f):void{$f['grants']=[];},'direct schema-wide grant');
    identityCase('side-effect trigger rejected '.(int)$present,$present,0,
        static function(array &$f):void{$f['triggers']=[['TRIGGER_NAME'=>'unexpected']];},'target has a trigger');
}
foreach (['r_missing'=>'R without original',
          'r_inconsistent'=>'R original/fiscal lineage invalid',
          'line_mismatch'=>'historical line source orphan'] as $key=>$label) {
    identityCase($label.' fail-closed',false,0,
        static function(array &$f)use($key):void { $f[$key] = 1; },'blocking groups');
}
identityCase('coverage SQLSTATE failure cannot prove clean claims',false,0,
    static function(array &$f):void{
        $f['read_sqlstate']='HY000';
        $f['read_sqlstate_target']='SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE';
    },'UC011_COVERAGE_SQL_READ_FAILED');
foreach ([
    'SELECT CURRENT_USER()'=>'trigger account SQLSTATE',
    'SELECT @@partial_revokes'=>'trigger partial-revokes SQLSTATE',
    'information_schema.USER_PRIVILEGES'=>'trigger grant SQLSTATE',
] as $target=>$label) {
    identityCase($label.' cannot qualify schema',false,0,
        static function(array &$f)use($target):void {
            $f['read_sqlstate']='HY000';
            $f['read_sqlstate_target']=$target;
        },'MySQL trigger visibility');
}
identityCase('same source key different identity stays review',true,1,
    static function(array &$f):void{$f['claim_mismatch']=1;},'without overwrite');
identityCase('absent table schema constraint collision rejected',false,0,
    static function(array &$f):void{$f['collisions']=[['CONSTRAINT_NAME'=>'chk_historical_invoice_legacy_source_id']];},'name collision');
foreach (['type','nullable','default','extra','generated','charset','collation','ordinal','comment','extra-column'] as $kind) {
    identityCase('target '.$kind.' divergence rejected',true,0,static function(array &$f) use ($kind):void {
        if ($kind==='extra-column') {$f['target_columns'][]=$f['target_columns'][0];return;}
        $key=match($kind) {'type'=>'COLUMN_TYPE','nullable'=>'IS_NULLABLE','default'=>'COLUMN_DEFAULT',
            'extra'=>'EXTRA','generated'=>'GENERATION_EXPRESSION','charset'=>'CHARACTER_SET_NAME',
            'collation'=>'COLLATION_NAME','ordinal'=>'ORDINAL_POSITION','comment'=>'COLUMN_COMMENT'};
        $f['target_columns'][1][$key]='divergent';
    },$kind==='extra-column'?'column set':'column definition');
}
foreach (['prefix','invisible','nonunique','wrong-order','functional','extra-index'] as $kind) {
    identityCase('target index '.$kind.' rejected',true,0,static function(array &$f)use($kind):void{
        if ($kind==='extra-index') {$f['target_indexes'][]=$f['target_indexes'][0];return;}
        $key=match($kind){'prefix'=>'SUB_PART','invisible'=>'IS_VISIBLE','nonunique'=>'NON_UNIQUE',
            'wrong-order'=>'SEQ_IN_INDEX','functional'=>'EXPRESSION'};
        $f['target_indexes'][1][$key]=match($kind){'prefix'=>3,'invisible'=>'NO','nonunique'=>1,'wrong-order'=>2,'functional'=>'lower(SOURCE_TYPE)'};
    },'index definition');
}
foreach (['check-literal','unenforced','foreign-action','foreign-target','extra-constraint','missing-constraint'] as $kind) {
    identityCase('target constraint '.$kind.' rejected',true,0,static function(array &$f)use($kind):void{
        if ($kind==='check-literal') $f['constraints'][5]['CHECK_CLAUSE']="(`SOURCE_TYPE` = _utf8mb4'historic_web_factures')";
        if ($kind==='unenforced') $f['constraints'][5]['ENFORCED']='NO';
        if ($kind==='foreign-action') $f['foreign'][0]['DELETE_RULE']='CASCADE';
        if ($kind==='foreign-target') $f['foreign'][0]['SAME_SCHEMA']=0;
        if ($kind==='extra-constraint') $f['constraints'][]=$f['constraints'][0];
        if ($kind==='missing-constraint') array_pop($f['constraints']);
    },str_starts_with($kind,'foreign')?'foreign key':(str_contains($kind,'constraint')?'constraint set':'constraint definition'));
}
identityCase('source UUID collation incompatible with canonical CREATE rejected',false,0,
    static function(array &$f):void{$f['source_columns']['factura'][0]['COLLATION_NAME']='utf8mb4_0900_ai_ci';},'source identity column');
identityCase('source partial unique key rejected',false,0,
    static function(array &$f):void{$f['parent_indexes'][0]['SUB_PART']=8;},'source identity unique key');
identityCase('failed metadata prepare rejected',false,0,
    static function(array &$f):void{$f['fail_prepare']='TABLE_TYPE,ENGINE FROM';},'metadata query failed');
identityCase('failed metadata execute rejected',false,0,
    static function(array &$f):void{$f['fail_execute']='TABLE_TYPE,ENGINE FROM';},'metadata query failed');
identityCase('malformed count rejected',false,0,
    static function(array &$f):void{$f['count_override']=false;},'count is not qualified');
// The recovery guard must reject SQLSTATE faults *after* a plausible fetchAll,
// not just prepare/execute false. These SELECTs are owned by this guard.
foreach ([
    'source metadata HY000' => ['TABLE_TYPE,ENGINE FROM', 'HY000'],
    'source metadata 02000' => ['TABLE_TYPE,ENGINE FROM', '02000'],
    'source metadata NULL state' => ['TABLE_TYPE,ENGINE FROM', null],
    'source relation count HY000' => ['SELECT COUNT(*) FROM fact_rels AS fr', 'HY000'],
] as $label => [$target, $state]) {
    identityCase($label.' blocks recovery before ledger',false,0,
        static function(array &$f) use ($target, $state): void {
            $f['read_sqlstate'] = $state;
            $f['read_sqlstate_target'] = $target;
        },'identity metadata SQLSTATE');
}
if (!Guard::supports(Guard::MIGRATION) || Guard::supports('./'.Guard::MIGRATION)
    || Guard::supports(strtoupper(Guard::MIGRATION))) $failed[]='dispatch must accept only exact canonical basename';
try { (new Guard())->executionSql(new IdentityPdo(identityFixture()),__FILE__); $failed[]='source pin should reject another file'; }
catch (RuntimeException $expected) { ++$passed; echo "PASS immutable source name guard\n"; }
foreach ($failed as $failure) fwrite(STDERR,'FAIL '.$failure."\n");
echo 'RESULT '.$passed.' PASS / '.count($failed)." FAIL\n";
exit($failed===[]?0:1);
