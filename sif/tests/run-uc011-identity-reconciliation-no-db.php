<?php
declare(strict_types=1);

// Orchestration tests with PDO, metadata-visibility and physical-identity
// doubles. The real reconciliation policy and real UC011 preflight run here.
// This suite does not certify native MySQL metadata, locking or concurrency.
namespace Prisma\Sif\Database {
    final class HistoricalInvoiceIdentityMigrationRecoveryGuard {
        public const MIGRATION='2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
        public const SOURCE_SHA256='04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7';
        public function assertAfter(\PDO $db,string $file):void {
            $db->physicalChecks++;
            if($db->failure==='physical')throw new \RuntimeException('PHYSICAL_GUARD_REJECTED');
        }
        public function executionSql(\PDO $db,string $file):string {
            return $db->failure==='remaining-data'?'INSERT INTO forbidden VALUES (1)':'DO 0';
        }
    }
    final class DirectTriggerMetadataVisibility {
        public function assertForTables(\PDO $db,array $tables,bool $whole=false):void {
            if($db->failure==='visibility')throw new \RuntimeException('VISIBILITY_GUARD_REJECTED');
        }
    }
}
namespace {
    require dirname(__DIR__).'/src/autoload.php';
    use Prisma\Sif\Database\MigrationRunner;
    use Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard as Identity;
    use Prisma\Sif\Database\HistoricalInvoiceIdentityReconciliationGuard as Policy;
    use Prisma\Sif\Database\HistoricalInvoiceCoexistenceHoldMigrationGuard;
    use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

