#!/usr/bin/env python3
"""Opt-in prefix20 increment of one exactly accredited populated identity lab.

This does not restore or import data. It requires the private PASS receipt of
the prefix14 historical trial, proves that its existing isolated lab still
matches, and invokes the SAME canonical runner for six further files/replay.
All row fingerprints and full PHP results remain outside Git. A consumed
72-row baseline is deliberately rejected: repeat qualification needs a newly
accredited prefix14 lab, never ledger repair or a claimed fresh migration.
"""
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import traceback
import unittest

import additive_schema_runner as ddl
import generate_private_commercial_delta as source
import private_io
import test_sif_populated_identity_preflight_mysql as historical
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
PRIOR_RECEIPT_SHA256 = '190bb3e35bebfb41f03b648b614f0a49c54a72db94ee486b72b0274de1f247f0'
PRIOR_COMMIT = 'c6bb602010df7fcd1dce0c80f47384bff5a61489'
PRIOR_TEST_SHA256 = '9daca1eedda7be5bae8f71bf43039dc9b4daae59501db1ba8d999e757b75b887'
LAB_UUID = '2accb149-d376-11f1-9765-f4b29dfe21a8'
LAB_CONTAINER = 'migration-lab-sql-error-8040'
REQUIRED = ('PRISMA_TEST_FOUR_DB_SOURCES', 'PRISMA_MIGRATION_DB_SOCKET',
            'PRISMA_MYSQL_LAB_CONTAINER', 'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID',
            'PRISMA_TEST_SIF_PRIOR_IDENTITY_RECEIPT')
PHP = r'''<?php
declare(strict_types=1);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1)
 throw new RuntimeException('ISOLATED_LAB_SCHEMA_REQUIRED');
final class AuditedTransitionPdo extends PDO {
 public array $drops=[];
 public int $rowDml=0;
 public function exec(string $sql): int|false {
  $names=['trg_sif_version_validate_insert','trg_sif_version_validate_update',
   'trg_sif_declaration_validate_insert','trg_sif_version_activation_validate_insert',
   'trg_sif_version_state_validate_pointer'];
  preg_match_all('/(?:^|\n)DROP TRIGGER(?: IF EXISTS)? ([a-z0-9_]+);/',$sql,$matches);
  $dropWords=preg_match_all('/\bDROP\b/i',$sql);
  if($dropWords!==count($matches[1]) || preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i',$sql)===1)
   throw new RuntimeException('DROP_OUTSIDE_CLOSED_LAB_TRANSITIONS');
  foreach($matches[1] as $name) {
   if(!in_array($name,$names,true))throw new RuntimeException('UNAUTHORIZED_TRIGGER_DROP');
   $this->drops[$name]=($this->drops[$name]??0)+1;
  }
  if(preg_match('/(?:^|\n)\s*(?:INSERT INTO|UPDATE [a-z_][a-z0-9_]*|DELETE FROM|REPLACE INTO)\b/i',$sql)===1) {
   $this->rowDml++;throw new RuntimeException('NO_ROW_DML_EXPECTED_IN_THIS_INCREMENT');
  }
  return parent::exec($sql);
 }
}
$db=new AuditedTransitionPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
 'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET NAMES utf8mb4');$db->exec("SET SESSION time_zone='+00:00'");
if($db->query('SELECT @@server_uuid')->fetchColumn()!==$input['uuid'])
 throw new RuntimeException('WRONG_ISOLATED_SERVER');
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
$args=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid'],20];
$review=$runner->planStructurePrefix(...$args);
if($review['remaining_selected_count']!==6)throw new RuntimeException('EXACT_PREFIX14_BASELINE_REQUIRED');
$first=$runner->migrateStructurePrefix(...array_merge($args,[$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
$dropsBeforeReplay=$db->drops;
$replay=$runner->migrateStructurePrefix(...array_merge($args,[$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
if($db->drops!==$dropsBeforeReplay)throw new RuntimeException('REPLAY_REPEATED_TRIGGER_DROP');
if($first['newly_registered']!==6||$replay['newly_registered']!==0||$db->rowDml!==0)
 throw new RuntimeException('INCREMENT_OR_REPLAY_DIFFERS');
$expected=['trg_sif_version_validate_insert'=>2,'trg_sif_version_validate_update'=>1,
 'trg_sif_declaration_validate_insert'=>1,'trg_sif_version_activation_validate_insert'=>1,
 'trg_sif_version_state_validate_pointer'=>1];
ksort($expected);$actual=$db->drops;ksort($actual);
if($actual!==$expected)throw new RuntimeException('UNEXPECTED_TRIGGER_REPLACEMENT_COUNTS');
echo json_encode(['first'=>$first,'replay'=>$replay,'drop_counts'=>$actual,
 'row_dml_statements'=>0,'same_canonical_runner'=>true,'new_review_binding_used'=>true],JSON_THROW_ON_ERROR),PHP_EOL;
'''


