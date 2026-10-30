<?php
declare(strict_types=1);

// Private code-only clone permits future-file/missing-source probes without
// changing the repository's canonical SQL or connecting to any database.
if ($argc===1) {
    $repo=dirname(__DIR__,2);$temp=sys_get_temp_dir().'/uc090-ordinary-pure-'.bin2hex(random_bytes(10));
    if (!mkdir($temp.'/sif/src/Database',0700,true)||!mkdir($temp.'/sif/database/migrations',0700,true)) throw new RuntimeException('PRIVATE_FIXTURE_REQUIRED');
    $files=glob($repo.'/sif/database/migrations/*.sql')?:[];
    foreach (['Uc090ReviewerActionCapacityMigrationGuard.php','StructureCheckTransitionGuard.php','SifBaselineCheckContractManifest.php','DirectTriggerMetadataVisibility.php','sif-baseline-check-contracts.json'] as $name) $files[]=$repo.'/sif/src/Database/'.$name;
    $files[]=$repo.'/sif/src/autoload.php';
    try {
        foreach ($files as $file) { $target=$temp.substr($file,strlen($repo));if (!copy($file,$target)) throw new RuntimeException('PRIVATE_CODE_COPY_FAILED'); }
        $process=proc_open([PHP_BINARY,__FILE__,$temp],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) throw new RuntimeException('PURE_WORKER_REQUIRED');
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        $exit=proc_close($process);echo $stdout;fwrite(STDERR,$stderr);
    } finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { if ($entry->isDir()&&!$entry->isLink()) rmdir($entry->getPathname());else unlink($entry->getPathname()); }rmdir($temp);
    }
    exit($exit);
}
if ($argc!==2||!str_starts_with($argv[1],sys_get_temp_dir().'/uc090-ordinary-pure-')) throw new RuntimeException('PRIVATE_WORKER_PATH_REQUIRED');
$repo=$argv[1];require $repo.'/sif/src/autoload.php';
use Prisma\Sif\Database\SifBaselineCheckContractManifest;
use Prisma\Sif\Database\Uc090ReviewerActionCapacityMigrationGuard as Guard;

