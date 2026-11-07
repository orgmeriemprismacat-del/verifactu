<?php
declare(strict_types=1);

// Test-only guard double: verifies runner orchestration, not MySQL metadata.
// The production recovery guard is unchanged and is not replaced in packages.
namespace Prisma\Sif\Database {
    final class HistoricalInvoiceIdentityMigrationRecoveryGuard {
        public const MIGRATION = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
        public const SOURCE_SHA256 = '04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7';
        public function executionSql(\PDO $db, string $file): string {
            if ($db->failure === 'guard') throw new \RuntimeException('physical guard');
            return count($db->claims) === count($db->sources) ? 'DO 0'
                : 'INSERT INTO historical_invoice_legacy_coverage (TEST_ONLY) SELECT 1';
        }
        public function assertAfter(\PDO $db, string $file): void {
            if ($db->failure === 'postflight') throw new \RuntimeException('postflight');
            if (count($db->claims) !== count($db->sources)) throw new \RuntimeException('incomplete');
        }
    }
}
namespace {
    require dirname(__DIR__).'/src/autoload.php';
    use Prisma\Sif\Database\MigrationRunner;
    use Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard as Guard;

    final class IdentityDataStatement extends PDOStatement {
        private mixed $value;
        public function __construct(private Closure $resolve) {}
        public function execute(?array $params = null): bool { $this->value=($this->resolve)();return true; }
        public function fetchColumn(int $column = 0): mixed { return $this->value; }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->value[0] ?? false; }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->value; }
        public function errorCode(): ?string { return '00000'; }
    }
    final class IdentityDataPdo extends PDO {
        public array $claims=[];
        public array $sources;
        public string $failure='';
        public string $schema='sif_dev';
        public bool $active=false;
        public int $writes=0;
        public int $commits=0;
        public int $rollbacks=0;
        private array $snapshot=[];
        public function __construct() {
            $this->sources=[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'1',
                'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000001','IDEMPOTENCY_KEY'=>'fixture-one'],
                ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>2,
                'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000002','IDEMPOTENCY_KEY'=>'fixture-two']];
        }
        public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
        public function inTransaction(): bool { return $this->active; }
        public function beginTransaction(): bool { $this->snapshot=$this->claims;$this->active=true;return true; }
        public function commit(): bool {
            if($this->failure==='commit') return false;
            $this->active=false;$this->commits++;return true;
        }
        public function rollBack(): bool { $this->claims=$this->snapshot;$this->active=false;$this->rollbacks++;return true; }
        public function prepare(string $query, array $options = []): PDOStatement|false {
            return new IdentityDataStatement(fn()=> $this->resolve($query));
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
            $s=$this->prepare($query);$s->execute();return $s;
        }
        private function resolve(string $sql): mixed {
            if($sql==='SELECT DATABASE()') return $this->schema;
            if(str_contains($sql,'GET_LOCK(')||str_contains($sql,'RELEASE_LOCK(')) return 1;
            if(str_contains($sql,'DATABASE() AS SCHEMA_NAME')) return [[
                'SCHEMA_NAME'=>$this->schema,'SERVER_UUID'=>'00000000-0000-4000-8000-000000000111',
                'FK_CHECKS'=>1,'UNIQUE_CHECKS'=>1,'AUTOCOMMIT'=>1,
                'SQL_MODE'=>'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION','TIME_ZONE'=>'+00:00',
                'CHARACTER_SET_CLIENT'=>'utf8mb4','COLLATION_CONNECTION'=>'utf8mb4_unicode_ci',
                'DEFINITION_ACCOUNT'=>'fixture@localhost','DATABASE_COLLATION'=>'utf8mb4_unicode_ci']];
            if(str_contains($sql,'information_schema.TABLES')) return 1;
            if(str_contains($sql,'SELECT fr.SOURCE_TYPE')) return $this->sources;
            if(str_contains($sql,'SELECT UUID_FACTURA FROM factura_linia')) return [];
            if(str_contains($sql,'SELECT SOURCE_TYPE,SOURCE_ID')) return $this->claims;
            if(str_contains($sql,'SELECT MIGRATION_FILE,SHA256,APPLIED_AT')) {
                return $this->failure==='ledger' && $this->writes>0 ? [['changed'=>'unexpected']] : [];
            }
            throw new RuntimeException('Unexpected SELECT in fixture');
        }
        public function exec(string $statement): int|false {
            if($statement==='SET TRANSACTION ISOLATION LEVEL SERIALIZABLE') return 0;
            if(str_starts_with($statement,'INSERT INTO historical_invoice_legacy_coverage (')) {
                if(!$this->active) throw new RuntimeException('DML outside transaction');
                $n=count($this->sources)-count($this->claims);$this->writes++;
                $this->claims=$this->sources;
                if($this->failure==='insert') throw new RuntimeException('simulated insert failure');
                if($this->failure==='count') return $n-1;
                return $n;
            }
            throw new RuntimeException('Forbidden DDL/ledger/other DML in fixture');
        }
    }
    $runner=new MigrationRunner(dirname(__DIR__).'/database');
    $fingerprint=new ReflectionMethod(MigrationRunner::class,'historicalIdentityDataFingerprint');
    $sample=new IdentityDataPdo();
    $profile=['format'=>'PRISMA_UC011_EXISTING_IDENTITY_DATA_V1','schema'=>'sif_dev',
        'server_uuid'=>'00000000-0000-4000-8000-000000000111','source_count'=>2,
        'source_sha256'=>$fingerprint->invoke(null,$sample->sources),'migration_sha256'=>Guard::SOURCE_SHA256];
    $confirmation='APPLY_EXISTING_HISTORICAL_IDENTITIES_DATA_ONLY';
    $pass=0;
    $need=static function(bool $ok):void { if(!$ok) throw new RuntimeException('Test assertion failed'); };
    foreach(['guard','insert','postflight','ledger','commit','count','source','target','confirmation'] as $failure){
        $db=new IdentityDataPdo();$db->failure=$failure;$bound=$profile;
        if($failure==='source')$bound['source_sha256']=str_repeat('0',64);
        if($failure==='target')$db->schema='factures';
        $thrown=false;
        try{$runner->backfillHistoricalIdentityData($db,$bound,$failure==='confirmation'?'YES':$confirmation);}
        catch(Throwable $e){$thrown=true;}
        $need($thrown&&$db->commits===0&&$db->claims===[]&&!$db->active);
        if(in_array($failure,['guard','target','confirmation','source'],true))$need($db->writes===0);
        else $need($db->rollbacks===1);
        echo 'PASS '.$failure."\n";$pass++;
    }
    $db=new IdentityDataPdo();
    $result=$runner->backfillHistoricalIdentityData($db,$profile,$confirmation);
    $need($result['status']==='APPLIED_DATA_ONLY'&&$result['inserted_rows']===2
        &&$result['canonical_ledger_written']===false&&$db->commits===1&&$db->writes===1);
    echo "PASS apply\n";$pass++;
    $result=$runner->backfillHistoricalIdentityData($db,$profile,$confirmation);
    $need($result['status']==='ALREADY_PRESENT'&&$result['inserted_rows']===0&&$db->writes===1);
    echo "PASS replay\n";$pass++;
    $invalid=$sample->sources;$invalid[1]['SOURCE_ID']='01';$thrown=false;
    try{$fingerprint->invoke(null,$invalid);}catch(Throwable $e){$thrown=true;}
    $need($thrown);echo "PASS noncanonical-identity\n";$pass++;
    echo "PASS {$pass} runner tests with PDO/guard doubles; no MySQL\n";
}
