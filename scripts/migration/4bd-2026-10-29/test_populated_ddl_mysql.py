#!/usr/bin/env python3
"""Opt-in canonical DDL rehearsal AFTER loading all affected original rows.

Only newly named network-none migration_lab_* schemas are used. Data is the
pinned destination snapshot, including unresolved enrollment divergences. No
source authority, fiscal writer, queue processor or allocator is invoked.
"""
import collections
import copy
import json
import os
from pathlib import Path
import re
import subprocess
import unittest
import uuid

import additive_schema_runner as ddl
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batch
import private_io
import prepare_gestio_estat_engine as engine
import prepare_idpag_sequence_schema as idguard
from test_full_existing_copy_mysql import input_inventory
from test_private_four_db_support import (restore_lab_schema, apply_lab_prerequisites,
                                         ordered_readback)

HERE = Path(__file__).resolve().parent
TABLES = {
    'web_dev': {'inscripcions': 118621, 'descomptes': 175, 'descomptes_grup': 32,
                'web_sif_integration_outbox': 0, 'idpag_sequence': 1},
    'gestio_dev': {'estat': 371},
    'intra_dev': {'intra_apartat_permission': 0, 'intra_role_permission': 0,
                  'intra_sif_action_journal': 0, 'notificacions': 0},
}
REQUIRED = ('PRISMA_TEST_FOUR_DB_BUNDLE', 'PRISMA_TEST_FOUR_DB_SOURCES',
            'PRISMA_MIGRATION_DB_SOCKET', 'PRISMA_MYSQL_LAB_CONTAINER')


