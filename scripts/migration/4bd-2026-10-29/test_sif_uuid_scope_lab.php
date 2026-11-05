<?php
declare(strict_types=1);

// Opt-in MySQL8 lab through a local Unix socket only. No resets/DROP/TRUNCATE.
// Uses fresh migration_lab_* schemas and synthetic rows; no application bootstrap.
$socket = getenv('PRISMA_SIF_UUID_LAB_SOCKET');
if (!is_string($socket) || $socket === '' || !is_file($socket) && !file_exists($socket)) {
    fwrite(STDERR, "PRISMA_SIF_UUID_LAB_SOCKET must identify the isolated lab socket\n"); exit(2);
}
$repo = dirname(__DIR__, 3);
spl_autoload_register(static function (string $name) use ($repo): void {
    $prefix = 'Prisma\\Sif\\';
    if (str_starts_with($name, $prefix)) {
        $path = $repo.'/sif/src/'.str_replace('\\', '/', substr($name, strlen($prefix))).'.php';
        if (is_file($path)) require_once $path;
    }
});
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\UsocFundScopeMigrationGuard as Guard;

function check(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
function db(string $collation = 'utf8mb4_0900_ai_ci'): PDO {
    global $socket;
    $db = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $schema = 'migration_lab_uuid_scope_'.bin2hex(random_bytes(8));
    $db->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE '.$collation);
    $db->exec('USE `'.$schema.'`');
    $db->exec("CREATE TABLE factura (ID BIGINT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE enrollment_fund_movement (
        ID BIGINT AUTO_INCREMENT PRIMARY KEY,
        UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        MOVEMENT_TYPE VARCHAR(40) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE ".$collation);
    $db->exec("INSERT INTO enrollment_fund_movement (ID,MOVEMENT_TYPE) VALUES (77,'EXTERNAL_ALLOCATION')");
    return $db;
}
function directory(bool $tampered = false): string {
    global $repo;
    $dir = sys_get_temp_dir().'/prisma-uuid-scope-'.bin2hex(random_bytes(8));
    mkdir($dir.'/migrations', 0700, true); mkdir($dir.'/seeds', 0700);
    foreach (['2026_10_08_000008_add_seed_migration_ledger.sql',Guard::MIGRATION] as $file) {
        copy($repo.'/sif/database/migrations/'.$file, $dir.'/migrations/'.$file);
    }
    if ($tampered) file_put_contents($dir.'/migrations/'.Guard::MIGRATION, "\n-- synthetic changed source\n", FILE_APPEND);
    return $dir;
}
function scopeColumns(PDO $db): int {
    return (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='enrollment_fund_movement' AND COLUMN_NAME IN ('SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA')")->fetchColumn();
}
function expectReview(PDO $db, string $dir): void {
    try { (new MigrationRunner($dir))->migrate($db); throw new RuntimeException('expected REVIEW'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),'fund UUID scope migration REVIEW'),'unexpected error '.$e->getMessage()); }
    $q=$db->prepare('SELECT COUNT(*) FROM sif_schema_migration WHERE MIGRATION_FILE=?');$q->execute([Guard::MIGRATION]);
    check((int)$q->fetchColumn()===0,'review recorded source in ledger');
}
$passed = 0;
try {
    $guard = new Guard(); $source = $repo.'/sif/database/migrations/'.Guard::MIGRATION;
    // Reproduce the real 3780 failure, then execute through the canonical runner.
    $db=db();
    try { $db->exec((string)file_get_contents($source)); throw new RuntimeException('raw ALTER unexpectedly worked'); }
    catch (PDOException $e) { check((int)($e->errorInfo[1]??0)===3780,'expected FK collation failure'); }
    check(scopeColumns($db)===0,'failed raw ALTER partially installed columns'); ++$passed;
    $dir=directory();$runner=new MigrationRunner($dir);$messages=$runner->migrate($db);
    check(count($messages)===2,'canonical source count');$guard->assertAfter($db);
    check(scopeColumns($db)===2,'guarded ALTER absent');
    check((int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement WHERE ID=77 AND SOURCE_UUID_FACTURA IS NULL AND DESTINATION_UUID_FACTURA IS NULL')->fetchColumn()===1,'synthetic existing row changed');
    check($db->query("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement'")->fetchColumn()==='utf8mb4_0900_ai_ci','table default changed');
    $q=$db->prepare('SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?');$q->execute([Guard::MIGRATION]);
    check($q->fetchColumn()===Guard::SOURCE_SHA256,'canonical SHA not recorded'); ++$passed;
    foreach ($runner->migrate($db) as $message) check(str_starts_with($message,'Skipped '),'replay did not skip'); ++$passed;
    // Completed DDL without ledger: exact metadata permits canonical recovery.
    $db=db();$db->exec($guard->executionSql($db,$source));(new MigrationRunner(directory()))->migrate($db);$guard->assertAfter($db);++$passed;
    // Matching default collations are supported too.
    $db=db('utf8mb4_unicode_ci');(new MigrationRunner(directory()))->migrate($db);$guard->assertAfter($db);++$passed;
    // A partial install stops before changing the remaining column or ledger.
    $db=db();$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN SOURCE_UUID_FACTURA CHAR(36) NULL');expectReview($db,directory());check(scopeColumns($db)===1,'partial installation overwritten');++$passed;
    // A completed-looking schema with a different CHECK is still REVIEW.
    $db=db();$sql=$guard->executionSql($db,$source);
    $sql=str_replace("MOVEMENT_TYPE = 'INTERNAL_TRANSFER'", "MOVEMENT_TYPE <> 'INTERNAL_TRANSFER'",$sql);
    $db->exec($sql);expectReview($db,directory());++$passed;
    // String bytes must survive metadata normalization unchanged. These used
    // to collapse to the canonical literal and could falsely enter the ledger.
    foreach (['INTERNAL_ TRANSFER', 'internal_transfer', 'INTERNAL_utf8mb4_TRANSFER', 'INTERNAL_`TRANSFER'] as $literal) {
        $db=db();$sql=$guard->executionSql($db,$source);
        $sql=str_replace("MOVEMENT_TYPE = 'INTERNAL_TRANSFER'", "MOVEMENT_TYPE = '".$literal."'",$sql);
        $db->exec($sql);expectReview($db,directory());++$passed;
    }
    // Wrong referential actions must not be adopted after an interruption.
    $db=db();$sql=$guard->executionSql($db,$source);
    $sql=str_replace('REFERENCES factura(UUID_FACTURA),','REFERENCES factura(UUID_FACTURA) ON DELETE CASCADE,',$sql);
    $db->exec($sql);expectReview($db,directory());++$passed;
    // Same-named CHECK elsewhere is rejected before irreversible ALTER.
    $db=db();$db->exec('CREATE TABLE collision (ID INT, CONSTRAINT chk_fund_transfer_invoice_scope CHECK (ID>0))');expectReview($db,directory());check(scopeColumns($db)===0,'collision changed schema');++$passed;
    $db=db();$db->exec('ALTER TABLE enrollment_fund_movement ADD INDEX fk_fund_transfer_source_invoice (ID)');expectReview($db,directory());check(scopeColumns($db)===0,'index collision changed schema');++$passed;
    $db=db();expectReview($db,directory(true));check(scopeColumns($db)===0,'changed source altered schema');++$passed;
    $db=db('utf8mb4_general_ci');expectReview($db,directory());check(scopeColumns($db)===0,'unknown collation changed schema');++$passed;
    // A valid ledger cannot hide physical CHECK drift in read-only postflight.
    $db=db();$runner=new MigrationRunner(directory());$runner->migrate($db);
    check(($runner->inspect($db)['uc090_fund_uuid_scope_physical_contract']??null)===true,'healthy scope postflight failed');
    $ledgerRows=(int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn();
    $db->exec('ALTER TABLE enrollment_fund_movement ALTER CHECK chk_fund_transfer_invoice_scope NOT ENFORCED');
    check(($runner->inspect($db)['uc090_fund_uuid_scope_physical_contract']??null)===false,'postflight accepted unenforced CHECK');
    check((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===$ledgerRows,'postflight changed ledger');++$passed;
    print json_encode(['ok'=>true,'tests'=>$passed,'mysql'=>(string)$db->query('SELECT VERSION()')->fetchColumn(),
        'scope'=>'local Unix socket migration_lab_* synthetic data','canonical_sql_unchanged'=>hash_file('sha256',$source)===Guard::SOURCE_SHA256,
        'canonical_runner_owns_ledger'=>true,'no_drop_truncate'=>true],JSON_UNESCAPED_SLASHES)."\n";
} catch (Throwable $e) { fwrite(STDERR,json_encode(['ok'=>false,'tests_before_failure'=>$passed,'error'=>$e->getMessage()])."\n");exit(1); }
