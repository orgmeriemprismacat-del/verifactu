#!/usr/bin/env python3
"""Opt-in bounded additive-prefix recovery against the pinned SIF schema/selected rows.

This restores all 95 table definitions, the exact original migration ledger
and initial governance rows into one NEW network-none migration_lab_* schema.
It does not restore invoices/documents or certify the complete SIF dataset.
"""
import collections
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import unittest
import uuid

import additive_schema_runner as ddl
import dump_schema
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batches
import private_io
import sif_snapshot
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
GOVERNANCE = ('usoc_lifecycle_execution', 'sif_version', 'sif_version_activation',
              'sif_version_state', 'sif_declaration')
SELECTED = frozenset((*GOVERNANCE, 'sif_schema_migration'))
REQUIRED = ('PRISMA_TEST_FOUR_DB_SOURCES', 'PRISMA_MIGRATION_DB_SOCKET',
            'PRISMA_MYSQL_LAB_CONTAINER', 'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID')
PHP = r'''<?php
declare(strict_types=1);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1)throw new RuntimeException('Lab schema required');
final class InterruptedFirstDdlPdo extends PDO {
 public bool $interrupted=false;
 public function exec(string $sql): int|false {
  $result=parent::exec($sql);
  if(!$this->interrupted && str_starts_with($sql,'ALTER TABLE usoc_lifecycle_execution')){
   $this->interrupted=true;throw new RuntimeException('SIMULATED_INTERRUPTION_AFTER_COMMITTED_DDL');
  }
  return $result;
 }
}
$db=new InterruptedFirstDdlPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4','root','',[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET NAMES utf8mb4');
$db->exec("SET SESSION time_zone='+00:00'");
if($db->query('SELECT @@server_uuid')->fetchColumn()!==$input['uuid'])throw new RuntimeException('Wrong isolated server');
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
if(count($runner->files())!==146)throw new RuntimeException('Full canonical inventory required');
$arguments=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid'],14];
$reviewed=$runner->planStructurePrefix(...$arguments);
$interruptionObserved=false;
try{$runner->migrateStructurePrefix(...array_merge($arguments,[$reviewed,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));}
catch(RuntimeException $e){if($e->getMessage()!=='SIMULATED_INTERRUPTION_AFTER_COMMITTED_DDL')throw $e;$interruptionObserved=true;}
if(!$interruptionObserved)throw new RuntimeException('Expected DDL interruption');
if((int)$db->query("SELECT COUNT(*) FROM sif_schema_migration WHERE MIGRATION_FILE='2026_10_02_000033_allow_usoc_course_change_execution.sql'")->fetchColumn()!==0)throw new RuntimeException('Interrupted file was recorded');
if((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usoc_lifecycle_execution' AND CONSTRAINT_NAME='chk_usoc_lifecycle_operation'")->fetchColumn()!==1)throw new RuntimeException('First DDL did not survive interruption');
$first=$runner->migrateStructurePrefix(...array_merge($arguments,[$reviewed,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
$replay=$runner->migrateStructurePrefix(...array_merge($arguments,[$reviewed,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
$unsupported=false;
try{$runner->planStructurePrefix($db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid'],27);}
catch(Throwable $error){$unsupported=true;}
if(!$unsupported)throw new RuntimeException('Unsupported prefix was not blocked');
echo json_encode(['first'=>$first,'replay'=>$replay,'unsupported_prefix_blocked'=>$unsupported,
 'ddl_interruption_before_ledger_exercised'=>$interruptionObserved,
 'full_canonical_file_count'=>count($runner->files())],JSON_THROW_ON_ERROR),PHP_EOL;
'''


def pinned_sources(folder):
    pins = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
    record = pins['sif_dev']
    candidates = [folder / item['filename'] for item in (record, *record.get('accepted_alternatives', []))]
    found = [path for path in candidates if path.is_file() and not path.is_symlink()
             and sif_snapshot.matches_snapshot(path, record)]
    if len(found) != 1 or found[0].suffix != '.sql':
        raise RuntimeError('ONE_PINNED_PRIVATE_PLAIN_SIF_SNAPSHOT_REQUIRED')
    private_io.outside(found[0])
    return found[0]


def selected_rows(path):
    rows = collections.defaultdict(list)
    for table, record in source.dump_rows(path, SELECTED):
        rows[table].append(record)
    if len(rows['sif_schema_migration']) != 58:
        raise RuntimeError('ORIGINAL_58_LEDGER_ROWS_REQUIRED')
    if any(rows[name] for name in GOVERNANCE if name != 'sif_version_state'):
        raise RuntimeError('EMPTY_GOVERNANCE_SOURCE_REQUIRED')
    singleton = rows['sif_version_state']
    if len(singleton) != 1 or singleton[0].get('ID') != '1' or \
            singleton[0].get('ACTIVE_UUID_VERSION') != 'NULL' or singleton[0].get('LOCK_VERSION') != '0':
        raise RuntimeError('EXACT_INITIAL_SINGLETON_SOURCE_REQUIRED')
    return rows


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_FIRST_BLOCK_SNAPSHOT') == 'YES',
                     'explicit isolated SIF snapshot first-block opt-in required')
