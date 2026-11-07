<?php
declare(strict_types=1);

// Synthetic local/CI integration. Fixed loopback DSN, fixture-only password,
// explicit opt-in and an empty-database assertion; never hosting credentials.
if (getenv('UC011_TEST_MYSQL') !== 'LOCAL_EPHEMERAL_SERVICE') {
    throw new RuntimeException('EPHEMERAL_LOCAL_SERVICE_REQUIRED');
}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard as Guard;
$db=new PDO('mysql:host=127.0.0.1;port=33060;dbname=sif_dev;charset=utf8mb4','root','ci-fixture-only',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$need=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Native assertion failed');};
$need((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()===0);
$db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
$db->exec("SET SESSION time_zone='+00:00'");
$db->exec("CREATE TABLE factura (
 UUID_FACTURA CHAR(36) NOT NULL PRIMARY KEY, IDEMPOTENCY_KEY VARCHAR(100) NOT NULL UNIQUE,
 ESTAT_FACTURA VARCHAR(20) NOT NULL, SOURCE_CHANNEL VARCHAR(30) NOT NULL,
 ESTAT_AEAT VARCHAR(30) NOT NULL, TIPUS_SERIE VARCHAR(2) NOT NULL, TIPUS_FACTURA VARCHAR(2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("CREATE TABLE fact_rels (
 ID BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36) NOT NULL,
 SOURCE_TYPE VARCHAR(30) NOT NULL, SOURCE_ID BIGINT NULL, RELATION_TYPE VARCHAR(30) NOT NULL,
 KEY by_source (SOURCE_TYPE,SOURCE_ID), KEY by_invoice(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("CREATE TABLE factura_linia (
 ID BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36) NOT NULL,
 SOURCE_TYPE VARCHAR(30) NULL, SOURCE_ID BIGINT NULL, KEY by_invoice(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("CREATE TABLE factura_rectificacio (
 UUID_FACTURA_RECTIFICATIVA CHAR(36) NOT NULL, UUID_FACTURA_RECTIFICADA CHAR(36) NOT NULL,
 MODE_RECTIFICACIO VARCHAR(30) NOT NULL, MOTIU TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->exec("CREATE TABLE sif_schema_migration (
 MIGRATION_FILE VARCHAR(255) NOT NULL PRIMARY KEY, SHA256 CHAR(64) NOT NULL,
 APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$directory=dirname(__DIR__).'/database';
$canonical=file_get_contents($directory.'/migrations/'.Guard::MIGRATION);
$need(hash('sha256',$canonical)===Guard::SOURCE_SHA256);
$create=substr($canonical,0,strpos($canonical,'INSERT INTO historical_invoice_legacy_coverage ('));
$db->exec($create);
foreach([1,2] as $id){
    $uuid=sprintf('00000000-0000-4000-8000-%012d',$id);
    $key=$id===1?'fixture-one':'fixture-two';
    $db->prepare("INSERT INTO factura VALUES (?,?,'HISTORICAL','MIGRACIO','NO_VERIFACTU','A','F1')")->execute([$uuid,$key]);
    $db->prepare("INSERT INTO fact_rels (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,RELATION_TYPE) VALUES (?,'HISTORIC_WEB_FACTURES',?,'HISTORIC_LINK')")->execute([$uuid,$id]);
    $db->prepare("INSERT INTO factura_linia (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID) VALUES (?,'HISTORIC_WEB_FACTURES',?)")->execute([$uuid,$id]);
}
$runner=new MigrationRunner($directory);
$rows=$db->query("SELECT fr.SOURCE_TYPE,fr.SOURCE_ID,fr.UUID_FACTURA,f.IDEMPOTENCY_KEY FROM fact_rels fr JOIN factura f ON f.UUID_FACTURA=fr.UUID_FACTURA ORDER BY fr.SOURCE_ID")->fetchAll();
$fp=new ReflectionMethod(MigrationRunner::class,'historicalIdentityDataFingerprint');
$profile=['format'=>'PRISMA_UC011_EXISTING_IDENTITY_DATA_V1','schema'=>'sif_dev',
 'server_uuid'=>$db->query('SELECT @@server_uuid')->fetchColumn(),'source_count'=>2,
 'source_sha256'=>$fp->invoke(null,$rows),'migration_sha256'=>Guard::SOURCE_SHA256];
$confirm='APPLY_EXISTING_HISTORICAL_IDENTITIES_DATA_ONLY';
$db->exec('ALTER TABLE historical_invoice_legacy_coverage DROP CHECK chk_historical_invoice_legacy_source_id');
$blocked=false;
try{$runner->backfillHistoricalIdentityData($db,$profile,$confirm);}catch(RuntimeException $e){$blocked=true;}
$need($blocked&&(int)$db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn()===0);
echo "PASS physical CHECK required before data\n";
$db->exec('ALTER TABLE historical_invoice_legacy_coverage ADD CONSTRAINT chk_historical_invoice_legacy_source_id CHECK (SOURCE_ID > 0)');
$result=$runner->backfillHistoricalIdentityData($db,$profile,$confirm);
$need($result['inserted_rows']===2&&$result['data_committed']===true&&$result['canonical_ledger_written']===false);
$need((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===0);
echo "PASS native atomic insert without ledger writes\n";
$result=$runner->backfillHistoricalIdentityData($db,$profile,$confirm);
$need($result['inserted_rows']===0&&$result['status']==='ALREADY_PRESENT');
echo "PASS native replay\n";
$wrong=$profile;$wrong['source_sha256']=str_repeat('0',64);$blocked=false;
try{$runner->backfillHistoricalIdentityData($db,$wrong,$confirm);}catch(RuntimeException $e){$blocked=true;}
$need($blocked&&!$db->inTransaction()&&(int)$db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn()===2);
echo "PASS changed source binding blocks and rolls back\n";
