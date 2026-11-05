#!/usr/bin/env python3
"""Opt-in MySQL assay of canonical INTRA SELECT diagnostics, synthetic rows only.

Uses the existing source-DDL restore, SQL tokenizer and typed readback helpers.
Creates one NEW migration_lab_c24_intra_* schema; it never drops or resets it.
No ledger, ETL, RBAC writer, fiscal service, credentials or original data replay.
The three production SQL files are executed after an exact, test-only schema
replacement; their only other substitution is the documented as-of input.
All detailed results, synthetic dumps and fingerprints stay outside Git.
"""
from __future__ import annotations

import argparse
from collections import Counter
from datetime import date, datetime
from decimal import Decimal
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import traceback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
sys.path.insert(0, str(HERE))
import additive_schema_runner as ddl
import dump_schema
import private_io
import reconcile_nonfiscal_source_lineage as lineage
import test_private_four_db_support as support
from test_current_reference_postflight import write_dump
sys.path.insert(0, str(HERE.parent))
import prepare_intra_rbac_backfill as rbac

SQL = {
    'data': REPO / 'intranet/database/diagnostics/2026_10_29_intra_dev_data_postflight_readonly.sql',
    'rbac': REPO / 'intranet/database/diagnostics/2026_10_29_intra_dev_rbac_readonly.sql',
    'temporal': HERE / 'intra_dev/10_nonfiscal_integrity_prepostflight_readonly.sql',
}
METRICS = (
    'entity_rows', 'responsible_version_rows', 'responsible_group_values',
    'multiversion_group_values', 'unqualified_window_group_values',
    'entity_missing_group_rows', 'entity_group_id_review_rows',
    'responsible_group_id_review_rows', 'invalid_window_rows',
    'reversed_window_rows', 'entity_unqualified_window_rows',
    'entity_no_active_candidate_rows', 'entity_one_active_candidate_rows',
    'entity_multiple_active_candidate_rows', 'strict_overlap_pairs',
    'inclusive_boundary_touch_pairs',
)
NEW = ('intra_user_role', 'intra_apartat_permission', 'intra_role_permission',
       'intra_sif_action_journal', 'notificacions', 'notificacions_usuaris')
FIXED_TIME = '2026-01-01 00:00:00'


def check(value, message):
    if not value:
        raise AssertionError(message)


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def serial(value):
    if isinstance(value, (datetime, date, Decimal)):
        return str(value)
    if isinstance(value, bytes):
        return {'bytes_hex': value.hex()}
    raise TypeError(type(value).__name__)


def save(path, value):
    """Atomic private receipt; never overwrites an existing final artifact."""
    path = private_io.outside(Path(path))
    check(not path.exists(), 'ARTIFACT_ALREADY_EXISTS')
    temp = path.with_name(path.name + '.pending')
    private_io.write(temp, json.dumps(value, indent=2, sort_keys=True, default=serial) + '\n')
    os.replace(temp, path)


def pins():
    names = {
        Path(__file__), *SQL.values(),
        HERE / 'additive_schema_runner.py', HERE / 'dump_schema.py',
        HERE / 'private_io.py', HERE / 'test_private_four_db_support.py',
        HERE / 'prepare_gestio_estat_engine.py', HERE / 'prepare_idpag_sequence_schema.py',
        HERE / 'nonfiscal_batch_runner.py', HERE / 'reconcile_nonfiscal_source_lineage.py',
        HERE / 'generate_private_commercial_delta.py', HERE / 'sif_snapshot.py',
        HERE / 'test_current_reference_postflight.py',
        HERE / 'test_reconcile_nonfiscal_source_lineage.py',
        HERE / 'source_snapshots_2026_10_29.json', HERE.parent / 'prepare_intra_rbac_backfill.py',
        HERE / 'idpag_allocator_contract.py', HERE / 'reconcile_current_references.py',
        HERE / 'audit_existing_bridges.py',
    }
    return {str(path.relative_to(REPO)): sha(path) for path in sorted(names)}


