<?php
declare(strict_types=1);

/**
 * Native C43 laboratory only. The supplied schema must be a NEW full restore
 * of the separately qualified post148 snapshot, with its natural ledger.
 * No bootstrap, credentials file, fiscal writer, grants, seed or release.
 *
 * --socket=/absolute/mysql.sock --server-uuid=<canonical UUID>
 * --schema=migration_lab_c43_<dedicated_hold_fixture> --proof-dir=<new private dir>
 * Optional --drift-schema=migration_lab_c43_<second_full_restore> enables a
 * separate, intentionally divergent ADD-only fixture, retained for review.
 * Alternatively --drift-after-positive adds the same negative fixture LAST
 * on this dedicated hold-test restore. It then remains ACTIVE but in REVIEW.
 * The schema used for later real owner-import rehearsal must be separate.
 */
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\HistoricalInvoiceCoexistenceHoldMigrationGuard as Guard;
use Prisma\Sif\Database\MigrationReadOnlyPdo;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Service\HistoricalInvoiceCoexistenceHold as Hold;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermit;

final class C43InterruptedNativePdo extends PDO
{
    public ?int $successfulFragmentsBeforeInterruption=null;
    public array $executedFragmentKinds=[];

    public function exec(string $statement): int|false
    {
        $kind=null;
        if (str_starts_with($statement,'CREATE TABLE '.Guard::TABLE.' ')) $kind='HOLD_TABLE';
        foreach (array_keys(Guard::TRIGGERS) as $name) {
            if (str_starts_with($statement,'CREATE TRIGGER '.$name."\n")) $kind=$name;
        }
        if ($kind!==null && $this->successfulFragmentsBeforeInterruption===0)
            throw new RuntimeException('C43_CONTROLLED_FIXTURE_INTERRUPTION');
        $result=parent::exec($statement);
        if ($kind!==null && $result!==false) {
            $this->executedFragmentKinds[]=$kind;
            if ($this->successfulFragmentsBeforeInterruption!==null) --$this->successfulFragmentsBeforeInterruption;
        }
        return $result;
    }
}

function c43Need(bool $condition,string $reason): void
{
    if (!$condition) throw new RuntimeException($reason);
}

/** Validate all supplied names before opening even a local PDO session. */
function c43Arguments(): array
{
    c43Need(PHP_SAPI==='cli','CLI_REQUIRED');
    $o=getopt('',['socket:','server-uuid:','schema:','proof-dir:','drift-schema:','drift-after-positive',
        'worker-lock-holder','ready-file:','worker-result:']);
    foreach (['socket','server-uuid','schema','proof-dir'] as $key)
        c43Need(is_string($o[$key]??null) && $o[$key]!=='','EXPLICIT_LAB_ARGUMENT_REQUIRED');
    c43Need(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$o['server-uuid'])===1,
        'CANONICAL_LAB_SERVER_UUID_REQUIRED');
    foreach (['schema','drift-schema'] as $key) {
        if (!isset($o[$key])) continue;
        c43Need(is_string($o[$key]) && strlen($o[$key])<=64
            && preg_match('/^migration_lab_c43_[A-Za-z0-9_]+$/D',$o[$key])===1,'NEW_C43_LAB_SCHEMA_REQUIRED');
    }
    c43Need(!isset($o['drift-schema']) || $o['drift-schema']!==$o['schema'],'DISTINCT_DRIFT_FIXTURE_REQUIRED');
    c43Need(!isset($o['drift-schema']) || !array_key_exists('drift-after-positive',$o),
        'EXACTLY_ONE_OPTIONAL_DRIFT_FIXTURE_MODE');
    c43Need(preg_match('/^\/[A-Za-z0-9_\/.\-]+$/D',$o['socket'])===1
        && realpath($o['socket'])===$o['socket'] && !is_link($o['socket'])
        && filetype($o['socket'])==='socket','EXPLICIT_NATIVE_UNIX_SOCKET_REQUIRED');
    $repo=realpath(dirname(__DIR__,2));
    $proof=$o['proof-dir'];$parent=realpath(dirname($proof));
    c43Need($repo!==false && $parent!==false && str_starts_with($proof,'/')
        && $proof===$parent.'/'.basename($proof) && !in_array(basename($proof),['.','..'],true)
        && !is_link($proof) && $proof!==$repo && !str_starts_with($proof,$repo.'/'),
        'PRIVATE_PROOF_DIRECTORY_OUTSIDE_CHECKOUT_REQUIRED');
    foreach (array_merge([$parent],iterator_to_array(c43Parents($parent))) as $path)
        c43Need(!is_link($path),'PRIVATE_PROOF_PARENT_ALIAS_REJECTED');
    $worker=array_key_exists('worker-lock-holder',$o);
    if ($worker) {
        c43Need(is_dir($proof),'EXISTING_PRIVATE_WORKER_DIRECTORY_REQUIRED');
        foreach (['ready-file','worker-result'] as $key)
            c43Need(is_string($o[$key]??null) && dirname($o[$key])===$proof
                && preg_match('/^[a-z0-9_-]+\.json$/D',basename($o[$key]))===1
                && !file_exists($o[$key]) && !is_link($o[$key]),'NEW_PRIVATE_WORKER_FILE_REQUIRED');
        c43Need(!isset($o['drift-schema']) && !array_key_exists('drift-after-positive',$o),'WORKER_DRIFT_SCHEMA_FORBIDDEN');
    } else {
        c43Need(!file_exists($proof),'NEW_PRIVATE_PROOF_DIRECTORY_REQUIRED');
        c43Need(!isset($o['ready-file']) && !isset($o['worker-result']),'WORKER_OPTIONS_REQUIRE_WORKER_MODE');
        c43Need(mkdir($proof,0700),'PRIVATE_PROOF_DIRECTORY_CREATION_FAILED');
    }
    $o['worker']=$worker;
    return $o;
}

