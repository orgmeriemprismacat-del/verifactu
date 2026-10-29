#!/usr/bin/env python3
"""Collect declared-FK counts with the existing SELECT-only SQL diagnostic.

The caller owns the dedicated connection and writer quiescence. This module
executes SELECT only: no transactions, session mutation, migration or ledger.
The result covers declared physical FKs in one selected schema, never all
logical references or permission to apply/import/cut over.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import sys

import additive_schema_runner as ddl
import private_io

HERE = Path(__file__).resolve().parent
GENERATOR = HERE / '02_declared_fk_orphan_queries_readonly.sql'
GENERATOR_SHA256 = 'c23dcc20b9a3d1f8b328eafe098c04883e8dcb51bbea2b916c41badb0deb6c88'
FORMAT = 'PRISMA_DECLARED_FK_COLLECTION_V1'
DEV_SCHEMAS = frozenset({'web_dev', 'gestio_dev', 'intra_dev', 'sif_dev'})
UUID = re.compile(r'[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}\Z')
LAB = re.compile(r'migration_lab_[A-Za-z0-9_]+\Z')
# MySQL protocol SERVER_STATUS_IN_TRANS, also exposed by PyMySQL's constant.
IN_TRANSACTION = 1
SESSION_SQL = ('SELECT @@SESSION.autocommit AS autocommit, '
               '@@SESSION.foreign_key_checks AS foreign_key_checks, '
               '@@SESSION.unique_checks AS unique_checks')
CATALOG_FIELDS = frozenset({'TABLE_SCHEMA', 'TABLE_NAME', 'CONSTRAINT_NAME',
    'REFERENCED_TABLE_SCHEMA', 'REFERENCED_TABLE_NAME', 'fk_column_count',
    'relationship_kind', 'diagnostic_status', 'orphan_count_select'})
BLOCKED = frozenset({'OUTSIDE_SELECTED_SCHEMA_REVIEW', 'MATCH_OPTION_REVIEW',
                     'CONCAT_LIMIT_REVIEW'})


class Stop(RuntimeError):
    pass


def _sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def _implementation():
    paths = (Path(__file__), Path(ddl.__file__), Path(private_io.__file__), GENERATOR)
    return {str(path.relative_to(private_io.REPO)): _sha(path) for path in paths}


def _generator():
    raw = GENERATOR.read_bytes()
    if GENERATOR.is_symlink() or hashlib.sha256(raw).hexdigest() != GENERATOR_SHA256:
        raise Stop('DECLARED_FK_GENERATOR_SOURCE_CHANGED')
    statements = ddl.statements(raw.decode('utf8'))
    if len(statements) != 2 or not statements[0].startswith('SELECT ') or \
            not statements[1].startswith('WITH '):
        raise Stop('DECLARED_FK_GENERATOR_CONTRACT_CHANGED')
    return statements


def _single_row(db, query):
    rows = ddl.rows(db, query, ())
    if len(rows) != 1 or not isinstance(rows[0], dict):
        raise Stop('DECLARED_FK_SINGLE_RESULT_REQUIRED')
    return rows[0]


def _dedicated(db, identity_query, schema, server_uuid):
    status = getattr(db, 'server_status', None)
    if type(status) is not int or status & IN_TRANSACTION:
        raise Stop('DECLARED_FK_DEDICATED_AUTOCOMMIT_REQUIRED')
    actual = _single_row(db, identity_query)
    if set(actual) != {'selected_schema', 'server_uuid', 'mysql_version', 'concat_limit'} or \
            actual['selected_schema'] != schema or not isinstance(actual['server_uuid'], str) or \
            actual['server_uuid'].lower() != server_uuid or \
            not isinstance(actual['mysql_version'], str) or \
            type(actual['concat_limit']) is not int or actual['concat_limit'] < 1:
        raise Stop('DECLARED_FK_TARGET_IDENTITY_OR_GENERATOR_SESSION_DIFFERS')
    session = _single_row(db, SESSION_SQL)
    if set(session) != {'autocommit', 'foreign_key_checks', 'unique_checks'} or \
            any(type(value) is not int for value in session.values()) or \
            session['autocommit'] != 1 or \
            any(session[key] not in (0, 1) for key in ('foreign_key_checks', 'unique_checks')) or \
            getattr(db, 'server_status', 0) & IN_TRANSACTION:
        raise Stop('DECLARED_FK_DEDICATED_AUTOCOMMIT_REQUIRED')
    return {**actual, 'server_uuid': actual['server_uuid'].lower(), 'session': session}


def _catalog(db, query, schema):
    rows = ddl.rows(db, query, ())
    seen = set()
    for row in rows:
        if not isinstance(row, dict) or set(row) != CATALOG_FIELDS or row['TABLE_SCHEMA'] != schema or \
                row['relationship_kind'] != 'DECLARED_PHYSICAL_FOREIGN_KEY' or \
                type(row['fk_column_count']) is not int or row['fk_column_count'] < 1 or \
                any(not isinstance(row[key], str) or not row[key] for key in
                    ('TABLE_SCHEMA', 'TABLE_NAME', 'CONSTRAINT_NAME',
                     'REFERENCED_TABLE_SCHEMA', 'REFERENCED_TABLE_NAME')):
            raise Stop('DECLARED_FK_CATALOG_LAYOUT_INVALID')
        key = row['TABLE_SCHEMA'], row['TABLE_NAME'], row['CONSTRAINT_NAME']
        if key in seen:
            raise Stop('DECLARED_FK_CATALOG_DUPLICATED')
        seen.add(key)
        status, statement = row['diagnostic_status'], row['orphan_count_select']
        if status == 'QUERY_PREPARED_NOT_EXECUTED':
            if row['REFERENCED_TABLE_SCHEMA'] != schema or not isinstance(statement, str):
                raise Stop('DECLARED_FK_GENERATED_QUERY_SCOPE_INVALID')
            try:
                parts = ddl.statements(statement)
            except ddl.Stop:
                raise Stop('DECLARED_FK_GENERATED_COUNT_MUST_BE_SINGLE_SELECT') from None
            if len(parts) != 1 or not parts[0].startswith('SELECT '):
                raise Stop('DECLARED_FK_GENERATED_COUNT_MUST_BE_SINGLE_SELECT')
        elif status not in BLOCKED or statement is not None:
            raise Stop('DECLARED_FK_UNSUPPORTED_CATALOG_STATUS')
    return sorted(rows, key=lambda row: (row['TABLE_SCHEMA'], row['TABLE_NAME'], row['CONSTRAINT_NAME']))


def _target(expected_schema, expected_server_uuid):
    if not isinstance(expected_schema, str) or \
            (expected_schema not in DEV_SCHEMAS and LAB.fullmatch(expected_schema) is None):
        raise Stop('DECLARED_FK_NONPRODUCTION_SCHEMA_REQUIRED')
    if not isinstance(expected_server_uuid, str) or UUID.fullmatch(expected_server_uuid) is None:
        raise Stop('DECLARED_FK_EXPLICIT_SERVER_UUID_REQUIRED')
    return expected_server_uuid.lower()


def collect(db, expected_schema, expected_server_uuid, *, writers_quiesced=False):
    """Collect counts without treating an operator declaration as verified quiet."""
    if writers_quiesced is not True:
        raise Stop('DECLARED_FK_WRITERS_MUST_BE_QUIESCED')
    server_uuid = _target(expected_schema, expected_server_uuid)
    queries = _generator()
    implementation = _implementation()
    before_identity = _dedicated(db, queries[0], expected_schema, server_uuid)
    before = _catalog(db, queries[1], expected_schema)
    results = []
    for row in before:
        result = {
            'table': row['TABLE_NAME'], 'constraint': row['CONSTRAINT_NAME'],
            'parent_schema': row['REFERENCED_TABLE_SCHEMA'],
            'parent_table': row['REFERENCED_TABLE_NAME'],
            'fk_column_count': row['fk_column_count'],
            'query_sha256': None, 'orphan_rows': None,
            'status': row['diagnostic_status'],
        }
        statement = row['orphan_count_select']
        if statement is not None:
            result['query_sha256'] = hashlib.sha256(statement.encode('utf8')).hexdigest()
            count = _single_row(db, ddl.statements(statement)[0])
            if set(count) != {'constraint_name', 'orphan_rows'} or \
                    count['constraint_name'] != row['CONSTRAINT_NAME'] or \
                    type(count['orphan_rows']) is not int or count['orphan_rows'] < 0:
                raise Stop('DECLARED_FK_COUNT_RESULT_INVALID_OR_MISATTRIBUTED')
            result.update(status='COUNT_COLLECTED', orphan_rows=count['orphan_rows'])
        results.append(result)
    after = _catalog(db, queries[1], expected_schema)
    after_identity = _dedicated(db, queries[0], expected_schema, server_uuid)
    if before != after or before_identity != after_identity:
        raise Stop('DECLARED_FK_CATALOG_OR_SESSION_CHANGED_DURING_COLLECTION')
    if _implementation() != implementation or _sha(GENERATOR) != GENERATOR_SHA256:
        raise Stop('DECLARED_FK_IMPLEMENTATION_CHANGED_DURING_COLLECTION')
    complete = bool(before) and all(row['status'] == 'COUNT_COLLECTED' for row in results)
    known = sum(row['orphan_rows'] for row in results if row['orphan_rows'] is not None)
    checks_enabled = before_identity['session']['foreign_key_checks'] == 1 and \
        before_identity['session']['unique_checks'] == 1
    body = {
        'format': FORMAT, 'scope': 'VISIBLE_DECLARED_PHYSICAL_FKS_IN_ONE_SCHEMA_ONLY',
        'target': {'schema': expected_schema, 'server_uuid': server_uuid},
        'identity_observed_before_and_after': before_identity,
        'generator_sha256': GENERATOR_SHA256,
        'implementation_sha256': implementation,
        'catalog_before': {'sha256': ddl.digest(before), 'declared_fk_count': len(before)},
        'catalog_after': {'sha256': ddl.digest(after), 'declared_fk_count': len(after)},
        'by_constraint': results,
        'counted_fk_count': sum(row['status'] == 'COUNT_COLLECTED' for row in results),
        'unknown_fk_count': sum(row['orphan_rows'] is None for row in results),
        'physical_fk_scope_complete': complete,
        'metadata_visibility_automatically_verified': False,
        'schema_wide_fk_coverage_certified': False,
        'known_orphan_rows': known, 'orphan_rows_total': known if complete else None,
        'no_orphans_in_collected_scope': known == 0 if complete else None,
        'consistency_mode': 'DECLARED_WRITER_QUIESCENCE_ONLY',
        'writers_quiesced_declared': True, 'quiescence_automatically_verified': False,
        'cross_query_data_consistency_automatically_verified': False,
        'catalog_and_identity_stable': True, 'session_integrity_checks_enabled': checks_enabled,
        'zero_declared_fks_are_not_zero_orphans': True,
        'review_required': not complete or known > 0 or not checks_enabled,
        'sql_executed': 'SELECT_ONLY', 'data_writes_performed': False,
        'full_reference_orphan_postflight_complete': False,
        'historical_reconciliation_complete': False, 'ready_for_cutover': False,
        'application_allowed': False,
        'receipt_is_not_import_or_execution_authorization': True,
    }
    return {**body, 'report_sha256': ddl.digest(body)}


def _connection(schema):
    if schema in ('web_dev', 'intra_dev') or isinstance(schema, str) and LAB.fullmatch(schema):
        return ddl.connection(schema)
    if schema not in ('gestio_dev', 'sif_dev'):
        raise Stop('DECLARED_FK_NONPRODUCTION_SCHEMA_REQUIRED')
    # ddl.connection deliberately excludes these domains. The existing GESTIO
    # DDL adapter also sends SET time_zone, unnecessary for COUNT. This narrow
    # read-collector adapter uses the same private env contract without SET or
    # widening either shared write adapter's schema allowlist.
    if os.getenv('PRISMA_MIGRATION_DB_SOCKET'):
        raise Stop('DECLARED_FK_SOCKET_FOR_LAB_ONLY')
    options = {'database': schema, 'charset': 'utf8mb4', 'autocommit': True,
               'connect_timeout': 8, 'read_timeout': 30, 'write_timeout': 30}
    for field, suffix in (('host', 'HOST'), ('user', 'USER'), ('password', 'PASSWORD')):
        value = os.getenv('PRISMA_MIGRATION_DB_' + suffix)
        if not value:
            raise Stop('DECLARED_FK_PRIVATE_CREDENTIALS_REQUIRED')
        options[field] = value
    port = int(os.getenv('PRISMA_MIGRATION_DB_PORT', '3306'))
    if port < 1 or port > 65535:
        raise Stop('DECLARED_FK_PRIVATE_PORT_INVALID')
    import pymysql
    options.update(port=port, cursorclass=pymysql.cursors.DictCursor)
    return pymysql.connect(**options)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--schema', required=True)
    parser.add_argument('--expected-server-uuid', required=True)
    parser.add_argument('--writers-quiesced', action='store_true',
                        help='Operator declaration only; the collector cannot stop other writers')
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    db = None
    try:
        raw = args.out_private
        path = private_io.outside(raw)
        if raw.is_symlink() or path.exists():
            raise Stop('DECLARED_FK_NEW_PRIVATE_OUTPUT_REQUIRED')
        _target(args.schema, args.expected_server_uuid)
        if not args.writers_quiesced:
            raise Stop('DECLARED_FK_WRITERS_MUST_BE_QUIESCED')
        db = _connection(args.schema)
        report = collect(db, args.schema, args.expected_server_uuid, writers_quiesced=True)
        private_io.write(path, json.dumps(report, indent=2, ensure_ascii=False) + '\n')
        print(json.dumps({'collected': True, 'declared_fk_count': report['catalog_before']['declared_fk_count'],
                          'scope': report['scope'],
                          'physical_fk_scope_complete': report['physical_fk_scope_complete'],
                          'metadata_visibility_automatically_verified': False,
                          'schema_wide_fk_coverage_certified': False,
                          'review_required': report['review_required'], 'application_allowed': False}))
        return 2 if report['review_required'] else 0
    except Exception:
        print('DECLARED_FK_COLLECTION_BLOCKED_REVIEW_PRIVATE_INPUTS', file=sys.stderr)
        return 2
    finally:
        if db is not None:
            db.close()


if __name__ == '__main__':
    raise SystemExit(main())
