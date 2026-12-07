<?php
declare(strict_types=1);

/**
 * Explicitly opt-in, disposable MySQL8 protocol test. The nine financial-table
 * fixtures intentionally contain only an ID/note: this proves locking and
 * installation attestation, NOT fiscal schema correctness or bank atomicity.
 */
require_once __DIR__ . '/../src/Service/Uc130ReceiptFence.php';
use Prisma\Sif\Service\Uc130ReceiptFence;

if (getenv('UC130_FENCE_MYSQL_TEST') !== '1' || getenv('UC130_FENCE_MYSQL_HOST') !== 'uc130-test-mysql') {
    fwrite(STDERR, "NO EXECUTAT: explicit disposable UC130 fence MySQL fixture required.\n");
    exit(2);
}
const FENCE_TEST_DB = 'uc130_fence_test';
function fenceTestConnection(bool $root = false): PDO
{
    $dsn = 'mysql:host=uc130-test-mysql;' . ($root ? '' : 'dbname=' . FENCE_TEST_DB . ';') . 'charset=utf8mb4';
    $db = new PDO($dsn, 'root', getenv('UC130_FENCE_MYSQL_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    if (!$root && $db->query('SELECT DATABASE()')->fetchColumn() !== FENCE_TEST_DB) throw new RuntimeException('Wrong fixture database');
    if (!preg_match('/^8\./', (string)$db->getAttribute(PDO::ATTR_SERVER_VERSION))) throw new RuntimeException('MySQL8 required');
    $db->exec('SET SESSION innodb_lock_wait_timeout=8');
    $db->exec('SET SESSION lock_wait_timeout=8');
    return $db;
}
function waitMarker(string $path, float $seconds = 6): void
{
    $deadline = microtime(true) + $seconds;
    while (!is_file($path)) {
        if (microtime(true) > $deadline) throw new RuntimeException('Worker barrier timeout: ' . basename($path));
        usleep(20000);
    }
}
function installFenceFixture(): PDO
{
    $root=fenceTestConnection(true);
    $root->exec('DROP DATABASE IF EXISTS ' . FENCE_TEST_DB);
    $root->exec('CREATE DATABASE ' . FENCE_TEST_DB . ' CHARACTER SET utf8mb4');
    $db=fenceTestConnection();
    foreach (Uc130ReceiptFence::guardedTables() as $table) {
        if (!preg_match('/^[a-z_]+$/D',$table)) throw new RuntimeException('Unexpected fixture table name');
        $db->exec('CREATE TABLE `' . $table . '` (ID INT NOT NULL PRIMARY KEY, NOTE VARCHAR(80) NOT NULL DEFAULT \'\') ENGINE=InnoDB');
    }
    $delimiter=';'; $buffer='';
    foreach (file(__DIR__.'/../database/schema-candidates/uc130_receipt_fence_mysql8.sql') as $line) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i',$line,$match)) {
            if (trim(preg_replace('/^\s*--.*$/m','',$buffer)) !== '') throw new RuntimeException('Unterminated fixture SQL');
            $buffer=''; $delimiter=$match[1]; continue;
        }
        $buffer.=$line;
        if (str_ends_with(rtrim($buffer),$delimiter)) {
            $sql=substr(rtrim($buffer),0,-strlen($delimiter));
            if (trim(preg_replace('/^\s*--.*$/m','',$sql)) !== '') $db->exec($sql);
            $buffer='';
        }
    }
    if (trim(preg_replace('/^\s*--.*$/m','',$buffer)) !== '') throw new RuntimeException('Unterminated final fixture SQL');
    return $db;
}
function startFenceWorker(string $mode,string $prefix,string $extra=''): array
{
    $process=proc_open([PHP_BINARY,__FILE__,'--worker',$mode,$prefix,$extra], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch independent fence worker');
    fclose($pipes[0]); return [$process,$pipes];
}
function finishFenceWorker(array $worker): array
{
    [$process,$pipes]=$worker;
    $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    if ($exit!==0) throw new RuntimeException('Fence worker failed: '.$out.$err);
    return json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
if (($argv[1]??'')==='--worker') {
    $mode=$argv[2]; $prefix=$argv[3]; $extra=$argv[4]??''; $db=fenceTestConnection();
    file_put_contents($prefix.'.ready','ready');
    if ($mode==='insert') {
        $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (101,'concurrent receipt')");
        file_put_contents($prefix.'.done','done');
        echo json_encode(['written'=>true]);
    } elseif ($mode==='update') {
        $db->exec("UPDATE payment_transaction SET NOTE='confirmed receipt' WHERE ID=2");
        file_put_contents($prefix.'.done','done'); echo json_encode(['written'=>true]);
    } elseif ($mode==='delete') {
        $db->exec('DELETE FROM payment_transaction WHERE ID=3');
        file_put_contents($prefix.'.done','done'); echo json_encode(['written'=>true]);
    } elseif ($mode==='allocation') {
        $db->exec("INSERT INTO payment_allocation (ID,NOTE) VALUES (1,'concurrent allocation')");
        file_put_contents($prefix.'.done','done'); echo json_encode(['written'=>true]);
    } elseif ($mode==='hold-insert') {
        $db->beginTransaction();
        $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (201,'prior receipt')");
        file_put_contents($prefix.'.held','held');
        waitMarker($prefix.'.release'); $db->commit(); echo json_encode(['committed'=>true]);
    } elseif ($mode==='observe-fence') {
        $fence=new Uc130ReceiptFence($db,5);
        $result=$fence('synthetic-staff','company-1',[1],static function()use($db,$prefix):array {
            file_put_contents($prefix.'.entered','entered');
            return ['receipts'=>(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()];
        });
        echo json_encode($result);
    } elseif ($mode==='admission-source') {
        $source=fenceTestConnection();
        file_put_contents($prefix.'.identity',(string)$db->query('SELECT CONNECTION_ID()')->fetchColumn());
        $result=(new Uc130ReceiptFence($db,5))('synthetic-staff','company-1',[1],static function()use($source,$prefix):array {
            $source->beginTransaction();
            try {
                $source->query('SELECT ID FROM uc130_test_source_lock WHERE ID=1 FOR UPDATE')->fetchColumn();
                file_put_contents($prefix.'.entered','source locked');
                waitMarker($prefix.'.release');
                $source->commit();
                return ['source_commit'=>true];
            } catch (Throwable $error) {
                if($source->inTransaction())$source->rollBack();
                throw $error;
            }
        });
        echo json_encode($result);
    } elseif ($mode==='drop-trigger') {
        $db->exec('DROP TRIGGER `' . $extra . '`');
        file_put_contents($prefix.'.done','done'); echo json_encode(['dropped'=>true]);
    } elseif ($mode==='truncate') {
        $db->exec('TRUNCATE TABLE payment_allocation');
        file_put_contents($prefix.'.done','done'); echo json_encode(['truncated'=>true]);
    } else throw new RuntimeException('Unknown fence test worker');
    exit;
}

$passed=0;
$check=static function(bool $condition,string $name)use(&$passed):void {
    if (!$condition) throw new RuntimeException('FAIL '.$name);
    ++$passed;
};
$reject=static function(callable $operation,string $name)use($check):void {
    $called=false;
    try { $operation($called); }
    catch (Throwable $error) { $check($error->getCode()===503,$name.' rejects with503'); $check(!$called,$name.' never invokes callback'); return; }
    throw new RuntimeException('Expected closed fence: '.$name);
};
$directory=sys_get_temp_dir().'/uc130-fence-'.bin2hex(random_bytes(6));
mkdir($directory,0700,true);
$limitedUser=null;
try {
    $db=installFenceFixture(); $fence=new Uc130ReceiptFence($db,5); $calls=0;
    $result=$fence('synthetic-staff','company-1',[1,2],static function()use(&$calls):array { ++$calls; return ['commercial_commit'=>'known-success']; });
    $check($result===['commercial_commit'=>'known-success']&&$calls===1,'one known-success callback and unchanged result');
    $check(!$db->inTransaction(),'fence releases SIF transaction after callback');
    $semantic=new RuntimeException('Synthetic commercial validation failure',409);
    try { $fence('synthetic-staff','company-1',[1],static fn()=>throw $semantic); throw new RuntimeException('Missing callback error'); }
    catch (Throwable $error) { $check($error===$semantic,'preserves original commercial failure'); }
    $check(!$db->inTransaction(),'callback failure releases SIF transaction');
    $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (1,'unblocked after failure')");
    $check((int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===1,'writer proceeds after failed callback');

    // Consumer and confirmation share one schema-scoped admission lock before
    // their opposite SIF/source transaction orders. A held admission must stop
    // the fence BEFORE either its SIF transaction or the callback's source lock.
    $admission='uc130:admission:'.substr(hash('sha256',FENCE_TEST_DB),0,32);
    $gate=fenceTestConnection();$probe=fenceTestConnection();
    $gateId=(int)$gate->query('SELECT CONNECTION_ID()')->fetchColumn();
    $acquire=$gate->prepare('SELECT GET_LOCK(?,0)');$acquire->execute([$admission]);
    $check((int)$acquire->fetchColumn()===1,'independent consumer-style admission acquired');
    $db->exec('CREATE TABLE uc130_test_source_lock (ID INT PRIMARY KEY) ENGINE=InnoDB');
    $db->exec('INSERT INTO uc130_test_source_lock VALUES (1)');
    $prefix=$directory.'/admission';$admitted=startFenceWorker('admission-source',$prefix);
    waitMarker($prefix.'.identity');$workerId=(int)file_get_contents($prefix.'.identity');usleep(150000);
    $check(proc_get_status($admitted[0])['running']&&!is_file($prefix.'.entered'),'admission blocks before commercial/source callback');
    $pending=$probe->prepare('SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=?');
    $pending->execute([$workerId]);
    $check((int)$pending->fetchColumn()===0,'admission blocks before opening SIF row-lock transaction');
    $probe->beginTransaction();
    $probe->query('SELECT ID FROM uc130_test_source_lock WHERE ID=1 FOR UPDATE')->fetchColumn();
    $check($probe->inTransaction(),'source row remains independently lockable while admission is held');
    $owner=$probe->prepare('SELECT IS_USED_LOCK(?)');$owner->execute([$admission]);
    $check((int)$owner->fetchColumn()===$gateId,'fence cannot replace another connection admission owner');
    $release=$gate->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$admission]);
    $check((int)$release->fetchColumn()===1,'consumer-style admission explicitly released');
    usleep(150000);$owner->execute([$admission]);
    $check((int)$owner->fetchColumn()===$workerId,'fence acquires shared admission before waiting on source row');
    $check(proc_get_status($admitted[0])['running']&&!is_file($prefix.'.entered'),'source row lock stays a separate barrier after admission');
    $probe->commit();waitMarker($prefix.'.entered');
    $blocked=$probe->prepare('SELECT GET_LOCK(?,0)');$blocked->execute([$admission]);
    $check((int)$blocked->fetchColumn()===0,'admission held throughout source callback until known commit');
    file_put_contents($prefix.'.release','commit');
    $check(finishFenceWorker($admitted)===['source_commit'=>true],'admitted callback preserves its known source commit');
    $blocked->execute([$admission]);
    $check((int)$blocked->fetchColumn()===1,'another consumer can enter after fence callback and cleanup');
    $releaseProbe=$probe->prepare('SELECT RELEASE_LOCK(?)');$releaseProbe->execute([$admission]);
    $check((int)$releaseProbe->fetchColumn()===1,'post-callback admission owner releases its own lock');

    // MySQL named locks are reentrant. A fence inside an existing admission
    // must release exactly its own reference, preserving the caller's until
    // that caller releases once. Repeated normal fences must leak no reference.
    $acquire->execute([$admission]);
    $check((int)$acquire->fetchColumn()===1,'caller holds outer reentrant admission');
    $reentrant=(new Uc130ReceiptFence($gate,5))('staff','company',[1],static function()use($gate,$admission,$gateId):array {
        $owner=$gate->prepare('SELECT IS_USED_LOCK(?)');$owner->execute([$admission]);
        if((int)$owner->fetchColumn()!==$gateId)throw new RuntimeException('Reentrant fence lost admission');
        return ['reentrant'=>true];
    });
    $check($reentrant===['reentrant'=>true],'reentrant admission keeps the original callback result');
    $blocked->execute([$admission]);
    $check((int)$blocked->fetchColumn()===0,'fence cleanup preserves the caller outer admission reference');
    $release->execute([$admission]);
    $check((int)$release->fetchColumn()===1,'caller releases its outer admission exactly once');
    $blocked->execute([$admission]);
    $check((int)$blocked->fetchColumn()===1,'reentrant fence leaves no extra GET_LOCK reference');
    $releaseProbe->execute([$admission]);$releaseProbe->fetchColumn();
    for($repeat=0;$repeat<3;++$repeat) {
        (new Uc130ReceiptFence($gate,5))('staff','company',[1],static fn():bool=>true);
        $blocked->execute([$admission]);
        $check((int)$blocked->fetchColumn()===1,'normal fence admission fully released on repetition '.$repeat);
        $releaseProbe->execute([$admission]);$releaseProbe->fetchColumn();
    }
    $gate=null;$probe=null;
    $db=null; $db=installFenceFixture(); $fence=new Uc130ReceiptFence($db,5);

    // A receipt statement on a separate connection must wait until the full
    // commercial callback has returned, even without any IDPAG attribution.
    $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (2,'pending'),(3,'preserve until release')");
    $workers=[];
    $fence('synthetic-staff','company-1',[1],static function()use(&$workers,$directory,$check):array {
        foreach (['insert','update','delete','allocation'] as $mode) {
            $prefix=$directory.'/receipt-'.$mode; $workers[$mode]=startFenceWorker($mode,$prefix);
            waitMarker($prefix.'.ready');
        }
        usleep(150000);
        foreach ($workers as $mode=>$worker) $check(proc_get_status($worker[0])['running']&&!is_file($directory.'/receipt-'.$mode.'.done'),$mode.' writer blocked across commercial callback');
        return ['commercial_version'=>1];
    });
    foreach ($workers as $mode=>$worker) $check(finishFenceWorker($worker)['written']===true,$mode.' writer completes after fence release');
    $check((int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===2,'receipt writes persisted exactly once');
    $check($db->query('SELECT NOTE FROM payment_transaction WHERE ID=2')->fetchColumn()==='confirmed receipt','receipt update is visible after release');
    $check((int)$db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn()===1,'allocation persisted after release');

    // An already-running receipt must finish before callback coverage is read.
    $db=null; $db=installFenceFixture();
    $prior=startFenceWorker('hold-insert',$directory.'/prior'); waitMarker($directory.'/prior.held');
    $reader=startFenceWorker('observe-fence',$directory.'/reader'); waitMarker($directory.'/reader.ready'); usleep(150000);
    $check(proc_get_status($reader[0])['running']&&!is_file($directory.'/reader.entered'),'commercial fence waits for prior receipt transaction');
    file_put_contents($directory.'/prior.release','release');
    $check(finishFenceWorker($prior)['committed']===true,'prior receipt committed');
    $check(finishFenceWorker($reader)['receipts']===1,'callback sees receipt committed before fence');

    // DDL can bypass DML triggers only outside an active fence. Metadata locks
    // keep DROP TRIGGER and TRUNCATE waiting during the commercial operation.
    $db=null; $db=installFenceFixture(); $fence=new Uc130ReceiptFence($db,5);
    $trigger=array_key_first(Uc130ReceiptFence::expectedTriggers()); $ddl=[];
    $fence('synthetic-staff','company-1',[1],static function()use(&$ddl,$directory,$trigger,$check):array {
        $ddl[0]=startFenceWorker('drop-trigger',$directory.'/drop',$trigger);
        $ddl[1]=startFenceWorker('truncate',$directory.'/truncate');
        waitMarker($directory.'/drop.ready'); waitMarker($directory.'/truncate.ready'); usleep(150000);
        $check(proc_get_status($ddl[0][0])['running']&&!is_file($directory.'/drop.done'),'DROP TRIGGER blocked by held metadata lock');
        $check(proc_get_status($ddl[1][0])['running']&&!is_file($directory.'/truncate.done'),'TRUNCATE blocked by held metadata lock');
        return ['commercial_version'=>2];
    });
    $check(finishFenceWorker($ddl[0])['dropped']===true&&finishFenceWorker($ddl[1])['truncated']===true,'DDL proceeds only after commercial callback completes');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'missing trigger');

    $db=null; $db=installFenceFixture(); $trigger=array_key_first(Uc130ReceiptFence::expectedTriggers());
    $definition=Uc130ReceiptFence::expectedTriggers()[$trigger];
    $db->exec('DROP TRIGGER `'.$trigger.'`');
    $db->exec('CREATE TRIGGER `'.$trigger.'` BEFORE '.$definition['event'].' ON `'.$definition['table'].'` FOR EACH ROW SET @uc130_test_bypass=1');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'altered trigger body');

    $db=null; $db=installFenceFixture(); $db->exec('DELETE FROM uc130_receipt_fence_mutex WHERE mutex_id=1');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'missing mutex row');
    try { $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (2,'must fail closed')"); throw new RuntimeException('Missing trigger rejection'); }
    catch (PDOException $error) { $check($error->getCode()==='45000','writer also fails when installation sentinel absent'); }

    $db=null; $db=installFenceFixture(); $db->exec('ALTER TABLE payment_allocation ENGINE=MyISAM');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'nontransactional financial table');

    $db=null; $db=installFenceFixture();
    $db->exec('CREATE TABLE uc130_test_unguarded_parent (ID INT PRIMARY KEY) ENGINE=InnoDB');
    $db->exec('ALTER TABLE payment_allocation ADD parent_id INT NULL, ADD CONSTRAINT uc130_test_external_cascade FOREIGN KEY (parent_id) REFERENCES uc130_test_unguarded_parent(ID) ON DELETE CASCADE');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'unguarded FK cascade bypass');

    $db=null; $db=installFenceFixture(); $external=fenceTestConnection(true);
    $external->exec('DROP DATABASE IF EXISTS uc130_fence_test_external');
    $external->exec('CREATE DATABASE uc130_fence_test_external');
    $external->exec('CREATE TABLE uc130_fence_test_external.factura (ID INT PRIMARY KEY) ENGINE=InnoDB');
    $db->exec('ALTER TABLE payment_allocation ADD parent_id INT NULL, ADD CONSTRAINT uc130_test_external_schema_cascade FOREIGN KEY (parent_id) REFERENCES uc130_fence_test_external.factura(ID) ON DELETE CASCADE');
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'same-name parent in unguarded schema');

    $db=null; $db=installFenceFixture(); $db->beginTransaction();
    $reject(static function(&$called)use($db):void { (new Uc130ReceiptFence($db,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'preexisting transaction');
    if ($db->inTransaction()) $db->rollBack();

    // A monitoring privilege failure must not be treated as proof of primary.
    $limitedUser='uc130_rf_'.bin2hex(random_bytes(5)); $limitedPassword=bin2hex(random_bytes(16));
    $admin=fenceTestConnection(true);
    $admin->exec('CREATE USER '.$admin->quote($limitedUser)."@'%' IDENTIFIED BY ".$admin->quote($limitedPassword));
    foreach (array_merge([Uc130ReceiptFence::MUTEX_TABLE],Uc130ReceiptFence::guardedTables()) as $table) {
        $admin->exec('GRANT SELECT ON '.FENCE_TEST_DB.'.`'.$table.'` TO '.$admin->quote($limitedUser)."@'%'");
    }
    $limited=new PDO('mysql:host=uc130-test-mysql;dbname='.FENCE_TEST_DB.';charset=utf8mb4',$limitedUser,$limitedPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $reject(static function(&$called)use($limited):void { (new Uc130ReceiptFence($limited,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'replication status permission unavailable');

    // Real candidate-account grants, not a root-only success demonstration.
    // TRIGGER is needed to see definitions in information_schema.TRIGGERS.
    // It also permits trigger DDL: this is NOT a pure SELECT identity, and its
    // deployment/security review remains mandatory. It grants no direct DML on
    // financial tables. UPDATE is limited to the separate mutex table because
    // MySQL versions differ on locking-SELECT privilege requirements.
    $admin->exec('GRANT REPLICATION CLIENT ON *.* TO '.$admin->quote($limitedUser)."@'%'");
    $admin->exec('GRANT UPDATE ON '.FENCE_TEST_DB.'.uc130_receipt_fence_mutex TO '.$admin->quote($limitedUser)."@'%'");
    // MySQL global grants are observed by a fresh authenticated connection.
    $limited=null;
    $limited=new PDO('mysql:host=uc130-test-mysql;dbname='.FENCE_TEST_DB.';charset=utf8mb4',$limitedUser,$limitedPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $check((int)$limited->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='".FENCE_TEST_DB."'")->fetchColumn()===0,'SELECT-only coverage identity cannot attest trigger definitions');
    $reject(static function(&$called)use($limited):void { (new Uc130ReceiptFence($limited,5))('staff','company',[1],static function()use(&$called){$called=true;}); },'trigger metadata privilege unavailable');
    foreach (Uc130ReceiptFence::guardedTables() as $table) {
        $admin->exec('GRANT TRIGGER ON '.FENCE_TEST_DB.'.`'.$table.'` TO '.$admin->quote($limitedUser)."@'%'");
    }
    $check((int)$limited->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='".FENCE_TEST_DB."'")->fetchColumn()===27,'candidate account sees all attested trigger definitions');
    $limitedCalls=0;
    $minimalResult=(new Uc130ReceiptFence($limited,5))('staff','company',[1],static function()use(&$limitedCalls):array {
        ++$limitedCalls;return ['candidate_account_fence'=>true];
    });
    $check($minimalResult===['candidate_account_fence'=>true]&&$limitedCalls===1,'candidate grants permit concrete fence exactly once');
    $check(!$limited->inTransaction(),'candidate account fence releases its lock transaction');
    $db->exec("INSERT INTO payment_transaction (ID,NOTE) VALUES (77,'protected financial row')");
    foreach ([
        "INSERT INTO payment_transaction (ID,NOTE) VALUES (78,'forbidden')",
        "UPDATE payment_transaction SET NOTE='forbidden' WHERE ID=77",
        'DELETE FROM payment_transaction WHERE ID=77',
    ] as $financialSql) {
        try {$limited->exec($financialSql);throw new RuntimeException('Candidate account unexpectedly changed a financial row');}
        catch (PDOException $error) {$check(($error->errorInfo[1]??null)===1142,'candidate account denied direct financial '.strtok($financialSql,' '));}
    }
    $check($db->query('SELECT NOTE FROM payment_transaction WHERE ID=77')->fetchColumn()==='protected financial row','candidate account denied financial mutations leave receipt unchanged');
    $limited=null;

    // A SIF release/connection failure after a known commercial COMMIT must
    // retain that result and request journal reconciliation instead of rollback.
    $db->exec('CREATE TABLE uc130_test_commercial_result (ID INT PRIMARY KEY, RESULT VARCHAR(80)) ENGINE=InnoDB');
    $events=[]; $dying=fenceTestConnection();
    $connectionId=(int)$dying->query('SELECT CONNECTION_ID()')->fetchColumn();
    $fence=new Uc130ReceiptFence($dying,5,static function(array $event)use(&$events):void {$events[]=$event;});
    $known=$fence('staff','company',[1],static function()use($connectionId):array {
        $commercial=fenceTestConnection();
        $commercial->exec("INSERT INTO uc130_test_commercial_result VALUES (1,'known commercial commit')");
        $commercial->exec('KILL CONNECTION '.$connectionId);
        return ['commercial_version'=>7,'known_commit'=>true];
    });
    $check($known===['commercial_version'=>7,'known_commit'=>true],'connection cleanup failure preserves known commercial result');
    $check($db->query('SELECT RESULT FROM uc130_test_commercial_result WHERE ID=1')->fetchColumn()==='known commercial commit','commercial commit remains durable after SIF connection loss');
    $check($events!==[]&&array_reduce($events,static fn(bool $ok,array $event):bool=>$ok&&$event['commercial_result_known']===true&&$event['consult_commercial_journal']===true,true),'release failure requests journal reconciliation with known result');
    echo json_encode(['passed'=>$passed,'failed'=>0,'scope'=>'MySQL8 real independent processes/PDO; synthetic protocol tables; not bank or hosting E2E','mysql'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION)],JSON_PRETTY_PRINT)."\n";
} finally {
    $db=null;
    if ($limitedUser!==null) {
        try { $admin=fenceTestConnection(true);$admin->exec('DROP USER IF EXISTS '.$admin->quote($limitedUser)."@'%'"); } catch (Throwable) {}
    }
    try { fenceTestConnection(true)->exec('DROP DATABASE IF EXISTS '.FENCE_TEST_DB); } catch (Throwable) {}
    try { fenceTestConnection(true)->exec('DROP DATABASE IF EXISTS uc130_fence_test_external'); } catch (Throwable) {}
    foreach (glob($directory.'/*')?:[] as $path) @unlink($path);
    @rmdir($directory);
}