function c43Parents(string $path): Generator
{
    while (($parent=dirname($path))!==$path) { yield $parent;$path=$parent; }
}

/** The first user-issued SQL on every connection is identity/version only. */
function c43Connect(array $o,string $schema,bool $interruptible=false): PDO
{
    $class=$interruptible?C43InterruptedNativePdo::class:PDO::class;
    $db=new $class('mysql:unix_socket='.$o['socket'].';dbname='.$schema.';charset=utf8mb4','root','',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>false]);
    $identity=MigrationReadOnlyPdo::rows($db,
        'SELECT DATABASE() AS PHYSICAL_SCHEMA,@@server_uuid AS SERVER_UUID,VERSION() AS MYSQL_VERSION,@@skip_networking AS SKIP_NETWORKING');
    c43Need($identity===[['PHYSICAL_SCHEMA'=>$schema,'SERVER_UUID'=>$o['server-uuid'],'MYSQL_VERSION'=>'8.0.40','SKIP_NETWORKING'=>1]],
        'ACTUAL_LAB_IDENTITY_OR_NATIVE_VERSION_DIFFERS');
    $db->exec("SET SESSION time_zone='+00:00'");
    return $db;
}

function c43JsonFile(string $path,array $value): void
{
    $raw=json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $stream=fopen($path,'x');c43Need(is_resource($stream),'NEW_PRIVATE_RECEIPT_REQUIRED');
    try { c43Need(fwrite($stream,$raw)===strlen($raw) && fflush($stream),'PRIVATE_RECEIPT_INCOMPLETE'); }
    finally { fclose($stream); }
    chmod($path,0600);
}

function c43Checkpoints(PDO $db): array
{
    return ['sequence'=>MigrationReadOnlyPdo::rows($db,
        'SELECT ID,TIPUS_SERIE,ANY_FACT,LAST_NUM,UPDATED_AT FROM fiscal_sequence ORDER BY ID'),
        'chain'=>MigrationReadOnlyPdo::rows($db,
        'SELECT ID,LAST_FISCAL_ORDER,LAST_HASH,UPDATED_AT FROM fiscal_chain_state ORDER BY ID')];
}

