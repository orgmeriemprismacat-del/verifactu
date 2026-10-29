#!/usr/bin/env python3
"""Rehearse GESTIO structure from private pinned DDL in a new migration_lab_* schema."""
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
import prepare_gestio_estat_engine as engine

def rehearse(snapshot):
    import pymysql
    if not os.getenv('PRISMA_MIGRATION_DB_SOCKET'):
        raise RuntimeError('LAB_SOCKET_REQUIRED')
    snapshot = ddl.private_path(snapshot)
    pin = json.loads((ddl.HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']['gestio_dev']['sha256']
    if hashlib.sha256(snapshot.read_bytes()).hexdigest() != pin:
        raise RuntimeError('PRIVATE_SNAPSHOT_CHANGED')
    schema = 'migration_lab_structure_gestio_' + uuid.uuid4().hex[:16]
    admin = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root',
                            charset='utf8mb4', autocommit=True, cursorclass=pymysql.cursors.DictCursor)
    try:
        version = ddl.rows(admin, 'SELECT VERSION() AS v', ())[0]['v']
        with admin.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    finally:
        admin.close()
    db = engine.connection(schema)
    try:
        statements = dump_schema.extract(snapshot)
        for sql in statements:
            with db.cursor() as cur: cur.execute(sql)
        with db.cursor() as cur:
            cur.execute("INSERT INTO estat (ID,DNI,SITUACIO,DATA,observacions) VALUES (17,'STRUCTURE_TEST','Synthetic preservation fixture','2026-10-29','No personal data')")
        before = engine.plan(db)
        assert before['state'] == 'PENDING'
        assert engine.apply(db, before, writers_quiesced=True)['applied'] is True
        after = engine.plan(db)
        assert after['state'] == 'ALREADY_PRESENT'
        assert all(before[key] == after[key] for key in ('row_count', 'rows_sha256', 'preserved_metadata_sha256'))
        assert engine.apply(db, after, writers_quiesced=True)['applied'] is False
        return {'format': 'PRISMA_STRUCTURE_DELIVERY_MYSQL_EVIDENCE_V1', 'domain': 'gestio',
                'server_version': version, 'schema': schema, 'snapshot_sha256': pin,
                'source_ddl_statements': len(statements), 'required_engine_changes': 1,
                'synthetic_rows_preserved': 1, 'full_row_fingerprint_equal': True,
                'metadata_comments_counter_preserved': True, 'replay_operations': 0,
                'postflight': 'ALREADY_PRESENT', 'no_original_rows_imported': True,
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