def snapshot(db):
    tables = ddl.rows(db, 'SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                         'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME', ())
    material = {}
    for row in tables:
        table = row['TABLE_NAME']
        columns = ddl.rows(db, 'SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE '
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND CONSTRAINT_NAME='PRIMARY' "
            'ORDER BY ORDINAL_POSITION', (table,))
        check(columns, 'FIXTURE_TABLE_HAS_NO_PRIMARY_KEY')
        material[table] = {'metadata': ddl.catalog(db, table),
                          'auto_increment': row['AUTO_INCREMENT'],
                          'data': support.ordered_readback(db, table, [c['COLUMN_NAME'] for c in columns])}
    triggers = ddl.rows(db, 'SELECT TRIGGER_NAME,ACTION_STATEMENT,ACTION_TIMING,EVENT_MANIPULATION '
        'FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME', ())
    return {'tables': material, 'triggers': triggers}


def qualify(raw, schema):
    check(re.fullmatch(r'migration_lab_c24_intra_[0-9a-f]{32}', schema), 'EXACT_LAB_SCHEMA_REQUIRED')
    # No SQL is routed to the protected logical database, including metadata filters.
    changed = raw.replace('intra_dev.', ddl.ident(schema) + '.')
    changed = changed.replace("TABLE_SCHEMA='intra_dev'", "TABLE_SCHEMA='" + schema + "'")
    check(not re.search(r'\b(?:web_dev|gestio_dev|intra_dev|sif_dev)\s*\.', changed, re.I),
          'PROTECTED_QUALIFIER_REMAINS')
    check(not re.search(r"TABLE_SCHEMA\s*=\s*['\"](?:web_dev|gestio_dev|intra_dev|sif_dev)['\"]", changed, re.I),
          'PROTECTED_METADATA_SCHEMA_REMAINS')
    return changed


def statements(raw, schema):
    result = ddl.statements(qualify(raw, schema))
    check(result and all(re.match(r'^(?:SELECT|WITH)\b', sql, re.I) for sql in result),
          'DIAGNOSTIC_SELECT_ONLY_REQUIRED')
    return result


def readonly(db, queries, output):
    before = snapshot(db)
    result = []
    # The driver and MySQL both enforce a read-only transaction during diagnostics.
    with db.cursor() as cur:
        cur.execute('SET TRANSACTION READ ONLY')
        cur.execute('START TRANSACTION')
        try:
            for query in queries:
                cur.execute(query)
                rows = list(cur.fetchall())
                cur.execute('SHOW WARNINGS')
                warnings = list(cur.fetchall())
                result.append({'rows': rows, 'warnings': warnings})
        finally:
            cur.execute('ROLLBACK')
    after = snapshot(db)
    check(before == after, 'DIAGNOSTIC_CHANGED_FIXTURE_DATA_OR_METADATA')
    save(output, {'before': before, 'after': after, 'results': result,
                  'read_only_transaction': True, 'unchanged': True})
    return result


def insert(db, table, rows):
    for row in rows:
        names = list(row)
        with db.cursor() as cur:
            cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' + ','.join(map(ddl.ident, names)) +
                        ') VALUES (' + ','.join(['%s'] * len(names)) + ')', tuple(row[n] for n in names))


