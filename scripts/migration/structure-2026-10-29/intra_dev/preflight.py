#!/usr/bin/env python3
"""SELECT-only metadata and existing CHECK-value preflight for INTRA structure."""
import argparse
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[3] / 'scripts/migration/4bd-2026-10-29'))
import additive_schema_runner as ddl

QUERIES = {
    'chk_intra_apartat_permission': "SELECT COUNT(*) AS n FROM intra_apartat_permission WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')",
    'chk_intra_permission': "SELECT COUNT(*) AS n FROM intra_role_permission WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')",
    'chk_intra_sif_action_status': "SELECT COUNT(*) AS n FROM intra_sif_action_journal WHERE STATUS NOT IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED')",
    'chk_intra_notif_severity': "SELECT COUNT(*) AS n FROM notificacions WHERE SEVERITAT NOT IN ('LOW','MEDIUM','HIGH','CRITICAL')",
    'chk_intra_notif_action': 'SELECT COUNT(*) AS n FROM notificacions WHERE ACCIO_REQUERIDA NOT IN (0,1)',
}

def preflight(db, include_optional=False):
    contract = ddl.load_contract('intra', include_optional)
    plan = ddl.plan(db, contract)
    if plan['review_required']:
        return {'ok': False, 'metadata_review_required': True, 'invalid_rows': {}, 'select_only': True}
    invalid = {name: ddl.rows(db, query, ())[0]['n'] for name, query in QUERIES.items()}
    return {'ok': not any(invalid.values()), 'metadata_review_required': False,
            'invalid_rows': invalid, 'select_only': True}

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--schema', required=True); p.add_argument('--include-optional', action='store_true')
    args = p.parse_args(); db = None
    try:
        db = ddl.connection(args.schema)
        result = preflight(db, args.include_optional)
        print(json.dumps(result, sort_keys=True))
        return 0 if result['ok'] else 2
    except Exception:
        print(json.dumps({'ok': False, 'code': 'INTRA_STRUCTURE_PREFLIGHT_REVIEW_REQUIRED', 'select_only': True}))
        return 2
    finally:
        if db is not None: db.close()

if __name__ == '__main__':
    raise SystemExit(main())