def accredited_private_input(receipt_path):
    """One immutable receipt and its matching retained fixture, never r2."""
    path = Path(receipt_path)
    if path.is_symlink() or not path.is_file():
        raise RuntimeError('EXACT_PRIOR_PRIVATE_RECEIPT_REQUIRED')
    path = private_io.outside(path)
    if source.sha256(path) != PRIOR_RECEIPT_SHA256:
        raise RuntimeError('PRIOR_IDENTITY_RECEIPT_SHA_DIFFERS')
    evidence = json.loads(path.read_text())
    if evidence['test_status'] != 'PASS' or evidence['final_ledger_rows'] != 72 or \
            not evidence['all_original_source_ledger_governance_cells_preserved'] or \
            evidence['technical_identity_claim_rows_created'] != 63977:
        raise RuntimeError('ACCREDITED_PREFIX14_BASELINE_REQUIRED')
    matches = [item.parent for item in PRIVATE_ROOT.glob('sif-populated-identity-*/evidence.json')
               if not item.is_symlink() and source.sha256(item) == PRIOR_RECEIPT_SHA256]
    if len(matches) != 1:
        raise RuntimeError('ONE_MATCHING_RETAINED_POPULATED_FIXTURE_REQUIRED')
    params = private_io.outside(matches[0] / 'canonical-input.json')
    if params.is_symlink() or not params.is_file():
        raise RuntimeError('RETAINED_CANONICAL_INPUT_REQUIRED')
    values = json.loads(params.read_text())
    if values['repo'] != str(REPO) or values['uuid'] != LAB_UUID or \
            not re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', values['schema']):
        raise RuntimeError('RETAINED_INPUT_IS_NOT_THE_ACCREDITED_LAB')
    plan = private_io.outside(Path(values['plan']))
    original_plan = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'
    if plan.is_symlink() or not plan.is_file() or plan.read_bytes() != original_plan.read_bytes():
        raise RuntimeError('RETAINED_ORIGINAL_PLAN_DIFFERS')
    # Establish the exact published test provenance, even after root updates
    # today's old-prefix boundary assertions from15 to21.
    published = subprocess.check_output(['git', 'show', PRIOR_COMMIT + ':' +
        str(Path(historical.__file__).relative_to(REPO))], cwd=REPO)
    import hashlib
    if hashlib.sha256(published).hexdigest() != PRIOR_TEST_SHA256:
        raise RuntimeError('PUBLISHED_PRIOR_TEST_PROVENANCE_DIFFERS')
    return path, evidence, params, values


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_POPULATED_GOVERNANCE_INCREMENT') == 'YES',
                     'explicit accredited existing populated SIF lab increment opt-in required')