def common_fixture(db):
    insert(db, 'rols', [{'ID': n, 'ROL': 'TECHNICAL_FIXTURE', 'ANTIBUG': FIXED_TIME}
                        for n in (1, 10, 11, 12, 72)])
    lists = ('1|1|999|999|01|01|1 |1 ', '1|1\n| 1|1|1\t', '', None)
    insert(db, 'usuaris', [{'ID': 101 + n, 'USUARI': 'TECHNICAL_FIXTURE_' + str(n),
            'ROLS': roles, 'NOM': '', 'ANTIBUG': FIXED_TIME} for n, roles in enumerate(lists)])
    insert(db, 'apartats', [{'ID': 201, 'ICONA': '', 'NOM': '', 'URL': '', 'ORDRE': 1,
        'ROLS_VISUALITZAR': '1|1|999|999|01|01', 'ROLS_EDITAR': '1|1 |1 |1',
        'ROLS_ENVIAR_MSG': '1\n|1\n|1', 'ANTIBUG': FIXED_TIME}])
    insert(db, 'funcionalitats', [{'ID': 301, 'ID_APARTAT_FUNCIO': 201,
        'ROLS': '1|1|999|999', 'ORDRE': 1, 'ANTIBUG': FIXED_TIME}])
    insert(db, 'intra_user_role', [{'USUARI_ID': 101, 'ROL_ID': 1, 'ASSIGNED_AT': FIXED_TIME}])
    insert(db, 'intra_apartat_permission', [{'ROL_ID': 1, 'APARTAT_ID': 201,
        'PERMISSION': 'READ', 'CREATED_AT': FIXED_TIME}])
    insert(db, 'intra_role_permission', [{'ROL_ID': 1, 'FUNCIONALITAT_ID': 301,
        'PERMISSION': 'READ', 'CREATED_AT': FIXED_TIME}])
    # Retained synthetic history is fixture material, never generated through a circuit.
    insert(db, 'intra_sif_action_journal', [{'ID': 401,
        'REQUEST_UUID': '00000000-0000-4000-8000-000000000401', 'USUARI_ID': 101,
        'ACTION_CODE': 'TECHNICAL_FIXTURE', 'SOURCE_KIND': 'TECHNICAL_FIXTURE',
        'SOURCE_ID': 'TECHNICAL_FIXTURE', 'IDEMPOTENCY_KEY': 'TECHNICAL_FIXTURE',
        'SNAPSHOT_SHA256': 'a' * 64, 'STATUS': 'SUCCEEDED',
        'CREATED_AT': FIXED_TIME, 'UPDATED_AT': FIXED_TIME}])
    insert(db, 'notificacions', [{'ID': 501,
        'UUID_NOTIFICACIO': '00000000-0000-4000-8000-000000000501',
        'ORIGEN_SISTEMA': 'TECHNICAL_FIXTURE', 'ID_EVENT_ORIGEN': 'TECHNICAL_FIXTURE',
        'CATEGORIA': 'TECHNICAL_FIXTURE', 'TITOL': '', 'MISSATGE': '',
        'OCCURRED_AT': FIXED_TIME, 'CREATED_AT': FIXED_TIME, 'UPDATED_AT': FIXED_TIME}])
    insert(db, 'notificacions_usuaris', [{'NOTIFICACIO_ID': 501, 'USUARI_ID': 101,
                                         'ASSIGNADA_AT': FIXED_TIME}])
    insert(db, 'motiu_canvi', [{'ID': 601, 'ID_INSC': 1, 'ANTIBUG': 1}])


def temporal_input(raw, value):
    marker = 'SELECT NULL AS as_of_text'
    check(raw.count(marker) == 1, 'CANONICAL_EXPLICIT_RAW_ASOF_INPUT_REQUIRED')
    literal = 'NULL' if value is None else "'" + value.replace("'", "''") + "'"
    return raw.replace(marker, 'SELECT ' + literal + ' AS as_of_text')


def dump_temporal(path, entities, versions):
    data = {'entitats': [], 'entitats_resp': []}
    for table, items in (('entitats', entities), ('entitats_resp', versions)):
        for item in items:
            data[table].append({k: 'NULL' if v is None else str(v) if isinstance(v, int)
                               else "'" + v.replace("'", "''") + "'" for k, v in item.items()})
    write_dump(path, data, lineage.INTRA_ENTITY_FIELDS)
    os.chmod(path, 0o600)