class SifFirstBlockSnapshotMySQL(unittest.TestCase):
    def test_original_schema_ledger_and_initial_governance_recover_through_full_runner(self):
        import pymysql
        expected_uuid = os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID']
        self.assertRegex(expected_uuid, r'^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$')
        folder = Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES'])
        path = pinned_sources(folder)
        original_sha = source.sha256(path)
        selected = selected_rows(path)
        canonical = REPO / 'sif/database/migrations'
        files = sorted(canonical.glob('*.sql'))
        self.assertEqual(len(files), 146)
        names = []
        for row in selected['sif_schema_migration']:
            name = batches.decode_sql(row['MIGRATION_FILE'])
            self.assertIsInstance(name, str)
            self.assertNotIn(name, names)
            self.assertIn(canonical / name, files)
            self.assertEqual(batches.decode_sql(row['SHA256']), source.sha256(canonical / name))
            names.append(name)
        pinned = [path, Path(__file__), HERE / 'dump_schema.py', HERE / 'generate_private_commercial_delta.py',
                  HERE / 'nonfiscal_batch_runner.py', REPO / 'sif/src/Database/MigrationRunner.php',
                  REPO / 'sif/src/Database/Uc010MigrationSafetyGuard.php',
                  REPO / 'sif/src/Database/StructureMigrationPlan.php',
                  REPO / 'sif/src/Database/DirectTriggerMetadataVisibility.php',
                  REPO / 'sif/src/Database/StructureAdditivePrefixGuard.php',
                  REPO / 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
                  REPO / 'sif/src/Database/UsocValidationSerializationSchemaInspector.php',
                  REPO / 'sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
                  REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                  REPO / 'sif/scripts/apply-structure-migration-prefix.php', *files]
        inventory = {str(p): source.sha256(p) for p in pinned}
        env = {k: v for k, v in os.environ.items() if k not in
               ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        docker = ['docker', '--host=unix:///var/run/docker.sock']
        container = os.environ['PRISMA_MYSQL_LAB_CONTAINER']
        info = json.loads(subprocess.run(docker + ['inspect', container], env=env,
                                        capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        self.addCleanup(admin.close)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE()')
            actual = cur.fetchone()
            self.assertEqual(actual[0], expected_uuid)
            self.assertEqual(actual[1], '8.0.40')
            self.assertIsNone(actual[2])
        schema = 'migration_lab_sif_snapshot_' + uuid.uuid4().hex
        with admin.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
        db = pymysql.connect(unix_socket=socket, user='root', database=schema, autocommit=True,
                             charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(db.close)
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            statements = dump_schema.extract(path)
            self.assertEqual(len(statements), 307)
            for sql in statements:
                cur.execute(sql)
            cur.execute('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
            self.assertEqual(cur.fetchone()['n'], 95)
            for table, records in selected.items():
                for row in records:
                    columns = list(row)
                    cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' +
                                ','.join(batches.safe_identifier(c) for c in columns) + ') VALUES (' +
                                ','.join(['%s'] * len(columns)) + ')',
                                tuple(batches.decode_sql(row[c]) for c in columns))
            cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            before_ledger = cur.fetchall()
            self.assertEqual(len(before_ledger), 58)
        before = ordered_readback(db, 'sif_version_state', ['ID'])
        tmp = Path(tempfile.mkdtemp(prefix='sif-first-block-snapshot-', dir='/workspace/work/migration-1410'))
        tmp.chmod(0o700)
        plan = tmp / 'reviewed-plan.json'
        plan.write_bytes((REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json').read_bytes())
        script = tmp / 'exercise.php'
        script.write_text(PHP)
        params = tmp / 'input.json'
        params.write_text(json.dumps({'repo': str(REPO), 'schema': schema, 'socket': socket,
                                      'uuid': expected_uuid, 'plan': str(plan)}))
        for item in (plan, script, params):
            item.chmod(0o600)
        command = docker + ['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                    '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                    '--mount', 'type=bind,src=/workspace/work/migration-1410,dst=/workspace/work/migration-1410',
                    'verifactu-php:8.4', 'php', str(script), str(params)]
        result = subprocess.run(command, env=env, capture_output=True, text=True)
        private_io.write(tmp / 'php-result.log', result.stdout + result.stderr)
        self.assertEqual(result.returncode, 0, 'Native canonical recovery failed; inspect private retained PHP log')
        receipt = json.loads(result.stdout)
        self.assertTrue(receipt['unsupported_prefix_blocked'])
        self.assertTrue(receipt['ddl_interruption_before_ledger_exercised'])
        self.assertEqual(receipt['first']['newly_registered'], 14)
        self.assertEqual(receipt['replay']['newly_registered'], 0)
        self.assertEqual(receipt['full_canonical_file_count'], 146)
        cli = REPO / 'sif/scripts/apply-structure-migration-prefix.php'
        cli_review = tmp / 'cli-review.json'
        cli_result = tmp / 'cli-replay.json'
        environment = ['SIF_ENV=test', 'SIF_DB_DSN=mysql:unix_socket=' + socket + ';dbname=' + schema + ';charset=utf8mb4',
                       'SIF_DB_USER=root', 'SIF_DB_PASSWORD=']
        common = ['--reviewed-plan=' + str(plan), '--expected-plan-sha256=' + source.sha256(plan),
                  '--expected-schema=' + schema, '--expected-server-uuid=' + expected_uuid, '--limit=14']
        def cli_run(arguments, name):
            flags = [word for setting in environment for word in ('-e', setting)]
            cmd = command[:command.index('verifactu-php:8.4')] + flags + ['verifactu-php:8.4', 'php', str(cli), *arguments]
            result = subprocess.run(cmd, env=env, capture_output=True, text=True)
            private_io.write(tmp / name, result.stdout + result.stderr)
            return result
        planned = cli_run(['--plan', *common, '--out-private=' + str(cli_review)], 'cli-plan.log')
        self.assertEqual(planned.returncode, 1, 'Canonical CLI plan failed; inspect private retained log')
        applied = cli_run(['--execute', *common, '--reviewed-prefix=' + str(cli_review),
                          '--expected-prefix-sha256=' + source.sha256(cli_review),
                          '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX', '--writers-quiesced',
                          '--out-private=' + str(cli_result)], 'cli-execute.log')
        self.assertEqual(applied.returncode, 0, 'Canonical CLI replay failed; inspect private retained log')
        cli_receipt = json.loads(cli_result.read_text())
        self.assertEqual(cli_receipt['newly_registered'], 0)
        self.assertFalse(cli_receipt['seeds_executed'])
        self.assertEqual(cli_review.stat().st_mode & 0o777, 0o600)
        self.assertEqual(cli_result.stat().st_mode & 0o777, 0o600)
        with db.cursor() as cur:
            cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            after_ledger = cur.fetchall()
            self.assertEqual(len(after_ledger), 72)
            old_rows = [row for row in after_ledger if row['MIGRATION_FILE'] in names]
            self.assertEqual(old_rows, before_ledger)
            new_rows = [row for row in after_ledger if row['MIGRATION_FILE'] not in names]
            expected_files = json.loads(plan.read_text())['files'][:14]
            self.assertEqual([r['MIGRATION_FILE'] for r in new_rows], [r['migration_file'] for r in expected_files])
            for row, expected in zip(new_rows, expected_files):
                self.assertEqual(row['SHA256'], expected['sha256'])
            for table in GOVERNANCE:
                cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                self.assertEqual(cur.fetchone()['n'], 1 if table == 'sif_version_state' else 0)
        self.assertEqual(before, ordered_readback(db, 'sif_version_state', ['ID']))
        self.assertTrue(all(source.sha256(Path(name)) == digest for name, digest in inventory.items()))
        self.assertEqual(original_sha, source.sha256(path))
        evidence = {
            'format': 'PRISMA_SIF_FIRST_BLOCK_SNAPSHOT_LAB_V1', 'status': 'PASS',
            'source_sha256': original_sha, 'canonical_inventory_files': 146,
            'restored_schema_tables': 95, 'restored_create_alter_statements': 307,
            'original_ledger_rows_restored_faithfully': 58, 'all_original_ledger_rows_preserved': True,
            'new_records_written_only_by_canonical_runner': 14, 'ledger_after_replay': 72,
            'initial_singleton_all_fields_preserved': True, 'governance_versions_and_activation_rows': 0,
            'ddl_survived_interruption_without_ledger_record_and_resume_completed': True,
            'native_canonical_cli_plan_and_replay_passed': True, 'cli_replay_new_records': 0,
            'selected_limit': 14, 'unsupported_limit_27_blocked': True,
            'private_prefix_result': receipt, 'input_and_runtime_pins_revalidated': True,
            'network': 'none', 'only_new_lab_schema': True, 'full_sif_data_restore': False,
            'historical_factura_fact_rels_rows_restored': False,
            'technical_identity_real_source_backfill_certified': False,
            'original_snapshot_triggers_restored': False, 'seed_payloads_executed': False,
            'manual_ledger_repair_or_invented_applied_entries': False,
            'protected_dev_or_production_sql_executed': False, 'drop_truncate_executed': False,
            'fiscal_or_payment_services_called': False, 'application_allowed': False,
        }
        out = os.environ.get('PRISMA_TEST_SIF_FIRST_BLOCK_SNAPSHOT_EVIDENCE')
        if out:
            private_io.write(Path(out), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
