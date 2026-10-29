#!/usr/bin/env python3
"""Opt-in canonical technical identity backfill on three pinned historical tables.

Restore the original 95 table definitions, 58 ledger rows, initial governance,
and ALL factura/factura_linia/fact_rels rows into one NEW network-none lab.
Use a SELECT-only preflight first, then reuse the existing canonical14-prefix
fixture (interruption/resume/replay) to backfill technical claims. Finish with
SELECT-only preflight/guard and complete preservation checks. Never import or
modify invoices, restore original triggers, or certify the full SIF/hosting.
"""
import collections
import json
import os
from pathlib import Path
import re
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
import sif_snapshot
import test_sif_first_block_snapshot_mysql as prefix_fixture
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
SOURCE_SHA256 = '5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8'
TABLES = ('factura', 'factura_linia', 'fact_rels')
GOVERNANCE = ('usoc_lifecycle_execution', 'sif_version', 'sif_version_activation',
              'sif_version_state', 'sif_declaration')
SMALL = frozenset((*GOVERNANCE, 'sif_schema_migration'))
EXPECTED_ROWS = {'factura': 63977, 'factura_linia': 63977, 'fact_rels': 77390}
EXPECTED_RELATION_COHORTS = {
    ('HISTORIC_WEB_FACTURES', 'HISTORIC_LINK'): 63977,
    ('INSCRIPCIO', 'ORIGIN'): 13267,
    ('FACTURA', 'RECTIFIES'): 145,
    ('FACTURA', 'REPLACEMENT_REFERENCE'): 1,
}
# These are expectations for ONE exact source SHA, independently checked below.
# This fixture oracle is not a second deployable UC011 classifier.
EXPECTED_PREFLIGHT_GROUPS = dict.fromkeys((
    'invalid_source_id', 'invalid_relation_type',
    'noncanonical_historical_relation_tokens', 'noncanonical_historical_line_tokens',
    'nonhistorical_target', 'historic_invoice_missing_legacy_origin',
    'duplicate_relation_rows', 'origin_multiple_invoices',
    'invoice_multiple_origins', 'idempotency_multiple_origins'), 0)
REQUIRED = ('PRISMA_TEST_FOUR_DB_SOURCES', 'PRISMA_MIGRATION_DB_SOCKET',
            'PRISMA_MYSQL_LAB_CONTAINER', 'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID')
PHP = r'''<?php
declare(strict_types=1);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1)
 throw new RuntimeException('NEW_LAB_SCHEMA_REQUIRED');
final class IdentitySelectOnlyPdo extends PDO {
 public int $readStatements=0;
 public int $writeAttempts=0;
 private function selectOnly(string $sql): void {
  if(preg_match('/^\s*SELECT\b/iD',$sql)!==1 || str_contains($sql,';')
    || str_contains($sql,'/*') || str_contains($sql,'--')) {
   $this->writeAttempts++;throw new RuntimeException('SELECT_ONLY_IDENTITY_PROOF');
  }
  $this->readStatements++;
 }
 public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
  $this->selectOnly($query);
  return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
 }
 public function prepare(string $query,array $options=[]): PDOStatement|false {
  $this->selectOnly($query);return parent::prepare($query,$options);
 }
 public function exec(string $statement): int|false {
  $this->writeAttempts++;throw new RuntimeException('SELECT_ONLY_IDENTITY_PROOF');
 }
 public function beginTransaction(): bool {
  $this->writeAttempts++;throw new RuntimeException('SELECT_ONLY_IDENTITY_PROOF');
 }
 public function commit(): bool {
  $this->writeAttempts++;throw new RuntimeException('SELECT_ONLY_IDENTITY_PROOF');
 }
 public function rollBack(): bool {
  $this->writeAttempts++;throw new RuntimeException('SELECT_ONLY_IDENTITY_PROOF');
 }
}
$db=new IdentitySelectOnlyPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
 'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT @@server_uuid')->fetchColumn()!==$input['uuid'])
 throw new RuntimeException('WRONG_ISOLATED_SERVER');
$preflight=(new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
$guardRejected=false;$guardError=null;$returnedSqlSha=null;$returnedNoop=false;
try {
 $sql=(new \Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard())->executionSql(
  $db,$input['repo'].'/sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql');
 $returnedSqlSha=hash('sha256',$sql);$returnedNoop=$sql==='DO 0';
 // A preview string is deliberately NOT passed to exec, query or prepare.
} catch(Throwable $error) {
 $guardRejected=true;$guardError=['class'=>get_class($error),'message'=>$error->getMessage()];
}
echo json_encode(['preflight'=>$preflight,'guard_rejected'=>$guardRejected,
 'guard_error_private'=>$guardError,'guard_returned_sql_sha256_private'=>$returnedSqlSha,
 'guard_returned_noop'=>$returnedNoop,'guard_returned_sql_executed'=>false,'read_statement_count'=>$db->readStatements,
 'sql_write_attempts'=>$db->writeAttempts],JSON_THROW_ON_ERROR),PHP_EOL;
'''