def table_extras(db, table):
    return {'table': ddl.rows(db, 'SELECT AUTO_INCREMENT,TABLE_COMMENT FROM information_schema.TABLES '
        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', (table,)),
        'column_comments': ddl.rows(db, 'SELECT COLUMN_NAME,COLUMN_COMMENT FROM information_schema.COLUMNS '
        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION', (table,))}


def original_metadata_preserved(logical, table, before, after):
    expected = copy.deepcopy(before)
    if logical == 'gestio_dev' and table == 'estat':
        expected['table']['ENGINE'] = 'InnoDB'
    if logical == 'web_dev' and table == 'inscripcions':
        for column in expected['columns']:
            if column['COLUMN_NAME'] == 'DNI':
                width = re.fullmatch(r'varchar\(([1-9][0-9]*)\)', column['COLUMN_TYPE'])
                if width is None:
                    return False
                column['COLUMN_TYPE'] = 'varchar(' + str(max(30, int(width[1]))) + ')'
    old_names = {column['COLUMN_NAME'] for column in expected['columns']}
    projected = copy.deepcopy(after)
    projected['columns'] = [column for column in projected['columns'] if column['COLUMN_NAME'] in old_names]
    for kind in ('indexes', 'foreign_keys', 'checks'):
        projected[kind] = [row for row in projected[kind] if row in expected[kind]]
    return projected == expected


@unittest.skipUnless(all(os.getenv(k) for k in REQUIRED) and
                     os.getenv('PRISMA_TEST_POPULATED_DDL') == 'YES',
                     'explicit opt-in populated original-row DDL rehearsal required')
class PopulatedDDLMySQL(unittest.TestCase):
    def test_canonical_ddl_preserves_all_119200_existing_affected_rows(self):
        import pymysql
        expected_uuid = os.environ.get('PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID', '').lower()
        self.assertRegex(expected_uuid, r'^[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$')
        overrides = {'DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH'}
        env = {key: value for key, value in os.environ.items() if key not in overrides}
        info = json.loads(subprocess.run(['docker', '--host=unix:///var/run/docker.sock', 'inspect',
            os.environ['PRISMA_MYSQL_LAB_CONTAINER']], env=env, capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        originals = private_io.outside(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        bundle = private_io.outside(Path(os.environ['PRISMA_TEST_FOUR_DB_BUNDLE']))
        pins = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
        files = {name: originals / pins[name]['filename'] for name in TABLES}
        _, inventory = input_inventory(bundle, files)
        inventory[str(Path(__file__))] = source.sha256(Path(__file__))
        prep = json.loads((bundle.parent / 'preparation_report.json').read_text())
        self.assertEqual(prep['commercial_counts']['web_dev.inscripcions']['changed_existing'], 409)
        server = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root', autocommit=True)
        self.addCleanup(server.close)
        with server.cursor() as cur:
            cur.execute('SELECT @@server_uuid')
            self.assertEqual(cur.fetchone()[0].lower(), expected_uuid.lower())
        mapping = {logical: 'migration_lab_popddl_' + uuid.uuid4().hex + '_' + logical.removesuffix('_dev')
                   for logical in TABLES}
        result = {'format': 'PRISMA_POPULATED_CANONICAL_DDL_REHEARSAL_V1',
            'scope': 'ALL_DESTINATION_ROWS_OF_TEN_AFFECTED_EXISTING_NONFISCAL_TABLES',
            'initial_target_enrollment_divergences_included_not_resolved': 409,
            'target_schema_map': mapping, 'server_uuid': expected_uuid,
            'before_readback_private': {}, 'after_readback_private': {}, 'sessions': {},
            'operation_results': {}, 'original_dump_triggers_restored': False,
            'loaded_before_any_canonical_ddl': False, 'network': 'none', 'status': 'IN_PROGRESS',
            'full_database_restoration': False, 'historical_reconciliation_complete': False,
            'fiscal_or_student_payment_import_executed': False, 'rbac_permissions_activated': False,
            'application_allowed': False, 'protected_dev_or_production_sql_executed': False}
        phase = 'INITIAL_SCHEMAS_AND_LOAD'
        report_path = os.environ.get('PRISMA_TEST_POPULATED_DDL_EVIDENCE')
        try:
            for logical, physical in mapping.items():
                phase = 'INITIAL_SCHEMA_AND_LOAD:' + logical
                with server.cursor() as cur:
                    cur.execute('CREATE DATABASE ' + ddl.ident(physical) +
                                ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
                loader = restore_lab_schema(logical, physical, files[logical])
                try:
                    with loader.cursor() as cur:
                        cur.execute("SET SESSION time_zone='+00:00'")
                        cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
                    loaded = collections.Counter({table: 0 for table in TABLES[logical]})
                    buffers = collections.defaultdict(list)
                    shapes = {}
                    def flush(table):
                        values = buffers[table]
                        if not values:
                            return
                        columns = shapes[table]
                        with loader.cursor() as cur:
                            cur.executemany('INSERT INTO ' + ddl.ident(table) + ' (' +
                                ','.join(batch.safe_identifier(column) for column in columns) + ') VALUES (' +
                                ','.join(['%s'] * len(columns)) + ')', values)
                            self.assertEqual(cur.rowcount, len(values))
                        loaded[table] += len(values)
                        buffers[table] = []
                    for table, row in source.dump_rows(files[logical], set(TABLES[logical])):
                        columns = tuple(row)
                        if table in shapes and shapes[table] != columns:
                            raise RuntimeError('POPULATED_DDL_SOURCE_SHAPE_CHANGED')
                        shapes[table] = columns
                        buffers[table].append(tuple(batch.decode_sql(row[column]) for column in columns))
                        if len(buffers[table]) >= 500:
                            flush(table)
                    for table in buffers:
                        flush(table)
                    self.assertEqual(dict(loaded), TABLES[logical])
                finally:
                    loader.close()
                print(json.dumps({'populated_ddl_loaded_before_ddl': logical, 'rows': sum(loaded.values())}), flush=True)
            # All119200 original rows are present before the first canonical DDL.
            result['loaded_before_any_canonical_ddl'] = True
            for logical, physical in mapping.items():
                phase = 'CANONICAL_DDL:' + logical
                db = ddl.connection(physical)
                try:
                    with db.cursor() as cur:
                        cur.execute("SET SESSION time_zone='+00:00'")
                    identity = ddl.rows(db, 'SELECT DATABASE() AS selected_schema,@@server_uuid AS server_uuid', ())[0]
                    self.assertEqual(identity, {'selected_schema': physical, 'server_uuid': expected_uuid})
                    canonical_mode = ddl.rows(db, 'SELECT @@SESSION.sql_mode AS mode', ())[0]['mode']
                    self.assertIn('NO_ZERO_DATE', canonical_mode.split(','))
                    self.assertIn('NO_ZERO_IN_DATE', canonical_mode.split(','))
                    result['sessions'][logical] = {'canonical_ddl_start_sql_mode': canonical_mode,
                        'canonical_ddl_session_fresh_after_legacy_loader': True}
                    before_catalog = {table: ddl.catalog(db, table) for table in TABLES[logical]}
                    columns = {table: [c['COLUMN_NAME'] for c in catalog['columns']]
                               for table, catalog in before_catalog.items()}
                    primary = {table: [row['COLUMN_NAME'] for row in catalog['indexes'] if row['INDEX_NAME'] == 'PRIMARY']
                               for table, catalog in before_catalog.items()}
                    self.assertTrue(all(primary.values()))
                    extras = {table: table_extras(db, table) for table in TABLES[logical]}
                    for table in TABLES[logical]:
                        key = logical + '.' + table
                        result['before_readback_private'][key] = ordered_readback(db, table, primary[table], columns=columns[table])
                        self.assertEqual(result['before_readback_private'][key]['rows'], TABLES[logical][table])
                    if logical in ('web_dev', 'intra_dev'):
                        contract = ddl.load_contract(logical.split('_')[0])
                        existing_touched = {op['table'] for op in contract['operations'] if ddl.catalog(db, op['table']) is not None}
                        self.assertEqual(existing_touched, set(TABLES[logical]) - ({'idpag_sequence'} if logical == 'web_dev' else set()))
                        if logical == 'web_dev':
                            counter_plan = idguard.plan(db)
                            result['operation_results']['idpag_initial_state'] = counter_plan['state']
                            result['operation_results']['idpag_initial_action'] = counter_plan['action']
                    else:
                        estate_plan = engine.plan(db, 'preserve-legacy')
                        result['operation_results']['estat_initial_state'] = estate_plan['state']
                        result['operation_results']['estat_zero_date_policy'] = estate_plan['zero_date_policy']
                        result['operation_results']['estat_zero_dates'] = estate_plan['zero_dates']
                    db, operations = apply_lab_prerequisites(logical, db,
                        estat_zero_date_policy='preserve-legacy', reset_session=False)
                    final_mode = ddl.rows(db, 'SELECT @@SESSION.sql_mode AS mode', ())[0]['mode']
                    result['sessions'][logical]['canonical_ddl_end_sql_mode'] = final_mode
                    if logical != 'gestio_dev' or not result['operation_results']['estat_zero_dates']:
                        self.assertEqual(final_mode, canonical_mode)
                    else:
                        self.assertEqual(final_mode, 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO')
                    result['operation_results'][logical] = {'initial_pending_operations': operations}
                    if logical in ('web_dev', 'intra_dev'):
                        after_plan = ddl.plan(db, contract)
                        self.assertFalse(after_plan['review_required'])
                        self.assertTrue(all(item['state'] == 'ALREADY_PRESENT' for item in after_plan['operations']))
                        self.assertEqual(ddl.apply(db, contract, after_plan)['applied'], 0)
                        for op in contract['operations']:
                            if op['kind'] == 'CREATE':
                                self.assertEqual(ddl.rows(db, 'SELECT COUNT(*) AS n FROM ' + ddl.ident(op['table']), ())[0]['n'], 0)
                        for table in TABLES[logical]:
                            added = {column['COLUMN_NAME'] for op in contract['operations']
                                if op['table'] == table and op['kind'] == 'ALTER'
                                for column in op['expected']['columns']
                                if column['COLUMN_NAME'] not in columns[table]}
                            if added:
                                predicate = ' OR '.join(batch.safe_identifier(name) + ' IS NOT NULL' for name in sorted(added))
                                self.assertEqual(ddl.rows(db, 'SELECT COUNT(*) AS n FROM ' + ddl.ident(table) +
                                    ' WHERE ' + predicate, ())[0]['n'], 0, 'HISTORICAL_NEW_FIELD_NOT_NULL:' + table)
                    if logical == 'web_dev':
                        self.assertFalse(idguard.apply(db, idguard.plan(db), writers_quiesced=True)['applied'])
                    if logical == 'gestio_dev':
                        self.assertFalse(engine.apply(db, engine.plan(db, 'preserve-legacy'), writers_quiesced=True)['applied'])
                    for table in TABLES[logical]:
                        key = logical + '.' + table
                        result['after_readback_private'][key] = ordered_readback(db, table, primary[table], columns=columns[table])
                        self.assertEqual(result['before_readback_private'][key], result['after_readback_private'][key], 'ORIGINAL_CELLS_CHANGED:' + key)
                        self.assertTrue(original_metadata_preserved(logical, table, before_catalog[table], ddl.catalog(db, table)),
                                        'ORIGINAL_METADATA_CHANGED:' + key)
                        after_extras = table_extras(db, table)
                        after_extras['column_comments'] = [row for row in after_extras['column_comments'] if row['COLUMN_NAME'] in columns[table]]
                        self.assertEqual(extras[table], after_extras, 'COUNTER_OR_COMMENTS_CHANGED:' + key)
                finally:
                    db.close()
            _, current = input_inventory(bundle, files)
            current[str(Path(__file__))] = source.sha256(Path(__file__))
            self.assertEqual(current, inventory)
            result.update({'status': 'PASS', 'real_rows_loaded_before_ddl': 119200,
                'all_original_cells_and_primary_keys_preserved': True, 'last_idpag_counter_preserved': True,
                'original_comments_and_fixture_auto_increment_counters_preserved': True,
                'fixture_counters_are_not_original_dump_counter_restoration': True,
                'input_source_helpers_contracts_and_sql_revalidated': True, 'pinned_inputs': len(inventory),
                'new_canonical_tables_empty': True, 'canonical_ddl_replay_applied': 0,
                'new_historical_classification_fields_remain_null': True,
                'ddl_on_populated_original_rows_exercised': True, 'original_dump_triggers_restored': False})
        except Exception as error:
            code = error.args[0] if error.args and isinstance(error.args[0], int) else None
            result.update({'status': 'FAILED_REVIEW_REQUIRED', 'failed_phase': phase,
                           'error_class': type(error).__name__, 'mysql_error_code': code,
                           'not_claimed_as_pass': True})
            if error.args and isinstance(error.args[0], str) and re.fullmatch(r'[A-Z][A-Z0-9_:.]{1,180}', error.args[0]):
                result['technical_error_code'] = error.args[0]
            if report_path:
                private_io.write(Path(report_path), json.dumps(result, ensure_ascii=False, indent=2) + '\n')
            raise RuntimeError('POPULATED_DDL_REVIEW_REQUIRED:' + phase + ':' + str(code)) from None
        if report_path:
            private_io.write(Path(report_path), json.dumps(result, ensure_ascii=False, indent=2) + '\n')
        print(json.dumps({'status': 'PASS', 'real_rows_loaded_before_ddl': 119200,
            'original_enrollment_rows': 118621, 'original_counter_rows': 1,
            'all_original_cells_preserved': True, 'new_tables_empty': True,
            'canonical_ddl_replay_applied': 0, 'application_allowed': False}), flush=True)


class OriginalMetadataProjection(unittest.TestCase):
    def test_only_canonical_dni_widening_and_estat_engine_changes_are_accepted(self):
        before = {'table': {'ENGINE': 'InnoDB'}, 'columns': [
            {'COLUMN_NAME': 'ID', 'COLUMN_TYPE': 'int'},
            {'COLUMN_NAME': 'DNI', 'COLUMN_TYPE': 'varchar(10)'}], 'indexes': [], 'foreign_keys': [], 'checks': []}
        after = copy.deepcopy(before)
        after['columns'][1]['COLUMN_TYPE'] = 'varchar(30)'
        after['columns'].insert(1, {'COLUMN_NAME': 'NEW_NULLABLE', 'COLUMN_TYPE': 'varchar(2)'})
        self.assertTrue(original_metadata_preserved('web_dev', 'inscripcions', before, after))
        after['columns'][-1]['COLUMN_TYPE'] = 'varchar(31)'
        self.assertFalse(original_metadata_preserved('web_dev', 'inscripcions', before, after))
        before['table']['ENGINE'] = 'MyISAM'
        self.assertTrue(original_metadata_preserved('gestio_dev', 'estat', before, before | {'table': {'ENGINE': 'InnoDB'}}))

    def test_original_index_or_column_loss_is_not_hidden_by_new_objects(self):
        before = {'table': {}, 'columns': [{'COLUMN_NAME': 'ID', 'COLUMN_TYPE': 'int'}],
                  'indexes': [{'INDEX_NAME': 'PRIMARY', 'SEQ_IN_INDEX': 1}], 'foreign_keys': [], 'checks': []}
        after = copy.deepcopy(before)
        after['indexes'] = [{'INDEX_NAME': 'new', 'SEQ_IN_INDEX': 1}]
        self.assertFalse(original_metadata_preserved('web_dev', 'x', before, after))
        after = copy.deepcopy(before)
        after['columns'] = [{'COLUMN_NAME': 'new', 'COLUMN_TYPE': 'int'}]
        self.assertFalse(original_metadata_preserved('web_dev', 'x', before, after))


if __name__ == '__main__':
    unittest.main()
