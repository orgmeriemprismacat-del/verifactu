#!/usr/bin/env python3
"""Opt-in full existing-row rehearsal of the 23 conflict-free copy tables.

This is not a full database restoration. Only the canonical non-fiscal batch
allowlist is loaded, on new network-none migration_lab_* schemas. Private
readback fingerprints never enter Git or a fiscal ledger.
"""
import collections
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import uuid

import additive_schema_runner as ddl
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batch
import private_io
from test_private_four_db_support import bootstrap_lab_schema, ordered_readback

HERE = Path(__file__).resolve().parent
REQUIRED = ('PRISMA_TEST_FOUR_DB_BUNDLE', 'PRISMA_TEST_FOUR_DB_SOURCES',
            'PRISMA_MIGRATION_DB_SOCKET', 'PRISMA_MYSQL_LAB_CONTAINER')


def input_inventory(original, source_paths):
    """Pin all consumed prepared inputs; execution journals are separate outputs."""
    manifest_path = original / 'manifest.json'
    if manifest_path.is_symlink() or not manifest_path.is_file():
        raise RuntimeError('FULL_COPY_LAB_MANIFEST_REQUIRED')
    manifest = json.loads(manifest_path.read_text())
    prep_path = original.parent / 'preparation_report.json'
    if prep_path.is_symlink() or not prep_path.is_file():
        raise RuntimeError('FULL_COPY_LAB_PREPARATION_REPORT_REQUIRED')
    prep = json.loads(prep_path.read_text())
    if prep.get('batch_manifest_sha256') != source.sha256(manifest_path):
        raise RuntimeError('FULL_COPY_LAB_PREPARED_MANIFEST_DIFFERS')
    pins = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
    files = [manifest_path, prep_path, Path(__file__)]
    files.extend(HERE / name for name in (
        'source_snapshots_2026_10_29.json', 'verified_pk_map.json',
        'test_private_four_db_support.py', 'additive_schema_runner.py',
        'dump_schema.py', 'generate_private_commercial_delta.py',
        'nonfiscal_batch_runner.py', 'private_io.py',
        'prepare_gestio_estat_engine.py', 'prepare_idpag_sequence_schema.py',
        'idpag_allocator_contract.py', 'gestio_estat_engine_contract.json'))
    for domain in ('web', 'intra'):
        contract_path = HERE / (domain + '_schema_contract.json')
        files.append(contract_path)
        contract = json.loads(contract_path.read_text())
        files.extend(ddl.REPO / op['source'] for op in contract['operations'])
    files.extend(ddl.REPO / name for name in (
        'gestio/database/migrations/2026_10_29_estat_transactional_engine.sql',
        'web/database/migrations/2026_10_29_idpag_sequence_singleton_guard.sql',
        'web/database/migrations/2026_10_29_idpag_sequence_missing_table.sql'))
    for logical, path in source_paths.items():
        digest = source.sha256(path)
        if path.is_symlink() or digest != pins[logical]['sha256'] or \
                prep.get('source_sha256', {}).get(logical) != digest:
            raise RuntimeError('FULL_COPY_LAB_DESTINATION_SOURCE_PIN_DIFFERS')
        files.append(path)
    for item in manifest['batches']:
        rel = Path(item['file'])
        path = original / rel
        if rel.is_absolute() or '..' in rel.parts or path.is_symlink() or \
                not path.is_file() or source.sha256(path) != item['sha256']:
            raise RuntimeError('FULL_COPY_LAB_PAYLOAD_DIFFERS')
        files.append(path)
    if any(path.is_symlink() for path in files):
        raise RuntimeError('FULL_COPY_LAB_PINNED_INPUT_SYMLINK')
    return manifest, {str(path): source.sha256(path) for path in set(files)}


@unittest.skipUnless(all(os.getenv(k) for k in REQUIRED) and
                     os.getenv('PRISMA_TEST_FOUR_DB_FULL_TARGET_RESTORE') == 'YES',
                     'explicit opt-in full existing-target local rehearsal required')