def pinned_source(folder):
    record = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']['sif_dev']
    candidates = [folder / item['filename'] for item in (record, *record.get('accepted_alternatives', []))]
    found = [path for path in candidates if path.is_file() and not path.is_symlink()
             and path.suffix == '.sql' and sif_snapshot.matches_snapshot(path, record)]
    if len(found) != 1 or source.sha256(found[0]) != SOURCE_SHA256:
        raise RuntimeError('ONE_EXACT_PINNED_PLAIN_SIF_SOURCE_REQUIRED')
    return private_io.outside(found[0])


def fixed_snapshot_oracle(path):
    """Only accepted SHA5545: check its known cohorts and one-to-one identities.

    Keep no billing, names, free text or amounts. Identity keys remain in memory
    and never enter evidence/logs. Changed snapshots require a new reviewed test,
    not reuse of a production fiscal classifier implemented in this fixture.
    """
    if source.sha256(path) != SOURCE_SHA256:
        raise RuntimeError('FIXED_SNAPSHOT_ORACLE_SOURCE_DIFFERS')
    counts = collections.Counter()
    invoice_cohorts = collections.Counter()
    relation_cohorts = collections.Counter()
    line_cohorts = collections.Counter()
    invoice_keys = {}
    origin_by_invoice = {}
    seen_source_ids = set()
    seen_idempotencies = set()
    historical_parent_uuids = []
    line_parent_uuids = []
    small = collections.defaultdict(list)
    for table, raw in source.dump_rows(path, frozenset((*TABLES, *SMALL))):
        if table in SMALL:
            small[table].append(raw)
            continue
        counts[table] += 1
        if table == 'factura':
            invoice_uuid = batches.decode_sql(raw['UUID_FACTURA'])
            idempotency = batches.decode_sql(raw['IDEMPOTENCY_KEY'])
            state = batches.decode_sql(raw['ESTAT_FACTURA'])
            channel = batches.decode_sql(raw['SOURCE_CHANNEL'])
            if not isinstance(invoice_uuid, str) or re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}', invoice_uuid) is None:
                raise RuntimeError('FIXED_SNAPSHOT_INVOICE_UUID_COHORT_DIFFERS')
            if not isinstance(idempotency, str) or not idempotency.isascii() or \
                    invoice_uuid in invoice_keys or idempotency.casefold().rstrip(' ') in seen_idempotencies:
                raise RuntimeError('FIXED_SNAPSHOT_INVOICE_UNIQUENESS_DIFFERS')
            invoice_keys[invoice_uuid] = True
            seen_idempotencies.add(idempotency.casefold().rstrip(' '))
            invoice_cohorts[(state, channel)] += 1
        elif table == 'fact_rels':
            kind = batches.decode_sql(raw['SOURCE_TYPE'])
            relation = batches.decode_sql(raw['RELATION_TYPE'])
            relation_cohorts[(kind, relation)] += 1
            if kind == 'HISTORIC_WEB_FACTURES':
                source_id = batches.decode_sql(raw['SOURCE_ID'])
                invoice_uuid = batches.decode_sql(raw['UUID_FACTURA'])
                if source_id is None or source_id <= 0 or source_id != source_id.to_integral_value() \
                        or source_id in seen_source_ids or invoice_uuid in origin_by_invoice:
                    raise RuntimeError('FIXED_SNAPSHOT_HISTORICAL_IDENTITY_DIFFERS')
                seen_source_ids.add(source_id)
                origin_by_invoice[invoice_uuid] = True
                historical_parent_uuids.append(invoice_uuid)
        else:
            line_cohorts[batches.decode_sql(raw['SOURCE_TYPE'])] += 1
            line_parent_uuids.append(batches.decode_sql(raw['UUID_FACTURA']))
    if dict(counts) != EXPECTED_ROWS or invoice_cohorts != {('HISTORICAL', 'MIGRACIO'): 63977} \
            or relation_cohorts != EXPECTED_RELATION_COHORTS or line_cohorts != {'HISTORIC_WEB_FACTURES': 63977}:
        raise RuntimeError('FIXED_SNAPSHOT_POPULATED_COHORTS_DIFFER')
    if set(origin_by_invoice) != set(invoice_keys) or \
            any(key not in invoice_keys for key in (*historical_parent_uuids, *line_parent_uuids)):
        raise RuntimeError('FIXED_SNAPSHOT_HISTORICAL_ORIGIN_COVERAGE_DIFFERS')
    if len(small['sif_schema_migration']) != 58 or \
            any(small[name] for name in GOVERNANCE if name != 'sif_version_state'):
        raise RuntimeError('ORIGINAL_LEDGER_OR_EMPTY_GOVERNANCE_DIFFERS')
    singleton = small['sif_version_state']
    if len(singleton) != 1 or singleton[0].get('ID') != '1' or \
            singleton[0].get('ACTIVE_UUID_VERSION') != 'NULL' or singleton[0].get('LOCK_VERSION') != '0':
        raise RuntimeError('EXACT_INITIAL_SINGLETON_REQUIRED')
    return small, {
        'source_rows': dict(counts), 'historical_invoice_migration_cohort': 63977,
        'historical_origin_relations': 63977, 'historical_line_source_rows': 63977,
        'relation_cohorts': [{'source_type': key[0], 'relation_type': key[1], 'rows': value}
                             for key, value in sorted(relation_cohorts.items())],
        'independent_fixed_snapshot_identity_one_to_one_checked': True,
        'expected_preflight_groups': EXPECTED_PREFLIGHT_GROUPS,
        'expected_identity_readiness': 'READY_NOT_APPLIED',
    }


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_POPULATED_IDENTITY') == 'YES',
                     'explicit isolated populated SIF identity opt-in required')