function c43GraphCounts(PDO $db): array
{
    $out=[];
    foreach (['factura','factura_linia','fact_rels','factura_registres','operational_event','sif_audit_event'] as $table)
        $out[$table]=MigrationReadOnlyPdo::count($db,'SELECT COUNT(*) FROM '.$table);
    return $out;
}

function c43Expected(array $o): array
{
    return ['server_uuid'=>$o['server-uuid'],'target_schema'=>$o['schema'],
        'permit_sha256'=>hash('sha256','C43 native technical hold fixture; not an invoice permit'),
        'decision_id'=>Hold::DECISION_ID,'policy_sha256'=>Hold::POLICY_SHA256,
        'source_sha256'=>hash('sha256','C43 native technical hold fixture; not a source65 package')];
}

function c43Worker(array $o): never
{
    $db=c43Connect($o,$o['schema']);
    $db->beginTransaction();
    try {
        $rows=MigrationReadOnlyPdo::rows($db,'SELECT ID FROM fiscal_sequence ORDER BY ID LIMIT 1 FOR UPDATE');
        c43Need(count($rows)===1,'POPULATED_SEQUENCE_REQUIRED_FOR_DRAIN_TEST');
        $start=hrtime(true);
        c43JsonFile($o['ready-file'],['transaction_open'=>true,'locked_existing_rows'=>1,'ready_monotonic_ns'=>$start]);
        // A bounded, read-only competing allocation transaction. It changes no
        // checkpoint; activation must wait for its transaction/MDL to finish.
        usleep(2_000_000);
        $db->commit();
        $released=hrtime(true);
        c43JsonFile($o['worker-result'],['status'=>'PASS','readonly_transaction_committed'=>true,
            'counter_update_performed'=>false,'released_monotonic_ns'=>$released,
            'lock_duration_ns'=>$released-$start]);
    } finally { if ($db->inTransaction()) $db->rollBack(); }
    exit(0);
}

function c43StartWorker(array $o): array
{
    c43Need(function_exists('proc_open'),'NATIVE_CONCURRENCY_WORKER_UNAVAILABLE');
    $ready=$o['proof-dir'].'/drain-ready.json';$result=$o['proof-dir'].'/drain-worker.json';
    // The reviewed native PDO_mysql image uses its normal CLI configuration.
    // No shell, bootstrap, environment credentials or extra command is used.
    $command=[PHP_BINARY,__FILE__,'--worker-lock-holder','--socket='.$o['socket'],
        '--server-uuid='.$o['server-uuid'],'--schema='.$o['schema'],'--proof-dir='.$o['proof-dir'],
        '--ready-file='.$ready,'--worker-result='.$result];
    // Inherit only the three non-secret paths of the reviewed extracted PHP
    // loader. No application environment, credentials, PATH or source flags.
    $workerEnvironment=[];
    foreach (['LD_LIBRARY_PATH','PHP_INI_SCAN_DIR','PHPRC'] as $name) {
        $value=getenv($name);
        c43Need(is_string($value) && str_starts_with($value,'/') && realpath($value)===$value
            && !str_contains($value,":") && !str_contains($value,"\n") && !str_contains($value,"\r")
            && ($name==='PHPRC'?is_file($value):is_dir($value)), 'REVIEWED_NATIVE_LOADER_PATH_REQUIRED');
        $workerEnvironment[$name]=$value;
    }
    $process=proc_open($command,[0=>['pipe','r'],1=>['file',$o['proof-dir'].'/drain-worker-stdout.log','x'],
        2=>['file',$o['proof-dir'].'/drain-worker-stderr.log','x']],$pipes,null,$workerEnvironment);
    c43Need(is_resource($process),'NATIVE_CONCURRENCY_WORKER_START_FAILED');fclose($pipes[0]);
    $deadline=hrtime(true)+10_000_000_000;
    $receipt=null;
    while (hrtime(true)<$deadline) {
        c43Need(!is_link($ready),'NATIVE_CONCURRENCY_READY_RECEIPT_ALIAS');
        if (is_file($ready)) {
            // fopen('x') publishes the pathname before fwrite/fflush finish.
            // A partial JSON observation is not a lock-ready declaration.
            $raw=file_get_contents($ready);
            $candidate=is_string($raw)?json_decode($raw,true):null;
            if (is_array($candidate) && ($candidate['transaction_open']??null)===true
                && ($candidate['locked_existing_rows']??null)===1
                && is_int($candidate['ready_monotonic_ns']??null)) {
                $receipt=$candidate;break;
            }
        }
        $status=proc_get_status($process);
        c43Need($status['running']===true,'NATIVE_CONCURRENCY_WORKER_EXITED_BEFORE_LOCK');
        usleep(20_000);
    }
    c43Need(is_array($receipt),'NATIVE_CONCURRENCY_WORKER_LOCK_TIMEOUT');
    return [$process,$result];
}

