#!/usr/bin/env python3
"""Opt-in 84->95 increment of the accredited populated prefix26 lab.

Reuse the canonical runner for CREATE27-37, interrupt after CREATE27 before
its ledger record, resume with the same NEW37 review, and replay once. Never
restore data/schema/ledger or repair a consumed baseline. Private PHP phase
and final-result files survive loss of the outer Python process.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import traceback
import unittest

import generate_private_commercial_delta as source
import private_io
import test_sif_populated_identity_preflight_mysql as historical
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
PRIOR_RECEIPT_SHA256 = 'a5c0e4a0a9bd3ac234705beb0eff48a80047ccadd63bc48b8f82522fdc14e45e'
PRIOR_COMMIT = 'c21cf98d8fbe05d3713538514cc7fce15eb71151'
PRIOR_TEST_SHA256 = '044bed4bde5c67ecfca1c85fef57507d8942049bef61cf493137306bf7107bb8'
LAB_UUID = '2accb149-d376-11f1-9765-f4b29dfe21a8'
LAB_CONTAINER = 'migration-lab-sql-error-8040'
REQUIRED = ('PRISMA_TEST_FOUR_DB_SOURCES', 'PRISMA_MIGRATION_DB_SOCKET',
            'PRISMA_MYSQL_LAB_CONTAINER', 'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID',
            'PRISMA_TEST_SIF_PRIOR_HARDENED_RECEIPT', 'PRISMA_TEST_SIF_CURRENT_RUNTIME_FREEZE')
NEW_TABLES = ('commercial_course_invoice_coverage', 'redsys_course_balance_lock',
              'course_payment_fiscal_link', 'course_payment_fiscal_allocation',
              'shared_receipt_fund_ownership', 'enrollment_payment_flow_lock',
              'shared_receipt_verified_owner', 'manual_shared_receipt_payer_source',
              'redsys_payment_intent_revocation', 'payment_link_source_block',
              'withdrawn_course_debt_authorization')
PHP = r'''<?php
declare(strict_types=1);
umask(0077);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1
 ||!str_starts_with(realpath($input['private_dir']).'/', '/workspace/work/migration-1410/'))
 throw new RuntimeException('EXACT_PRIVATE_ISOLATED_LAB_REQUIRED');
function prove(bool $condition,string $reason):void {if(!$condition)throw new RuntimeException($reason);}
function durable(string $name,array $data):void {
 global $input;
 prove(preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)===1,'PRIVATE_PHASE_NAME_INVALID');
 $path=$input['private_dir'].'/'.$name;
 prove(!file_exists($path),'PRIVATE_PHASE_ALREADY_EXISTS');
 $temp=tempnam($input['private_dir'],'.phase-');prove(is_string($temp),'PRIVATE_TEMP_UNAVAILABLE');
 chmod($temp,0600);$out=fopen($temp,'wb');prove(is_resource($out),'PRIVATE_TEMP_OPEN_FAILED');
 $bytes=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 prove(fwrite($out,$bytes)===strlen($bytes),'PRIVATE_PHASE_SHORT_WRITE');fflush($out);
 if(function_exists('fsync'))fsync($out);fclose($out);
 prove(rename($temp,$path),'PRIVATE_PHASE_ATOMIC_PUBLISH_FAILED');
}
final class LedgerObserverStatement extends PDOStatement {
 protected function __construct(private PopulatedCreatePdo $owner) {}
 public function execute(?array $params=null):bool {
  $ledger=$this->owner->beforeStatement($this->queryString,$params);
  $ok=parent::execute($params);
  if($ledger&&$ok)$this->owner->afterCanonicalRecord($params);
  return $ok;
 }
}
final class PopulatedCreatePdo extends PDO {
 public int $dropAttempts=0;public int $otherDmlAttempts=0;public int $ddlCount=0;
 public int $ledgerPrepares=0;public int $ledgerRecords=0;public int $execCount=0;
 public int $fullPlans=0;public int $phaseSequence=0;public bool $faultPending=true;
 public string $stage='INITIAL';public array $outsidePlanPostflights=[];
 private const LEDGER='INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)';
 public function __construct(private array $input) {
  parent::__construct('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
   'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  parent::exec('SET NAMES utf8mb4');parent::exec("SET SESSION time_zone='+00:00'");
  $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[LedgerObserverStatement::class,[$this]]);
 }
 private function readOnly(string $sql):void {
  if(preg_match('/^\s*SELECT\b/i',$sql)!==1){++$this->otherDmlAttempts;throw new RuntimeException('ONLY_SELECT_OR_CANONICAL_LEDGER_PREPARE');}
  if(str_starts_with($sql,'SELECT DATABASE() AS SCHEMA_NAME,@@server_uuid AS SERVER_UUID,'))++$this->fullPlans;
  if($this->stage==='REPLAY'){
   $inside=false;$file=null;
   foreach(debug_backtrace(0)as$frame){
    if(($frame['class']??null)!==\Prisma\Sif\Database\MigrationRunner::class)continue;
    if(($frame['function']??null)==='planStructurePrefix')$inside=true;
    if(($frame['function']??null)==='assertStructurePrefixAfter')$file=basename((string)($frame['args'][1]??''));
   }
   if(!$inside&&is_string($file)&&$file!=='')$this->outsidePlanPostflights[$file]=true;
  }
 }
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
  $this->readOnly($sql);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
 }
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  if($sql===self::LEDGER){
   prove($this->stage!=='REPLAY','ZERO_REPLAY_PREPARED_LEDGER_INSERT');++$this->ledgerPrepares;
  }else{$this->readOnly($sql);}
  return parent::prepare($sql,$options);
 }
 public function checkpoint(string $phase,array $extra=[]):void {
  prove(hash_file('sha256',$this->input['baseline_file'])===$this->input['baseline_sha256'],'FULL_CELL_BASELINE_CHANGED');
  foreach($this->input['runtime_file_pins']as$file=>$hash)
   prove(hash_file('sha256',$file)===$hash,'FROZEN_RUNTIME_CHANGED_BEFORE_EFFECT');
  durable(sprintf('phase-%03d-%s.json',++$this->phaseSequence,$phase),[
   'phase'=>$phase,'stage'=>$this->stage,'baseline_all294413_claims84ledger_counters_sha256'=>$this->input['baseline_sha256'],
   'ledger_rows'=>(int)$this->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn(),
   'ddl_count'=>$this->ddlCount,'canonical_records_observed'=>$this->ledgerRecords,
   'runtime_file_count'=>count($this->input['runtime_file_pins']),'extra'=>$extra]);
 }
 public function beforeStatement(string $sql,?array $params):bool {
  if($sql!==self::LEDGER){$this->readOnly($sql);return false;}
  prove($this->stage!=='REPLAY'&&is_array($params)&&count($params)===2,'CANONICAL_RECORD_ARGUMENTS_INVALID');
  $canonical=false;foreach(debug_backtrace(0)as$frame)
   if(($frame['class']??null)===\Prisma\Sif\Database\MigrationRunner::class
    &&($frame['function']??null)==='recordCanonicalMigration')$canonical=true;
  prove($canonical,'LEDGER_WRITE_MUST_COME_FROM_CANONICAL_RUNNER');
  prove(($this->input['next_files'][$params[0]]??null)===$params[1],'CANONICAL_RECORD_SOURCE_DIFFERS');
  $this->checkpoint('before-canonical-record',['migration_file'=>$params[0],'source_sha256'=>$params[1]]);
  return true;
 }
 public function afterCanonicalRecord(?array $params):void {
  ++$this->ledgerRecords;$this->checkpoint('after-canonical-record',['migration_file'=>$params[0]]);
 }
 public function exec(string $sql):int|false {
  ++$this->execCount;prove($this->stage!=='REPLAY','ZERO_REPLAY_EXECUTED_SQL');
  if(trim($sql)==='DO 0'){$this->checkpoint('before-qualified-noop');return parent::exec($sql);}
  // Match the entire immutable canonical source, including its comments;
  // never reject a CREATE because a comment happens to mention a DML word.
  $table=$this->input['create_source_sha256_to_table'][hash('sha256',trim($sql))]??null;
  if(!is_string($table)){
   if(preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE)\b/i',$sql)===1)++$this->dropAttempts;
   else ++$this->otherDmlAttempts;
   throw new RuntimeException('ONLY_EXACT_REVIEWED_COMMERCIAL_SOURCE_EXPECTED');
  }
  $this->checkpoint('before-create',['table'=>$table]);$result=parent::exec($sql);++$this->ddlCount;
  $this->checkpoint('after-committed-create',['table'=>$table]);
  if($this->faultPending&&$table==='commercial_course_invoice_coverage'){
   $this->faultPending=false;
   prove((int)$this->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===84,'FAULT_EXPECTS_LEDGER84');
   prove((int)$this->query('SELECT COUNT(*) FROM commercial_course_invoice_coverage')->fetchColumn()===0,'FAULT_EXPECTS_EMPTY_CREATE27');
   durable('committed-create27-before-ledger.json',['ledger_rows'=>84,'create_committed'=>true,'canonical_record_absent'=>true]);
   throw new RuntimeException('INJECTED_AFTER_COMMITTED_CREATE27_BEFORE_LEDGER');
  }
  return $result;
 }
}
final class NoConnectionPdo extends PDO {
 public int $calls=0;public function __construct(){}
 public function query(string $s,?int $m=null,mixed ...$a):PDOStatement|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function prepare(string $s,array $o=[]):PDOStatement|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function exec(string $s):int|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function inTransaction():bool{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
}
$db=new PopulatedCreatePdo($input);
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid'],'WRONG_ISOLATED_SERVER');
// Prove the native statement factory/observer works with SELECT before any
// canonical CREATE or ledger INSERT can consume the accredited baseline.
$probe=$db->prepare('SELECT 1');prove($probe instanceof LedgerObserverStatement,'NATIVE_OBSERVER_FACTORY_REQUIRED');
prove($probe->execute()&&(int)$probe->fetchColumn()===1,'NATIVE_OBSERVER_SELECT_SMOKE_FAILED');
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
$args=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid'],37];
$review=$runner->planStructurePrefix(...$args);
prove($review['remaining_selected_count']===11&&$review['review_binding']['dashboard25_profile']==='LEGACY_ZERO_CHECKS','EXACT_PREFIX26_NEW37_REVIEW_REQUIRED');
durable('review37-before-first-effect.json',$review);$db->checkpoint('before-first-effect');
$db->stage='FIRST_FAULT';$caught=null;
try{$runner->migrateStructurePrefix(...[...$args,$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);}
catch(Throwable$error){$caught=$error->getMessage();}
prove($caught==='INJECTED_AFTER_COMMITTED_CREATE27_BEFORE_LEDGER','UNEXPECTED_FIRST_EXECUTION_OUTCOME');
$resumable=$runner->planStructurePrefix(...$args);
prove($resumable['review_binding']===$review['review_binding']&&$resumable['remaining_selected_count']===11,'INTERRUPTION_BINDING_OR_LEDGER_CHANGED');
durable('resumable37-after-create-before-ledger.json',$resumable);
$db->stage='RESUME';$first=$runner->migrateStructurePrefix(...[...$args,$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($first['newly_registered']===11&&$first['remaining_selected_count']===0,'RESUME_DID_NOT_REGISTER11');
durable('canonical-first-result-before-replay.json',$first);
$db->stage='REPLAY';$before=[$db->ddlCount,$db->ledgerPrepares,$db->ledgerRecords,$db->execCount];$db->fullPlans=0;
$replay=$runner->migrateStructurePrefix(...[...$args,$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($replay['newly_registered']===0&&$replay['remaining_selected_count']===0,'ZERO_REPLAY_DIFFERS');
prove($before===[$db->ddlCount,$db->ledgerPrepares,$db->ledgerRecords,$db->execCount]&&$db->fullPlans===2,'ZERO_REPLAY_WROTE_OR_REPEATED_ALL_PLANS');
prove(array_keys($db->outsidePlanPostflights)===array_keys($review['review_binding']['selected_files']),'ZERO_REPLAY_SKIPPED_PHYSICAL_POSTFLIGHT');
$boundary=new NoConnectionPdo();$rejections=[];
foreach([[$input['schema'],38,'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED'],['web_dev',37,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
 ['gestio_dev',37,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],['intra_dev',37,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
 ['sif_dev',37,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB']]as[$schema,$limit,$expected]){
 $reason=null;try{$runner->planStructurePrefix($boundary,$input['plan'],hash_file('sha256',$input['plan']),$schema,$input['uuid'],$limit);}
 catch(Throwable$error){$reason=$error->getMessage();}
 prove($reason===$expected&&$boundary->calls===0,'UNAPPROVED_BOUNDARY_REACHED_CONNECTION');$rejections[]=['schema_kind'=>$limit===38?'lab':'protected','limit'=>$limit,'reason'=>$reason,'pdo_calls'=>0];
}
prove($db->ddlCount===11&&$db->ledgerRecords===11&&$db->dropAttempts===0&&$db->otherDmlAttempts===0,'CANONICAL_EFFECT_COUNTS_DIFFER');
$result=['first'=>$first,'replay'=>$replay,'interruption_reason'=>$caught,'same37binding_resumed'=>true,
 'drop_statements'=>0,'row_dml_outside_ledger'=>0,'canonical_create_statements'=>$db->ddlCount,
 'canonical_ledger_records'=>$db->ledgerRecords,'ledger_insert_prepares_total'=>$db->ledgerPrepares,
 'replay_ddl_or_insert_prepared_or_executed'=>false,'replay_full_plans'=>$db->fullPlans,
 'replay_physical_postflights'=>count($db->outsidePlanPostflights),'boundary_rejections'=>$rejections,
 'phase_files'=>$db->phaseSequence,'private_result_persisted_before_stdout'=>true,'same_canonical_runner'=>true];
durable('canonical-native-final-result.json',$result);
echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def accredited_private_input(receipt_path):
    """Verify ALL176 prior pins using published18 or immutable private bytes."""
    path = Path(receipt_path)
    if path.is_symlink() or not path.is_file() or source.sha256(path) != PRIOR_RECEIPT_SHA256:
        raise RuntimeError('EXACT_HARDENED_PRIOR_RECEIPT_REQUIRED')
    path = private_io.outside(path)
    evidence = json.loads(path.read_text())
    if evidence['status'] != 'CURRENT_HARDENED_REVIEW_PASS_NO_MIGRATE_CALLED' or \
            evidence['canonical_ledger_after_review'] != 84 or evidence['current_runtime_pin_count'] != 176 or \
            evidence['existing_original_rows_preserved'] != 294413 or \
            evidence['existing_technical_claims_preserved'] != 63977 or \
            evidence['dashboard_review_binding_profile'] != 'LEGACY_ZERO_CHECKS':
        raise RuntimeError('ACCREDITED_HARDENED84_BASELINE_REQUIRED')
    target = evidence['private_review_result']['review']['review_binding']['target']
    matches = []
    for params in PRIVATE_ROOT.glob('sif-populated-audit-increment-*/input.json'):
        if params.is_symlink() or not params.is_file():
            continue
        values = json.loads(params.read_text())
        if values.get('schema') == target['schema'] and values.get('uuid') == LAB_UUID == target['server_uuid']:
            matches.append((params, values))
    if len(matches) != 1:
        raise RuntimeError('ONE_MATCHING_RETAINED_KNOWN84_INPUT_REQUIRED')
    params, values = matches[0]
    if not re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', values['schema']):
        raise RuntimeError('ACCREDITED_PRIVATE_LAB_SCHEMA_REQUIRED')
    prior_repo = Path(values['repo']).resolve()
    pins = evidence['private_current176_runtime_pins']
    if len(pins) != 176:
        raise RuntimeError('EXACT_PRIOR176_PIN_INVENTORY_REQUIRED')
    for name, expected in pins.items():
        item = Path(name)
        if item.is_relative_to(prior_repo):
            rel = item.relative_to(prior_repo)
            published = subprocess.check_output(['git', 'show', PRIOR_COMMIT + ':' + str(rel)], cwd=REPO)
            actual = hashlib.sha256(published).hexdigest()
            if rel.parts[:3] == ('sif', 'database', 'migrations') and source.sha256(REPO / rel) != expected:
                raise RuntimeError('CURRENT_CANONICAL_SQL_DIFFERS_FROM_PUBLISHED18')
        else:
            if item.is_symlink() or not item.is_file():
                raise RuntimeError('IMMUTABLE_PRIOR_PRIVATE_INPUT_MISSING')
            actual = source.sha256(private_io.outside(item))
        if actual != expected:
            raise RuntimeError('PUBLISHED18_OR_PRIVATE_PRIOR176_PIN_DIFFERS')
    rel = Path('scripts/migration/4bd-2026-10-29/test_sif_populated_audit_increment_mysql.py')
    if pins.get(str(prior_repo / rel)) != PRIOR_TEST_SHA256:
        raise RuntimeError('PRIOR_PUBLISHED18_FIXTURE_PIN_DIFFERS')
    plan_rel = Path('scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json')
    published_plan = subprocess.check_output(['git', 'show', PRIOR_COMMIT + ':' + str(plan_rel)], cwd=REPO)
    if Path(values['plan']).resolve() != prior_repo / plan_rel or published_plan != (REPO / plan_rel).read_bytes():
        raise RuntimeError('ORIGINAL_PLAN_DIFFERS_FROM_PUBLISHED18')
    return path, evidence, private_io.outside(params), values


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_POPULATED_AUDIT_INCREMENT') == 'YES',
                     'explicit accredited existing populated84 lab increment opt-in required')
class SifPopulatedAuditIncrementMySQL(unittest.TestCase):
    def test_existing_populated_prefix26_increments37_preserving_every_original_cell(self):
        private = Path(tempfile.mkdtemp(prefix='sif-populated-commercial-increment-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Populated commercial increment failed; inspect retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        receipt_path, prior, input_path, prior_input = accredited_private_input(
            os.environ['PRISMA_TEST_SIF_PRIOR_HARDENED_RECEIPT'])
        self.assertEqual(os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID'], LAB_UUID)
        self.assertEqual(os.environ['PRISMA_MYSQL_LAB_CONTAINER'], LAB_CONTAINER)
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        self.assertEqual(socket, prior_input['socket'])
        original = historical.pinned_source(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        freeze_path = private_io.outside(Path(os.environ['PRISMA_TEST_SIF_CURRENT_RUNTIME_FREEZE']))
        frozen = json.loads(freeze_path.read_text())
        freeze = frozen['runtime_and_fixture_sha256']
        self.assertTrue(all(source.sha256(REPO / rel) == sha for rel, sha in freeze.items()))
        canonical = sorted((REPO / 'sif/database/migrations').glob('*.sql'))
        self.assertEqual(len(canonical), 146)
        plan_path = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'
        plan = json.loads(plan_path.read_text())
        first26 = [row['migration_file'] for row in plan['files'][:26]]
        next11 = [row['migration_file'] for row in plan['files'][26:37]]
        canonical_hashes = {path.name: source.sha256(path) for path in canonical}
        frozen_canonical = frozen['canonical_sql_sha256']
        self.assertEqual(len(frozen_canonical), 146)
        self.assertTrue(all(Path(rel).parent == Path('sif/database/migrations')
                            and Path(rel).suffix == '.sql' for rel in frozen_canonical))
        normalized_canonical = {Path(rel).name: sha for rel, sha in frozen_canonical.items()}
        self.assertEqual(len(normalized_canonical), 146, 'Canonical basename collision')
        self.assertEqual(canonical_hashes, normalized_canonical)
        expected84 = set(canonical_hashes).difference(row['migration_file'] for row in plan['files']).union(first26)
        self.assertEqual(len(expected84), 84)
        pinned = [Path(__file__), original, receipt_path, input_path, freeze_path, plan_path,
                  HERE / 'source_snapshots_2026_10_29.json', Path(historical.__file__),
                  HERE / 'test_private_four_db_support.py', HERE / 'generate_private_commercial_delta.py',
                  HERE / 'private_io.py', HERE / 'nonfiscal_batch_runner.py',
                  REPO / 'sif/src/autoload.php', REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                  REPO / 'sif/scripts/apply-structure-migration-prefix.php',
                  *sorted((REPO / 'sif/src/Database').glob('*.php')), *canonical,
                  *(REPO / rel for rel in freeze)]
        pins = {str(path): source.sha256(path) for path in pinned}
        env = {key: value for key, value in os.environ.items() if key not in
               ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        docker = ['docker', '--host=unix:///var/run/docker.sock']
        info = json.loads(subprocess.run(docker + ['inspect', LAB_CONTAINER], env=env,
                                        capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE()')
            self.assertEqual(cur.fetchone(), (LAB_UUID, '8.0.40', None))
        admin.close()
        schema = prior_input['schema']
        db = pymysql.connect(unix_socket=socket, user='root', database=schema, autocommit=True,
                             charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(db.close)
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            ledger = cur.fetchall()
            self.assertEqual({row['MIGRATION_FILE'] for row in ledger}, expected84,
                             'Exact84 baseline required; consumed labs are never repaired')
            self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in ledger))
            cur.execute('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
                        'AND TABLE_NAME IN (' + ','.join(['%s'] * len(NEW_TABLES)) + ')', NEW_TABLES)
            self.assertEqual(len(cur.fetchall()), 0, 'All eleven new tables must be absent before first attempt')
        columns = source.dump_column_types(original)
        prior_cells = prior['private_original_cells_after']

        def counters():
            with db.cursor() as cur:
                cur.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                            'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
                return {row['TABLE_NAME']: row['AUTO_INCREMENT'] for row in cur.fetchall()}

        def cells():
            return {table: ordered_readback(db, table, ['ID'], columns=list(columns[table]))
                    for table in prior_cells}

        before = cells()
        self.assertEqual(before, prior_cells)
        ledger84_before = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'])
        self.assertEqual(ledger84_before, prior['private_all84_ledger_after'])
        claims_before = ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID'])
        self.assertEqual(claims_before['rows'], 63977)
        # The hardened18 receipt links the full original78 checkpoint through
        # the immutable recovered receipt. Qualify retained claim/counter bytes.
        old_recovered = PRIVATE_ROOT / 'continuation18-populated-audit-recovered-postflight-r2.json'
        self.assertEqual(source.sha256(old_recovered), prior['prior_recovered_receipt_sha256'])
        checkpoint = json.loads(old_recovered.read_text())['private_before_checkpoint']
        self.assertEqual(claims_before, checkpoint['claims'])
        counters_before = counters()
        self.assertTrue(all(counters_before.get(k) == v for k, v in checkpoint['counters'].items()))
        baseline = private / 'before-private.json'
        private_io.write(baseline, json.dumps({'original_cells': before, 'all84_ledger_cells': ledger84_before,
            'claims': claims_before, 'counters': counters_before, 'pins': pins, 'schema': schema}, indent=2) + '\n')
        create_sources = {hashlib.sha256((REPO / 'sif/database/migrations' / name).read_bytes().strip(b' \t\n\r\x00\x0b')).hexdigest(): table
                          for name, table in zip(next11, NEW_TABLES)}
        self.assertEqual(len(create_sources), 11)
        inputs = {'repo': str(REPO), 'socket': socket, 'schema': schema, 'uuid': LAB_UUID,
                  'plan': str(plan_path), 'private_dir': str(private), 'baseline_file': str(baseline),
                  'baseline_sha256': source.sha256(baseline), 'new_tables': NEW_TABLES,
                  'next_files': {name: canonical_hashes[name] for name in next11},
                  'create_source_sha256_to_table': create_sources,
                  'runtime_file_pins': {path: sha for path, sha in pins.items() if Path(path).is_relative_to(REPO)}}
        params = private / 'input.json'
        private_io.write(params, json.dumps(inputs))
        mounts = ['--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                  '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT)]

        def php(script, label):
            file = private / (label + '.php')
            private_io.write(file, script)
            result = subprocess.run(docker + ['run', '--rm', '--network=none', '--user',
                str(os.getuid()) + ':' + str(os.getgid()), *mounts,
                'verifactu-php:8.4', 'php', str(file), str(params)], env=env, capture_output=True, text=True)
            private_io.write(private / (label + '-private.log'), result.stdout + result.stderr)
            self.assertEqual(result.returncode, 0, 'Native canonical increment failed; see private log')
            return json.loads(result.stdout)

        identity_before = php(historical.PHP, 'before-select-only')
        self.assertEqual(identity_before['preflight']['schema_state'], 'APPLIED')
        self.assertEqual(identity_before['preflight']['blocking_count'], 0)
        self.assertEqual(identity_before['sql_write_attempts'], 0)
        self.assertTrue(identity_before['guard_returned_noop'])
        self.assertEqual(len(identity_before['preflight']['blocking_group_counts']), 12)
        self.assertTrue(all(value == 0 for value in identity_before['preflight']['blocking_group_counts'].values()))
        self.assertTrue(all(source.sha256(Path(path)) == sha for path, sha in pins.items()))
        native = php(PHP, 'canonical-prefix37-increment')
        persisted = json.loads((private / 'canonical-native-final-result.json').read_text())
        self.assertEqual(persisted, native)
        self.assertEqual(native['first']['newly_registered'], 11)
        self.assertEqual(native['replay']['newly_registered'], 0)
        self.assertEqual(native['replay_full_plans'], 2)
        self.assertEqual(native['replay_physical_postflights'], 37)
        identity_after = php(historical.PHP, 'after-select-only')
        self.assertEqual(identity_after['preflight']['schema_state'], 'APPLIED')
        self.assertEqual(identity_after['preflight']['blocking_count'], 0)
        self.assertEqual(identity_after['sql_write_attempts'], 0)
        self.assertTrue(identity_after['guard_returned_noop'])
        self.assertEqual(len(identity_after['preflight']['blocking_group_counts']), 12)
        self.assertTrue(all(value == 0 for value in identity_after['preflight']['blocking_group_counts'].values()))
        after = cells()
        self.assertEqual(after, before, 'Original historical cells changed')
        self.assertEqual(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'],
                                         [(name,) for name in next11]), ledger84_before)
        self.assertEqual(ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']), claims_before)
        counters_after = counters()
        self.assertTrue(all(counters_after.get(table) == value for table, value in counters_before.items()))
        with db.cursor() as cur:
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            final_ledger = cur.fetchall()
            self.assertEqual(len(final_ledger), 95)
            self.assertEqual({row['MIGRATION_FILE'] for row in final_ledger}, expected84.union(next11))
            self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in final_ledger))
            for table in (*NEW_TABLES, 'sif_seed_migration', 'novice_secretary_decision_journal'):
                cur.execute('SELECT COUNT(*) AS n FROM `' + table + '`')
                self.assertEqual(cur.fetchone()['n'], 0)
            cur.execute('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
                        'WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=%s ORDER BY TRIGGER_NAME',
                        ('sif_audit_event',))
            self.assertEqual([row['TRIGGER_NAME'] for row in cur.fetchall()],
                             ['trg_sif_audit_event_uc010_no_delete', 'trg_sif_audit_event_uc010_no_update'])
            cur.execute('SELECT COLUMN_NAME,SEQ_IN_INDEX,NON_UNIQUE FROM information_schema.STATISTICS '
                        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s '
                        'AND INDEX_NAME=%s ORDER BY SEQ_IN_INDEX', ('sif_audit_event', 'idx_sif_audit_uc074_lookup'))
            self.assertEqual(cur.fetchall(), [{'COLUMN_NAME': name, 'SEQ_IN_INDEX': i, 'NON_UNIQUE': 1}
                                             for i, name in enumerate(('ACTION', 'REQUEST_ID', 'ID'), 1)])
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
        self.assertTrue(all(source.sha256(Path(path)) == digest for path, digest in pins.items()),
                        'Runtime/source/private provenance changed during native qualification')
        phases = sorted(private.glob('phase-*.json'))
        self.assertTrue(phases)
        self.assertTrue(all((path.stat().st_mode & 0o777) == 0o600 for path in private.glob('*.json')))
        evidence = {'format': 'PRISMA_SIF_POPULATED_COMMERCIAL_INCREMENT_LAB_V1', 'status': 'PASS',
            'prior_accredited_hardened_receipt_sha256': PRIOR_RECEIPT_SHA256, 'prior_published_commit': PRIOR_COMMIT,
            'prior176_pins_verified_against_published18_or_immutable_private_bytes': True,
            'source_sha256': historical.SOURCE_SHA256, 'existing_original_rows_preserved': 294413,
            'existing_technical_claims_preserved': 63977, 'canonical_ledger_before': 84, 'canonical_ledger_after': 95,
            'new_canonical_records': 11, 'replay_new_records': 0, 'canonical_create_statements': 11,
            'all84_preexisting_ledger_cells_and_timestamps_preserved': True,
            'all_original_loaded_cells_and_singleton_preserved': True, 'restored_lab_auto_increment_counters_preserved': True,
            'same37_binding_after_committed_create27_before_ledger_fault': True,
            'source_runtime_and_private_provenance_pins_revalidated': True, 'current_runtime_pin_count': len(pins),
            'fresh_current37_review_binding_used': True, 'same_canonical_runner': True,
            'private_php_phase_and_final_results_atomic0600_before_stdout': True,
            'full_cell_baseline_referenced_and_source_pins_rechecked_before_every_create_and_record': True,
            'zero_replay_full_plans': 2, 'zero_replay_physical_postflights': 37,
            'zero_replay_ddl_or_insert_prepared_or_executed': False,
            'all_eleven_new_commercial_tables_created_empty_no_historical_inference': True,
            'preexisting_seed_ledger_stayed_empty_no_seeds': True, 'uc111_journal_stayed_empty': True,
            'dashboard_review_binding_profile': 'LEGACY_ZERO_CHECKS', 'canonical_dashboard_checks_deferred_to88': True,
            'source38_and_protected_targets_rejected_before_pdo': True,
            'audit_two_immutable_triggers_and_nonunique_lookup_index_preserved': True,
            'drop_statements_during_increment': 0, 'row_dml_during_canonical_prefix_outside_ledger': 0,
            'read_only_identity_preflight_write_attempts': 0,
            'identity_blocking_groups_before': identity_before['preflight']['blocking_group_counts'],
            'identity_blocking_groups_after': identity_after['preflight']['blocking_group_counts'],
            'foreign_key_and_unique_checks_kept_on': True, 'network': 'none', 'mysql_version': '8.0.40',
            'known_existing_accredited_lab_only': True, 'restore_or_manual_ledger_changes': False,
            'full_sif_data_or_original_triggers_restored': False,
            'raw_dump_literal_to_typed_cells_independently_certified': False,
            'original_dump_auto_increment_counters_certified': False,
            'owner_cli_or_invoice_writer_invoked': False, 'drop_check_table_truncate_or_grants_executed': False,
            'protected_dev_or_production_sql_executed': False, 'application_allowed': False,
            'private_before_fingerprints': before, 'private_after_fingerprints': after,
            'private_claims_fingerprint': claims_before, 'private_ledger84_fingerprint': ledger84_before,
            'private_canonical_result': native, 'private_input_runtime_pins': pins}
        private_io.write(private / 'evidence.json', json.dumps(evidence, indent=2) + '\n')
        out = os.getenv('PRISMA_TEST_SIF_POPULATED_AUDIT_INCREMENT_EVIDENCE')
        if out:
            private_io.write(Path(out), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
