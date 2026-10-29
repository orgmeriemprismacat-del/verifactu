#!/usr/bin/env python3
"""Opt-in UC010 transitions against a faithful structural backup.

Every new ledger record belongs to the canonical runner. Exact SHA-bound fault
fragments simulate lost processes; they are not a second migration executor.
No invoices, original triggers or full SIF data are restored.
"""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import traceback
import unittest
import uuid

import additive_schema_runner as ddl
import dump_schema
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batches
import private_io
import test_sif_first_block_snapshot_mysql as fixture
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
REQUIRED = fixture.REQUIRED
MODES = ('resume_creates15_16', 'drop_create_gap15', 'premature_future16')
PHP = r'''<?php
declare(strict_types=1);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1)
 throw new RuntimeException('NEW_ISOLATED_LAB_REQUIRED');
$assertions=0;
function prove(bool $value,string $message): void {
 global $assertions;$assertions++;if(!$value)throw new RuntimeException($message);
}
function canonicalPart(string $repo,int $step,int $start,int $end): string {
 $names=[
 15=>['2026_10_08_000006_harden_uc010_authoritative_inserts.sql','b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3'],
 16=>['2026_10_08_000007_harden_uc010_authoritative_clock.sql','e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344']];
 [$name,$sha]=$names[$step];$path=$repo.'/sif/database/migrations/'.$name;
 prove(hash_file('sha256',$path)===$sha,'FAULT_SOURCE_CHANGED');
 return trim(implode("\n",array_slice(explode("\n",file_get_contents($path)),$start-1,$end-$start+1)));
}
final class TransitionFaultPdo extends PDO {
 public string $fault='';
 public array $dropNames=[];
 public int $ddlCalls=0;
 public int $readCalls=0;
 public int $forbiddenStateUpdates=0;
 public array $faultPrefixes=[];
 public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
  $this->readCalls++;
  return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
 }
 public function prepare(string $query,array $options=[]): PDOStatement|false {
  $this->readCalls++;return parent::prepare($query,$options);
 }
 private function audit(string $sql): void {
  if(preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i',$sql)===1
    ||preg_match('/\bDROP\s+(?!TRIGGER\b)/i',$sql)===1)
   throw new RuntimeException('FORBIDDEN_TEST_SQL_EFFECT');
  if(preg_match('/(?:^|;)\s*UPDATE\s+sif_version_state\b/i',$sql)===1) {
   $this->forbiddenStateUpdates++;throw new RuntimeException('STATE_UPDATE_NOT_AUTHORIZED');
  }
  preg_match_all('/\bDROP\s+TRIGGER\s+(?:IF\s+EXISTS\s+)?\x60?([a-zA-Z0-9_]+)\x60?\s*;/i',$sql,$matches);
  $allowed=['trg_sif_version_validate_insert','trg_sif_version_validate_update',
    'trg_sif_declaration_validate_insert','trg_sif_version_activation_validate_insert',
    'trg_sif_version_state_validate_pointer'];
  foreach($matches[1] as $name) {
   if(!in_array($name,$allowed,true))throw new RuntimeException('DROP_NAME_NOT_AUTHORIZED');
   $this->dropNames[]=$name;
  }
  if(preg_match('/^\s*(CREATE|ALTER|DROP)\b/i',$sql)===1)$this->ddlCalls++;
 }
 public function exec(string $sql): int|false {
  foreach($this->faultPrefixes as $name=>$prefix) {
   if($this->fault!==$name||!str_starts_with($sql,$prefix))continue;
   $this->fault='';
   $effect=$name==='drop_create_gap15'?substr($prefix,0,strpos($prefix,"\n")):$prefix;
   $this->audit($effect);parent::exec($effect);
   throw new RuntimeException('SIMULATED_'.$name);
  }
  $this->audit($sql);return parent::exec($sql);
 }
}
$db=new TransitionFaultPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
 'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET NAMES utf8mb4');$db->exec("SET SESSION time_zone='+00:00'");
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid'],'WRONG_ISOLATED_SERVER');
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
prove(count($runner->files())===146,'FULL_CANONICAL_INVENTORY_REQUIRED');
$args=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid']];
$review=function(int $limit)use($runner,$args):array{return $runner->planStructurePrefix(...[...$args,$limit]);};
$apply=function(int $limit,array $reviewed)use($runner,$args):array{
 return $runner->migrateStructurePrefix(...[...$args,$limit,$reviewed,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);};
$ledger=fn():int=>(int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn();
$triggers=fn(string $name):int=>(int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=".$db->quote($name))->fetchColumn();
$blocked=function(callable $operation):string {
 try{$operation();}catch(Throwable $error){return $error->getMessage();}
 throw new RuntimeException('EXPECTED_REVIEW_WAS_NOT_RAISED');
};
prove($ledger()===58,'ORIGINAL_58_LEDGER_REQUIRED');
$mode=$input['mode'];$result=['mode'=>$mode,'new_records_only_canonical_runner'=>true];
if($mode==='premature_future16') {
 // CREATE only: intentionally invalid producer state, never a ledger entry.
 $db->exec(canonicalPart($input['repo'],16,12,35));
 $before=$ledger();$ddl=$db->ddlCalls;$message=$blocked(fn()=>$review(20));
 prove($ledger()===$before&&$before===58,'FUTURE_BODY_ADVANCED_LEDGER');
 prove($db->ddlCalls===$ddl&&$triggers('trg_sif_version_validate_insert')===1,'FUTURE_BODY_WAS_REPAIRED');
 $result+=['review_blocked'=>true,'review_reason_private'=>$message,'ledger_rows'=>58,
  'future_body_left_for_review'=>true,'new_ledger_records'=>0];
} else {
 $base=$apply(14,$review(14));
 prove($base['newly_registered']===14&&$ledger()===72,'CANONICAL_BASE14_NOT_APPLIED');
 prove($db->dropNames===[],'BASE14_USED_DROP');
 $reviewed=$review(20);
 $db->faultPrefixes=[
  'resume_creates15'=>canonicalPart($input['repo'],15,7,29),
  'resume_creates16'=>canonicalPart($input['repo'],16,11,35),
  'drop_create_gap15'=>canonicalPart($input['repo'],15,7,29)];
 if($mode==='drop_create_gap15') {
  $db->fault='drop_create_gap15';$message=$blocked(fn()=>$apply(20,$reviewed));
  prove($message==='SIMULATED_drop_create_gap15','DROP_GAP_FAULT_NOT_INJECTED');
  prove($ledger()===72&&$triggers('trg_sif_version_validate_insert')===0,'DROP_GAP_NOT_PRESERVED');
  $ddl=$db->ddlCalls;$reviewMessage=$blocked(fn()=>$review(20));
  prove($ledger()===72&&$db->ddlCalls===$ddl,'DROP_GAP_REVIEW_ADVANCED');
  prove($triggers('trg_sif_version_validate_insert')===0,'ABSENT_PREDECESSOR_AUTOREPAIRED');
  $result+=['drop_create_interruption_observed'=>true,'missing_predecessor_review_blocked'=>true,
   'review_reason_private'=>$reviewMessage,'missing_predecessor_left_absent'=>true,
   'ledger_rows'=>72,'new_ledger_records'=>14,'partial_record_written'=>false];
 } else {
  prove($mode==='resume_creates15_16','UNKNOWN_TEST_MODE');
  $db->fault='resume_creates15';$message=$blocked(fn()=>$apply(20,$reviewed));
  prove($message==='SIMULATED_resume_creates15','CREATE15_FAULT_NOT_INJECTED');
  prove($ledger()===72,'PARTIAL15_WAS_RECORDED');
  $partial15=$review(20);
  prove($partial15['review_binding']===$reviewed['review_binding'],'PARTIAL15_CHANGED_BINDING');
  $db->fault='resume_creates16';$message=$blocked(fn()=>$apply(20,$reviewed));
  prove($message==='SIMULATED_resume_creates16','CREATE16_FAULT_NOT_INJECTED');
  prove($ledger()===73,'PARTIAL16_LEDGER_POSITION_DIFFERS');
  $partial16=$review(20);
  prove($partial16['review_binding']===$reviewed['review_binding'],'PARTIAL16_CHANGED_BINDING');
  $completed=$apply(20,$reviewed);
  prove($completed['newly_registered']===5&&$ledger()===78,'CANONICAL20_NOT_COMPLETED');
  $ddl=$db->ddlCalls;$drops=count($db->dropNames);$replay=$apply(20,$reviewed);
  prove($replay['newly_registered']===0&&$db->ddlCalls===$ddl,'REPLAY_EXECUTED_DDL_OR_RECORD');
  prove(count($db->dropNames)===$drops&&$drops===6,'EXPECTED_CANONICAL_TRANSITION_DROP_COUNT_DIFFERS');
  prove(count(array_unique($db->dropNames))===5,'EXPECTED_AUTHORIZED_TRIGGER_SET_DIFFERS');
  prove((int)$db->query('SELECT COUNT(*) FROM sif_seed_migration')->fetchColumn()===0,'SEED_PAYLOAD_EXECUTED');
  $final=$review(20);
  prove($final['remaining_selected_count']===0,'SELECTED20_REMAIN_PENDING');
  prove($final['files'][19]['prepared_sql_sha256']===hash('sha256','DO 0'),'STEP20_NOT_NOOP');
  $reads=$db->readCalls;$blocked(fn()=>$review(21));
  prove($db->readCalls===$reads,'UNSUPPORTED21_READ_METADATA');
  $reads=$db->readCalls;
  $blocked(fn()=>$runner->planStructurePrefix($db,$input['plan'],hash_file('sha256',$input['plan']),'sif_dev',$input['uuid'],20));
  prove($db->readCalls===$reads,'LAB_ONLY20_READ_PROTECTED_TARGET');
  $result+=['interruption_after_first_create15_verified'=>true,'interruption_after_first_create16_verified'=>true,
   'partial15_and16_same_original_binding_preserved'=>true,'canonical_new_records'=>20,'ledger_rows'=>78,
   'replay_new_records'=>0,'replay_ddl_calls'=>0,'unsupported_limit21_blocked_before_metadata'=>true,
   'protected_target20_rejected_before_metadata'=>true,'seed_rows'=>0,'step20_no_dml_or_drop'=>true,
   'final_result_private'=>$completed,'replay_private'=>$replay];
 }
}
prove($db->forbiddenStateUpdates===0,'STATE_DML_WAS_EXECUTED');
$result+=['assertions'=>$assertions,'authorized_drop_names'=>$db->dropNames,
 'executed_drop_count'=>count($db->dropNames),'forbidden_state_updates'=>0,
 'seed_payloads_executed'=>false,'manual_ledger_entries'=>false];
echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_TRANSITIONS_SNAPSHOT') == 'YES',
                     'explicit isolated SIF governance transition opt-in required')
class SifGovernanceTransitionsSnapshotMySQL(unittest.TestCase):
    def test_original_snapshot_transitions_partial_creates_missing_predecessor_and_future_body(self):
        private = Path(tempfile.mkdtemp(prefix='sif-transition-snapshot-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Canonical transition proof failed; inspect the retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        path = fixture.pinned_sources(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        selected = fixture.selected_rows(path)
        canonical = sorted((REPO / 'sif/database/migrations').glob('*.sql'))
        runtime = [REPO / 'sif/src/Database' / name for name in (
            'MigrationRunner.php', 'StructureMigrationPlan.php', 'Uc010MigrationSafetyGuard.php',
            'DirectTriggerMetadataVisibility.php', 'StructureAdditivePrefixGuard.php',
            'Uc010GovernancePrefixRecoveryGuard.php', 'UsocValidationSerializationSchemaInspector.php',
            'HistoricalInvoiceIdentityMigrationRecoveryGuard.php')]
        runtime += [REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                    REPO / 'sif/src/autoload.php', REPO / 'sif/scripts/apply-structure-migration-prefix.php']
        plan_source = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'
        pins = {str(p): source.sha256(p) for p in
                (path, Path(__file__), Path(fixture.__file__), plan_source, *runtime, *canonical)}
        expected_uuid = os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID']
        self.assertRegex(expected_uuid, r'^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$')
        env = {k: v for k, v in os.environ.items() if k not in
               ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        docker = ['docker', '--host=unix:///var/run/docker.sock']
        info = json.loads(subprocess.run(docker + ['inspect', os.environ['PRISMA_MYSQL_LAB_CONTAINER']],
                                        env=env, capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        self.addCleanup(admin.close)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE()')
            self.assertEqual(cur.fetchone(), (expected_uuid, '8.0.40', None))
        statements = dump_schema.extract(path)
        self.assertEqual(len(statements), 307)
        results = {}
        for mode in MODES:
            schema = 'migration_lab_tr_' + uuid.uuid4().hex
            with admin.cursor() as cur:
                cur.execute('CREATE DATABASE ' + ddl.ident(schema) +
                            ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            db = pymysql.connect(unix_socket=socket, user='root', database=schema,
                                 autocommit=True, charset='utf8mb4',
                                 cursorclass=pymysql.cursors.DictCursor)
            self.addCleanup(db.close)
            with db.cursor() as cur:
                cur.execute("SET SESSION time_zone='+00:00'")
                cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
                for sql in statements:
                    cur.execute(sql)
                cur.execute('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
                self.assertEqual(cur.fetchone()['n'], 95)
                for table, rows in selected.items():
                    for row in rows:
                        columns = list(row)
                        cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' +
                                    ','.join(batches.safe_identifier(c) for c in columns) + ') VALUES (' +
                                    ','.join(['%s'] * len(columns)) + ')',
                                    tuple(batches.decode_sql(row[c]) for c in columns))
                cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
                original_ledger = cur.fetchall()
                self.assertEqual(len(original_ledger), 58)
            original_singleton = ordered_readback(db, 'sif_version_state', ['ID'])
            folder = private / mode
            folder.mkdir(mode=0o700)
            plan = folder / 'reviewed-plan.json'
            script = folder / 'exercise.php'
            params = folder / 'input.json'
            private_io.write(plan, plan_source.read_text())
            private_io.write(script, PHP)
            private_io.write(params, json.dumps({'repo': str(REPO), 'schema': schema,
                                                'socket': socket, 'uuid': expected_uuid,
                                                'plan': str(plan), 'mode': mode}))
            command = docker + ['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                        '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                        '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT),
                        'verifactu-php:8.4', 'php', str(script), str(params)]
            native = subprocess.run(command, env=env, capture_output=True, text=True)
            private_io.write(folder / 'native-result.log', native.stdout + native.stderr)
            self.assertEqual(native.returncode, 0, 'Canonical native transition case failed; inspect private log')
            result = json.loads(native.stdout)
            self.assertEqual(result['forbidden_state_updates'], 0)
            self.assertFalse(result['seed_payloads_executed'])
            self.assertFalse(result['manual_ledger_entries'])
            if mode == 'resume_creates15_16':
                cli = REPO / 'sif/scripts/apply-structure-migration-prefix.php'
                cli_review = folder / 'cli-review20.json'
                cli_result = folder / 'cli-result20.json'
                settings = ['SIF_ENV=test', 'SIF_DB_DSN=mysql:unix_socket=' + socket +
                            ';dbname=' + schema + ';charset=utf8mb4',
                            'SIF_DB_USER=root', 'SIF_DB_PASSWORD=']
                common = ['--reviewed-plan=' + str(plan), '--expected-plan-sha256=' + source.sha256(plan),
                          '--expected-schema=' + schema, '--expected-server-uuid=' + expected_uuid, '--limit=20']

                def cli_run(arguments, label):
                    flags = [word for setting in settings for word in ('-e', setting)]
                    cmd = command[:command.index('verifactu-php:8.4')] + flags + [
                        'verifactu-php:8.4', 'php', str(cli), *arguments]
                    cli_process = subprocess.run(cmd, env=env, capture_output=True, text=True)
                    private_io.write(folder / (label + '.log'), cli_process.stdout + cli_process.stderr)
                    return cli_process

                planned = cli_run(['--plan', *common, '--out-private=' + str(cli_review)], 'cli-plan20')
                self.assertEqual(planned.returncode, 1, 'Native CLI20 plan failed; inspect private log')
                applied = cli_run(['--execute', *common, '--reviewed-prefix=' + str(cli_review),
                                   '--expected-prefix-sha256=' + source.sha256(cli_review),
                                   '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',
                                   '--writers-quiesced', '--out-private=' + str(cli_result)], 'cli-replay20')
                self.assertEqual(applied.returncode, 0, 'Native CLI20 replay failed; inspect private log')
                cli_receipt = json.loads(cli_result.read_text())
                self.assertEqual(cli_receipt['newly_registered'], 0)
                self.assertFalse(cli_receipt['seeds_executed'])
                self.assertEqual(cli_review.stat().st_mode & 0o777, 0o600)
                self.assertEqual(cli_result.stat().st_mode & 0o777, 0o600)
                unsupported = cli_run(['--plan', *[arg for arg in common if not arg.startswith('--limit=')],
                                       '--limit=21'], 'cli-unsupported21')
                self.assertEqual(unsupported.returncode, 2)
                self.assertEqual(json.loads(unsupported.stderr)['error_code'], 'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED')
                safe_settings = settings[:]
                settings[1] = 'SIF_DB_DSN=mysql:unix_socket=' + str(folder / 'must-not-connect.sock') + ';dbname=sif_dev'
                rejected = cli_run(['--plan', *[arg for arg in common if not arg.startswith('--expected-schema=')],
                                    '--expected-schema=sif_dev'], 'cli-protected20-before-connect')
                settings[:] = safe_settings
                self.assertEqual(rejected.returncode, 2)
                self.assertEqual(json.loads(rejected.stderr)['error_code'],
                                 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB')
                result['native_cli20_plan_and_replay_passed'] = True
                result['native_cli21_rejected'] = True
                result['native_cli_protected20_rejected_before_connection'] = True
            with db.cursor() as cur:
                cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
                ledger = cur.fetchall()
                original_names = {row['MIGRATION_FILE'] for row in original_ledger}
                self.assertEqual([row for row in ledger if row['MIGRATION_FILE'] in original_names], original_ledger)
                self.assertEqual(len(ledger), result['ledger_rows'])
                for table in fixture.GOVERNANCE:
                    cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                    self.assertEqual(cur.fetchone()['n'], 1 if table == 'sif_version_state' else 0)
            self.assertEqual(ordered_readback(db, 'sif_version_state', ['ID']), original_singleton)
            if mode == 'resume_creates15_16':
                self.assertEqual(result['canonical_new_records'], 20)
                self.assertEqual(result['replay_new_records'], 0)
                self.assertEqual(result['executed_drop_count'], 6)
            elif mode == 'drop_create_gap15':
                self.assertTrue(result['missing_predecessor_review_blocked'])
                self.assertTrue(result['missing_predecessor_left_absent'])
                self.assertEqual(result['executed_drop_count'], 1)
            else:
                self.assertTrue(result['future_body_left_for_review'])
                self.assertEqual(result['new_ledger_records'], 0)
            results[mode] = result
            print(json.dumps({'transition_snapshot_case': mode, 'ledger_rows': result['ledger_rows']}), flush=True)
        self.assertTrue(all(source.sha256(Path(name)) == digest for name, digest in pins.items()))
        evidence = {
            'format': 'PRISMA_SIF_GOVERNANCE_TRANSITIONS_SNAPSHOT_LAB_V1', 'status': 'PASS',
            'source_sha256': source.sha256(path), 'isolated_labs': len(MODES),
            'restored_tables_per_lab': 95, 'restored_create_alter_per_lab': 307,
            'faithful_original_ledger_rows_per_lab': 58, 'healthy_final_ledger_rows': 78,
            'canonical_new_records_healthy': 20, 'replay_new_records_healthy': 0,
            'partial_create15_and16_same_binding_resumed': True,
            'native_cli20_plan_replay_and_limit21_rejection_passed': True,
            'missing_registered_predecessor_preserved_and_reviewed': True,
            'future_unregistered_body_preserved_and_reviewed': True,
            'all_original_ledger_and_singleton_cells_preserved': True,
            'full146_canonical_inventory_retained': len(canonical) == 146,
            'healthy_authorized_drop_executions': 6, 'healthy_distinct_drop_names': 5,
            'drop_gap_fault_authorized_drop_executions': 1,
            'seed_payloads_executed': False, 'state_or_invoice_data_updated': False,
            'manual_ledger_repair_or_fabricated_entries': False,
            'unsupported_limit21_and_protected_target20_blocked_before_metadata': True,
            'source_runtime_test_pins_revalidated': True, 'private_pins_sha256': pins,
            'private_native_results': results, 'network': 'none',
            'only_new_migration_lab_schemas': True, 'full_sif_data_restore': False,
            'original_snapshot_triggers_restored': False, 'hosting_certified': False,
            'application_allowed': False,
        }
        output = os.environ.get('PRISMA_TEST_SIF_TRANSITIONS_SNAPSHOT_EVIDENCE')
        if output:
            private_io.write(Path(output), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