final class OrdinaryCapacityRows extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params=null):bool { return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->rows; }
}
final class OrdinaryCapacityPdo extends PDO
{
    public int $reads=0;public int $writes=0;public int $physical=0;public string $version='8.0.40';
    public function __construct(public array $rows) {}
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        ++$this->reads;
        if (!str_starts_with(ltrim($sql),'SELECT')) { ++$this->writes;throw new LogicException('UNEXPECTED_WRITE'); }
        if ($sql==='SELECT VERSION() AS UC090_CAPACITY_MYSQL_VERSION') return new OrdinaryCapacityRows([['UC090_CAPACITY_MYSQL_VERSION'=>$this->version]]);
        if ($sql==='SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE') return new OrdinaryCapacityRows($this->rows);
        ++$this->physical;throw new RuntimeException('PHYSICAL_METADATA_BOUNDARY');
    }
    public function exec(string $sql):int|false { ++$this->writes;throw new LogicException('UNEXPECTED_WRITE'); }
}
$manifest=SifBaselineCheckContractManifest::load();$known=$manifest['source_files_sha256'];$source=$repo.'/sif/database/migrations/'.Guard::MIGRATION;
$predecessors=$known;unset($predecessors[Guard::MIGRATION]);$passed=0;$failures=[];
function ordinaryCase(string $name,callable $test):void { global $passed,$failures;try {$test();++$passed;echo 'PASS '.$name."\n";} catch (Throwable $e) {$failures[]=$name.': '.$e->getMessage();} }
function ordinaryProve(bool $ok,string $message):void { if (!$ok) throw new LogicException($message); }
function ordinaryRows(array $map):array { ksort($map,SORT_STRING);$rows=[];foreach ($map as $name=>$sha) $rows[]=['MIGRATION_FILE'=>$name,'SHA256'=>$sha];return $rows; }
function ordinaryProbe(array $rows,string $method,bool $physical,string $fragment=''):void
{
    global $source;$db=new OrdinaryCapacityPdo($rows);$error=null;
    try {(new Guard())->$method($db,$source);} catch (RuntimeException $e) {$error=$e;}
    ordinaryProve($error!==null&&$db->writes===0,'Missing failure or attempted write');
    ordinaryProve($physical?$error->getMessage()==='PHYSICAL_METADATA_BOUNDARY'&&$db->physical===1:$db->physical===0&&str_contains($error->getMessage(),$fragment),'Wrong boundary: '.$error->getMessage());
}
foreach (['ordinaryExecutionStatements','assertAfterOrdinary'] as $method) {
    foreach (['pending146'=>$predecessors,'registered147'=>$known,'registered148'=>[...$known,$manifest['migration_file']=>$manifest['migration_sha256']]] as $label=>$map) ordinaryCase($method.' '.$label.' reaches shared physical proof',static fn()=>ordinaryProbe(ordinaryRows($map),$method,true));
    foreach (['2026_10_28_000114_uc090_family_notification_reconciliation.sql','2026_10_29_000001_reconcile_existing_dashboard_checks.sql',array_key_first($predecessors)] as $missing) ordinaryCase($method.' missing canonical predecessor '.$missing,static function()use($predecessors,$method,$missing):void {$bad=$predecessors;unset($bad[$missing]);ordinaryProbe(ordinaryRows($bad),$method,false,'predecessor');});
    ordinaryCase($method.' wrong recorded predecessor SHA',static function()use($predecessors,$method):void {$bad=$predecessors;$bad[array_key_first($bad)]=str_repeat('0',64);ordinaryProbe(ordinaryRows($bad),$method,false,'ledger hash');});
    ordinaryCase($method.' duplicate ledger key',static function()use($predecessors,$method):void {$rows=ordinaryRows($predecessors);$rows[]=$rows[0];ordinaryProbe($rows,$method,false,'ledger row');});
    ordinaryCase($method.' known90 cannot bridge missing89',static fn()=>ordinaryProbe(ordinaryRows([...$predecessors,$manifest['migration_file']=>$manifest['migration_sha256']]),$method,false,'bridge'));
    ordinaryCase($method.' wrong registered89 SHA',static function()use($known,$method):void {$bad=$known;$bad[Guard::MIGRATION]=str_repeat('0',64);ordinaryProbe(ordinaryRows($bad),$method,false,'ledger hash');});
    ordinaryCase($method.' unknown earlier source',static fn()=>ordinaryProbe(ordinaryRows([...$known,'2026_10_29_999999_unknown_earlier.sql'=>str_repeat('a',64)]),$method,false,'unknown earlier'));
    ordinaryCase($method.' metadata absent stays read-only',static function()use($predecessors,$method):void {$db=new OrdinaryCapacityPdo(ordinaryRows($predecessors));$db->version='8.4.0';try {(new Guard())->$method($db,$GLOBALS['source']);throw new LogicException('UNREVIEWED_VERSION_ACCEPTED');} catch (RuntimeException $e) {ordinaryProve(str_contains($e->getMessage(),'MySQL8.0.40')&&$db->physical===0&&$db->writes===0,'Wrong version boundary');}});
}
$future='2026_10_31_000001_unrelated_future.sql';$futurePath=$repo.'/sif/database/migrations/'.$future;$futureSql="-- Private test-only unrelated successor.\nSELECT 1;\n";file_put_contents($futurePath,$futureSql);$futureHash=hash('sha256',$futureSql);
foreach (['ordinaryExecutionStatements','assertAfterOrdinary'] as $method) {
    ordinaryCase($method.' future149 unrelated exact file is not global-count failure',static fn()=>ordinaryProbe(ordinaryRows([...$known,$manifest['migration_file']=>$manifest['migration_sha256'],$future=>$futureHash]),$method,true));
    ordinaryCase($method.' future149 cannot bridge missing89',static fn()=>ordinaryProbe(ordinaryRows([...$predecessors,$future=>$futureHash]),$method,false,'bridge'));
    ordinaryCase($method.' future149 changed file SHA rejects',static fn()=>ordinaryProbe(ordinaryRows([...$known,$future=>str_repeat('0',64)]),$method,false,'successor ledger'));
}
$ninety=$repo.'/sif/database/migrations/'.$manifest['migration_file'];$ninetyBytes=file_get_contents($ninety);unlink($ninety);
try {ordinaryCase('capacity does not require migration90 source or its application',static fn()=>ordinaryProbe(ordinaryRows($predecessors),'ordinaryExecutionStatements',true));} finally {file_put_contents($ninety,$ninetyBytes);}
$aliasDir=$repo.'/alias';mkdir($aliasDir,0700);$alteredSource=$aliasDir.'/'.Guard::MIGRATION;symlink($source,$alteredSource);
try {ordinaryCase('symlink source alias rejected before metadata',static function()use($predecessors,$alteredSource):void {$db=new OrdinaryCapacityPdo(ordinaryRows($predecessors));try {(new Guard())->ordinaryExecutionStatements($db,$alteredSource);throw new LogicException('SOURCE_ALIAS_ACCEPTED');} catch (RuntimeException $e) {ordinaryProve($db->reads===0&&$db->writes===0&&str_contains($e->getMessage(),'source identity'),'Alias reached metadata');}});} finally {unlink($alteredSource);}
ordinaryCase('registered skip requires actual89 despite stale initial runner snapshot',static fn()=>ordinaryProbe(ordinaryRows($predecessors),'assertRegisteredOrdinary',false,'record is absent'));
ordinaryCase('registered skip requalifies actual147 ledger',static fn()=>ordinaryProbe(ordinaryRows($known),'assertRegisteredOrdinary',true));
ordinaryCase('registered skip requalifies actual148 ledger',static fn()=>ordinaryProbe(ordinaryRows([...$known,$manifest['migration_file']=>$manifest['migration_sha256']]),'assertRegisteredOrdinary',true));
ordinaryCase('registered skip rejects wrong actual89 SHA',static function()use($known):void {$bad=$known;$bad[Guard::MIGRATION]=str_repeat('0',64);ordinaryProbe(ordinaryRows($bad),'assertRegisteredOrdinary',false,'ledger hash');});
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0,'positive_context_cases_stop_before_physical_metadata'=>true],JSON_THROW_ON_ERROR)."\n";exit($failures===[]?0:1);