function c43AllocatorMustReject(PDO $db,string $series,int $year): void
{
    $db->beginTransaction();$blocked=false;
    try {
        try { (new FiscalSequenceRepository())->next($db,$series,$year); }
        catch (PDOException $e) {
            $blocked=$e->getCode()==='45000' && str_contains($e->getMessage(),'HISTORICAL_COEXISTENCE_ALLOCATION_HELD');
            if (!$blocked) throw $e;
        }
        c43Need($blocked,'UNMODIFIED_NEXT_WAS_NOT_BLOCKED');
    } finally { if ($db->inTransaction()) $db->rollBack(); }
}

function c43CountTable(PDO $db,string $name): int
{
    return MigrationReadOnlyPdo::count($db,'SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$name]);
}

function c43NativeMain(array $o,array &$checks): array
{
    $guard=new Guard();$database=dirname(__DIR__).'/database';$source=$database.'/migrations/'.Guard::MIGRATION;
    $watched=[__FILE__,dirname(__DIR__).'/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php',
        dirname(__DIR__).'/src/Service/HistoricalInvoiceCoexistenceHold.php',
        dirname(__DIR__).'/src/Service/HistoricalInvoiceCoexistencePermit.php',
        dirname(__DIR__).'/src/Database/MigrationRunner.php',dirname(__DIR__).'/src/Database/MigrationReadOnlyPdo.php',
        dirname(__DIR__).'/src/Database/DirectTriggerMetadataVisibility.php',
        dirname(__DIR__).'/src/Repository/CommercialOperationRepository.php',
        dirname(__DIR__).'/src/Repository/FiscalSequenceRepository.php',
        dirname(__DIR__,2).'/00-control/01-governanca/'.Hold::DECISION_ID.'.md'];
    $beforeSources=[];
    foreach ($watched as $path) {
        c43Need(is_file($path) && !is_link($path),'REVIEWED_NATIVE_SOURCE_REQUIRED');
        $beforeSources[$path]=hash_file('sha256',$path);
    }
    $runner=new MigrationRunner($database);
    $db=c43Connect($o,$o['schema'],true);
    $before=c43Checkpoints($db);$graphBefore=c43GraphCounts($db);
    $ledger=$guard->ledger($db);
    c43Need(count($ledger)===148 && !isset($ledger[Guard::MIGRATION]),'FRESH_NATURAL_POST148_LEDGER_REQUIRED');
    c43Need(c43CountTable($db,Guard::TABLE)===0,'FRESH_HOLD_FIXTURE_REQUIRED');
    c43Need(count($before['sequence'])>0,'POPULATED_SEQUENCE_REQUIRED');
    $checks[]=['check'=>'actual_new_server_full_post148_fixture','passed'=>true];
    $plan=$runner->planHistoricalCoexistenceHoldMigration($db,$o['schema'],$o['server-uuid']);
    c43Need($plan['remaining_fragments']===3 && $plan['already_registered']===false,'INITIAL_THREE_FRAGMENT_REVIEW_DIFFERS');
    $checks[]=['check'=>'read_only_three_fragment_plan','passed'=>true];
    foreach ([2,1] as $remaining) {
        $db->successfulFragmentsBeforeInterruption=1;
        $interrupted=false;
        try { $runner->migrateHistoricalCoexistenceHoldMigration($db,$o['schema'],$o['server-uuid'],$plan,
            'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA',true); }
        catch (RuntimeException $e) {
            $interrupted=$e->getMessage()==='C43_CONTROLLED_FIXTURE_INTERRUPTION';if (!$interrupted) throw $e;
        }
        c43Need($interrupted,'CONTROLLED_PARTIAL_DDL_INTERRUPTION_MISSING');
        $partial=$runner->planHistoricalCoexistenceHoldMigration($db,$o['schema'],$o['server-uuid']);
        c43Need($partial['remaining_fragments']===$remaining && !$partial['already_registered'],
            'PARTIAL_DDL_REGISTERED_EARLY_OR_RESUME_NOT_CLOSED');
        c43Need(count($guard->ledger($db))===148,'PARTIAL_DDL_CHANGED_NATURAL_LEDGER');
        $checks[]=['check'=>'partial_ddl_resume_'.$remaining.'_fragments_remain','passed'=>true];
    }
    $db->successfulFragmentsBeforeInterruption=null;
    $applied=$runner->migrateHistoricalCoexistenceHoldMigration($db,$o['schema'],$o['server-uuid'],$plan,
        'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA',true);
    c43Need($applied['newly_registered']===1 && $applied['seeds_executed']===false
        && count($guard->ledger($db,true))===149 && count($db->executedFragmentKinds)===3,
        'SOURCE149_DID_NOT_REGISTER_NATURALLY_AFTER_EXACT_THREE_CREATES');
    $checks[]=['check'=>'three_creates_complete_natural_registration149','passed'=>true];
    $replayed=$runner->migrateHistoricalCoexistenceHoldMigration($db,$o['schema'],$o['server-uuid'],$plan,
        'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA',true);
    c43Need($replayed['newly_registered']===0 && count($db->executedFragmentKinds)===3,'REGISTERED149_REPLAY_REPEATED_DDL');
    c43Need(MigrationReadOnlyPdo::count($db,'SELECT COUNT(*) FROM '.Guard::TABLE)===0,'DDL_ACTIVATED_A_HOLD');
    $checks[]=['check'=>'registered149_replay_empty_hold_no_ddl_no_seed','passed'=>true];

    $hold=new Hold();$expected=c43Expected($o);$activationPlan=$hold->planActivation($db,$expected);
    c43Need($activationPlan['hold_state']==='ABSENT','INITIAL_HOLD_WAS_NOT_EMPTY');
    [$worker,$workerResult]=c43StartWorker($o);
    try {
        $activationStart=hrtime(true);
        $active=$hold->activate($db,$expected,$activationPlan,Hold::ACTIVATION_CONFIRMATION,true);
        $activationEnd=hrtime(true);
        $workerExit=proc_close($worker);$worker=null;
        c43Need($workerExit===0 && is_file($workerResult),'NATIVE_CONCURRENCY_WORKER_FAILED');
        $drain=json_decode((string)file_get_contents($workerResult),true,512,JSON_THROW_ON_ERROR);
        c43Need(($drain['status']??null)==='PASS' && ($drain['counter_update_performed']??null)===false
            && is_int($drain['released_monotonic_ns']??null)
            && $activationStart<$drain['released_monotonic_ns'] && $activationEnd>=$drain['released_monotonic_ns']
            && ($drain['lock_duration_ns']??0)>=1_900_000_000,'ACTIVATION_DID_NOT_DRAIN_EXISTING_TRANSACTION');
        c43Need($active['created']===true && $active['hold_state']==='ACTIVE','PERSISTENT_HOLD_NOT_ACTIVATED');
        $checks[]=['check'=>'exclusive_activation_drains_existing_readonly_sequence_transaction','passed'=>true,
            'activation_wait_ns'=>$activationEnd-$activationStart];
    } finally {
        if (is_resource($worker)) { proc_terminate($worker);proc_close($worker); }
    }
    $second=c43Connect($o,$o['schema']);
    c43AllocatorMustReject($second,'A',2026);
    $checks[]=['check'=>'unmodified_old_next_existing_checkpoint_blocked_on_new_connection','passed'=>true];
    c43AllocatorMustReject($second,'Z',2037);
    $checks[]=['check'=>'unmodified_old_next_absent_checkpoint_blocked_on_new_connection','passed'=>true];
    $second->beginTransaction();$updateBlocked=false;
    try {
        try { $second->exec("UPDATE fiscal_sequence SET UPDATED_AT=UPDATED_AT WHERE TIPUS_SERIE='A' AND ANY_FACT=2026"); }
        catch (PDOException $e) {
            $updateBlocked=$e->getCode()==='45000' && str_contains($e->getMessage(),'HISTORICAL_COEXISTENCE_ALLOCATION_HELD');
            if (!$updateBlocked) throw $e;
        }
        c43Need($updateBlocked,'BEFORE_UPDATE_BARRIER_DID_NOT_BLOCK');
    } finally { if ($second->inTransaction()) $second->rollBack(); }
    $checks[]=['check'=>'before_update_barrier_blocks_even_non_counter_noop','passed'=>true];
    $second->beginTransaction();
    try { $hold->assertHeld($second,$expected); }
    finally { if ($second->inTransaction()) $second->rollBack(); }
    $checks[]=['check'=>'transactional_exact_hold_and_metadata_admission','passed'=>true];
    // Simulate a competing release without ever persisting one. The main
    // import transaction must retain its FOR UPDATE fence until completion.
    $db->beginTransaction();
    try {
        $hold->assertHeld($db,$expected);
        $second->exec('SET SESSION innodb_lock_wait_timeout=1');
        $second->beginTransaction();$releaseBlocked=false;
        try {
            try { $second->exec("UPDATE historical_invoice_coexistence_hold SET STATE='RELEASED' WHERE SINGLETON_ID=1"); }
            catch (PDOException $e) {
                $releaseBlocked=($e->errorInfo[1]??null)===1205;
                if (!$releaseBlocked) throw $e;
            }
            c43Need($releaseBlocked,'ACTIVE_ROW_RELEASE_WAS_NOT_FENCED_BY_IMPORT_TRANSACTION');
        } finally { if ($second->inTransaction()) $second->rollBack(); }
    } finally { if ($db->inTransaction()) $db->rollBack(); }
    c43Need(MigrationReadOnlyPdo::rows($db,'SELECT STATE FROM historical_invoice_coexistence_hold WHERE SINGLETON_ID=1')
        ===[['STATE'=>'ACTIVE']],'ROLLBACK_SAFE_RELEASE_PROBE_CHANGED_HOLD');
    $checks[]=['check'=>'import_transaction_row_lock_fences_competing_release_rollback_only','passed'=>true];
    $retry=$hold->activate($db,$expected,$activationPlan,Hold::ACTIVATION_CONFIRMATION,true);
    c43Need($retry['created']===false && $retry['hold_state']==='ACTIVE','ACTIVATION_RETRY_INSERTED_OR_RELEASED');
    $second=null;$second=c43Connect($o,$o['schema']);c43AllocatorMustReject($second,'A',2026);
    $checks[]=['check'=>'persistent_hold_survives_retry_and_connection_replacement','passed'=>true];
    c43Need(c43Checkpoints($db)===$before && c43GraphCounts($db)===$graphBefore,
        'COUNTER_CHAIN_OR_FISCAL_GRAPH_CHANGED');
    $checks[]=['check'=>'all_checkpoint_and_chain_cells_and_fiscal_graph_counts_unchanged','passed'=>true];

    $ordinary='NOT_RUN_SEED_LEDGER_NOT_EMPTY_OR_ABSENT';
    if (c43CountTable($db,'sif_seed_migration')===1
        && MigrationReadOnlyPdo::count($db,'SELECT COUNT(*) FROM sif_seed_migration')===0) {
        $private=$o['proof-dir'].'/empty-seed-code-fixture';
        c43Need(mkdir($private.'/migrations',0700,true) && mkdir($private.'/seeds',0700),'PRIVATE_CODE_FIXTURE_FAILED');
        foreach (glob($database.'/migrations/*.sql') ?: [] as $file)
            c43Need(copy($file,$private.'/migrations/'.basename($file)),'PRIVATE_CODE_FIXTURE_COPY_FAILED');
        $ordinaryRunner=new MigrationRunner($private);$messages=$ordinaryRunner->migrate($db);
        c43Need(count($messages)===149 && count(array_filter($messages,static fn(string $s):bool=>str_starts_with($s,'Skipped ')))===149,
            'ORDINARY_REGISTERED149_REPLAY_DID_NOT_SKIP_ALL149');
        c43Need(count($guard->ledger($db,true))===149 && MigrationReadOnlyPdo::count($db,'SELECT COUNT(*) FROM sif_seed_migration')===0
            && c43Checkpoints($db)===$before && c43GraphCounts($db)===$graphBefore,'ORDINARY_REPLAY_CHANGED_STATE');
        $ordinary='PASS_EXPLICIT_EMPTY_SEED_CODE_FIXTURE';
        $checks[]=['check'=>'ordinary_migrate_registered149_recognized_without_seed_files','passed'=>true];
    }

    $drift='NOT_RUN_SECOND_NATURAL148_RESTORE_NOT_SUPPLIED';
    $sameFixtureDrift=array_key_exists('drift-after-positive',$o);
    if (isset($o['drift-schema']) || $sameFixtureDrift) {
        $driftSchema=$sameFixtureDrift?$o['schema']:$o['drift-schema'];
        $other=c43Connect($o,$driftSchema);
        if (!$sameFixtureDrift) {
            c43Need(count($guard->ledger($other))===148 && c43CountTable($other,Guard::TABLE)===0,
                'SECOND_FRESH_NATURAL148_RESTORE_REQUIRED');
            $otherPlan=$runner->planHistoricalCoexistenceHoldMigration($other,$driftSchema,$o['server-uuid']);
            $runner->migrateHistoricalCoexistenceHoldMigration($other,$driftSchema,$o['server-uuid'],$otherPlan,
                'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA',true);
        } else {
            c43Need(count($guard->ledger($other,true))===149 && c43Checkpoints($other)===$before,
                'POSITIVE_REGISTERED149_FIXTURE_CHANGED_BEFORE_LAST_NEGATIVE_CASE');
        }
        $other->exec('ALTER TABLE historical_invoice_coexistence_hold ADD COLUMN C43_UNREVIEWED INT NULL');
        $rejected=false;
        try { $guard->assertRegisteredOrdinary($other,$source); }
        catch (RuntimeException $e) { $rejected=str_contains($e->getMessage(),'column set/order/attributes differs');if (!$rejected) throw $e; }
        c43Need($rejected && count($guard->ledger($other,true))===149,'REGISTERED149_PHYSICAL_DRIFT_NOT_REJECTED');
        $drift=$sameFixtureDrift?'PASS_LAST_ADDITIVE_DRIFT_FIXTURE_LEFT_IN_REVIEW_WITH_ACTIVE_HOLD'
            :'PASS_SEPARATE_ADDITIVE_DRIFT_FIXTURE_RETAINED';
        $checks[]=['check'=>'registered149_rejects_real_physical_drift_additive_fixture_retained','passed'=>true];
        if ($sameFixtureDrift) {
            c43AllocatorMustReject($other,'A',2026);
            c43Need(MigrationReadOnlyPdo::rows($other,'SELECT STATE FROM historical_invoice_coexistence_hold WHERE SINGLETON_ID=1')
                ===[['STATE'=>'ACTIVE']],'DRIFT_NEGATIVE_FIXTURE_RELEASED_HOLD');
            $checks[]=['check'=>'last_negative_fixture_keeps_active_allocation_barrier_and_unchanged_counters','passed'=>true];
        }
    }
    foreach ($beforeSources as $path=>$sha)
        c43Need(is_file($path) && !is_link($path) && hash_file('sha256',$path)===$sha,
            'NATIVE_SOURCE_CHANGED_DURING_TEST');
    c43Need(c43Checkpoints($db)===$before && c43GraphCounts($db)===$graphBefore,
        'FINAL_COUNTER_CHAIN_OR_FISCAL_GRAPH_CHANGED');
    $checks[]=['check'=>'all_reviewed_runtime_sources_stable_and_final_state_unchanged','passed'=>true];

    return ['format'=>'PRISMA_C43_NATIVE_COEXISTENCE_HOLD_VERIFICATION_V1','status'=>'PASS',
        'checks'=>$checks,'passed'=>count($checks),'failed'=>0,'native_mysql_version'=>'8.0.40',
        'server_uuid'=>$o['server-uuid'],'source149_sha256'=>Guard::SOURCE_SHA256,
        'original148_inventory_sha256'=>Guard::PREDECESSORS_SHA256,
        'source_files_sha256'=>['native_test'=>hash_file('sha256',__FILE__),
            'guard'=>hash_file('sha256',dirname(__DIR__).'/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php'),
            'hold'=>hash_file('sha256',dirname(__DIR__).'/src/Service/HistoricalInvoiceCoexistenceHold.php'),
            'runner'=>hash_file('sha256',dirname(__DIR__).'/src/Database/MigrationRunner.php'),
            'unchanged_allocator'=>hash_file('sha256',dirname(__DIR__).'/src/Repository/FiscalSequenceRepository.php')],
        'checkpoint_rows'=>count($before['sequence']),'fiscal_chain_rows'=>count($before['chain']),
        'fiscal_sequence_sha256'=>HistoricalInvoiceCoexistencePermit::snapshotDigest($before['sequence']),
        'fiscal_chain_sha256'=>HistoricalInvoiceCoexistencePermit::snapshotDigest($before['chain']),
        'ordinary_replay'=>$ordinary,'registered_physical_drift'=>$drift,
        'dedicated_hold_fixture_final_state'=>$sameFixtureDrift?'REVIEW_INTENTIONALLY_DIVERGENT_ACTIVE_HOLD':'TECHNICAL_HOLD_ACTIVE',
        'dedicated_hold_fixture_ready_for_import'=>false,
        'synthetic_hold_binding_is_not_an_invoice_import_permit'=>true,
        'hold_remains_ACTIVE'=>true,'automatic_release_performed'=>false,'seeds_executed'=>false,
        'manual_migration_ledger_writes'=>0,'counter_or_chain_changes'=>0,'actual_invoice_imports'=>0,
        'real_DEV_or_production_touched'=>false,'runtime_effective_grants_certified'=>false,
        'workers_network_AEAT_quiescence_certified'=>false,'hosting_readiness_certified'=>false];
}

$checks=[];$options=null;
try {
    $options=c43Arguments();
    if ($options['worker']) c43Worker($options);
    $result=c43NativeMain($options,$checks);
    c43JsonFile($options['proof-dir'].'/verification.json',$result);
    echo json_encode(['status'=>$result['status'],'passed'=>$result['passed'],'failed'=>0,
        'counter_or_chain_changes'=>0,'actual_invoice_imports'=>0,'hold_remains_ACTIVE'=>true,
        'ordinary_replay'=>$result['ordinary_replay'],'registered_physical_drift'=>$result['registered_physical_drift']],JSON_THROW_ON_ERROR),"\n";
} catch (Throwable $e) {
    $failure=['format'=>'PRISMA_C43_NATIVE_COEXISTENCE_HOLD_VERIFICATION_V1','status'=>'FAIL',
        'checks'=>$checks,'passed'=>count($checks),'failed'=>1,'error_class'=>$e::class,'error_code'=>(string)$e->getCode(),
        'private_error_message'=>$e->getMessage(),'no_cleanup_or_hold_release_attempted'=>true,
        'native_behavior_certified_complete'=>false];
    if (is_array($options) && !$options['worker'] && is_dir($options['proof-dir'])
        && !file_exists($options['proof-dir'].'/verification.json')) c43JsonFile($options['proof-dir'].'/verification.json',$failure);
    fwrite(STDERR,json_encode(['status'=>'FAIL','passed'=>count($checks),'error_class'=>$e::class,
        'error_code'=>(string)$e->getCode(),'native_behavior_certified_complete'=>false],JSON_THROW_ON_ERROR)."\n");
    exit(1);
}