class SifPopulatedGovernanceIncrementMySQL(unittest.TestCase):
    def test_existing_populated_prefix14_increment_preserves_every_original_cell(self):
        private = Path(tempfile.mkdtemp(prefix='sif-populated-governance-increment-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Populated governance increment failed; inspect retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        receipt_path, prior, input_path, prior_input = accredited_private_input(
            os.environ['PRISMA_TEST_SIF_PRIOR_IDENTITY_RECEIPT'])
        self.assertEqual(os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID'], LAB_UUID)
        self.assertEqual(os.environ['PRISMA_MYSQL_LAB_CONTAINER'], LAB_CONTAINER)
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        self.assertEqual(socket, prior_input['socket'])
        original = historical.pinned_source(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        self.assertEqual(source.sha256(original), historical.SOURCE_SHA256)
        canonical = sorted((REPO / 'sif/database/migrations').glob('*.sql'))
        self.assertEqual(len(canonical), 146)
        plan_path = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'
        plan = json.loads(plan_path.read_text())
        first14 = [row['migration_file'] for row in plan['files'][:14]]
        next6 = [row['migration_file'] for row in plan['files'][14:20]]
        pending = {row['migration_file'] for row in plan['files']}
        canonical_hashes = {path.name: source.sha256(path) for path in canonical}
        expected72 = set(canonical_hashes).difference(pending).union(first14)
        self.assertEqual(len(expected72), 72)
        pinned = [Path(__file__), original, receipt_path, input_path, plan_path,
                  HERE / 'source_snapshots_2026_10_29.json', Path(historical.__file__),
                  HERE / 'test_private_four_db_support.py', HERE / 'generate_private_commercial_delta.py',
                  HERE / 'private_io.py', HERE / 'nonfiscal_batch_runner.py',
                  REPO / 'sif/src/autoload.php', REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                  REPO / 'sif/scripts/apply-structure-migration-prefix.php',
                  *sorted((REPO / 'sif/src/Database').glob('*.php')), *canonical]
        pins = {str(path): source.sha256(path) for path in pinned}
        env = {key: value for key, value in os.environ.items() if key not in
               ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        docker = ['docker', '--host=unix:///var/run/docker.sock']
        info = json.loads(subprocess.run(docker + ['inspect', LAB_CONTAINER], env=env,
                                        capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        # Verify the local server before selecting the retained lab schema.
        admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        self.addCleanup(admin.close)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE()')
            self.assertEqual(cur.fetchone(), (LAB_UUID, '8.0.40', None))
        schema = prior_input['schema']
        self.assertRegex(schema, r'^migration_lab_[A-Za-z0-9_]{1,50}$')
        db = pymysql.connect(unix_socket=socket, user='root', database=schema, autocommit=True,
                             charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(db.close)
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            ledger = cur.fetchall()
        self.assertEqual({row['MIGRATION_FILE'] for row in ledger}, expected72,
                         'Exact72-row accredited baseline required; consumed labs are not repaired')
        self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in ledger))
        original_columns = source.dump_column_types(original)
        primary = {table: ['ID'] for table in (*historical.TABLES, *historical.GOVERNANCE)}
        primary['sif_schema_migration'] = ['MIGRATION_FILE']
        projections = {table: list(original_columns[table]) for table in primary}
        before = {table: ordered_readback(db, table, key, columns=projections[table])
                  for table, key in primary.items() if table != 'sif_schema_migration'}
        prior_after = prior['private_preservation_fingerprints_after']
        self.assertTrue(all(before[table] == prior_after[table] for table in before),
                        'Accredited original cells changed before this increment')
        original_ledger = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'],
                                         [(name,) for name in first14], columns=projections['sif_schema_migration'])
        self.assertEqual(original_ledger, prior['private_original_ledger_preservation_after'])
        ledger72_before = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'])
        claims_before = ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID'])
        self.assertEqual(claims_before['rows'], 63977)

        def counters():
            with db.cursor() as cur:
                cur.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                            'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
                return {row['TABLE_NAME']: row['AUTO_INCREMENT'] for row in cur.fetchall()}

        counters_before = counters()
        private_io.write(private / 'before-private.json', json.dumps({
            'original_cells': before, 'all72_ledger_cells': ledger72_before, 'claims': claims_before,
            'counters': counters_before, 'pins': pins, 'schema': schema}, indent=2) + '\n')
        params = private / 'input.json'
        private_io.write(params, json.dumps({'repo': str(REPO), 'socket': socket, 'schema': schema,
                                            'uuid': LAB_UUID, 'plan': str(plan_path)}))
        mounts = ['--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                  '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT)]

        def php(script, label):
            file = private / (label + '.php')
            private_io.write(file, script)
            command = docker + ['run', '--rm', '--network=none', '--user',
                str(os.getuid()) + ':' + str(os.getgid()), *mounts,
                'verifactu-php:8.4', 'php', str(file), str(params)]
            result = subprocess.run(command, env=env, capture_output=True, text=True)
            private_io.write(private / (label + '-private.log'), result.stdout + result.stderr)
            self.assertEqual(result.returncode, 0, 'Native canonical increment failed; see private lab log')
            return json.loads(result.stdout)

        before_identity = php(historical.PHP, 'before-select-only')
        self.assertEqual(before_identity['preflight']['schema_state'], 'APPLIED')
        self.assertEqual(before_identity['preflight']['blocking_count'], 0)
        self.assertEqual(before_identity['sql_write_attempts'], 0)
        self.assertTrue(before_identity['guard_returned_noop'])
        native = php(PHP, 'canonical-prefix20-increment')
        self.assertEqual(native['first']['newly_registered'], 6)
        self.assertEqual(native['replay']['newly_registered'], 0)
        after_identity = php(historical.PHP, 'after-select-only')
        self.assertEqual(after_identity['preflight']['schema_state'], 'APPLIED')
        self.assertEqual(after_identity['preflight']['blocking_count'], 0)
        self.assertEqual(after_identity['sql_write_attempts'], 0)
        self.assertTrue(after_identity['guard_returned_noop'])
        after = {table: ordered_readback(db, table, key, columns=projections[table])
                 for table, key in primary.items() if table != 'sif_schema_migration'}
        self.assertEqual(after, before, 'Original cells changed during governance transitions')
        self.assertEqual(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'],
                                         [(name,) for name in next6]), ledger72_before)
        self.assertEqual(ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']), claims_before)
        counters_after = counters()
        self.assertTrue(all(counters_after.get(table) == value for table, value in counters_before.items()))
        with db.cursor() as cur:
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            final_ledger = cur.fetchall()
            self.assertEqual(len(final_ledger), 78)
            self.assertEqual({row['MIGRATION_FILE'] for row in final_ledger}, expected72.union(next6))
            self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in final_ledger))
            cur.execute('SELECT COUNT(*) AS n FROM sif_seed_migration')
            self.assertEqual(cur.fetchone()['n'], 0)
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
        self.assertTrue(all(source.sha256(Path(path)) == digest for path, digest in pins.items()),
                        'Source/runtime/provenance pins changed during qualification')
        evidence = {
            'format': 'PRISMA_SIF_POPULATED_GOVERNANCE_INCREMENT_LAB_V1', 'status': 'PASS',
            'prior_accredited_receipt_sha256': PRIOR_RECEIPT_SHA256,
            'prior_published_commit': PRIOR_COMMIT, 'source_sha256': historical.SOURCE_SHA256,
            'existing_original_rows_preserved': 205344, 'existing_technical_claims_preserved': 63977,
            'original_tables_with_history': dict(historical.EXPECTED_ROWS),
            'canonical_ledger_before': 72, 'canonical_ledger_after': 78,
            'new_canonical_records': 6, 'replay_new_records': 0,
            'all72_preexisting_ledger_cells_and_timestamps_preserved': True,
            'all_original_loaded_cells_and_singleton_preserved': True,
            'restored_lab_auto_increment_counters_preserved': True,
            'source_runtime_and_private_provenance_pins_revalidated': True,
            'fresh_current_review_binding_used': True, 'same_canonical_runner': True,
            'seed_table_created_empty_without_seeds': True,
            'authorized_trigger_drop_counts': native['drop_counts'],
            'replay_trigger_drops': 0, 'row_dml_statements_outside_canonical_ledger': 0,
            'read_only_identity_preflight_write_attempts': 0,
            'identity_blocking_groups_before': before_identity['preflight']['blocking_group_counts'],
            'identity_blocking_groups_after': after_identity['preflight']['blocking_group_counts'],
            'foreign_key_and_unique_checks_kept_on': True,
            'known_existing_accredited_lab_only': True, 'network': 'none',
            'full_sif_data_or_original_triggers_restored': False,
            'owner_cli_or_invoice_writer_invoked': False, 'manual_ledger_changes': False,
            'drop_check_table_truncate_or_grants_executed': False,
            'protected_dev_or_production_sql_executed': False, 'application_allowed': False,
            'private_before_fingerprints': before, 'private_after_fingerprints': after,
            'private_claims_fingerprint': claims_before, 'private_ledger72_fingerprint': ledger72_before,
            'private_canonical_result': native, 'private_input_runtime_pins': pins,
        }
        private_io.write(private / 'evidence.json', json.dumps(evidence, indent=2) + '\n')
        out = os.getenv('PRISMA_TEST_SIF_POPULATED_GOVERNANCE_INCREMENT_EVIDENCE')
        if out:
            private_io.write(Path(out), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