    final class ReconcileStatement extends PDOStatement {
        private mixed $value=null;
        public function __construct(private ReconcilePdo $db,private string $sql){}
        public function execute(?array $params=null):bool {$this->value=$this->db->resolve($this->sql,$params??[]);return true;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
            if($mode===PDO::FETCH_KEY_PAIR)return array_column($this->value,'SHA256','MIGRATION_FILE');
            if($mode===PDO::FETCH_COLUMN)return array_map(static fn($r)=>array_values($r)[0],$this->value);
            return $this->value;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->value[0]??false;}
        public function fetchColumn(int $column=0):mixed{return is_array($this->value)?array_values($this->value[0]??[])[0]??false:$this->value;}
        public function rowCount():int{return $this->db->failure==='write-count'?0:1;}
        public function errorCode():?string{return '00000';}
    }
    final class ReconcilePdo extends PDO {
        public bool $active=false;
        public int $commits=0,$rollbacks=0,$writes=0,$physicalChecks=0;
        public string $failure='', $schema='sif_dev';
        public array $sources,$claims,$ledger,$snapshot=[],$seen=[];
        public function __construct(array $ledger){
            $this->ledger=$ledger;
            $this->sources=[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'1',
                'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000001','IDEMPOTENCY_KEY'=>'synthetic-one'],
                ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'2',
                'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000002','IDEMPOTENCY_KEY'=>'synthetic-two']];
            $this->claims=$this->sources;
        }
        public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool{$this->active=true;$this->snapshot=$this->ledger;return true;}
        public function rollBack():bool{$this->ledger=$this->snapshot;$this->active=false;$this->rollbacks++;return true;}
        public function commit():bool{
            if($this->failure==='commit')return false;
            if($this->failure==='uncertain-commit'){$this->active=false;return false;}
            $this->active=false;$this->commits++;return true;
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false{return new ReconcileStatement($this,$query);}
        public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
        public function exec(string $sql):int|false{
            if($sql==='SET TRANSACTION ISOLATION LEVEL SERIALIZABLE')return 0;
            throw new RuntimeException('FORBIDDEN_NONLEDGER_DML_OR_DDL');
        }
        public function resolve(string $sql,array $params):mixed {
            $this->seen[]=$sql;
            if($sql==='SELECT DATABASE()')return $this->schema;
            if(str_contains($sql,'GET_LOCK('))return $this->failure==='lock'?0:1;
            if(str_contains($sql,'RELEASE_LOCK('))return 1;
            if(str_contains($sql,'DATABASE() AS SCHEMA_NAME'))return [[
                'SCHEMA_NAME'=>$this->schema,'SERVER_UUID'=>'3d870c36-e324-11e4-9158-002590e1d9aa',
                'FK_CHECKS'=>1,'UNIQUE_CHECKS'=>1,'AUTOCOMMIT'=>1,
                'SQL_MODE'=>'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION','TIME_ZONE'=>'+00:00',
                'CHARACTER_SET_CLIENT'=>'utf8mb4','COLLATION_CONNECTION'=>'utf8mb4_unicode_ci',
                'DEFINITION_ACCOUNT'=>'synthetic@localhost','DATABASE_COLLATION'=>'utf8mb4_unicode_ci']];
            if(str_contains($sql,'IDENTITY_RECONCILIATION_SCHEMA'))return [['IDENTITY_RECONCILIATION_SCHEMA'=>$this->schema,
                'IDENTITY_RECONCILIATION_SERVER'=>'3d870c36-e324-11e4-9158-002590e1d9aa']];
            if(str_starts_with($sql,'INSERT INTO sif_schema_migration')){
                if(!$this->active||$params!==[Identity::MIGRATION,Identity::SOURCE_SHA256])throw new RuntimeException('UNEXPECTED_LEDGER_WRITE');
                $this->writes++;
                $this->ledger[]=['MIGRATION_FILE'=>$params[0],'SHA256'=>$params[1],'APPLIED_AT'=>'2026-11-07 12:00:00'];
                usort($this->ledger,static fn($a,$b)=>strcmp($a['MIGRATION_FILE'],$b['MIGRATION_FILE']));
                if($this->failure==='insert')throw new RuntimeException('INSERT_FAILED');
                if($this->failure==='post-ledger')$this->ledger[0]['APPLIED_AT']='2026-11-07 12:00:01';
                return [];
            }
            if(str_contains($sql,'SELECT fr.SOURCE_TYPE'))return $this->sources;
            if(str_contains($sql,'FROM factura_linia ORDER BY')||str_contains($sql,'SELECT UUID_FACTURA_RECTIFICATIVA,'))return [];
            if(str_contains($sql,'SELECT SOURCE_TYPE,SOURCE_ID,'))return $this->claims;
            if(str_contains($sql,'SELECT MIGRATION_FILE,SHA256,APPLIED_AT'))return $this->ledger;
            if(str_contains($sql,'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration'))return array_map(
                static fn($r)=>['MIGRATION_FILE'=>$r['MIGRATION_FILE'],'SHA256'=>$r['SHA256']],$this->ledger);
            if(str_contains($sql,'SELECT SHA256 FROM sif_schema_migration'))return array_values(array_map(
                static fn($r)=>['SHA256'=>$r['SHA256']],array_filter($this->ledger,static fn($r)=>$r['MIGRATION_FILE']===Identity::MIGRATION)));
            if(str_starts_with($sql,'SELECT TABLE_NAME FROM information_schema.TABLES'))return [['TABLE_NAME'=>'sif_schema_migration']];
            if(str_starts_with($sql,'SELECT ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT'))return [[
                'ENGINE'=>$this->failure==='ledger-engine'?'MyISAM':'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci','CREATE_OPTIONS'=>'','TABLE_COMMENT'=>'']];
            if(str_starts_with($sql,'SELECT COLUMN_NAME,COLUMN_TYPE,')){
                $rows=[];
                foreach([
                    ['MIGRATION_FILE','varchar(255)',null,'','utf8mb4','utf8mb4_unicode_ci'],
                    ['SHA256','char(64)',null,'','utf8mb4','utf8mb4_unicode_ci'],
                    ['APPLIED_AT','datetime','CURRENT_TIMESTAMP','DEFAULT_GENERATED',null,null]
                ] as $i=>$d)$rows[]=['COLUMN_NAME'=>$d[0],'COLUMN_TYPE'=>$d[1],'IS_NULLABLE'=>'NO','COLUMN_DEFAULT'=>$d[2],
                    'EXTRA'=>$d[3],'CHARACTER_SET_NAME'=>$d[4],'COLLATION_NAME'=>$d[5],'ORDINAL_POSITION'=>$i+1,
                    'GENERATION_EXPRESSION'=>'','COLUMN_COMMENT'=>''];
                return $rows;
            }
            if(str_starts_with($sql,'SELECT INDEX_NAME,COLUMN_NAME,'))return [[
                'INDEX_NAME'=>'PRIMARY','COLUMN_NAME'=>'MIGRATION_FILE','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,
                'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null]];
            if(str_starts_with($sql,'SELECT CONSTRAINT_NAME,CONSTRAINT_TYPE'))return [['CONSTRAINT_NAME'=>'PRIMARY','CONSTRAINT_TYPE'=>'PRIMARY KEY']];
            if(str_contains($sql,'information_schema.TABLES'))return [['COUNT(*)'=>1]];
            if(str_contains($sql,'information_schema.TRIGGERS'))return [['COUNT(*)'=>$this->failure==='ledger-trigger'?1:0]];
            if(str_starts_with(ltrim($sql),'SELECT COUNT(')||str_starts_with(ltrim($sql),'SELECT EXISTS')){
                $bad=$this->failure==='functional'&&str_contains($sql,'claims.IDEMPOTENCY_KEY IS NULL');
                return [['COUNT(*)'=>$bad?1:0]];
            }
            throw new RuntimeException('UNEXPECTED_SQL: '.$sql);
        }
    }

    $database=dirname(__DIR__).'/database';
    $runner=new MigrationRunner($database);
    $policy=new Policy($database);
    $canonical=(new HistoricalInvoiceCoexistenceHoldMigrationGuard($database))->canonicalFiles();
    $names=(new ReflectionClass(MigrationRunner::class))->getConstant('STRUCTURE_PREFIX_NAMES');
    $base=array_diff_key($canonical,array_flip([...$names,HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]));
    $base[$names[0]]=$canonical[$names[0]];ksort($base);
    $ledger=[];foreach($base as $name=>$hash)$ledger[]=['MIGRATION_FILE'=>$name,'SHA256'=>$hash,'APPLIED_AT'=>'2026-11-07 00:00:00'];
    $sample=new ReconcilePdo($ledger);
    $fingerprint=new ReflectionMethod(MigrationRunner::class,'historicalIdentityDataFingerprint');
    $profile=['format'=>'PRISMA_UC011_IDENTITY_RECONCILIATION_V1','schema'=>'sif_dev',
        'server_uuid'=>'3d870c36-e324-11e4-9158-002590e1d9aa','source_count'=>2,
        'source_sha256'=>$fingerprint->invoke(null,$sample->sources),'migration_sha256'=>Identity::SOURCE_SHA256,
        'canonical_files_sha256'=>$canonical,'ledger_before'=>$ledger];
    $approval=['decision_id'=>Policy::DECISION,'status'=>'APPROVED','profile_sha256'=>$policy->profileDigest($profile),
        'scope'=>'ONE_COMPLETE_IDENTITY_MIGRATION_WITH_PREFIX_COMPATIBILITY','prefix_compatibility_included'=>true];
    // APPROVED exists exclusively in this synthetic fixture; no operator permit is generated.
    $pass=0;$fail=[];
    $need=static function(bool $ok):void{if(!$ok)throw new RuntimeException('ASSERTION_FAILED');};
    $test=static function(string $name,Closure $run)use(&$pass,&$fail):void{
        try{$run();$pass++;echo 'PASS '.$name."\n";}catch(Throwable $e){$fail[]=$name.': '.$e->getMessage();echo 'FAIL '.end($fail)."\n";}
    };
    $test('read-only complete proof preserves all rows',static function()use($runner,$profile,$ledger,$need){
        $db=new ReconcilePdo($ledger);$r=$runner->reconcileCompletedHistoricalIdentity($db,$profile);
        $need($db->writes===0&&$db->commits===0&&$db->rollbacks===1&&$db->ledger===$ledger
            &&$r['status']==='VERIFIED_COMPLETE_IDENTITY_REVIEW_ONLY'&&$r['uc011_identity_ready']===false);
    });
    $test('approved single registration and replay',static function()use($runner,$profile,$approval,$ledger,$need){
        $db=new ReconcilePdo($ledger);$r=$runner->reconcileCompletedHistoricalIdentity($db,$profile,Policy::CONFIRMATION,$approval);
        $need($db->writes===1&&$db->commits===1&&count($db->ledger)===60&&$r['uc011_identity_ready']===true
            &&$r['remaining_canonical_migrations']===89&&$r['global_migration_complete']===false);
        $r=$runner->reconcileCompletedHistoricalIdentity($db,$profile,Policy::CONFIRMATION,$approval);
        $need($db->writes===1&&$r['status']==='ALREADY_REGISTERED_AND_VERIFIED'&&$r['newly_registered']===0);
    });
    foreach(['physical','remaining-data','visibility','ledger-engine','ledger-trigger','functional','lock',
        'insert','write-count','post-ledger','commit','source','claims','baseline','profile','target',
        'approval-missing','approval-pending','approval-profile','approval-compatibility'] as $kind){
        $test('refusal '.$kind,static function()use($runner,$profile,$approval,$ledger,$kind,$need){
            $db=new ReconcilePdo($ledger);$db->failure=$kind;$p=$profile;$a=$approval;
            if($kind==='source')$db->sources[0]['IDEMPOTENCY_KEY']='changed';
            if($kind==='claims')array_pop($db->claims);
            if($kind==='baseline')$db->ledger[0]['APPLIED_AT']='2026-11-07 00:00:01';
            if($kind==='profile')$p['source_count']=3;
            if($kind==='target')$db->schema='factures';
            if($kind==='approval-missing')$a=null;
            if($kind==='approval-pending')$a['status']='PENDING';
            if($kind==='approval-profile')$a['profile_sha256']=str_repeat('0',64);
            if($kind==='approval-compatibility')$a['prefix_compatibility_included']=false;
            $before=$db->ledger;$caught=false;
            try{$runner->reconcileCompletedHistoricalIdentity($db,$p,Policy::CONFIRMATION,$a);}catch(Throwable){$caught=true;}
            $need($caught&&$db->commits===0&&$db->ledger===$before&&!$db->active);
            if(!in_array($kind,['insert','write-count','post-ledger','commit'],true))$need($db->writes===0);
        });
    }
    $test('uncertain commit is not represented as no writes',static function()use($runner,$profile,$approval,$ledger,$need){
        $db=new ReconcilePdo($ledger);$db->failure='uncertain-commit';$message='';
        try{$runner->reconcileCompletedHistoricalIdentity($db,$profile,Policy::CONFIRMATION,$approval);}catch(Throwable $e){$message=$e->getMessage();}
        $need($message==='UC011_RECONCILIATION_COMMIT_OUTCOME_REQUIRES_REVIEW'&&count($db->ledger)===60&&$db->writes===1);
    });
    $test('every canonical preflight group remains required',static function()use($policy,$ledger,$need){
        $db=new ReconcilePdo($ledger);$r=(new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $policy->assertPreflight($r,false);
        foreach(array_keys($r['blocking_group_counts']) as $key){
            foreach(['missing','nonzero','string-zero'] as $mode){$bad=$r;
                if($mode==='missing')unset($bad['blocking_group_counts'][$key]);
                else $bad['blocking_group_counts'][$key]=$mode==='nonzero'?1:'0';
                $caught=false;try{$policy->assertPreflight($bad,false);}catch(Throwable){$caught=true;}$need($caught);
            }
        }
    });
    $test('recognized ahead identity preserves position until predecessor seven',static function()use($policy,$runner,$base,$names,$canonical,$ledger,$need){
        $position=new ReflectionMethod(MigrationRunner::class,'assertStructureLedgerPosition');
        $baseline=array_diff_key($base,[$names[0]=>true]);
        for($n=1;$n<=8;$n++){
            $applied=$baseline+array_intersect_key($canonical,array_flip(array_slice($names,0,$n)));
            $applied[Identity::MIGRATION]=Identity::SOURCE_SHA256;ksort($applied);
            $rows=[];foreach($applied as $name=>$sha)$rows[]=['MIGRATION_FILE'=>$name,'SHA256'=>$sha,'APPLIED_AT'=>'2026-11-07 00:00:00'];
            $db=new ReconcilePdo($rows);$view=$policy->qualifiedPrefixPosition($db,$applied,$baseline,array_slice($names,0,14));
            $position->invoke($runner,$view,$baseline,array_slice($names,0,14));
            $need(count($view)===58+($n<7?$n:max(8,$n))&&count($applied)===count($rows));
        }
    });
    foreach(['other-gap','wrong-hash','physical','functional','target'] as $kind){
        $test('prefix still rejects '.$kind,static function()use($policy,$runner,$base,$names,$canonical,$ledger,$kind,$need){
            $baseline=array_diff_key($base,[$names[0]=>true]);$applied=$base;
            $applied[Identity::MIGRATION]=Identity::SOURCE_SHA256;
            if($kind==='other-gap')$applied[$names[3]]=$canonical[$names[3]];
            if($kind==='wrong-hash')$applied[Identity::MIGRATION]=str_repeat('0',64);
            ksort($applied);$rows=[];foreach($applied as $name=>$sha)$rows[]=['MIGRATION_FILE'=>$name,'SHA256'=>$sha,'APPLIED_AT'=>'2026-11-07 00:00:00'];
            $db=new ReconcilePdo($rows);$db->failure=$kind;if($kind==='target')$db->schema='factures';
            $caught=false;try{
                $v=$policy->qualifiedPrefixPosition($db,$applied,$baseline,array_slice($names,0,14));
                (new ReflectionMethod(MigrationRunner::class,'assertStructureLedgerPosition'))->invoke($runner,$v,$baseline,array_slice($names,0,14));
            }catch(Throwable){$caught=true;}$need($caught&&$db->writes===0);
        });
    }
    echo json_encode(['suite'=>'UC011_IDENTITY_RECONCILIATION_CANDIDATE','passed'=>$pass,'failed'=>$fail,
        'mysql'=>'NOT_EXECUTED','operator_approval'=>'NOT_CREATED'],JSON_THROW_ON_ERROR)."\n";
    exit($fail===[]?0:1);
}