class SifPopulatedIdentityPreflightMySQL(unittest.TestCase):
    def test_populated_canonical_identity_backfill_preserves_all_original_sources(self):
        private = Path(tempfile.mkdtemp(prefix='sif-populated-identity-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            # MySQL fixture errors can quote an original value. Keep them private.
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Populated SIF identity proof failed; inspect the retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        expected_uuid = os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID']
        self.assertRegex(expected_uuid, r'^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$')
        path = pinned_source(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        canonical = sorted((REPO / 'sif/database/migrations').glob('*.sql'))
        self.assertEqual(len(canonical), 146)
        pinned = [path, Path(__file__), HERE / 'source_snapshots_2026_10_29.json',
                  HERE / 'dump_schema.py', HERE / 'generate_private_commercial_delta.py',
                  HERE / 'nonfiscal_batch_runner.py', HERE / 'private_io.py', HERE / 'sif_snapshot.py',
                  HERE / 'test_private_four_db_support.py', Path(prefix_fixture.__file__),
                  REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json',
                  REPO / 'sif/src/autoload.php', REPO / 'sif/src/Database/MigrationRunner.php',
                  REPO / 'sif/src/Database/StructureMigrationPlan.php',
                  REPO / 'sif/src/Database/Uc010MigrationSafetyGuard.php',
                  REPO / 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
                  REPO / 'sif/src/Database/StructureAdditivePrefixGuard.php',
                  REPO / 'sif/src/Database/UsocValidationSerializationSchemaInspector.php',
                  REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                  REPO / 'sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
                  REPO / 'sif/src/Database/DirectTriggerMetadataVisibility.php', *canonical]
        inventory = {str(item): source.sha256(item) for item in pinned}
        self.assertIn(",14];", prefix_fixture.PHP)
        evidence_out = os.environ.get('PRISMA_TEST_SIF_POPULATED_IDENTITY_EVIDENCE')
        if evidence_out:
            evidence_path = private_io.outside(Path(evidence_out))
            self.assertFalse(evidence_path.exists(), 'Evidence output must be new')
        small, oracle = fixed_snapshot_oracle(path)
        private_io.write(private / 'offline-fixed-snapshot-oracle.json', json.dumps(oracle, indent=2) + '\n')
        names = set()
        for row in small['sif_schema_migration']:
            name = batches.decode_sql(row['MIGRATION_FILE'])
            self.assertIsInstance(name, str)
            self.assertNotIn(name, names)
            self.assertIn(REPO / 'sif/database/migrations' / name, canonical)
            self.assertTrue(batches.decode_sql(row['SHA256']) == source.sha256(REPO / 'sif/database/migrations' / name),
                            'Original ledger/source SHA differs')
            names.add(name)
        env = {key: value for key, value in os.environ.items() if key not in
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
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE(),@@foreign_key_checks,@@unique_checks')
            actual = cur.fetchone()
            self.assertEqual(actual, (expected_uuid, '8.0.40', None, 1, 1))
        schema = 'migration_lab_sif_identity_' + uuid.uuid4().hex
        with admin.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
        db = pymysql.connect(unix_socket=socket, user='root', database=schema, autocommit=True,
                             charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(db.close)
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
            definitions = dump_schema.extract(path)
            self.assertEqual(len(definitions), 307)
            for sql in definitions:
                cur.execute(sql)
            cur.execute('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
            self.assertEqual(cur.fetchone()['n'], 95)
            for table in ('sif_schema_migration', *GOVERNANCE):
                for row in small[table]:
                    columns = tuple(row)
                    cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' +
                                ','.join(batches.safe_identifier(c) for c in columns) + ') VALUES (' +
                                ','.join(['%s'] * len(columns)) + ')',
                                tuple(batches.decode_sql(row[c]) for c in columns))
        # Parent-before-child order, with FK checks active; source order differs.
        loaded = {}
        for table in TABLES:
            buffer = []
            columns = None
            insert_sql = None
            count = 0
            with db.cursor() as cur:
                for _, row in source.dump_rows(path, {table}):
                    if columns is None:
                        columns = tuple(row)
                        insert_sql = 'INSERT INTO ' + ddl.ident(table) + ' (' + \
                            ','.join(batches.safe_identifier(c) for c in columns) + ') VALUES (' + \
                            ','.join(['%s'] * len(columns)) + ')'
                    self.assertTrue(tuple(row) == columns, 'Original row shape changed')
                    buffer.append(tuple(batches.decode_sql(row[c]) for c in columns))
                    if len(buffer) == 200:
                        cur.executemany(insert_sql, buffer)
                        count += len(buffer)
                        buffer.clear()
                if buffer:
                    cur.executemany(insert_sql, buffer)
                    count += len(buffer)
            self.assertEqual(count, EXPECTED_ROWS[table])
            loaded[table] = count
            print(json.dumps({'populated_sif_fixture_table': table, 'rows': count}), flush=True)
        primary = {table: ['ID'] for table in (*TABLES, *GOVERNANCE)}
        primary['sif_schema_migration'] = ['MIGRATION_FILE']
        # Fingerprint every original field. Additive generated columns on empty
        # governance tables must not change the original-column projection.
        original_columns = {}
        with db.cursor() as cur:
            for table in primary:
                cur.execute('SELECT COLUMN_NAME FROM information_schema.COLUMNS '
                            'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION', (table,))
                original_columns[table] = [row['COLUMN_NAME'] for row in cur.fetchall()]
        before = {table: ordered_readback(db, table, key, columns=original_columns[table])
                  for table, key in primary.items()}
        self.assertEqual({table: before[table]['rows'] for table in TABLES}, EXPECTED_ROWS)
        self.assertEqual(before['sif_schema_migration']['rows'], 58)

        def counters():
            with db.cursor() as cur:
                cur.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                            'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
                return {row['TABLE_NAME']: row['AUTO_INCREMENT'] for row in cur.fetchall()}

        counters_before = counters()
        params = private / 'input.json'
        script = private / 'select-only-preflight.php'
        private_io.write(params, json.dumps({'repo': str(REPO), 'socket': socket, 'schema': schema, 'uuid': expected_uuid}))
        private_io.write(script, PHP)
        command = docker + ['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                            '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                            '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT),
                            'verifactu-php:8.4', 'php', str(script), str(params)]

        def inspect_only(label):
            result = subprocess.run(command, env=env, capture_output=True, text=True)
            private_io.write(private / (label + '-select-only-php-result.log'), result.stdout + result.stderr)
            self.assertEqual(result.returncode, 0, 'Native SELECT-only PHP inspection failed; see private retained log')
            receipt = json.loads(result.stdout)
            self.assertTrue(receipt['preflight']['ok'])
            self.assertTrue(receipt['preflight']['read_only'])
            self.assertFalse(receipt['preflight']['production_authorized'])
            self.assertFalse(receipt['guard_returned_sql_executed'])
            self.assertEqual(receipt['sql_write_attempts'], 0)
            self.assertGreater(receipt['read_statement_count'], 0)
            return receipt

        ready = inspect_only('before')
        preflight = ready['preflight']
        self.assertEqual(preflight['schema_state'], 'NOT_APPLIED')
        self.assertEqual(preflight['legacy_source_relations'], 63977)
        self.assertEqual(preflight['blocking_group_counts'], oracle['expected_preflight_groups'])
        self.assertEqual(preflight['blocking_count'], 0)
        self.assertTrue(preflight['ready_for_schema_migration'])
        self.assertFalse(ready['guard_rejected'], 'Identity guard rejected the pinned ready cohort; inspect private log')
        self.assertFalse(ready['guard_returned_noop'])
        self.assertTrue(ready['guard_returned_sql_sha256_private'] == source.sha256(
            REPO / 'sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'))
        after_readonly = {table: ordered_readback(db, table, key, columns=original_columns[table])
                          for table, key in primary.items()}
        self.assertTrue(after_readonly == before, 'SELECT-only preflight changed original cells')
        self.assertTrue(counters() == counters_before, 'SELECT-only preflight changed lab counters')
        with db.cursor() as cur:
            cur.execute('SELECT COUNT(*) AS n FROM information_schema.TABLES '
                        "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_invoice_legacy_coverage'")
            self.assertEqual(cur.fetchone()['n'], 0)

        # Reuse the already reviewed canonical runner exercise, not a second
        # executor: original full146 inventory, first DDL interruption, resume,
        # prefix14 replay and rejection of limit38, no seeds or original DROP.
        plan = private / 'reviewed-plan.json'
        private_io.write(plan, (REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json').read_text())
        canonical_script = private / 'canonical-prefix-exercise.php'
        canonical_params = private / 'canonical-input.json'
        private_io.write(canonical_script, prefix_fixture.PHP)
        private_io.write(canonical_params, json.dumps({'repo': str(REPO), 'schema': schema,
            'socket': socket, 'uuid': expected_uuid, 'plan': str(plan)}))
        canonical_command = command[:-2] + [str(canonical_script), str(canonical_params)]
        canonical_result = subprocess.run(canonical_command, env=env, capture_output=True, text=True)
        private_io.write(private / 'canonical-prefix-result.log', canonical_result.stdout + canonical_result.stderr)
        self.assertEqual(canonical_result.returncode, 0, 'Populated canonical runner exercise failed; see private retained log')
        canonical_receipt = json.loads(canonical_result.stdout)
        self.assertTrue(canonical_receipt['ddl_interruption_before_ledger_exercised'])
        self.assertTrue(canonical_receipt['unsupported_prefix_blocked'])
        self.assertEqual(canonical_receipt['full_canonical_file_count'], 146)
        self.assertEqual(canonical_receipt['first']['newly_registered'], 14)
        self.assertEqual(canonical_receipt['replay']['newly_registered'], 0)
        self.assertFalse(canonical_receipt['first']['seeds_executed'])
        self.assertFalse(canonical_receipt['replay']['seeds_executed'])
        applied = inspect_only('after')
        postflight = applied['preflight']
        self.assertEqual(postflight['schema_state'], 'APPLIED')
        self.assertEqual(postflight['legacy_source_relations'], 63977)
        expected_after = dict(EXPECTED_PREFLIGHT_GROUPS, unclaimed_legacy_sources=0,
                              claim_relation_or_payload_mismatch=0)
        self.assertEqual(postflight['blocking_group_counts'], expected_after)
        self.assertEqual(postflight['blocking_count'], 0)
        self.assertTrue(postflight['already_applied'])
        self.assertFalse(postflight['ready_for_schema_migration'])
        self.assertFalse(applied['guard_rejected'], 'Applied identity guard failed; see private log')
        self.assertTrue(applied['guard_returned_noop'])
        after = {table: ordered_readback(db, table, key, columns=original_columns[table])
                 for table, key in primary.items()
                 if table != 'sif_schema_migration'}
        self.assertTrue(all(after[table] == before[table] for table in after),
                        'Original source/governance cells changed during the prefix')
        expected_new = json.loads(plan.read_text())['files'][:14]
        exclude_new = [(item['migration_file'],) for item in expected_new]
        preserved_ledger = ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'], exclude_new,
                                            columns=original_columns['sif_schema_migration'])
        self.assertTrue(preserved_ledger == before['sif_schema_migration'], 'Original58 ledger cells changed')
        counters_after = counters()
        self.assertTrue(all(counters_after.get(table) == value for table, value in counters_before.items()),
                        'Original lab AUTO_INCREMENT counter changed during the canonical prefix')
        with db.cursor() as cur:
            cur.execute('SELECT COUNT(*) AS n FROM historical_invoice_legacy_coverage')
            self.assertEqual(cur.fetchone()['n'], 63977)
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            ledger_after = cur.fetchall()
            self.assertEqual(len(ledger_after), 72)
            new_rows = [row for row in ledger_after if row['MIGRATION_FILE'] not in names]
            self.assertTrue(new_rows == [{'MIGRATION_FILE': item['migration_file'], 'SHA256': item['sha256']}
                                         for item in expected_new], 'New canonical ledger/source records differ')
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
            self.assertEqual(cur.fetchone(), {'fk': 1, 'uq': 1})
        self.assertTrue(all(source.sha256(Path(name)) == digest for name, digest in inventory.items()),
                        'Source/runtime pins changed during the proof')
        evidence = {
            'format': 'PRISMA_SIF_POPULATED_IDENTITY_PREFIX_LAB_V1',
            'test_status': 'PASS', 'backfill_verification_status': 'BACKFILL_VERIFIED_IN_ISOLATED_SUBSET',
            'snapshot_identity_readiness_before': 'READY_NOT_APPLIED',
            'technical_identity_status_after': 'APPLIED', 'source_sha256': SOURCE_SHA256,
            'restored_schema_tables': 95, 'restored_create_alter_statements': 307,
            'restored_source_rows': loaded, 'restored_source_rows_total': sum(loaded.values()),
            'original_ledger_rows_restored_faithfully': 58, 'canonical_new_ledger_rows': 14,
            'final_ledger_rows': 72, 'selected_prefix_limit': 14, 'unsupported_limit38_blocked': True,
            'technical_identity_claim_rows_created': 63977,
            'offline_fixed_snapshot_oracle': oracle,
            'existing_preflight_groups_before': preflight['blocking_group_counts'],
            'existing_preflight_groups_after': postflight['blocking_group_counts'],
            'read_only_preflight_and_postflight_sql_write_attempts': 0,
            'postflight_identity_guard_returns_do0_not_executed': True,
            'first_ddl_interruption_and_canonical_resume_verified': True,
            'canonical_prefix_replay_new_records': 0, 'seeds_executed': False,
            'existing_canonical_prefix_php_exercise_reused': True,
            'populated_source_canonical_cli_executed': False,
            'all_original_source_ledger_governance_cells_preserved': True,
            'preservation_uses_every_original_column': True,
            'lab_auto_increment_counters_preserved': True,
            'original_dump_auto_increment_counters_certified': False,
            'source_and_runtime_pins_revalidated': True, 'network': 'none',
            'only_new_lab_schema': True, 'foreign_key_checks_kept_on': True,
            'unique_checks_kept_on': True, 'full_sif_data_restore': False,
            'all95_sif_tables_with_original_rows_restored': False,
            'original_snapshot_triggers_restored': False,
            'manual_ledger_repair_or_invented_applied_entries': False,
            'owner_cli_or_invoice_writer_invoked': False,
            'protected_dev_or_production_sql_executed': False,
            'drop_truncate_or_grants_executed': False,
            'fiscal_or_payment_services_called': False, 'application_allowed': False,
            'private_preservation_fingerprints_before': before,
            'private_preservation_fingerprints_after': after,
            'private_original_ledger_preservation_after': preserved_ledger,
            'private_canonical_prefix_result': canonical_receipt,
        }
        private_io.write(private / 'evidence.json', json.dumps(evidence, indent=2) + '\n')
        out = os.environ.get('PRISMA_TEST_SIF_POPULATED_IDENTITY_EVIDENCE')
        if out:
            private_io.write(Path(out), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
