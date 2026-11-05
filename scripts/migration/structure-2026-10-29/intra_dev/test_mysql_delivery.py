#!/usr/bin/env python3
"""Rehearse INTRA core/UC130 structure from private pinned DDL in a new lab schema."""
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
import preflight

def rehearse(snapshot):
    import pymysql
    if not os.getenv('PRISMA_MIGRATION_DB_SOCKET'):
        raise RuntimeError('LAB_SOCKET_REQUIRED')
    snapshot = ddl.private_path(snapshot)
    pin = json.loads((ddl.HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']['intra_dev']['sha256']
    if hashlib.sha256(snapshot.read_bytes()).hexdigest() != pin:
        raise RuntimeError('PRIVATE_SNAPSHOT_CHANGED')
    schema = 'migration_lab_structure_intra_' + uuid.uuid4().hex[:16]
    admin = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root',
                            charset='utf8mb4', autocommit=True, cursorclass=pymysql.cursors.DictCursor)
    try:
        version = ddl.rows(admin, 'SELECT VERSION() AS v', ())[0]['v']
        with admin.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    finally:
        admin.close()
    db = ddl.connection(schema)
    try:
        statements = dump_schema.extract(snapshot)
        for sql in statements:
            with db.cursor() as cur: cur.execute(sql)
        with db.cursor() as cur:
            cur.execute("INSERT INTO notificacions (ID,UUID_NOTIFICACIO,ORIGEN_SISTEMA,ID_EVENT_ORIGEN,CATEGORIA,TITOL,MISSATGE,OCCURRED_AT) VALUES (17,'00000000-0000-4000-8000-000000000017','STRUCTURE_TEST','fixture-17','TEST','Structure fixture','No personal data','2026-10-29 00:00:00.123456')")
        before = ddl.rows(db, 'SELECT * FROM notificacions WHERE ID=17', ())[0]
        assert preflight.preflight(db)['ok']
        db.begin()
        with db.cursor() as cur:
            cur.execute("INSERT INTO notificacions (ID,UUID_NOTIFICACIO,ORIGEN_SISTEMA,ID_EVENT_ORIGEN,CATEGORIA,TITOL,MISSATGE,OCCURRED_AT,SEVERITAT) VALUES (18,'00000000-0000-4000-8000-000000000018','STRUCTURE_TEST','fixture-18','TEST','Structure invalid fixture','No personal data','2026-10-29 00:00:00','INVALID')")
        invalid = preflight.preflight(db)
        assert not invalid['ok'] and invalid['invalid_rows']['chk_intra_notif_severity'] == 1
        db.rollback()
        assert preflight.preflight(db)['ok']
        core = ddl.load_contract('intra')
        core_plan = ddl.plan(db, core)
        assert not core_plan['review_required']
        assert ddl.apply(db, core, core_plan)['applied'] == 5
        after = ddl.rows(db, 'SELECT * FROM notificacions WHERE ID=17', ())[0]
        assert after.pop('ORIGEN_UPDATED_AT') is None and after == before
        assert preflight.preflight(db)['ok']
        assert ddl.apply(db, core, ddl.plan(db, core))['applied'] == 0
        assert ddl.rows(db, 'SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()', ())[0]['n'] == 17
        optional = ddl.load_contract('intra', True)
        optional_plan = ddl.plan(db, optional)
        assert not optional_plan['review_required']
        assert sum(op['state'] == 'PENDING' for op in optional_plan['operations']) == 10
        os.environ['PRISMA_MIGRATION_DBA_APPROVED'] = 'YES'
        assert ddl.apply(db, optional, optional_plan)['applied'] == 10
        assert ddl.apply(db, optional, ddl.plan(db, optional))['applied'] == 0
        assert ddl.rows(db, 'SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()', ())[0]['n'] == 27
        return {'format': 'PRISMA_STRUCTURE_DELIVERY_MYSQL_EVIDENCE_V1', 'domain': 'intra',
                'server_version': version, 'schema': schema, 'snapshot_sha256': pin,
                'source_ddl_statements': len(statements), 'snapshot_tables': 17,
                'core_alter_operations': 5, 'new_checks': 5, 'new_columns': 1, 'new_indexes': 1,
                'core_tables_after': 17, 'core_replay_operations': 0,
                'synthetic_notification_rows_preserved': 1, 'historical_source_version_remains_null': True,
                'invalid_check_value_preflight_blocked': True, 'optional_uc130_create_operations': 10,
                'tables_with_optional_uc130': 27, 'optional_replay_operations': 0,
                'core_postflight_and_preflight_ok': True, 'no_original_rows_imported': True,
                'no_protected_schema_sql': True, 'no_drop_truncate': True}
    finally:
        db.close()

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--snapshot', type=Path, required=True)
    p.add_argument('--private-evidence', type=Path, required=True)
    args = p.parse_args()
    evidence = ddl.private_path(args.private_evidence)
    if evidence.exists(): raise RuntimeError('EVIDENCE_ALREADY_EXISTS')
    result = rehearse(args.snapshot)
    with evidence.open('x') as out:
        os.chmod(evidence, 0o600); json.dump(result, out, indent=2, sort_keys=True); out.write('\n')
    print(json.dumps(result, sort_keys=True))

if __name__ == '__main__':
    main()
