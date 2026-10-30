<?php
declare(strict_types=1);

// Opt-in replay proof over an accredited, already complete migration_lab_*.
// No schema/data/ledger setup, DROP, seeds or migration DDL is performed.
// Connection SET NAMES/time_zone precede measurement; runner operations are
// enforced SELECT-only, including prepared statements and advisory locks.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\MigrationRunner;

if (getenv('PRISMA_TEST_STRUCTURE_PREFIX_ZERO_WORK') !== 'YES') {
    fwrite(STDERR,"SKIP: explicit isolated zero-work replay opt-in required\n");exit(77);
}
$socket=(string)getenv('PRISMA_ZERO_WORK_MYSQL_SOCKET');
$schema=(string)getenv('PRISMA_ZERO_WORK_MYSQL_SCHEMA');
$uuid=(string)getenv('PRISMA_ZERO_WORK_MYSQL_UUID');
$limitRaw=(string)getenv('PRISMA_ZERO_WORK_PREFIX_LIMIT');
if ($socket==='' || preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$schema)!==1
    || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$uuid)!==1
    || preg_match('/^(?:[1-9]|[12][0-9]|3[0-7])$/D',$limitRaw)!==1) {
    throw new InvalidArgumentException('EXPLICIT_ISOLATED_ZERO_WORK_TARGET_REQUIRED');
}

