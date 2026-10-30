<?php

declare(strict_types=1);

// Synthetic identity relations only. New migration_lab_* schemas, no fiscal
// payload, real invoice importer, seeds, ledger inserts, DROP or TRUNCATE.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard as Guard;

$socket=getenv('PRISMA_IDENTITY_RECOVERY_MYSQL_SOCKET');
$expected=getenv('PRISMA_IDENTITY_RECOVERY_SERVER_UUID');
if (!is_string($socket) || $socket==='') { fwrite(STDERR,"SKIP: isolated identity recovery socket required\n"); exit(77); }
if (!is_string($expected) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1) {
    throw new RuntimeException('Explicit isolated identity server UUID required');
}
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO($dsn,'root','',$options);
if ($admin->query('SELECT VERSION()')->fetchColumn()!=='8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected) throw new RuntimeException('Wrong isolated identity lab');
$database=dirname(__DIR__).'/database/migrations/';
$source=$database.Guard::MIGRATION;
$raw=file_get_contents($source);
$create=substr($raw,0,strpos($raw,'INSERT INTO historical_invoice_legacy_coverage ('));
$prefix='migration_lab_identity_'.bin2hex(random_bytes(4));
$results=[];$assertions=0;

final class IdentityReadOnlyNativePdo extends PDO
{
    public int $reads=0;
    public int $writes=0;
    private function selectOnly(string $sql):void
    {
        if (preg_match('/^SELECT\b/',ltrim($sql))!==1) {++$this->writes;throw new LogicException('Guard must only SELECT');}
        ++$this->reads;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {$this->selectOnly($query);return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {$this->selectOnly($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
    public function exec(string $statement):int|false
    {++$this->writes;throw new LogicException('Guard may not execute SQL');}
}

function identityCheck(bool $ok,string $label):void
{global $assertions;if(!$ok)throw new RuntimeException('FAIL '.$label);++$assertions;}
function identityExec(PDO $db,string $sql):void
{
    $code=preg_replace('/--[^\n]*/','',$sql);
    if (preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|REPLACE)\b/i',$code)===1
        || preg_match('/(?:^|;)\s*(?:UPDATE|DELETE)\b/i',$code)===1) throw new LogicException('Forbidden identity lab SQL');
    $db->exec($sql);
}
function identityBase(string $suffix,bool $withLedger=true,bool $withRows=true):array
{
    global $admin,$prefix,$dsn,$options;
    $schema=$prefix.'_'.$suffix;
    identityCheck(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)===1,'new lab schema');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,'root','',$options);
    identityExec($db,"CREATE TABLE factura(UUID_FACTURA CHAR(36) NOT NULL UNIQUE,
        IDEMPOTENCY_KEY VARCHAR(100) NOT NULL UNIQUE,ESTAT_FACTURA VARCHAR(20) NOT NULL DEFAULT 'ISSUED',
        SOURCE_CHANNEL VARCHAR(30) NOT NULL,
        ESTAT_AEAT VARCHAR(20) NOT NULL DEFAULT 'NO_VERIFACTU',
        TIPUS_SERIE VARCHAR(1) NOT NULL DEFAULT 'A',
        TIPUS_FACTURA VARCHAR(5) NOT NULL DEFAULT 'F1')
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    identityExec($db,"CREATE TABLE fact_rels(ID BIGINT NOT NULL PRIMARY KEY,UUID_FACTURA CHAR(36) NOT NULL,
        SOURCE_TYPE VARCHAR(30) NOT NULL,SOURCE_ID BIGINT NULL,RELATION_TYPE VARCHAR(30) NOT NULL DEFAULT 'ORIGIN')
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    identityExec($db,"CREATE TABLE factura_linia(ID BIGINT PRIMARY KEY,UUID_FACTURA CHAR(36) NOT NULL,
        SOURCE_TYPE VARCHAR(30) NULL,SOURCE_ID BIGINT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // These original canonical tables/columns are referenced by the strict
    // UC-011 material R/lineage preflight. Without them a lab can pass an
    // obsolete preflight but fail when the actual owner contract is loaded.
    identityExec($db,"CREATE TABLE factura_rectificacio(
        ID BIGINT NOT NULL PRIMARY KEY AUTO_INCREMENT,
        UUID_FACTURA_RECTIFICATIVA CHAR(36) NOT NULL,
        UUID_FACTURA_RECTIFICADA CHAR(36) NOT NULL,
        MOTIU VARCHAR(80) NOT NULL,MODE_RECTIFICACIO VARCHAR(30) NOT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if($withLedger)identityExec($db,'CREATE TABLE sif_schema_migration(MIGRATION_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
        SHA256 CHAR(64) NOT NULL,APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    if($withRows){
        identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL) VALUES
            ('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','old-key-a','HISTORICAL','MIGRACIO'),
            ('bbbbbbbb-bbbb-4ccc-8ddd-eeeeeeeeeeee','old-key-b','HISTORICAL','MIGRACIO')");
        identityExec($db,"INSERT INTO fact_rels VALUES
            (41,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',101,'HISTORIC_LINK'),
            (42,'bbbbbbbb-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',102,'HISTORIC_LINK')");
    }
    return[$db,new IdentityReadOnlyNativePdo($dsn.';dbname='.$schema,'root','',$options),$schema];
}
function identitySourceRows(PDO $db):array
{
    $all=[];
    foreach(['factura','fact_rels','factura_linia','factura_rectificacio','sif_schema_migration','sentinel']as$table){
        $q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);
        if((int)$q->fetchColumn()===1)$all[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return$all;
}
function identityClaims(PDO $db):array
{
    return$db->query('SELECT * FROM historical_invoice_legacy_coverage ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
}
function identityCase(string $label,?callable $fixture=null,?string $review=null,bool $withLedger=true,bool $withRows=true):void
{
    global$results,$source;
    [$db,$read,$schema]=identityBase(str_pad((string)count($results),2,'0',STR_PAD_LEFT),$withLedger,$withRows);
    if($fixture!==null)$fixture($db);
    $before=identitySourceRows($db);
    $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='historical_invoice_legacy_coverage'");$present=(int)$q->fetchColumn()===1;
    $claimsBefore=$present?identityClaims($db):[];
    $columnsBefore=$db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
    $error=null;$sql=null;
    try{
        $sql=(new Guard())->executionSql($read,$source);
        identityCheck($review===null,'expected review '.$label);
        identityExec($db,$sql);
        (new Guard())->assertAfter($read,$source);
        identityCheck((new Guard())->executionSql($read,$source)==='DO 0','complete literal replay');
        $after=identityClaims($db);$byId=[];foreach($after as$row)$byId[$row['ID']]=$row;
        foreach($claimsBefore as$row)identityCheck(($byId[$row['ID']]??null)===$row,'original claim ID/time/content preserved');
        identityCheck(count($after)===($withRows?2:0),'complete source-to-claim count');
        if($present&&count($claimsBefore)<count($after)){
            identityCheck(str_starts_with($sql,'INSERT INTO historical_invoice_legacy_coverage ('),'resume emits only INSERT');
            identityCheck(str_contains($sql,'NOT EXISTS')
                &&!str_contains(preg_replace('/--[^\n]*/','',$sql),'DISTINCT'),'resume preserves duplicates classification');
        }
        if($present&&count($claimsBefore)===count($after))identityCheck($sql==='DO 0','existing complete set no writes');
    }catch(RuntimeException$exception){
        $error=$exception->getMessage();if($review===null||!str_contains($error,$review))throw$exception;
        identityCheck($db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC)===$columnsBefore,
            'review leaves schema untouched');
        if($present)identityCheck(identityClaims($db)===$claimsBefore,'review leaves claims untouched');
    }
    identityCheck(($review===null)===($error===null),'expected outcome');
    identityCheck(identitySourceRows($db)===$before,'all source rows and ledger preserved');
    identityCheck($read->writes===0&&$read->reads>0,'guard and postflight SELECT-only');
    $results[]=['label'=>$label,'passed'=>true,'review_expected'=>$review!==null,'source_rows_preserved'=>true,
        'existing_claims_preserved'=>true,'guard_write_attempts'=>$read->writes,'guard_read_queries'=>$read->reads];
    echo'PASS '.$label."\n";
}
function identityCreate(PDO $db,?callable $change=null):void
{global$create;$sql=$create;if($change!==null)$sql=$change($sql);identityExec($db,$sql);}
function identityOldClaim(PDO $db,string $uuid='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',int $sourceId=101,string $key='old-key-a'):void
{
    $q=$db->prepare("INSERT INTO historical_invoice_legacy_coverage(ID,SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY,CREATED_AT)
        VALUES(77,'HISTORIC_WEB_FACTURES',?,?,?,'2001-02-03 04:05:06')");$q->execute([$sourceId,$uuid,$key]);
}

try{
    identityCase('fresh immutable CREATE and technical identity backfill');
    identityCase('interruption after CREATE resumes missing-only',static function(PDO$db):void{identityCreate($db);});
    identityCase('partial exact claim set preserves original ID and timestamp',static function(PDO$db):void{identityCreate($db);identityOldClaim($db);});
    identityCase('interruption after complete INSERT returns no-op',static function(PDO$db):void{
        global$raw;identityExec($db,$raw);
    });
    // A case-insensitive FK may accept a folded claim UUID, but historical
    // provenance must match the invoice's literal UUID bytes after recovery.
    identityCase('case-variant UUID inside an existing claim stays review',static function(PDO$db):void{
        identityCreate($db);
        identityOldClaim($db,'AAAAAAAA-bbbb-4ccc-8ddd-eeeeeeeeeeee',101,'old-key-a');
    },'blocking groups');
    identityCase('same source key different invoice stays review',static function(PDO$db):void{
        identityCreate($db);identityOldClaim($db,'bbbbbbbb-bbbb-4ccc-8ddd-eeeeeeeeeeee',101,'old-key-b');
    },'blocking groups');
    identityCase('same UUID attached to another source stays review',static function(PDO$db):void{
        identityCreate($db);identityOldClaim($db,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',999);
    },'blocking groups');
    identityCase('same-fold idempotency payload difference stays review',static function(PDO$db):void{
        identityCreate($db);identityOldClaim($db,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',101,'OLD-KEY-A');
    },'without overwrite');
    identityCase('case-variant source UUID is not silently canonicalized',static function(PDO$db):void{
        identityExec($db,"INSERT INTO fact_rels VALUES(43,'AAAAAAAA-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',103,'HISTORIC_LINK')");
    },'blocking groups');
    identityCase('duplicate exact source relation blocks before CREATE',static function(PDO$db):void{
        identityExec($db,"INSERT INTO fact_rels VALUES(43,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',101,'HISTORIC_LINK')");
    },'blocking groups');
    identityCase('orphan source invoice blocks before CREATE',static function(PDO$db):void{
        identityExec($db,"INSERT INTO fact_rels VALUES(43,'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',103,'HISTORIC_LINK')");
    },'blocking groups');
    identityCase('case-variant source token blocks before CREATE',static function(PDO$db):void{
        identityExec($db,"INSERT INTO fact_rels VALUES(43,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','historic_web_factures',103,'HISTORIC_LINK')");
    },'blocking groups');
    identityCase('otherwise valid case-fold source channel stays literal-byte review',static function(PDO$db):void{
        identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL) VALUES
            ('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','old-key-a','HISTORICAL','migracio')");
        identityExec($db,"INSERT INTO fact_rels VALUES
            (41,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',101,'HISTORIC_LINK')");
    },'source identity literal bytes',true,false);
    identityCase('orphan historical invoice line blocks before CREATE',
        static function(PDO$db):void{
            identityExec($db,"INSERT INTO factura_linia(ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID)
                VALUES(15,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',999)");
        },'blocking groups');
    identityCase('R without reviewed original lineage blocks before CREATE',
        static function(PDO$db):void{
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL,
                ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','r-key','HISTORICAL','MIGRACIO',
                'NO_VERIFACTU','R','R4')");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (44,'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',104,'HISTORIC_LINK')");
        },'blocking groups');
    identityCase('R with invalid original fiscal classification blocks before CREATE',
        static function(PDO$db):void{
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL,
                ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','r-key','HISTORICAL','MIGRACIO',
                'NO_VERIFACTU','R','R4')");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (44,'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',104,'HISTORIC_LINK')");
            identityExec($db,"INSERT INTO factura_rectificacio(
                UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MOTIU,MODE_RECTIFICACIO)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','revisio','MODE_INVALID')");
        },'blocking groups');
    // Collation-equal UUIDs must never satisfy reviewed R lineage without
    // literal, byte-exact identity. MySQL8 lab only, no real invoice import.
    foreach ([
        'R rectifier UUID differs only by case' => [
            'CCCCCCCC-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ],
        'R original UUID differs only by case' => [
            'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            'AAAAAAAA-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ],
    ] as $caseName => [$rrUuid, $originalUuid]) {
        identityCase($caseName, static function(PDO $db) use ($rrUuid, $originalUuid): void {
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL,
                ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','r-key','HISTORICAL','MIGRACIO',
                'NO_VERIFACTU','R','R4')");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (44,'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',104,'HISTORIC_LINK')");
            $insert = $db->prepare("INSERT INTO factura_rectificacio(
                UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MOTIU,MODE_RECTIFICACIO)
                VALUES(?,?,'revisio','DIFERENCIES')");
            if (!$insert instanceof PDOStatement
                || $insert->execute([$rrUuid, $originalUuid]) !== true) {
                throw new RuntimeException('Could not stage synthetic R UUID fixture');
            }
        }, 'blocking groups');
    }
    identityCase('historical AEAT casefolded value is rejected before CREATE',
        static function(PDO $db): void {
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,
                SOURCE_CHANNEL,ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','old-key-a','HISTORICAL',
                'MIGRACIO','no_verifactu','A','F1')");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (41,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',101,'HISTORIC_LINK')");
        }, 'blocking groups', true, false);
    identityCase('historical state casefolded value is rejected before CREATE',
        static function(PDO $db): void {
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,
                SOURCE_CHANNEL,ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','old-key-a','historical',
                'MIGRACIO','NO_VERIFACTU','A','F1')");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (41,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',101,'HISTORIC_LINK')");
        }, 'blocking groups', true, false);
    foreach ([
        'R fiscal subtype casefolded value is rejected' => ['r4','DIFERENCIES'],
        'R rectification mode casefolded value is rejected' => ['R4','diferencies'],
    ] as $label => [$rType, $rMode]) {
        identityCase($label, static function(PDO $db) use ($rType, $rMode): void {
            identityExec($db,"INSERT INTO factura(UUID_FACTURA,IDEMPOTENCY_KEY,ESTAT_FACTURA,SOURCE_CHANNEL,
                ESTAT_AEAT,TIPUS_SERIE,TIPUS_FACTURA)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','r-key','HISTORICAL','MIGRACIO',
                'NO_VERIFACTU','R',".$db->quote($rType).")");
            identityExec($db,"INSERT INTO fact_rels VALUES
                (44,'cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee','HISTORIC_WEB_FACTURES',104,'HISTORIC_LINK')");
            $stmt=$db->prepare("INSERT INTO factura_rectificacio(
                UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MOTIU,MODE_RECTIFICACIO)
                VALUES('cccccccc-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','Synthetic reviewed correction',?)");
            if (!$stmt instanceof PDOStatement || $stmt->execute([$rMode]) !== true) {
                throw new RuntimeException('Could not stage synthetic R mode fixture');
            }
        }, 'blocking groups');
    }
    identityCase('canonical CREATE incompatible parent collation rejected',static function(PDO$db):void{
        identityExec($db,'ALTER TABLE factura MODIFY UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL');
    },'source identity column');
    identityCase('extra target column remains review',static function(PDO$db):void{
        identityCreate($db);identityExec($db,'ALTER TABLE historical_invoice_legacy_coverage ADD COLUMN EXTRA_COLUMN INT NULL');
    },'column set');
    identityCase('target trigger blocks before side-effect INSERT',static function(PDO$db):void{
        identityCreate($db);identityExec($db,'CREATE TABLE sentinel(ID INT) ENGINE=MyISAM');
        identityExec($db,'CREATE TRIGGER identity_side_effect BEFORE INSERT ON historical_invoice_legacy_coverage FOR EACH ROW INSERT INTO sentinel VALUES(1)');
    },'target has a trigger');
    identityCase('case-fold equivalent CHECK is divergent',static function(PDO$db):void{
        identityCreate($db,static fn(string$sql):string=>str_replace("SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'","SOURCE_TYPE = 'historic_web_factures'",$sql));
    },'constraint definition');
    identityCase('foreign key cascade is divergent',static function(PDO$db):void{
        identityCreate($db,static fn(string$sql):string=>str_replace('REFERENCES factura(UUID_FACTURA)','REFERENCES factura(UUID_FACTURA) ON DELETE CASCADE',$sql));
    },'foreign key differs');
    identityCase('unqualified missing ledger blocks before CREATE',null,'preflight state',false);
    identityCase('empty source completes schema without inventing claims',null,null,true,false);
    $report=['format'=>'PRISMA_HISTORICAL_IDENTITY_RECOVERY_NATIVE_V1','mysql'=>'8.0.40',
        'cases'=>$results,'passed'=>count($results),'failed'=>0,'assertions'=>$assertions,
        'canonical_source_sha256'=>hash_file('sha256',$source),
        'runtime_source_sha256'=>[
            'sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php'=>hash_file('sha256',dirname(__DIR__).'/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php'),
            'sif/src/Database/DirectTriggerMetadataVisibility.php'=>hash_file('sha256',dirname(__DIR__).'/src/Database/DirectTriggerMetadataVisibility.php'),
            'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php'=>hash_file('sha256',dirname(__DIR__).'/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php')],
        'test_source_sha256'=>hash_file('sha256',__FILE__),'network'=>'none','only_new_lab_schemas'=>true,
        'real_historical_snapshot_restored'=>false,'synthetic_invoice_source_rows_created_for_fixture'=>true,
        'migration_execution_invoice_fiscal_or_payment_rows_written'=>false,
        'technical_identity_rows_only'=>true,'manual_ledger_changes'=>false,'seed_payloads_executed'=>0,
        'drop_truncate_executed'=>false,'owner_importer_executed'=>false,'application_allowed'=>false];
    $output=getenv('PRISMA_IDENTITY_RECOVERY_EVIDENCE');
    if(is_string($output)&&$output!==''){
        $handle=fopen($output,'x');if($handle===false)throw new RuntimeException('Evidence must be new');
        chmod($output,0600);fwrite($handle,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");fclose($handle);
    }
    echo'RESULT '.count($results).' PASS / 0 FAIL; '.$assertions." assertions\n";
}catch(Throwable$error){fwrite(STDERR,'FAIL '.$error->getMessage()."\n");exit(1);}
