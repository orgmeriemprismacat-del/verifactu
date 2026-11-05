<?php
declare(strict_types=1);

// Opt-in inert fixtures: new migration_lab_* schemas on a pinned local socket.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\StructureIntermediatePrefixGuard;

$socket=getenv('PRISMA_INTERMEDIATE_PREFIX_MYSQL_SOCKET');
$expected=getenv('PRISMA_INTERMEDIATE_PREFIX_SERVER_UUID');
if (!is_string($socket) || $socket==='') { fwrite(STDERR,"SKIP: isolated intermediate-prefix socket required\n");exit(77); }
if (!is_string($expected) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1) {
    throw new RuntimeException('Explicit isolated MySQL server UUID required');
}
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$admin=new PDO($dsn,'root','',$options);
if ($admin->query('SELECT VERSION()')->fetchColumn()!=='8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected
    || (int)$admin->query('SELECT @@skip_networking')->fetchColumn()!==1) throw new RuntimeException('Wrong isolated laboratory');

final class IntermediateReadOnlyPdo extends PDO
{
    public int $reads=0;
    public int $writes=0;
    private function onlySelect(string $sql): void
    {
        if (preg_match('/^SELECT\b/',ltrim($sql))!==1) { ++$this->writes;throw new LogicException('Guard attempted a write'); }
        ++$this->reads;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    { $this->onlySelect($query);return parent::prepare($query,$options); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    { $this->onlySelect($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args); }
    public function exec(string $statement): int|false
    { ++$this->writes;throw new LogicException('Guard must not exec'); }
}

$repo=dirname(__DIR__,2);
$baseline=json_decode(file_get_contents($repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$names=array_column($baseline['files'],'migration_file');
$selected=array_slice($names,0,56);
$guard=new StructureIntermediatePrefixGuard();
$assertions=0;$results=[];$caseNo=0;$prefix='migration_lab_mid20_'.bin2hex(random_bytes(6));
function midProve(bool $ok,string $message): void
{ global $assertions;++$assertions;if(!$ok)throw new RuntimeException('FAIL '.$message); }
function midPath(int $step): string
{ global $repo,$names;return $repo.'/sif/database/migrations/'.$names[$step-1]; }
function midSource(int $step): string
{
    global $baseline;
    $path=midPath($step);$raw=file_get_contents($path);
    midProve(hash('sha256',$raw)===$baseline['files'][$step-1]['sha256'],'immutable source SHA');
    return $raw;
}
function midStatements(string $raw): array
{
    $raw=preg_replace('/^[ \t]*--[^\r\n]*$/m','',$raw);
    return array_values(array_filter(array_map('trim',explode(';',$raw)),static fn(string $s):bool=>$s!==''));
}
function midExec(PDO $db,string $sql): void
{
    midProve(preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|REPLACE)\b/i',$sql)!==1,'no prohibited fixture statement');
    $db->exec($sql);
}
function midFixture(): array
{
    global $admin,$caseNo,$prefix,$dsn,$options,$expected;
    $schema=$prefix.'_'.(++$caseNo);
    midProve(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)===1,'new isolated schema');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,'root','',$options);
    midProve($db->query('SELECT @@server_uuid')->fetchColumn()===$expected,'fixture server identity');
    // Faithful source-snapshot parent columns retain ordinal/default/EXTRA and
    // charset differences; these inert stubs omit unrelated FK/business data.
    global $repo;
    $path=$repo.'/sif/src/Database/structure-canonical-parent-contracts.json';
    midProve(hash_file('sha256',$path)==='82a5766ebf70d2a689fbcac3bdbc3a431f1353223e5b1c345a20e96ea436bdac','closed original FK parent contracts');
    $parents=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR)['parents'];
    foreach ([
        'factura'=>'UUID_FACTURA','commercial_operation'=>'UUID_OPERATION',
        'payment_transaction'=>'UUID_PAYMENT','discount_validation'=>'UUID_VALIDATION',
        'discount_evidence'=>'UUID_EVIDENCE','sif_incident_action'=>'ID','errors_verifactu'=>'ID',
    ] as $table=>$reference) {
        $spec=$parents[$table];$definitions=[];$auto=[];
        foreach($spec['columns'] as $name=>$column) {
            midProve($column['GENERATION_EXPRESSION']==='','fixture parent has no unknown generated expression');
            $definition='`'.$name.'` '.$column['COLUMN_TYPE'];
            if($column['CHARACTER_SET_NAME']!==null)$definition.=' CHARACTER SET '.$column['CHARACTER_SET_NAME'].' COLLATE '.$column['COLLATION_NAME'];
            $definition.=$column['IS_NULLABLE']==='YES'?' NULL':' NOT NULL';
            if($column['COLUMN_DEFAULT']!==null) {
                $default=$column['COLUMN_DEFAULT'];
                $definition.=' DEFAULT '.(preg_match('/^CURRENT_TIMESTAMP(?:\([0-6]\))?$/i',$default)?$default:$db->quote($default));
            } elseif($column['IS_NULLABLE']==='YES')$definition.=' DEFAULT NULL';
            $extra=str_replace('DEFAULT_GENERATED','',$column['EXTRA']);
            if(str_contains($extra,'auto_increment'))$auto[]=$name;
            $definitions[]=$definition.' '.$extra.' COMMENT '.$db->quote($column['COLUMN_COMMENT']);
        }
        if($auto!==[])$definitions[]='PRIMARY KEY (`'.implode('`,`',$auto).'`)';
        $definitions[]='UNIQUE KEY uq_lab_reference (`'.$reference.'`)';
        midExec($db,'CREATE TABLE `'.$table.'` ('.implode(',',$definitions).') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE '.$spec['collation']);
    }
    foreach(midStatements(midSource(37)) as $sql)midExec($db,$sql);
    return [$db,new IntermediateReadOnlyPdo($dsn.';dbname='.$schema,'root','',$options),$schema];
}
function midCase(string $label,callable $operation): void
{
    global $results;
    $operation();$results[]=['case'=>$label,'state'=>'PASS'];
}
function midReview(callable $operation): void
{
    try {$operation();} catch (RuntimeException $e) {
        midProve(str_starts_with($e->getMessage(),'SIF intermediate prefix REVIEW:')
            || str_starts_with($e->getMessage(),'SIF canonical CREATE REVIEW:'),'explicit review rather than PDO failure');
        return;
    }
    throw new RuntimeException('Expected REVIEW missing');
}

midCase('create44_preflight_postflight_replay_and_inert_rows_preserved',function()use($guard,$selected){
    [$db,$read]=midFixture();$sql=$guard->executionSql($read,midPath(44),$selected);
    midProve(str_starts_with($sql,'CREATE TABLE IF NOT EXISTS redsys_signed_callback_evidence'),'absent target plans canonical CREATE');
    midExec($db,$sql);$guard->assertAfter($read,midPath(44),$selected);
    // Explicitly inert synthetic test row; never treated as provider evidence.
    $db->exec("INSERT INTO redsys_signed_callback_evidence(DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,SIGNATURE_VERSION,SIGNED_PAYLOAD_JSON,STATUS)
      VALUES('LAB-NO-BANK-PROOF',REPEAT('a',64),1.00,'9999','LAB-INVALID',JSON_OBJECT('fixture','INERT_NOT_PROVIDER_EVIDENCE'),'REVIEW_REQUIRED')");
    $before=$db->query('SELECT * FROM redsys_signed_callback_evidence ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    midProve($guard->executionSql($read,midPath(44),$selected)==='DO 0','exact existing target replay no-op');
    $guard->assertAfter($read,midPath(44),$selected);
    midProve($before===$db->query('SELECT * FROM redsys_signed_callback_evidence ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),'all existing cells preserved');
    midProve($read->writes===0,'preflight/postflight are SELECT only');
});

$divergences=[
    'column_type'=>static fn(string $s):string=>str_replace('DS_ORDER VARCHAR(40)','DS_ORDER VARCHAR(41)',$s),
    'column_collation'=>static fn(string $s):string=>str_replace('DS_ORDER VARCHAR(40) COLLATE utf8mb4_bin','DS_ORDER VARCHAR(40) COLLATE utf8mb4_unicode_ci',$s),
    'column_nullable'=>static fn(string $s):string=>str_replace('RESPONSE_CODE VARCHAR(4) NOT NULL','RESPONSE_CODE VARCHAR(4) NULL',$s),
    'column_default'=>static fn(string $s):string=>str_replace("DEFAULT 'CAPTURED'","DEFAULT 'REVIEW_REQUIRED'",$s),
    'index_prefix'=>static fn(string $s):string=>str_replace('idx_redsys_signed_evidence_order (DS_ORDER)','idx_redsys_signed_evidence_order (DS_ORDER(12))',$s),
];
foreach($divergences as $label=>$mutate)midCase('divergent_'.$label,function()use($guard,$selected,$mutate){
    [$db,$read]=midFixture();$source=midSource(44);$bad=$mutate($source);midProve($source!==$bad,'fixture actually divergent');
    foreach(midStatements($bad) as $sql)midExec($db,$sql);
    midReview(fn()=>$guard->executionSql($read,midPath(44),$selected));
    midProve($read->writes===0,'divergence leaves target untouched');
});

foreach(['unexpected_column','unexpected_index','invisible_index','unexpected_trigger'] as $label)midCase($label,function()use($label,$guard,$selected){
    [$db,$read]=midFixture();foreach(midStatements(midSource(44)) as $sql)midExec($db,$sql);
    $sql=match($label){
        'unexpected_column'=>'ALTER TABLE redsys_signed_callback_evidence ADD COLUMN LAB_EXTRA INT NULL',
        'unexpected_index'=>'ALTER TABLE redsys_signed_callback_evidence ADD INDEX LAB_EXTRA (CREATED_AT)',
        'invisible_index'=>'ALTER TABLE redsys_signed_callback_evidence ALTER INDEX idx_redsys_signed_evidence_order INVISIBLE',
        'unexpected_trigger'=>'CREATE TRIGGER lab_unexpected_callback BEFORE INSERT ON redsys_signed_callback_evidence FOR EACH ROW SET NEW.STATUS=NEW.STATUS',
    };
    midExec($db,$sql);midReview(fn()=>$guard->executionSql($read,midPath(44),$selected));
    midProve($read->writes===0,'unexpected metadata not repaired');
});

midCase('non_if_not_exists47_exact_recovery',function()use($guard,$selected){
    [$db,$read]=midFixture();foreach(midStatements(midSource(47)) as $sql)midExec($db,$sql);
    midProve($guard->executionSql($read,midPath(47),$selected)==='DO 0','existing CREATE without IF NOT EXISTS recovered by equivalence');
    $guard->assertAfter($read,midPath(47),$selected);midProve($read->writes===0,'no duplicate CREATE attempted');
});

foreach(['check_not_enforced','check_clause'] as $label)midCase($label,function()use($label,$guard,$selected){
    [$db,$read]=midFixture();$source=midSource(53);
    if($label==='check_clause')$source=str_replace("('BBVA','CAIXA')","('BBVA','CAIXA','LAB')",$source);
    foreach(midStatements($source) as $sql)midExec($db,$sql);
    if($label==='check_not_enforced')midExec($db,'ALTER TABLE manual_bank_human_review ALTER CHECK chk_uc023_human_review_source NOT ENFORCED');
    midReview(fn()=>$guard->executionSql($read,midPath(53),$selected));midProve($read->writes===0,'CHECK divergence not repaired');
});

foreach(['foreign_target','foreign_delete_rule'] as $label)midCase($label,function()use($label,$guard,$selected){
    [$db,$read]=midFixture();$source=midSource(39);
    $source=$label==='foreign_target'
      ?str_replace('REFERENCES withdrawn_course_debt_authorization(UUID_AUTH)','REFERENCES commercial_operation(UUID_OPERATION)',$source)
      :str_replace('REFERENCES withdrawn_course_debt_authorization(UUID_AUTH)','REFERENCES withdrawn_course_debt_authorization(UUID_AUTH) ON DELETE CASCADE',$source);
    foreach(midStatements($source) as $sql)midExec($db,$sql);
    midReview(fn()=>$guard->executionSql($read,midPath(39),$selected));midProve($read->writes===0,'FK divergence not repaired');
});

midCase('preexisting_orphan_detected_after_fixture_constraints_restored',function()use($guard,$selected){
    [$db,$read]=midFixture();foreach(midStatements(midSource(39)) as $sql)midExec($db,$sql);
    // Deliberately inconsistent inert fixture only, never a migration technique.
    try {
        $db->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
        $db->exec("INSERT INTO withdrawn_course_debt_link_cancellation VALUES('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','LAB','ADMIN_INVALIDATION','2020-01-02 03:04:05.000000')");
    } finally { $db->exec('SET SESSION FOREIGN_KEY_CHECKS=1'); }
    midProve((int)$db->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'fixture FK checks restored');
    midReview(fn()=>$guard->executionSql($read,midPath(39),$selected));midProve($read->writes===0,'orphan retained for review');
});

foreach([48,56] as $step)foreach([1,2] as $completed)midCase('partial_multi_create'.$step.'_'.$completed,function()use($guard,$selected,$step,$completed){
    [$db,$read]=midFixture();$sql=midStatements(midSource($step));midProve(count($sql)===3,'three CREATE fixture source');
    foreach(array_slice($sql,0,$completed) as $first)midExec($db,$first);
    $remaining=$guard->executionSql($read,midPath($step),$selected);
    midProve(substr_count($remaining,'CREATE TABLE IF NOT EXISTS')===3-$completed,'only absent complete tables planned');
    midExec($db,$remaining);$guard->assertAfter($read,midPath($step),$selected);
    midProve($guard->executionSql($read,midPath($step),$selected)==='DO 0','completed partial source replays without DDL');
    midProve($read->writes===0,'partial recovery guard is SELECT only');
});

midCase('outbox42_partial_then43_45_full_contract_reuse',function()use($guard,$selected){
    [$db,$read]=midFixture();$sql=midStatements(midSource(42));midExec($db,$sql[0]);
    $remaining=$guard->executionSql($read,midPath(42),$selected);
    midProve(substr_count($remaining,'CREATE TABLE IF NOT EXISTS')===1,'one missing outbox CREATE');
    midExec($db,$remaining);$guard->assertAfter($read,midPath(42),$selected);
    foreach([43,45] as $step) {
        midProve($guard->executionSql($read,midPath($step),$selected)==='DO 0','outbox follower exact no-op');
        $guard->assertAfter($read,midPath($step),$selected);
    }
    midProve($read->writes===0,'existing outbox guard and full comparator are SELECT only');
});

echo json_encode(['state'=>'PASS','cases'=>count($results),'assertions'=>$assertions,'results'=>$results,
    'synthetic_schemas_retained'=>count($results),'schema_prefix'=>$prefix,'ledger_mutations'=>0,
    'guard_writes'=>0,'fiscal_services_called'=>false,'nullable41_49_ledger_recovery'=>'CANONICAL_FULL_PREFIX_FIXTURE_REQUIRED'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
