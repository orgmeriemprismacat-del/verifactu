#!/usr/bin/env python3
"""Real MySQL integration check, only on fresh migration_lab_* schemas.

The supplied dump is read only for its pinned DDL. No dump row is imported.
Synthetic fixtures stay in the isolated lab. No DROP/TRUNCATE or network DB.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import sys
import uuid

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
sys.path.insert(0, str(REPO / 'scripts/migration/4bd-2026-10-29'))
import additive_schema_runner as ddl
import dump_schema
import prepare_idpag_sequence_schema as singleton
import pymysql

SOURCE_SHA = 'a2eed15fd013794088d3e9ed2e48a5c954c445c6b4de94606876d5e55bd0f4f3'


def execute(db, sql, args=None):
    with db.cursor() as cur:
        cur.execute(sql, args)


def table_count(db):
    return ddl.rows(db, 'SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()', ())[0]['n']


def hash_rows(db, table, columns):
    # Legacy metadata has literal column names such as `OBS CERT` and `DATA PAG`.
    # These names come from this lab's pinned catalog, never caller input.
    records = ddl.rows(db, 'SELECT ' + ','.join('`' + c.replace('`', '``') + '`' for c in columns)
                       + ' FROM ' + ddl.ident(table) + ' ORDER BY ID', ())
    return hashlib.sha256(json.dumps(records, sort_keys=True, default=str).encode()).hexdigest()


def fresh(socket, statements):
    schema = 'migration_lab_web_structure_' + uuid.uuid4().hex[:16]
    admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
    try:
        execute(admin, 'CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    finally:
        admin.close()
    db = ddl.connection(schema)
    try:
        execute(db, "SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'")
        for sql in statements:
            execute(db, sql)
        assert table_count(db) == 68
    finally:
        db.close()
    # DDL restoration's permissive mode is not the canonical trigger environment.
    return schema, ddl.connection(schema)


def fixture(db, wide=False):
    if wide:
        execute(db, "ALTER TABLE inscripcions MODIFY COLUMN DNI VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'LAB' COMMENT 'synthetic preserved comment'")
    value = 'LAB_DOCUMENT_WITH_FORTY_CHARACTERS_0000000000' if wide else 'LAB000001'
    fields = ['ID','ANY','MES','CURS','DATA_INSC','NOM','COGNOMS','CORREU','DNI',
              'Poblacio','TELEFON','A_PAGAR','usuari','IDPAG']
    values = [810001,2026,'10','LAB','2026-10-01 00:00:00','SYNTHETIC','LAB',
              'migration-fixture@example.invalid',value,'LAB','000000000',25,900001,710001]
    execute(db, 'INSERT INTO inscripcions (' + ','.join(ddl.ident(x) for x in fields) + ') VALUES ('
            + ','.join(['%s'] * len(fields)) + ')', values)
    values[0] = 810002
    values[8] = 'LAB000002'
    execute(db, 'INSERT INTO inscripcions (' + ','.join(ddl.ident(x) for x in fields) + ') VALUES ('
            + ','.join(['%s'] * len(fields)) + ')', values)
    execute(db, 'INSERT INTO descomptes (ID,ID_PREU,TIPUS,MES,CURS,PERCENTATGE,PREU,ORDRE) '
                'VALUES (910001,1,99,%s,%s,0,0,1)', ('TOTS','LAB'))
    execute(db, 'INSERT INTO idpag_sequence (ID,LAST_IDPAG) VALUES (1,710010)')
    return {table: [c['COLUMN_NAME'] for c in ddl.catalog(db, table)['columns']]
            for table in ('inscripcions','descomptes','idpag_sequence')}


def ordinary(socket, statements, wide=False):
    schema, db = fresh(socket, statements)
    try:
        columns = fixture(db, wide)
        before = {table: hash_rows(db, table, cols) for table, cols in columns.items()}
        dni_before = ddl.rows(db, "SELECT CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME,COLUMN_DEFAULT,COLUMN_COMMENT "
                             "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='DNI'", ())[0]
        contract = ddl.load_contract('web')
        pre = ddl.plan(db, contract)
        assert not pre['review_required'], [o['id'] for o in pre['operations'] if o['state']=='REVIEW']
        assert all(o['state']=='PENDING' for o in pre['operations'])
        result = ddl.apply(db, contract, pre)
        assert result['applied'] == 34 and result['already_present'] == 0
        assert table_count(db) == 89
        check_before = singleton.plan(db)
        assert check_before['state'] == 'PENDING'
        check_result = singleton.apply(db, check_before, writers_quiesced=True)
        assert check_result['applied'] is True
        replay = ddl.apply(db, contract, ddl.plan(db, contract))
        assert replay['applied'] == 0 and replay['already_present'] == 34
        check_replay = singleton.apply(db, singleton.plan(db), writers_quiesced=True)
        assert check_replay['applied'] is False
        after = {table: hash_rows(db, table, cols) for table, cols in columns.items()}
        assert before == after
        nulls = ddl.rows(db, 'SELECT COUNT(*) AS n FROM inscripcions WHERE USOC_PAYMENT_MODEL IS NULL '
                         'AND TIPUS_DOCUMENT IS NULL AND PAIS_EMISSOR_DOCUMENT IS NULL', ())[0]['n']
        assert nulls == 2
        dni_after = ddl.rows(db, "SELECT CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME,COLUMN_DEFAULT,COLUMN_COMMENT "
                            "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='DNI'", ())[0]
        assert dni_after == {**dni_before, 'CHARACTER_MAXIMUM_LENGTH': max(30, dni_before['CHARACTER_MAXIMUM_LENGTH'])}
        # Every packaged phpMyAdmin diagnostic actually parses and executes here.
        queries = 0
        for filename in ('00_prepostflight_readonly.sql','06_idpag_prepostflight_readonly.sql'):
            for sql in ddl.statements((HERE / filename).read_text()):
                assert sql.lstrip().upper().startswith('SELECT ')
                ddl.rows(db, sql, ())
                queries += 1
        return {'schema': schema, 'tables_before': 68, 'tables_after': 89,
                'ddl_statements_restored': len(statements), 'additive_applied': result['applied'],
                'additive_replay_applied': replay['applied'], 'singleton_check_applied': True,
                'singleton_check_replay_applied': check_replay['applied'],
                'existing_synthetic_rows': 4, 'existing_row_values_preserved': before == after,
                'shared_idpag_preserved': True, 'new_historical_fields_remain_null': True,
                'dni_width_before': dni_before['CHARACTER_MAXIMUM_LENGTH'],
                'dni_width_after': dni_after['CHARACTER_MAXIMUM_LENGTH'],
                'dni_collation_default_comment_preserved': True,
                'readonly_statements_executed': queries}
    finally:
        db.close()


def divergent(socket, statements):
    schema, db = fresh(socket, statements)
    try:
        execute(db, 'ALTER TABLE inscripcions ADD COLUMN USOC_PAYMENT_MODEL INT NULL')
        contract = ddl.load_contract('web')
        pre = ddl.plan(db, contract)
        assert pre['review_required']
        assert [o['id'] for o in pre['operations'] if o['state']=='REVIEW'] == ['alter:2026_10_15_usoc_payment_model.sql']
        try:
            ddl.apply(db, contract, pre)
        except ddl.Stop as exc:
            assert str(exc) == 'DIVERGENT_OR_PARTIAL_SCHEMA'
        else:
            raise AssertionError('Divergent physical schema was accepted')
        assert table_count(db) == 68
        return {'schema': schema, 'review_operations': 1, 'blocked_before_first_ddl': True,
                'tables_before': 68, 'tables_after': 68}
    finally:
        db.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--dump', type=Path, required=True)
    parser.add_argument('--socket', required=True)
    parser.add_argument('--report', type=Path, required=True)
    args = parser.parse_args()
    if not Path(args.socket).is_socket():
        raise RuntimeError('LOCAL_LAB_SOCKET_REQUIRED')
    if hashlib.sha256(args.dump.read_bytes()).hexdigest() != SOURCE_SHA:
        raise RuntimeError('PINNED_WEB_DUMP_CHANGED')
    os.environ['PRISMA_MIGRATION_DB_SOCKET'] = args.socket
    os.environ['PRISMA_MIGRATION_DBA_APPROVED'] = 'YES'
    statements = dump_schema.extract(args.dump)
    assert len(statements) == 202
    result = {'format': 'PRISMA_WEB_STRUCTURE_LAB_EVIDENCE_V1', 'ok': True,
              'snapshot_sha256': SOURCE_SHA, 'row_data_imported_from_dump': False,
              'protected_schema_connections': 0,
              'mysql_version': None, 'tests': []}
    connection = pymysql.connect(unix_socket=args.socket, user='root', autocommit=True,
                                cursorclass=pymysql.cursors.DictCursor)
    try:
        result['mysql_version'] = ddl.rows(connection, 'SELECT VERSION() AS version', ())[0]['version']
    finally:
        connection.close()
    result['tests'].append({'case': 'pinned_ddl_incremental_existing_rows', **ordinary(args.socket, statements)})
    result['tests'].append({'case': 'wider_dni_preservation', **ordinary(args.socket, statements, True)})
    result['tests'].append({'case': 'divergent_schema_refusal', **divergent(args.socket, statements)})
    args.report.write_text(json.dumps(result, indent=2, sort_keys=True) + '\n')
    print(json.dumps({'ok': True, 'integration_cases': len(result['tests']), 'mysql_version': result['mysql_version']}))
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