class FullExistingCopyMySQL(unittest.TestCase):
    def test_all_existing_rows_of_conflict_free_tables_are_preserved(self):
        import pymysql
        expected_uuid = os.environ.get('PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID', '')
        self.assertRegex(expected_uuid, r'^[0-9a-fA-F-]{36}$')
        container = os.environ['PRISMA_MYSQL_LAB_CONTAINER']
        docker_overrides = {'DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS',
                            'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH'}
        env = {k: v for k, v in os.environ.items() if k not in docker_overrides}
        info = json.loads(subprocess.run(
            ['docker', '--host=unix:///var/run/docker.sock', 'inspect', container],
            env=env, capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        originals = Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES'])
        original_bundle = Path(os.environ['PRISMA_TEST_FOUR_DB_BUNDLE'])
        for path in (originals, original_bundle):
            batch.outside_repo(path)
        pins = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
        files = {key: originals / pins[key]['filename']
                 for key in ('web_dev', 'gestio_dev', 'intra_dev')}
        manifest, original_inventory = input_inventory(original_bundle, files)
        conflicts = manifest['unresolved_source_vs_dest_conflicts']
        selected = sorted({item['schema'] + '.' + item['table'] for item in manifest['batches']
                           if not conflicts.get(item['schema'] + '.' + item['table'], 0)})
        self.assertEqual(len(selected), 23)
        self.assertTrue(all(tuple(name.split('.')) not in batch.EXCLUDED for name in selected))
        for name in selected:
            logical, table = name.split('.')
            self.assertIn(table, batch.key_map(HERE)[logical])
        folder = tempfile.TemporaryDirectory(prefix='prisma-full-existing-copy-')
        self.addCleanup(folder.cleanup)
        bundle = Path(folder.name) / 'batches'
        bundle.mkdir(mode=0o700)
        shutil.copyfile(original_bundle / 'manifest.json', bundle / 'manifest.json')
        (bundle / 'manifest.json').chmod(0o600)
        for item in manifest['batches']:
            target = bundle / item['file']
            target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            shutil.copyfile(original_bundle / item['file'], target)
            target.chmod(0o600)
        self.assertFalse((bundle / 'batch_execution_log.jsonl').exists())
        copied_inventory = {str(path): source.sha256(path)
                            for path in bundle.rglob('*') if path.is_file()}
        pending_keys = collections.defaultdict(set)
        for item in manifest['batches']:
            name = item['schema'] + '.' + item['table']
            if name not in selected:
                continue
            for line in (bundle / item['file']).read_text().splitlines():
                row = json.loads(line)
                pending_keys[name].add(tuple(batch.decode_sql(row['values'][row['columns'].index(c)])
                                             for c in row['pk']))
        self.assertEqual(sum(map(len, pending_keys.values())), 2831)
        server = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],
                                 user='root', autocommit=True)
        self.addCleanup(server.close)
        with server.cursor() as cur:
            cur.execute('SELECT @@server_uuid')
            self.assertEqual(cur.fetchone()[0].lower(), expected_uuid.lower())
        mapping = {logical: 'migration_lab_fullcopy_' + uuid.uuid4().hex + '_' + logical.removesuffix('_dev')
                   for logical in files}
        connections = {}
        loaded = collections.Counter()
        expected_counts = {}
        prep = json.loads((original_bundle.parent / 'preparation_report.json').read_text())
        for name in selected:
            logical, table = name.split('.')
            expected_counts[name] = (prep['intra_destination_rows'][table] if logical == 'intra_dev'
                                     else prep['commercial_destination_rows'][name])
        self.assertEqual(sum(expected_counts.values()), 301797)
        for logical, physical in mapping.items():
            with server.cursor() as cur:
                cur.execute('CREATE DATABASE ' + ddl.ident(physical) +
                            ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            db, _ = bootstrap_lab_schema(logical, physical, files[logical])
            connections[logical] = db
            self.addCleanup(db.close)
            with db.cursor() as cur:
                cur.execute('SELECT DATABASE() AS selected_schema, @@server_uuid AS server_uuid')
                identity = cur.fetchone()
            self.assertEqual(identity['selected_schema'], physical)
            self.assertEqual(identity['server_uuid'].lower(), expected_uuid.lower())
            tables = {name.split('.')[1] for name in selected if name.startswith(logical + '.')}
            buffers = collections.defaultdict(list)
            shapes = {}
            def flush(table):
                records = buffers[table]
                if not records:
                    return
                columns = shapes[table]
                with db.cursor() as cur:
                    cur.executemany('INSERT INTO ' + ddl.ident(table) + ' (' +
                                    ','.join(batch.safe_identifier(c) for c in columns) + ') VALUES (' +
                                    ','.join(['%s'] * len(columns)) + ')', records)
                    self.assertEqual(cur.rowcount, len(records))
                loaded[logical + '.' + table] += len(records)
                buffers[table] = []
            for table, row in source.dump_rows(files[logical], tables):
                # Approved inert projection remains mandatory even for a future
                # nonempty INTRA destination; do not load passwords or config.
                if logical == 'intra_dev' and table == 'usuaris':
                    row['PASSWORD'] = "''"
                if logical == 'intra_dev' and table == 'params':
                    row['VALOR'] = "''"
                columns = tuple(row)
                if table in shapes and shapes[table] != columns:
                    raise RuntimeError('FULL_COPY_LAB_SOURCE_SHAPE_CHANGED')
                shapes[table] = columns
                buffers[table].append(tuple(batch.decode_sql(row[c]) for c in columns))
                if len(buffers[table]) >= 500:
                    flush(table)
            for table in buffers:
                flush(table)
            for table in tables:
                self.assertEqual(loaded[logical + '.' + table], expected_counts[logical + '.' + table])
            print(json.dumps({'full_existing_copy_loaded': logical,
                              'rows': sum(v for k, v in loaded.items() if k.startswith(logical + '.'))}),
                  flush=True)
        self.assertEqual(sum(loaded.values()), 301797)
        # One explicit synthetic target-only record tests preservation absent
        # from both originals and every batch. It is not a historical row.
        db = connections['web_dev']
        with db.cursor() as cur:
            cur.execute('SELECT MAX(ID) AS largest FROM `contingut`')
            largest = cur.fetchone()['largest']
            sentinel_id = int(max([largest or 0] + [key[0] for key in pending_keys['web_dev.contingut']])) + 1
            self.assertLess(sentinel_id, 2147483647)
            cur.execute('INSERT INTO `contingut` (`ID`,`CONTINGUT`) VALUES (%s,%s)',
                        (sentinel_id, 'SYNTHETIC_TARGET_ONLY_MIGRATION_LAB_ROW'))
        self.assertNotIn((sentinel_id,), pending_keys['web_dev.contingut'])
        keymap = batch.key_map(HERE)
        before = {}
        for name in selected:
            logical, table = name.split('.')
            before[name] = ordered_readback(connections[logical], table, keymap[logical][table])
            self.assertEqual(before[name]['rows'], expected_counts[name] + (name == 'web_dev.contingut'))
        result = {'scope': 'ALL_PREEXISTING_ROWS_IN_23_CONFLICT_FREE_COPY_TABLES_ONLY',
                  'restored_destination_rows': sum(loaded.values()),
                  'synthetic_target_only_rows': 1, 'baseline_rows': sum(x['rows'] for x in before.values()),
                  'selected_tables': selected, 'target_identity': mapping,
                  'server_uuid': expected_uuid, 'before_readback_private': before}
        result['dry_run'] = batch.process(bundle, 'dry-run', None, 0,
                                          lab_schema_map=mapping, only_tables=selected)
        self.assertEqual(result['dry_run']['missing'], 2831)
        self.assertEqual(result['dry_run']['divergent'], 0)
        approval = {'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                    'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'}
        with patch.dict(os.environ, approval):
            result['partial_apply'] = batch.process(bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',
                                                    3, lab_schema_map=mapping, only_tables=selected)
            result['resume_apply'] = batch.process(bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',
                                                   0, lab_schema_map=mapping, only_tables=selected)
            result['replay_apply'] = batch.process(bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',
                                                   0, lab_schema_map=mapping, only_tables=selected)
            blocked = next(name for name in conflicts
                           if any(x['schema'] + '.' + x['table'] == name for x in manifest['batches']))
            journal_before = (bundle / 'batch_execution_log.jsonl').read_bytes()
            with self.assertRaisesRegex(batch.Stop, 'UNRESOLVED_TABLE_AUTHORITY_CONFLICTS'):
                batch.process(bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                              lab_schema_map=mapping, only_tables=[blocked])
            self.assertEqual((bundle / 'batch_execution_log.jsonl').read_bytes(), journal_before)
        self.assertEqual(result['partial_apply']['new_batches'], 3)
        self.assertEqual(result['partial_apply']['inserted'] + result['resume_apply']['inserted'], 2831)
        self.assertGreater(result['resume_apply']['resumed_verified_batches'], 0)
        self.assertEqual(result['replay_apply']['inserted'], 0)
        self.assertEqual(result['replay_apply']['already_present'], 2831)
        result['verify'] = batch.process(bundle, 'verify', None, 0,
                                         lab_schema_map=mapping, only_tables=selected)
        self.assertTrue(result['verify']['all_selected_batches_visited'])
        self.assertEqual(result['verify']['already_present'], 2831)
        self.assertFalse(result['verify']['selected_review_required'])
        self.assertTrue(result['verify']['review_required'])
        self.assertEqual(result['verify']['unresolved_snapshot_conflict_rows'], sum(conflicts.values()))
        after = {}
        for name in selected:
            logical, table = name.split('.')
            after[name] = ordered_readback(connections[logical], table, keymap[logical][table], pending_keys[name])
            self.assertEqual(after[name], before[name], 'PREEXISTING_READBACK_CHANGED:' + name)
            with connections[logical].cursor() as cur:
                cur.execute('SELECT COUNT(*) AS total FROM ' + ddl.ident(table))
                self.assertEqual(cur.fetchone()['total'], before[name]['rows'] + len(pending_keys[name]))
                cur.execute('SELECT DATABASE() AS selected_schema, @@server_uuid AS server_uuid')
                identity = cur.fetchone()
            self.assertEqual(identity['selected_schema'], mapping[logical])
            self.assertEqual(identity['server_uuid'].lower(), expected_uuid.lower())
        _, final_inventory = input_inventory(original_bundle, files)
        self.assertEqual(original_inventory, final_inventory)
        for path, digest in copied_inventory.items():
            self.assertEqual(source.sha256(Path(path)), digest)
        result.update({'after_readback_private': after, 'all_preexisting_rows_unchanged': True,
                       'target_only_synthetic_row_preserved': True,
                       'input_and_prepared_bundle_hashes_revalidated': True,
                       'consumed_helpers_contracts_and_sql_pinned_before_and_after': True,
                       'pinned_input_file_count': len(original_inventory),
                       'original_dump_triggers_restored': False,
                       'readback_is_not_literal_dump_byte_equivalence': True,
                       'unresolved_table_apply_blocked_before_write': True,
                       'journal_is_separate_from_prepared_inputs': True,
                       'network': 'none', 'protected_dev_or_production_sql_executed': False,
                       'full_database_restoration': False, 'historical_reconciliation_complete': False,
                       'fiscal_or_student_payment_import_executed': False,
                       'rbac_permissions_activated': False, 'application_allowed': False})
        report_path = os.environ.get('PRISMA_TEST_FOUR_DB_FULL_TARGET_EVIDENCE')
        if report_path:
            private_io.write(Path(report_path), json.dumps(result, ensure_ascii=False, indent=2) + '\n')
        print(json.dumps({'status': 'PASS', 'scope': result['scope'],
                          'restored_destination_rows': 301797, 'preexisting_rows_preserved': 301798,
                          'synthetic_target_only_rows': 1, 'new_rows_verified': 2831,
                          'selected_tables': 23, 'global_review_required': True}), flush=True)


if __name__ == '__main__':
    unittest.main()