def run(args):
    root = private_io.outside(args.output_dir.resolve())
    root.mkdir(mode=0o700)
    check(args.confirm == 'RUN_NEW_SYNTHETIC_INTRA_READONLY_ASSAY', 'EXPLICIT_CONFIRM_REQUIRED')
    check(re.fullmatch(r'migration_lab_c24_intra_[0-9a-f]{32}', args.schema), 'NEW_LAB_SCHEMA_REQUIRED')
    source = private_io.outside(args.target_snapshot.resolve())
    expected = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']['intra_dev']['sha256']
    check(sha(source) == expected, 'PINNED_SOURCE_DDL_REQUIRED')
    before_pins = pins()
    save(root / 'source-pins-before.json', before_pins)
    os.environ['PRISMA_MIGRATION_DB_SOCKET'] = str(args.socket)
    import pymysql
    server = pymysql.connect(unix_socket=str(args.socket), user='root', autocommit=True,
                             cursorclass=pymysql.cursors.DictCursor)
    try:
        ident = ddl.rows(server, 'SELECT VERSION() AS version,@@server_uuid AS uuid,@@skip_networking AS skip_networking', ())[0]
        check(ident == {'version': '8.0.40', 'uuid': args.expected_server_uuid, 'skip_networking': 1}, 'LAB_IDENTITY_MISMATCH')
        check(not ddl.rows(server, 'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=%s', (args.schema,)), 'SCHEMA_ALREADY_EXISTS')
        with server.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(args.schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
    finally:
        server.close()
    db = support.restore_lab_schema('intra_dev', args.schema, source)
    try:
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        check(len(snapshot(db)['tables']) == 17, 'SOURCE_FIXTURE_MUST_HAVE_EXACTLY_17_TABLES')
        common_fixture(db)
        data = readonly(db, statements(SQL['data'].read_text(), args.schema), root / 'data-readback.json')
        counts = {row['relation_name']: row for row in data[0]['rows']}
        for table in NEW:
            check(counts[table]['rows_present'] == 1 and counts[table]['rows_in_original'] is None, 'NEW_TABLE_NULL_SOURCE_OR_HISTORY_MISMATCH')
        check(len(counts) == 17, 'ALL_SOURCE_TABLE_COUNTS_REQUIRED')
        roles = readonly(db, statements(SQL['rbac'].read_text(), args.schema), root / 'rbac-readback.json')
        token_rows = roles[2]['rows']
        known = {r['ID'] for r in ddl.rows(db, 'SELECT ID FROM rols', ())}
        origins = [('USUARI', 'usuaris', 'ROLS'), ('FUNCIONALITAT', 'funcionalitats', 'ROLS'),
                   ('APARTAT_READ', 'apartats', 'ROLS_VISUALITZAR'),
                   ('APARTAT_WRITE', 'apartats', 'ROLS_EDITAR'),
                   ('APARTAT_SEND_MESSAGE', 'apartats', 'ROLS_ENVIAR_MSG')]
        owner = {}
        for origin, table, field in origins:
            totals = {'invalid': 0, 'unknown': 0, 'repeated': 0}
            expected_tokens = {}
            for row in ddl.rows(db, 'SELECT ID,' + ddl.ident(field) + ' AS tokens FROM ' + ddl.ident(table), ()):
                review = []
                rbac.role_tokens(row['tokens'], 'TECHNICAL_RESOURCE', known, allow_partial=True, review=review)
                for issue in review:
                    for key in totals:
                        totals[key] += issue[key]
                # The existing owner classifies each literal token; the native
                # SQL aggregation must also conserve VALID and repeated totals.
                for token, occurrences in Counter((row['tokens'] or '').split('|') if row['tokens'] else []).items():
                    issue = []
                    found = rbac.role_tokens(token, 'TECHNICAL_TOKEN', known, allow_partial=True, review=issue)
                    status = ('VALID' if occurrences == 1 else 'REPEATED_TOKEN') if found else (
                        'INVALID_TOKEN' if issue[0]['invalid'] else 'UNKNOWN_ROLE_ID')
                    record = expected_tokens.setdefault(status, {'token_count': 0, 'resources': set(), 'repeated_extra_tokens': 0})
                    record['token_count'] += occurrences
                    record['resources'].add(row['ID'])
                    record['repeated_extra_tokens'] += occurrences - 1 if status == 'REPEATED_TOKEN' else 0
            aggregate = {r['token_status']: r for r in token_rows if r['origin'] == origin}
            expected_aggregate = {status: {'token_count': r['token_count'], 'affected_resources': len(r['resources']),
                                          'repeated_extra_tokens': r['repeated_extra_tokens']}
                                  for status, r in expected_tokens.items()}
            actual_aggregate = {status: {key: int(r[key]) for key in (
                'token_count', 'affected_resources', 'repeated_extra_tokens')} for status, r in aggregate.items()}
            check(actual_aggregate == expected_aggregate, 'MYSQL_OWNER_RBAC_ALL_CLASSIFICATIONS_MISMATCH')
            for status, key in (('INVALID_TOKEN', 'invalid'), ('UNKNOWN_ROLE_ID', 'unknown')):
                check(int(aggregate.get(status, {}).get('token_count', 0)) == totals[key], 'MYSQL_OWNER_RBAC_LITERAL_MISMATCH')
            check(int(aggregate.get('REPEATED_TOKEN', {}).get('repeated_extra_tokens', 0)) == totals['repeated'], 'MYSQL_OWNER_RBAC_REPEAT_MISMATCH')
            owner[origin] = totals
        raw = SQL['temporal'].read_text()
        temporal = []
        # Cumulative rows avoid any deletion/reset: each independent reference
        # dump contains exactly the current synthetic dataset.
        entities, versions = [], []
        scenarios = [
            ('empty', [], [], [None, '0000-00-00 00:00:00', '2026-02-30 00:00:00', '2026-13-01 00:00:00', '2026-01-10 00:00:00']),
            ('inclusive', [{'ID': n, 'ID_RESP': g} for n, g in ((1, 7), (2, 8), (3, 9), (4, 10))], [
                {'ID': 21, 'ID_RESP': 7, 'DATAI': '2026-01-01 00:00:00', 'DATAF': '2026-01-10 00:00:00'},
                {'ID': 22, 'ID_RESP': 7, 'DATAI': '2026-01-10 00:00:00', 'DATAF': '2026-01-20 00:00:00'},
                {'ID': 23, 'ID_RESP': 7, 'DATAI': '2026-01-05 00:00:00', 'DATAF': '2026-01-08 00:00:00'},
                {'ID': 24, 'ID_RESP': 8, 'DATAI': '2026-01-10 00:00:00', 'DATAF': None},
                {'ID': 25, 'ID_RESP': 10, 'DATAI': '2026-01-01 00:00:00', 'DATAF': '2026-01-02 00:00:00'}],
                [None, '2026-01-01 00:00:00', '2026-01-08 00:00:00', '2026-01-08 00:00:00.000001',
                 '2026-01-10 00:00:00', '2026-01-10 00:00:00.000001', '2026-01-20 00:00:00', '2026-01-20 00:00:00.000001']),
            ('invalid_groups', [{'ID': 7, 'ID_RESP': 0}, {'ID': 8, 'ID_RESP': -1}], [
                {'ID': 28, 'ID_RESP': 0, 'DATAI': '2026-01-01 00:00:00', 'DATAF': None},
                {'ID': 29, 'ID_RESP': -1, 'DATAI': '2026-01-01 00:00:00', 'DATAF': None}], ['2026-01-10 00:00:00']),
            ('invalid_windows', [{'ID': 5, 'ID_RESP': 11}, {'ID': 6, 'ID_RESP': 12}], [
                {'ID': 26, 'ID_RESP': 11, 'DATAI': '0000-00-00 00:00:00', 'DATAF': None},
                {'ID': 27, 'ID_RESP': 12, 'DATAI': '2026-01-20 00:00:00', 'DATAF': '2026-01-01 00:00:00'}], ['2026-01-10 00:00:00']),
            ('invalid_calendar_window', [{'ID': 9, 'ID_RESP': 13}], [
                {'ID': 30, 'ID_RESP': 13, 'DATAI': '2026-02-30 00:00:00', 'DATAF': None}], ['2026-01-10 00:00:00']),
        ]
        for name, added_entities, added_versions, asofs in scenarios:
            mode = 'ALLOW_INVALID_DATES' if name == 'invalid_calendar_window' else 'STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'
            with db.cursor() as cur:
                cur.execute('SET SESSION sql_mode=%s', (mode,))
            insert(db, 'entitats', [{**r, 'ANTIBUG': FIXED_TIME} for r in added_entities])
            insert(db, 'entitats_resp', [{**r, 'NOM': '', 'COGNOMS': '', 'CORREU': '', 'ANTIBUG': FIXED_TIME} for r in added_versions])
            entities += added_entities
            versions += added_versions
            dump = root / (name + '-synthetic.sql')
            dump_temporal(dump, entities, versions)
            for n, value in enumerate(asofs):
                result = readonly(db, statements(temporal_input(raw, value), args.schema), root / (name + '-' + str(n) + '-readback.json'))[-1]['rows']
                check(len(result) == 1, 'TEMPORAL_SINGLE_ROW_REQUIRED')
                actual = result[0]
                if value is None:
                    check(actual['diagnostic_status'] == 'NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED', 'NULL_ASOF_STATUS')
                    check(all(actual[k] is None for k in METRICS), 'NULL_ASOF_COUNTS_MUST_BE_NULL')
                    temporal.append({'case': name, 'parameter': 'OMITTED', 'null_metrics': len(METRICS)})
                    continue
                try:
                    expected_report = lineage.intra_entity_temporal_diagnostics(dump, value)
                except lineage.Stop:
                    check(actual['diagnostic_status'] == 'INVALID_AS_OF_LITERAL_REVIEW', 'INVALID_ASOF_STATUS')
                    check(all(actual[k] is None for k in METRICS), 'INVALID_ASOF_COUNTS_MUST_BE_NULL')
                    temporal.append({'case': name, 'parameter': 'INVALID', 'null_metrics': len(METRICS)})
                    continue
                for key in METRICS:
                    check(actual[key] == expected_report['counts'][key], 'MYSQL_PYTHON_TEMPORAL_MISMATCH:' + name + ':' + key)
                unqualified = any(expected_report['counts'][key] for key in (
                    'entity_group_id_review_rows', 'responsible_group_id_review_rows',
                    'entity_unqualified_window_rows', 'invalid_window_rows', 'reversed_window_rows'))
                check(actual['diagnostic_status'] == ('UNQUALIFIED_REVIEW' if unqualified else
                      'PHP_REFERENCE_REVIEW_ONLY_NOT_FK_OR_FISCAL_CONFIRMATION'), 'TEMPORAL_STATUS_MISMATCH')
                check(actual['timezone_authority'] == expected_report['timezone_authority'], 'TIMEZONE_AUTHORITY_MISMATCH')
                temporal.append({'case': name, 'metrics_crosschecked': len(METRICS),
                                 'status': actual['diagnostic_status'], 'counts': expected_report['counts']})
                if name == 'inclusive' and value == '2026-01-10 00:00:00':
                    check((actual['entity_multiple_active_candidate_rows'], actual['strict_overlap_pairs'],
                           actual['inclusive_boundary_touch_pairs']) == (1, 1, 1), 'INCLUSIVE_BOUNDARY_FIXTURE_FACTS')
            if name == 'invalid_groups':
                # Isolate the next window gate using only these four new
                # synthetic fixture cells, outside every diagnostic transaction.
                # No historical row or source dump exists in this new schema.
                with db.cursor() as cur:
                    for table, identifier, old, new in (
                        ('entitats', 7, 0, 14), ('entitats', 8, -1, 15),
                        ('entitats_resp', 28, 0, 14), ('entitats_resp', 29, -1, 15)):
                        cur.execute('UPDATE ' + ddl.ident(table) + ' SET ID_RESP=%s,ANTIBUG=%s WHERE ID=%s AND ID_RESP=%s',
                                    (new, FIXED_TIME, identifier, old))
                        check(cur.rowcount == 1, 'EXACT_SYNTHETIC_FIXTURE_UPDATE_REQUIRED')
                for items in (entities, versions):
                    for row in items:
                        if row['ID_RESP'] in (0, -1):
                            row['ID_RESP'] = 14 if row['ID_RESP'] == 0 else 15
        final = snapshot(db)
        check(len(final['tables']) == 17 and all('migration' not in t for t in final['tables']), 'NO_MIGRATION_LEDGER_ALLOWED')
        check(pins() == before_pins and sha(source) == expected, 'INPUT_OR_IMPLEMENTATION_CHANGED_DURING_ASSAY')
        save(root / 'source-pins-after.json', pins())
        result = {'format': 'PRISMA_INTRA_READONLY_MYSQL_SYNTHETIC_V1', 'status': 'PASS',
            'server_identity': ident, 'source_ddl_sha256': expected, 'tables': 17,
            'source_data_loaded': False, 'synthetic_only': True, 'ledger_or_seed_executed': False,
            'production_or_dev_connection': False, 'source_code_pins': before_pins,
            'new_tables_original_count_null': len(NEW), 'existing_history_nonempty_and_preserved': True,
            'rbac_owner_crosschecks': owner, 'temporal': temporal,
            'temporal_metrics_per_qualified_parameter': len(METRICS),
            'diagnostic_statements': {name: len(statements(path.read_text(), args.schema)) for name, path in SQL.items()},
            'every_diagnostic_executed_in_readonly_transaction': True,
            'data_metadata_counters_preserved_around_every_diagnostic': True,
            'synthetic_group_fixture_updates_between_readonly_cases': 4,
            'physical_not_null_and_int_contract_limits': ['NULL DATAI and NULL ID_RESP cannot be inserted in canonical source DDL',
                'out-of-range or quoted INT identities belong to dump-literal tests, not physical-schema coercion'],
            'final_fixture_rows': sum(v['data']['rows'] for v in final['tables'].values()),
            'remaining_review_required': True, 'full_migration_or_hosting_validated': False}
        save(root / 'final-state-private.json', final)
        save(root / 'result.json', result)
        return result
    finally:
        db.close()


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--schema', required=True)
    p.add_argument('--target-snapshot', type=Path, required=True)
    p.add_argument('--socket', type=Path, required=True)
    p.add_argument('--expected-server-uuid', required=True)
    p.add_argument('--output-dir', type=Path, required=True)
    p.add_argument('--confirm', required=True)
    args = p.parse_args()
    try:
        result = run(args)
        print(json.dumps({'status': result['status'], 'tables': result['tables'],
                          'temporal_parameters': len(result['temporal']),
                          'source_data_loaded': False, 'result_sha256': sha(args.output_dir / 'result.json')}))
        return 0
    except Exception as error:
        root = private_io.outside(args.output_dir.resolve())
        if root.is_dir() and not (root / 'failure.json').exists():
            save(root / 'failure.json', {'status': 'FAIL', 'error_type': type(error).__name__,
                                      'error': str(error), 'traceback': traceback.format_exc(),
                                      'pins_at_failure': pins()})
        print(json.dumps({'status': 'FAIL', 'error_type': type(error).__name__, 'error': str(error)}))
        return 1


if __name__ == '__main__':
    raise SystemExit(main())