final class ZeroWorkRowStatement extends PDOStatement
{
    public function __construct(private array $row) {}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    { return $this->row; }
}
final class ZeroWorkLedgerStatement extends PDOStatement
{
    public function __construct(private array $pairs) {}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    { if($mode!==PDO::FETCH_KEY_PAIR)throw new LogicException('Unexpected ledger fetch mode');return $this->pairs; }
}
final class ZeroWorkReplayPdo extends PDO
{
    public int $fullPlanEvaluations=0;
    public int $selects=0;
    public int $attemptedWrites=0;
    public array $outsidePlanPostflights=[];
    public string $mode='';
    public string $tripwireFile='';
    public string $lastSelectedFile='';
    public function __construct(string $dsn,string $user,string $password,array $options)
    {
        parent::__construct($dsn,$user,$password,$options);
        parent::exec('SET NAMES utf8mb4');
        parent::exec("SET SESSION time_zone='+00:00'");
    }
    public function reset(string $mode=''):void
    {
        $this->fullPlanEvaluations=0;$this->selects=0;$this->attemptedWrites=0;
        $this->outsidePlanPostflights=[];$this->mode=$mode;
    }
    private function requireSelect(string $sql):void
    {
        if(preg_match('/^SELECT\b/i',ltrim($sql))!==1){
            ++$this->attemptedWrites;throw new LogicException('ZERO_WORK_WRITE_INTENT_REJECTED');
        }
        ++$this->selects;
        // Observe real physical-guard calls, without replacing the final
        // MigrationRunner or its helpers with test implementations.
        $insidePlan=false;$file=null;
        foreach(debug_backtrace(0)as$frame){
            if(($frame['class']??null)!==MigrationRunner::class)continue;
            if(($frame['function']??null)==='planStructurePrefix')$insidePlan=true;
            if(($frame['function']??null)==='assertStructurePrefixAfter'){
                $candidate=$frame['args'][1]??null;
                if(is_string($candidate))$file=basename($candidate);
            }
        }
        if(!$insidePlan&&$file!==null){
            $this->outsidePlanPostflights[$file]=true;
            if($this->mode==='skip-tripwire'&&$file===$this->tripwireFile){
                throw new RuntimeException('ZERO_WORK_PHYSICAL_POSTFLIGHT_TRIPWIRE');
            }
        }
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    { $this->requireSelect($query);return parent::prepare($query,$options); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {
        $this->requireSelect($query);
        $target=str_starts_with($query,'SELECT DATABASE() AS SCHEMA_NAME,@@server_uuid AS SERVER_UUID,');
        if($target)++$this->fullPlanEvaluations;
        $result=$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
        if($this->mode==='final-binding-drift'&&$target&&$this->fullPlanEvaluations===2){
            if(!$result instanceof PDOStatement)throw new LogicException('Native target result absent');
            $row=$result->fetch(PDO::FETCH_ASSOC);
            if(!is_array($row))throw new LogicException('Native target row absent');
            // Simulated metadata drift only; no account, grants or session
            // identity is changed in MySQL. Other real guard reads continue.
            $row['DEFINITION_ACCOUNT']='zero_work_drift_fixture@localhost';
            return new ZeroWorkRowStatement($row);
        }
        if(in_array($this->mode,['final-ledger-rewind','pending-ledger-regression'],true)&&$this->fullPlanEvaluations===2
            &&$query==='SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration'){
            if(!$result instanceof PDOStatement)throw new LogicException('Native ledger result absent');
            $pairs=$result->fetchAll(PDO::FETCH_KEY_PAIR);unset($pairs[$this->lastSelectedFile]);
            // Result fixture only; never remove or repair a real ledger row.
            return new ZeroWorkLedgerStatement($pairs);
        }
        return $result;
    }
    public function exec(string $statement):int|false
    { ++$this->attemptedWrites;throw new LogicException('ZERO_WORK_WRITE_INTENT_REJECTED'); }
}

function zeroWorkProve(bool $condition,string $reason):void
{ if(!$condition)throw new RuntimeException($reason); }

$db=new ZeroWorkReplayPdo('mysql:unix_socket='.$socket.';dbname='.$schema.';charset=utf8mb4',
    getenv('PRISMA_ZERO_WORK_MYSQL_USER')?:'root',getenv('PRISMA_ZERO_WORK_MYSQL_PASSWORD')?:'',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$db->query('SELECT VERSION() AS VERSION,@@server_uuid AS UUID,DATABASE() AS DB')->fetch(PDO::FETCH_ASSOC);
zeroWorkProve(is_array($identity)&&$identity['VERSION']==='8.0.40'
    &&strcasecmp($identity['UUID'],$uuid)===0&&$identity['DB']===$schema,'ISOLATED_ZERO_WORK_IDENTITY_CHANGED');
$runner=new MigrationRunner(dirname(__DIR__).'/database');
$plan=dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_current90.json';
$args=[$db,$plan,hash_file('sha256',$plan),$schema,$uuid,(int)$limitRaw];
$review=$runner->planStructurePrefix(...$args);
zeroWorkProve($review['remaining_selected_count']===0,'ALREADY_COMPLETE_CANONICAL_PREFIX_REQUIRED');
$selected=array_keys($review['review_binding']['selected_files']);
$db->tripwireFile=$selected[(int)floor(count($selected)/2)];
$db->lastSelectedFile=$selected[count($selected)-1];
$ledgerBefore=$db->query('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
$cases=[];
foreach(['normal','wrong-review','skip-tripwire','final-binding-drift','final-ledger-rewind']as$mode){
    $db->reset($mode==='normal'?'':$mode);$candidate=$review;
    // Caller-supplied volatile flags cannot force registered entries into DDL;
    // fast skipping must use the freshly inspected internal review instead.
    foreach($candidate['files']as&$file)$file['already_registered']=false;unset($file);
    if($mode==='wrong-review'){
        $candidate['review_binding']['limit']=0;
        $candidate['review_binding_sha256']=hash('sha256',json_encode($candidate['review_binding'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }
    $caught=null;$result=null;
    try{$result=$runner->migrateStructurePrefix(...[...$args,$candidate,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);}
    catch(Throwable$error){$caught=$error->getMessage();}
    $expected=match($mode){
        'normal'=>null,'wrong-review'=>'REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED',
        'skip-tripwire'=>'ZERO_WORK_PHYSICAL_POSTFLIGHT_TRIPWIRE',
        'final-binding-drift'=>'STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_POSTFLIGHT',
        'final-ledger-rewind'=>'STRUCTURE_PREFIX_POSTFLIGHT_INCOMPLETE',
    };
    zeroWorkProve($caught===$expected,'ZERO_WORK_UNEXPECTED_OUTCOME_'.$mode);
    zeroWorkProve($db->attemptedWrites===0,'ZERO_WORK_PREPARED_OR_EXECUTED_A_WRITE');
    zeroWorkProve($db->fullPlanEvaluations===(in_array($mode,['wrong-review','skip-tripwire'],true)?1:2),
        'ZERO_WORK_FULL_PLAN_COUNT_DIFFERS');
    if($mode==='normal'){
        zeroWorkProve(is_array($result)&&$result['newly_registered']===0&&$result['remaining_selected_count']===0
            &&count($result['messages'])===count($selected),'ZERO_WORK_REPLAY_DID_NOT_COMPLETE');
        zeroWorkProve(count(array_filter($result['messages'],static fn(string $m):bool=>str_starts_with($m,'Skipped ')))===count($selected),
            'ZERO_WORK_REPLAY_DID_NOT_SKIP_ORIGINAL_SELECTION');
    }
    if(!in_array($mode,['wrong-review','skip-tripwire'],true)){
        zeroWorkProve(array_keys($db->outsidePlanPostflights)===$selected,'ZERO_WORK_PER_FILE_POSTFLIGHT_WAS_SKIPPED');
    }
    $cases[]=['case'=>$mode,'passed'=>true,'full_plan_evaluations'=>$db->fullPlanEvaluations,
        'physical_postflights_outside_full_plan'=>count($db->outsidePlanPostflights),
        'attempted_writes'=>$db->attemptedWrites,'observed_error'=>$caught];
}
// A larger review has exactly one genuinely pending CREATE. Simulate a lost
// preceding ledger result only after the locked initial review; no real row
// is removed. The progress fence must stop before preparing INSERT or DDL.
if((int)$limitRaw===26){
    $db->reset();$pendingArgs=$args;$pendingArgs[5]=27;
    $pendingReview=$runner->planStructurePrefix(...$pendingArgs);
    zeroWorkProve($pendingReview['remaining_selected_count']===1,'ONE_PENDING_CREATION_REQUIRED_FOR_PROGRESS_FIXTURE');
    $db->reset('pending-ledger-regression');$caught=null;
    try{$runner->migrateStructurePrefix(...[...$pendingArgs,$pendingReview,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);}
    catch(Throwable$error){$caught=$error->getMessage();}
    zeroWorkProve($caught==='STRUCTURE_PREFIX_LEDGER_PROGRESS_REGRESSED','PENDING_LEDGER_REGRESSION_NOT_BLOCKED');
    zeroWorkProve($db->fullPlanEvaluations===2&&$db->attemptedWrites===0
        &&array_keys($db->outsidePlanPostflights)===$selected,'REGRESSION_REACHED_WRITE_OR_SKIPPED_POSTFLIGHT');
    $cases[]=['case'=>'pending-ledger-regression','passed'=>true,'full_plan_evaluations'=>$db->fullPlanEvaluations,
        'physical_postflights_outside_full_plan'=>count($db->outsidePlanPostflights),
        'attempted_writes'=>$db->attemptedWrites,'observed_error'=>$caught];
}
$db->reset();
$ledgerAfter=$db->query('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
zeroWorkProve($ledgerBefore===$ledgerAfter,'ZERO_WORK_LEDGER_CELLS_OR_TIMESTAMPS_CHANGED');
echo json_encode(['format'=>'PRISMA_CANONICAL_PREFIX_ZERO_WORK_NATIVE_V1','mysql'=>'8.0.40',
    'selected_count'=>count($selected),'cases'=>$cases,'ledger_rows_preserved'=>count($ledgerBefore),
    'all_ledger_cells_and_timestamps_preserved'=>true,'source_database_rows_mutated'=>false,
    'ddl_or_insert_prepared_or_executed'=>false,'connection_setup_set_names_and_utc_before_measurement'=>true,
    'negative_drift_is_metadata_fixture_only'=>true,'seed_payloads_executed'=>false,
    'reviewed_implementation_sha256'=>$review['review_binding']['implementation_sha256'],
    'canonical_source_count'=>count($review['review_binding']['canonical_files_sha256']),
    'full_package_certified_complete'=>false,'application_allowed'=>false],
    JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\nRESULT ",count($cases)," PASS / 0 FAIL\n";
