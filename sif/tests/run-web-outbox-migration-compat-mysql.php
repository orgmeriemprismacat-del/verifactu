<?php
declare(strict_types=1);
/** Destructive fixtures are restricted to these disposable Docker schemas. */
if (getenv('SIF_OUTBOX_MIGRATION_MYSQL_TEST')!=='1' || getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"Explicit isolated outbox migration fixture required\n");exit(2);
}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\{MigrationRunner,WebInvoiceRelationOutboxMigrationGuard};
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$password=(string)getenv('UC130_MYSQL_PASSWORD');
$admin=new PDO('mysql:host=uc130-test-mysql;charset=utf8mb4','root',$password,$options);
$connect=static fn(string $name):PDO=>new PDO('mysql:host=uc130-test-mysql;dbname='.$name.';charset=utf8mb4','root',$password,$options);
$schemas=['uc130_migration_fresh','uc130_migration_history','uc130_migration_partial','uc130_migration_reject'];
$database=dirname(__DIR__).'/database';$old='2026_10_14_000001_add_web_invoice_relation_outbox.sql';
$oldHash='69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15';
$new=WebInvoiceRelationOutboxMigrationGuard::MIGRATION;$checks=0;$temporary=null;
function outboxCheck(bool $ok,string $name):void {global $checks;if(!$ok)throw new RuntimeException('FAIL '.$name);++$checks;}
function outboxReject(callable $action,string $name):void {try{$action();}catch(Throwable){outboxCheck(true,$name);return;}throw new RuntimeException('FAIL expected rejection '.$name);}
function outboxTables(PDO $db):array {return $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);}
function outboxLedger(PDO $db):array {return $db->query('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);}
function outboxColumn(PDO $db,string $table):array {
    $q=$db->prepare("SELECT COLUMN_TYPE,IS_NULLABLE,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='UUID_FACTURA'");
    $q->execute([$table]);return $q->fetch(PDO::FETCH_ASSOC);
}
try {
    outboxCheck(hash_file('sha256',$database.'/migrations/'.$old)===$oldHash,'historical SQL bytes unchanged');
    foreach($schemas as $schema){$admin->exec('DROP DATABASE IF EXISTS '.$schema);$admin->exec('CREATE DATABASE '.$schema.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');}
    $db=$connect($schemas[0]);
    // The real complete migration/seed runner, with no SQL file skipped.
    $runner=new MigrationRunner($database);$messages=$runner->migrate($db);
    outboxCheck(count($messages)===count($runner->files()),'all migration files traversed');
    $ledger=outboxLedger($db);outboxCheck(count($ledger)===count($runner->files()),'every migration has ledger evidence');
    foreach($ledger as $row)outboxCheck(hash_equals($row['SHA256'],hash_file('sha256',$database.'/migrations/'.$row['MIGRATION_FILE'])),'literal migration hash '.$row['MIGRATION_FILE']);
    $checksReady=$runner->inspect($db);outboxCheck(!in_array(false,$checksReady,true),'complete migration and seed inspection ready');
    $parent=outboxColumn($db,'factura');
    foreach(['web_invoice_relation_outbox','web_invoice_relation_projection_event'] as $table)outboxCheck(outboxColumn($db,$table)===$parent,'fresh UUID definition matches immutable parent '.$table);
    $oldRow=array_values(array_filter($ledger,static fn(array $r):bool=>$r['MIGRATION_FILE']===$old))[0];
    outboxCheck($oldRow['SHA256']===$oldHash,'historical ledger records original SQL hash');
    $runner->migrate($db);outboxCheck(outboxLedger($db)===$ledger,'full replay preserves every ledger row and timestamp');
    outboxCheck(!in_array(false,$runner->inspect($db),true),'full replay still ready');

    // A historical installation may have ASCII parent/children and a real old
    // applied checksum. The new prelude is pending; it must not rewrite data.
    $temporary=sys_get_temp_dir().'/uc130-outbox-migration-'.bin2hex(random_bytes(6));mkdir($temporary.'/migrations',0700,true);
    foreach([$old,$new,'2026_10_08_000008_add_seed_migration_ledger.sql'] as $file)copy($database.'/migrations/'.$file,$temporary.'/migrations/'.$file);
    $subset=new MigrationRunner($temporary);$history=$connect($schemas[1]);
    $history->exec('CREATE TABLE factura(UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE)ENGINE=InnoDB');
    $history->exec(file_get_contents($database.'/migrations/'.$old));
    $history->exec('CREATE TABLE sif_schema_migration(MIGRATION_FILE VARCHAR(255) PRIMARY KEY,SHA256 CHAR(64) NOT NULL,APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)ENGINE=InnoDB');
    $history->prepare('INSERT INTO sif_schema_migration VALUES(?,?,?)')->execute([$old,$oldHash,'2026-10-14 12:34:56']);
    $uuid='aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';$history->prepare('INSERT INTO factura VALUES(?)')->execute([$uuid]);
    $history->prepare("INSERT INTO web_invoice_relation_outbox(UUID_FACTURA,STATUS,ATTEMPTS,LAST_CODE)VALUES(?,'RETRY',3,'SYNTHETIC')")->execute([$uuid]);
    $history->prepare("INSERT INTO web_invoice_relation_projection_event(UUID_FACTURA,LEASE_TOKEN,ATTEMPT,RESULT_STATUS,RESULT_CODE)VALUES(?,REPEAT('a',32),3,'RETRY','SYNTHETIC')")->execute([$uuid]);
    $before=[];foreach(['factura','web_invoice_relation_outbox','web_invoice_relation_projection_event'] as $table)$before[$table]=$history->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
    $subset->migrate($history);
    foreach($before as $table=>$rows)outboxCheck($history->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC)===$rows,'historical data immutable '.$table);
    $saved=$history->query("SELECT SHA256,APPLIED_AT FROM sif_schema_migration WHERE MIGRATION_FILE='".$old."'")->fetch(PDO::FETCH_ASSOC);
    outboxCheck($saved===['SHA256'=>$oldHash,'APPLIED_AT'=>'2026-10-14 12:34:56'],'old applied checksum and time remain unchanged');
    $historyLedger=outboxLedger($history);$subset->migrate($history);outboxCheck(outboxLedger($history)===$historyLedger,'historical replay idempotent');

    // Partial previous attempt: preserve the valid first queue and its row;
    // create only its missing event table with the same UTF8 parent definition.
    $partial=$connect($schemas[2]);$partial->exec('CREATE TABLE factura(UUID_FACTURA CHAR(36) NOT NULL UNIQUE)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $guard=new WebInvoiceRelationOutboxMigrationGuard();$guard->assertBefore($partial);$partial->exec(file_get_contents($database.'/migrations/'.$new));$partial->exec('DROP TABLE web_invoice_relation_projection_event');
    $partial->prepare('INSERT INTO factura VALUES(?)')->execute([$uuid]);$partial->prepare("INSERT INTO web_invoice_relation_outbox(UUID_FACTURA,LAST_CODE)VALUES(?,'PRESERVE')")->execute([$uuid]);
    $queueBefore=$partial->query('SELECT * FROM web_invoice_relation_outbox')->fetchAll(PDO::FETCH_ASSOC);
    $subset->migrate($partial);outboxCheck($partial->query('SELECT * FROM web_invoice_relation_outbox')->fetchAll(PDO::FETCH_ASSOC)===$queueBefore,'partial old queue row preserved');
    $guard->assertAfter($partial);outboxCheck(true,'partial missing event repaired with correct FK');

    // Unknown existing schemas fail before any new table/ledger entry or data rewrite.
    $bad=$connect($schemas[3]);$bad->exec('CREATE TABLE factura(UUID_FACTURA CHAR(36) NOT NULL UNIQUE)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $bad->exec('CREATE TABLE web_invoice_relation_outbox(UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY)ENGINE=InnoDB');
    $bad->prepare('INSERT INTO web_invoice_relation_outbox VALUES(?)')->execute([$uuid]);
    outboxReject(fn()=>$subset->migrate($bad),'incompatible existing UUID/columns rejected');
    outboxCheck(!in_array('web_invoice_relation_projection_event',outboxTables($bad),true),'failure creates no event table');
    outboxCheck((int)$bad->query('SELECT COUNT(*) FROM web_invoice_relation_outbox')->fetchColumn()===1,'failure preserves existing queue row');
    $q=$bad->prepare('SELECT COUNT(*) FROM sif_schema_migration WHERE MIGRATION_FILE IN (?,?)');$q->execute([$old,$new]);outboxCheck((int)$q->fetchColumn()===0,'incompatible prelude and historical SQL never journalled');
    $bad->exec('DROP TABLE web_invoice_relation_outbox');$bad->exec('ALTER TABLE factura ENGINE=MyISAM');
    outboxReject(fn()=>$subset->migrate($bad),'nontransactional parent rejected before outbox DDL');
    outboxCheck(!in_array('web_invoice_relation_outbox',outboxTables($bad),true),'bad parent creates no queue');
    outboxCheck(hash_file('sha256',$database.'/migrations/'.$old)===$oldHash,'historical SQL unchanged after all runs');
    echo json_encode(['suite'=>'full outbox migration compatibility','passed'=>$checks,'migration_files'=>count($runner->files()),'skipped_migrations'=>[],
        'mysql'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION),'php'=>PHP_VERSION,'historical_sql_sha256'=>$oldHash,'operational_ddl'=>false],JSON_THROW_ON_ERROR)."\n";
} finally {
    foreach($schemas as $schema)$admin->exec('DROP DATABASE IF EXISTS '.$schema);
    if($temporary!==null){foreach(glob($temporary.'/migrations/*')?:[] as $file)unlink($file);rmdir($temporary.'/migrations');rmdir($temporary);}
}
