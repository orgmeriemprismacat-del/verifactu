#!/usr/bin/env python3
"""Opt-in prefix26 increment of an accredited populated prefix20 lab.

Require the private PASS receipt of the prefix20 historical increment, prove
its retained isolated lab still matches, and restore ONLY the original audit
backup rows before invoking the SAME canonical runner for six further files.
All row fingerprints and full PHP results remain outside Git. A consumed
78-row baseline is deliberately rejected: repeat qualification needs a newly
accredited prefix20 lab, never ledger repair or a claimed fresh migration.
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

import additive_schema_runner as ddl
import generate_private_commercial_delta as source
import private_io
import nonfiscal_batch_runner as batches
import test_sif_populated_identity_preflight_mysql as historical
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
PRIOR_RECEIPT_SHA256 = '8dab4fcbda918451603f4d7e3931c838cc375432df0848be467d22eb6d8da965'
PRIOR_COMMIT = 'b78161b0fd892e07249b3b76040f0b782a1c1678'
PRIOR_GUARD_SHA256 = '070053799ff451bcd928ee26c7d402d942b67bba44c5e6a57917277d2bdb2509'
PRIOR_TEST_SHA256 = 'a6cb6067585e8f0f4d62e68a4a96ce20f23eb3990b7e02dafecaff2d44f673e2'
AUDIT_TABLE = 'sif_audit_event'
AUDIT_ROWS = 89069
LAB_UUID = '2accb149-d376-11f1-9765-f4b29dfe21a8'
LAB_CONTAINER = 'migration-lab-sql-error-8040'
REQUIRED = ('PRISMA_TEST_FOUR_DB_SOURCES', 'PRISMA_MIGRATION_DB_SOCKET',
            'PRISMA_MYSQL_LAB_CONTAINER', 'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID',
            'PRISMA_TEST_SIF_PRIOR_GOVERNANCE_RECEIPT')
PHP = r'''<?php
declare(strict_types=1);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1)
 throw new RuntimeException('ISOLATED_LAB_SCHEMA_REQUIRED');
final class AuditedAdditivePdo extends PDO {
 public int $drops=0;
 public int $rowDml=0;
 public function exec(string $sql): int|false {
  if(preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE)\b/i',$sql)===1) {
   $this->drops++;throw new RuntimeException('NO_DROP_AUTHORIZED_IN_PREFIX21_26');
  }
  if(preg_match('/(?:^|\n)\s*(?:INSERT INTO|UPDATE [a-z_][a-z0-9_]*|DELETE FROM|REPLACE INTO)\b/i',$sql)===1) {
   $this->rowDml++;throw new RuntimeException('NO_ROW_DML_EXPECTED_IN_THIS_INCREMENT');
  }
  return parent::exec($sql);
 }
}
$db=new AuditedAdditivePdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
 'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET NAMES utf8mb4');$db->exec("SET SESSION time_zone='+00:00'");
if($db->query('SELECT @@server_uuid')->fetchColumn()!==$input['uuid'])
 throw new RuntimeException('WRONG_ISOLATED_SERVER');
if(($input['mode']??'')==='restore_preflight') {
 (new \Prisma\Sif\Database\DirectTriggerMetadataVisibility())->assertForTables($db,['sif_audit_event'],true);
 if((int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
  WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='sif_audit_event'")->fetchColumn()!==0)
  throw new RuntimeException('AUDIT_RESTORE_REQUIRES_NO_TRIGGERS');
 if((int)$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_audit_event' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn()!==0)
  throw new RuntimeException('AUDIT_RESTORE_REQUIRES_NO_FK_CLOSURE');
 if((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()!==0)
  throw new RuntimeException('AUDIT_RESTORE_REQUIRES_EMPTY_KNOWN_TABLE');
 echo json_encode(['restore_preflight'=>true,'no_triggers'=>true,'no_fk'=>true,'empty'=>true,
  'row_dml_statements'=>0,'drop_statements'=>0],JSON_THROW_ON_ERROR),PHP_EOL;exit(0);
}
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
$args=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid'],26];
$review=$runner->planStructurePrefix(...$args);
if($review['remaining_selected_count']!==6)throw new RuntimeException('EXACT_PREFIX20_BASELINE_REQUIRED');
$first=$runner->migrateStructurePrefix(...array_merge($args,[$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
$replay=$runner->migrateStructurePrefix(...array_merge($args,[$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]));
if($first['newly_registered']!==6||$replay['newly_registered']!==0||$db->rowDml!==0||$db->drops!==0)
 throw new RuntimeException('INCREMENT_OR_REPLAY_DIFFERS');
echo json_encode(['first'=>$first,'replay'=>$replay,'drop_statements'=>0,
 'row_dml_statements'=>0,'same_canonical_runner'=>true,'new_review_binding_used'=>true],JSON_THROW_ON_ERROR),PHP_EOL;
'''


def accredited_private_input(receipt_path):
    """Require the exact prefix20 PASS and its retained private input."""
    path = Path(receipt_path)
    if path.is_symlink() or not path.is_file():
        raise RuntimeError('EXACT_PRIOR_PRIVATE_RECEIPT_REQUIRED')
    path = private_io.outside(path)
    if source.sha256(path) != PRIOR_RECEIPT_SHA256:
        raise RuntimeError('PRIOR_GOVERNANCE_RECEIPT_SHA_DIFFERS')
    evidence = json.loads(path.read_text())
    if evidence['status'] != 'PASS' or evidence['canonical_ledger_after'] != 78 or \
            not evidence['all_original_loaded_cells_and_singleton_preserved'] or \
            evidence['existing_technical_claims_preserved'] != 63977:
        raise RuntimeError('ACCREDITED_PREFIX20_BASELINE_REQUIRED')
    matches = [item.parent for item in PRIVATE_ROOT.glob('sif-populated-governance-increment-*/evidence.json')
               if not item.is_symlink() and source.sha256(item) == PRIOR_RECEIPT_SHA256]
    if len(matches) != 1:
        raise RuntimeError('ONE_MATCHING_RETAINED_POPULATED_FIXTURE_REQUIRED')
    params = private_io.outside(matches[0] / 'input.json')
    if params.is_symlink() or not params.is_file():
        raise RuntimeError('RETAINED_CANONICAL_INPUT_REQUIRED')
    values = json.loads(params.read_text())
    if values['uuid'] != LAB_UUID or \
            not re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', values['schema']):
        raise RuntimeError('RETAINED_INPUT_IS_NOT_THE_ACCREDITED_LAB')
    # Resolve old paths only as keys of the immutable receipt. Verify old
    # runtime bytes through the published commit, never mutable checkout files.
    prior_repo = Path(values['repo']).resolve()
    plan_rel = Path('scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json')
    plan = prior_repo / plan_rel
    original_plan = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'
    published_plan = subprocess.check_output(['git', 'show', PRIOR_COMMIT + ':' + str(plan_rel)], cwd=REPO)
    if Path(values['plan']).resolve() != plan or published_plan != original_plan.read_bytes():
        raise RuntimeError('RETAINED_ORIGINAL_PLAN_DIFFERS')
    prior_pins = evidence['private_input_runtime_pins']
    for rel, expected in ((Path('scripts/migration/4bd-2026-10-29/'
                                'test_sif_populated_governance_increment_mysql.py'), PRIOR_TEST_SHA256),
                          (Path('sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php'), PRIOR_GUARD_SHA256),
                          (plan_rel, hashlib.sha256(published_plan).hexdigest())):
        published = subprocess.check_output(['git', 'show', PRIOR_COMMIT + ':' + str(rel)], cwd=REPO)
        if hashlib.sha256(published).hexdigest() != expected or prior_pins.get(str(prior_repo / rel)) != expected:
            raise RuntimeError('ACCREDITED_PRIOR_RUNTIME_PROVENANCE_DIFFERS')
    return path, evidence, params, values


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_POPULATED_AUDIT_INCREMENT') == 'YES',
                     'explicit accredited existing populated SIF lab increment opt-in required')
class SifPopulatedAuditIncrementMySQL(unittest.TestCase):
    def test_existing_populated_prefix20_restores_audit_then_preserves_every_original_cell(self):
        private = Path(tempfile.mkdtemp(prefix='sif-populated-audit-increment-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Populated audit increment failed; inspect retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        receipt_path, prior, input_path, prior_input = accredited_private_input(
            os.environ['PRISMA_TEST_SIF_PRIOR_GOVERNANCE_RECEIPT'])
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
        first20 = [row['migration_file'] for row in plan['files'][:20]]
        next6 = [row['migration_file'] for row in plan['files'][20:26]]
        pending = {row['migration_file'] for row in plan['files']}
        canonical_hashes = {path.name: source.sha256(path) for path in canonical}
        expected78 = set(canonical_hashes).difference(pending).union(first20)
        self.assertEqual(len(expected78), 78)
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
        params = private / 'input.json'
        inputs = {'repo': str(REPO), 'socket': socket, 'schema': schema,
                  'uuid': LAB_UUID, 'plan': str(plan_path)}
        private_io.write(params, json.dumps(inputs))
        mounts = ['--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                  '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT)]

        def php(script, label, *, mode=None):
            file = private / (label + '.php')
            private_io.write(file, script)
            arguments = params
            if mode is not None:
                arguments = private / (label + '-input.json')
                private_io.write(arguments, json.dumps(dict(inputs, mode=mode)))
            command = docker + ['run', '--rm', '--network=none', '--user',
                str(os.getuid()) + ':' + str(os.getgid()), *mounts,
                'verifactu-php:8.4', 'php', str(file), str(arguments)]
            result = subprocess.run(command, env=env, capture_output=True, text=True)
            private_io.write(private / (label + '-private.log'), result.stdout + result.stderr)
            self.assertEqual(result.returncode, 0, 'Native canonical increment failed; see private lab log')
            return json.loads(result.stdout)

        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            ledger = cur.fetchall()
        self.assertEqual({row['MIGRATION_FILE'] for row in ledger}, expected78,
                         'Exact78-row accredited baseline required; consumed labs are not repaired')
        self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in ledger))
        original_columns = source.dump_column_types(original)
        primary = {table: ['ID'] for table in (*historical.TABLES, *historical.GOVERNANCE)}
        primary['sif_schema_migration'] = ['MIGRATION_FILE']
        projections = {table: list(original_columns[table]) for table in primary}
        before = {table: ordered_readback(db, table, key, columns=projections[table])
                  for table, key in primary.items() if table != 'sif_schema_migration'}
        prior_after = prior['private_after_fingerprints']
        self.assertTrue(all(before[table] == prior_after[table] for table in before),
                        'Accredited original cells changed before this increment')
        prior_new6 = [row['migration_file'] for row in plan['files'][14:20]]
        prior_ledger72 = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'],
                                        [(name,) for name in prior_new6])
        self.assertEqual(prior_ledger72, prior['private_ledger72_fingerprint'])
        ledger78_before = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'])
        claims_before = ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID'])
        self.assertEqual(claims_before['rows'], 63977)
        self.assertEqual(claims_before, prior['private_claims_fingerprint'])

        def counters():
            with db.cursor() as cur:
                cur.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                            'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
                return {row['TABLE_NAME']: row['AUTO_INCREMENT'] for row in cur.fetchall()}

        # Restore only the audit table: no FK closure, no existing triggers,
        # initially empty, and no row-generating fiscal/application service.
        restore_preflight = php(PHP, 'audit-restore-preflight', mode='restore_preflight')
        self.assertTrue(restore_preflight['restore_preflight'])
        with db.cursor() as cur:
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
            cur.execute('SELECT TABLE_TYPE,ENGINE FROM information_schema.TABLES '
                        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', (AUDIT_TABLE,))
            self.assertEqual(cur.fetchone(), {'TABLE_TYPE': 'BASE TABLE', 'ENGINE': 'InnoDB'})
            cur.execute('SELECT COLUMN_NAME FROM information_schema.COLUMNS '
                        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION', (AUDIT_TABLE,))
            audit_columns = [row['COLUMN_NAME'] for row in cur.fetchall()]
        self.assertEqual(audit_columns, list(original_columns[AUDIT_TABLE]))
        expected_audit_ids = set()
        inserted = 0
        buffer = []
        insert_sql = 'INSERT INTO ' + ddl.ident(AUDIT_TABLE) + ' (' + \
            ','.join(batches.safe_identifier(name) for name in audit_columns) + ') VALUES (' + \
            ','.join(['%s'] * len(audit_columns)) + ')'
        db.begin()
        try:
            with db.cursor() as cur:
                for table, raw in source.dump_rows(original, frozenset({AUDIT_TABLE})):
                    self.assertEqual(table, AUDIT_TABLE)
                    self.assertEqual(list(raw), audit_columns)
                    identifier = batches.decode_sql(raw['ID'])
                    self.assertEqual(identifier, identifier.to_integral_value())
                    self.assertNotIn(int(identifier), expected_audit_ids)
                    expected_audit_ids.add(int(identifier))
                    buffer.append(tuple(batches.decode_sql(raw[name]) for name in audit_columns))
                    if len(buffer) == 200:
                        cur.executemany(insert_sql, buffer)
                        inserted += len(buffer)
                        buffer.clear()
                if buffer:
                    cur.executemany(insert_sql, buffer)
                    inserted += len(buffer)
                self.assertEqual(inserted, AUDIT_ROWS)
                cur.execute('SELECT ID FROM sif_audit_event ORDER BY ID')
                self.assertEqual({row['ID'] for row in cur.fetchall()}, expected_audit_ids)
            db.commit()
        except Exception:
            db.rollback()
            raise
        primary[AUDIT_TABLE] = ['ID']
        projections[AUDIT_TABLE] = audit_columns
        before[AUDIT_TABLE] = ordered_readback(db, AUDIT_TABLE, ['ID'], columns=audit_columns)
        self.assertEqual(before[AUDIT_TABLE]['rows'], AUDIT_ROWS)
        self.assertEqual(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']), ledger78_before)
        counters_before = counters()
        private_io.write(private / 'before-private.json', json.dumps({
            'original_cells': before, 'all78_ledger_cells': ledger78_before, 'claims': claims_before,
            'counters': counters_before, 'pins': pins, 'schema': schema}, indent=2) + '\n')
        before_identity = php(historical.PHP, 'before-select-only')
        self.assertEqual(before_identity['preflight']['schema_state'], 'APPLIED')
        self.assertEqual(before_identity['preflight']['blocking_count'], 0)
        self.assertEqual(before_identity['sql_write_attempts'], 0)
        self.assertTrue(before_identity['guard_returned_noop'])
        native = php(PHP, 'canonical-prefix26-increment')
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
                                         [(name,) for name in next6]), ledger78_before)
        self.assertEqual(ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']), claims_before)
        counters_after = counters()
        self.assertTrue(all(counters_after.get(table) == value for table, value in counters_before.items()))
        with db.cursor() as cur:
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            final_ledger = cur.fetchall()
            self.assertEqual(len(final_ledger), 84)
            self.assertEqual({row['MIGRATION_FILE'] for row in final_ledger}, expected78.union(next6))
            self.assertTrue(all(row['SHA256'] == canonical_hashes[row['MIGRATION_FILE']] for row in final_ledger))
            cur.execute('SELECT COUNT(*) AS n FROM sif_seed_migration')
            self.assertEqual(cur.fetchone()['n'], 0)
            cur.execute('SELECT COUNT(*) AS n FROM novice_secretary_decision_journal')
            self.assertEqual(cur.fetchone()['n'], 0)
            cur.execute('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
                        'WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=%s '
                        'ORDER BY TRIGGER_NAME', (AUDIT_TABLE,))
            self.assertEqual([row['TRIGGER_NAME'] for row in cur.fetchall()],
                             ['trg_sif_audit_event_uc010_no_delete', 'trg_sif_audit_event_uc010_no_update'])
            cur.execute('SELECT COLUMN_NAME,SEQ_IN_INDEX,NON_UNIQUE FROM information_schema.STATISTICS '
                        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s '
                        "AND INDEX_NAME='idx_sif_audit_uc074_lookup' ORDER BY SEQ_IN_INDEX", (AUDIT_TABLE,))
            self.assertEqual(cur.fetchall(), [{'COLUMN_NAME': name, 'SEQ_IN_INDEX': i, 'NON_UNIQUE': 1}
                                              for i, name in enumerate(('ACTION', 'REQUEST_ID', 'ID'), 1)])
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
        self.assertTrue(all(source.sha256(Path(path)) == digest for path, digest in pins.items()),
                        'Source/runtime/provenance pins changed during qualification')
        evidence = {
            'format': 'PRISMA_SIF_POPULATED_AUDIT_INCREMENT_LAB_V1', 'status': 'PASS',
            'prior_accredited_receipt_sha256': PRIOR_RECEIPT_SHA256,
            'prior_published_commit': PRIOR_COMMIT,
            'source_sha256': historical.SOURCE_SHA256,
            'existing_original_rows_preserved': 294413, 'existing_technical_claims_preserved': 63977,
            'history_rows_before_audit_restore': 205344, 'snapshot_audit_rows_restored_before_ddl': AUDIT_ROWS,
            'original_tables_with_history': dict(historical.EXPECTED_ROWS, sif_audit_event=AUDIT_ROWS),
            'audit_restore_required_empty_table_no_fk_and_qualified_trigger_absence': True,
            'audit_restore_transactional_with_all_original_ids_verified': True,
            'canonical_ledger_before': 78, 'canonical_ledger_after': 84,
            'new_canonical_records': 6, 'replay_new_records': 0,
            'all78_preexisting_ledger_cells_and_timestamps_preserved': True,
            'all_original_loaded_cells_and_singleton_preserved': True,
            'restored_lab_auto_increment_counters_preserved': True,
            'source_runtime_and_private_provenance_pins_revalidated': True,
            'fresh_current_review_binding_used': True, 'same_canonical_runner': True,
            'preexisting_seed_ledger_stayed_empty_no_seeds': True,
            'uc111_journal_created_empty_no_fabricated_decisions': True,
            'audit_two_immutable_triggers_and_nonunique_lookup_index_verified': True,
            'drop_statements_during_increment': native['drop_statements'],
            'replay_trigger_drops': 0, 'row_dml_during_canonical_prefix_outside_ledger': 0,
            'read_only_identity_preflight_write_attempts': 0,
            'identity_blocking_groups_before': before_identity['preflight']['blocking_group_counts'],
            'identity_blocking_groups_after': after_identity['preflight']['blocking_group_counts'],
            'foreign_key_and_unique_checks_kept_on': True,
            'known_existing_accredited_lab_only': True, 'network': 'none',
            'full_sif_data_or_original_triggers_restored': False,
            'operational_commercial_history_not_restored_without_fk_closure': True,
            'raw_dump_literal_to_typed_cells_independently_certified': False,
            'original_dump_auto_increment_counters_certified': False,
            'owner_cli_or_invoice_writer_invoked': False, 'manual_ledger_changes': False,
            'drop_check_table_truncate_or_grants_executed': False,
            'protected_dev_or_production_sql_executed': False, 'application_allowed': False,
            'private_before_fingerprints': before, 'private_after_fingerprints': after,
            'private_claims_fingerprint': claims_before, 'private_ledger78_fingerprint': ledger78_before,
            'private_canonical_result': native, 'private_input_runtime_pins': pins,
        }
        private_io.write(private / 'evidence.json', json.dumps(evidence, indent=2) + '\n')
        out = os.getenv('PRISMA_TEST_SIF_POPULATED_AUDIT_INCREMENT_EVIDENCE')
        if out:
            private_io.write(Path(out), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
