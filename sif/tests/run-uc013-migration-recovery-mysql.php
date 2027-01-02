<?php
/** Reproduce FK-3780 with historical bytes, then recover without editing the ledger. */
require __DIR__.'/bootstrap.php';
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Tests\Support\TestDatabase;
$db=TestDatabase::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_test_uc013_migration_recovery')throw new RuntimeException('Dedicated migration recovery fixture required');
$passed=0;$check=static function(bool $ok,string $label)use(&$passed):void{if(!$ok)throw new RuntimeException($label);++$passed;};
$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){if(!preg_match('/^[a-z0-9_]+$/D',$table))throw new RuntimeException('Unexpected table');$db->exec('DROP TABLE '.$table);}
$db->exec('SET FOREIGN_KEY_CHECKS=1');
$db->exec('CREATE TABLE uc013_recovery_sentinel(ID INT PRIMARY KEY, VALUE VARCHAR(60))');
$db->exec("INSERT INTO uc013_recovery_sentinel VALUES(1,'preserve-existing-data')");
$databaseDir=dirname(__DIR__).'/database';
$compatibility='2026_10_14_000000_prepare_web_invoice_relation_outbox.sql';
$uuidCompatibility='2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql';
$historical='2026_10_14_000001_add_web_invoice_relation_outbox.sql';
$originalHash=hash_file('sha256',$databaseDir.'/migrations/'.$historical);
$temporary=sys_get_temp_dir().'/uc013-migrations-'.bin2hex(random_bytes(8));
mkdir($temporary.'/migrations',0700,true);mkdir($temporary.'/seeds',0700,true);
try{
 foreach(glob($databaseDir.'/migrations/*.sql') as $file)if(!in_array(basename($file),[$compatibility,$uuidCompatibility],true))symlink($file,$temporary.'/migrations/'.basename($file));
 foreach(glob($databaseDir.'/seeds/*.sql') as $file)symlink($file,$temporary.'/seeds/'.basename($file));
 try{(new MigrationRunner($temporary))->migrate($db);throw new LogicException('Historical FK failure was not reproduced');}
 catch(PDOException $error){$check((int)($error->errorInfo[1]??0)===3780,'Historical failure must be FK-3780');}
 $before=$db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')->fetchAll(PDO::FETCH_KEY_PAIR);
 $check(!isset($before[$historical]),'Failed historical migration must not be recorded');
 $runner=new MigrationRunner($databaseDir);$runner->migrate($db);
 $after=$db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')->fetchAll(PDO::FETCH_KEY_PAIR);
 $check(isset($after[$compatibility],$after[$uuidCompatibility])&&($after[$historical]??'')===$originalHash,'All three migrations are recorded with their actual bytes');
 foreach($before as $file=>$hash)$check(($after[$file]??null)===$hash,'Existing migration hash changed: '.$file);
 $check($db->query('SELECT VALUE FROM uc013_recovery_sentinel WHERE ID=1')->fetchColumn()==='preserve-existing-data','Existing data preserved during recovery');
 $checks=$runner->inspect($db);$check(!in_array(false,$checks,true),'Complete recovered schema must pass inspect');
 $columns=$db->query("SELECT TABLE_NAME,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='UUID_FACTURA' AND TABLE_NAME IN ('factura','web_invoice_relation_outbox','web_invoice_relation_projection_event')")->fetchAll(PDO::FETCH_ASSOC);
 $check(count($columns)===3,'Expected all three UUID columns');
 foreach($columns as $column)$check($column['CHARACTER_SET_NAME']==='utf8mb4'&&$column['COLLATION_NAME']==='utf8mb4_unicode_ci','Foreign-key UUID encoding differs');
 $check((int)$db->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN ('web_invoice_relation_outbox','web_invoice_relation_projection_event')")->fetchColumn()===2,'Both foreign keys retained');
 $runner->migrate($db);
 $check($after===$db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')->fetchAll(PDO::FETCH_KEY_PAIR),'Migration replay altered ledger');
 $check($db->query('SELECT VALUE FROM uc013_recovery_sentinel WHERE ID=1')->fetchColumn()==='preserve-existing-data','Replay altered existing data');
 $check(hash_file('sha256',$databaseDir.'/migrations/'.$historical)===$originalHash,'Historical file bytes changed');
 echo "UC-013 full migration recovery: {$passed} passed, 0 failed; ",count($after)," migrations, historical failure reproduced and recovered\n";
}finally{
 foreach(glob($temporary.'/migrations/*') as $file)unlink($file);foreach(glob($temporary.'/seeds/*') as $file)unlink($file);
 rmdir($temporary.'/migrations');rmdir($temporary.'/seeds');rmdir($temporary);
}
