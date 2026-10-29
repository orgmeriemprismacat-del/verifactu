#!/usr/bin/env python3
"""Verify all WEB package rows, then plan/apply the existing IDPAG highwater.

This composes the existing verifier and monotonic reconciler. It performs no DDL,
does not write a migration ledger and never certifies all historical source rows:
rows already present in the preparation snapshot may be absent from the package.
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
import nonfiscal_batch_runner as batches
import prepare_idpag_sequence_schema as prerequisite
import private_io
import reconcile_idpag_highwater as highwater
from idpag_allocator_contract import ALLOCATOR_LOCK

HERE = Path(__file__).resolve().parent
FORMAT = 'PRISMA_WEB_PACKAGE_FINALIZATION_PLAN_V1'


class Stop(RuntimeError):
    pass


def file_sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def package_binding(bundle, preparation_report=None):
    """Bind every batch byte and the reviewed preparation's original-source pins."""
    bundle = private_io.outside(bundle)
    manifest_path = bundle / 'manifest.json'
    if manifest_path.is_symlink() or not manifest_path.is_file():
        raise Stop('WEB_BATCH_MANIFEST_REQUIRED')
    raw = manifest_path.read_bytes()
    manifest = json.loads(raw)
    if manifest.get('format') != 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1':
        raise Stop('INVALID_WEB_BATCH_MANIFEST')
    items = manifest.get('batches')
    if not isinstance(items, list):
        raise Stop('INVALID_WEB_BATCH_INDEX')
    # Reuse selection validation, including duplicate IDs and target namespaces.
    batches.select_batches(items, None)
    web_tables = sorted({x['schema'] + '.' + x['table'] for x in items
                         if x['schema'] == 'web_dev'})
    if not web_tables:
        raise Stop('EMPTY_WEB_PACKAGE_REQUIRES_SEPARATE_FULL_RECONCILIATION')
    selected, selection = batches.select_batches(items, web_tables)
    files = []
    for item in items:
        relative = Path(item['file'])
        path = bundle / relative
        if relative.is_absolute() or path.is_symlink() or bundle not in path.resolve().parents:
            raise Stop('UNSAFE_WEB_BATCH_PATH')
        expected = item.get('sha256')
        if not isinstance(expected, str) or not batches.HEX.fullmatch(expected) or \
                not path.is_file() or file_sha(path) != expected:
            raise Stop('WEB_BATCH_CONTENT_CHANGED')
        files.append({'id': item['id'], 'schema': item['schema'], 'table': item['table'],
                      'rows': item['rows'], 'sha256': expected})
    report_path = private_io.outside(preparation_report or bundle.parent / 'preparation_report.json')
    if report_path.is_symlink() or not report_path.is_file():
        raise Stop('PREPARATION_PROVENANCE_REQUIRED')
    report_raw = report_path.read_bytes()
    report = json.loads(report_raw)
    manifest_sha = hashlib.sha256(raw).hexdigest()
    if report.get('format') != 'PRISMA_FOUR_DB_PREPARATION_V1' or report.get('scope') != 'all' or \
            report.get('batch_manifest_sha256') != manifest_sha:
        raise Stop('PREPARATION_REPORT_NOT_BOUND_TO_BATCH_MANIFEST')
    pins = json.loads((HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
    origins = report.get('source_sha256')
    if not isinstance(origins, dict) or set(origins) != set(pins):
        raise Stop('PREPARATION_SOURCE_PROVENANCE_INCOMPLETE')
    for key, pin in pins.items():
        accepted = {entry['sha256'] for entry in [pin, *pin.get('accepted_alternatives', [])]}
        if origins[key] not in accepted:
            raise Stop('PREPARATION_SOURCE_PROVENANCE_CHANGED')
    return {
        'batch_manifest_sha256': manifest_sha,
        'preparation_report_sha256': hashlib.sha256(report_raw).hexdigest(),
        'source_snapshot_sha256': dict(sorted(origins.items())),
        'batch_files': files,
        'web_tables': web_tables,
        'web_batch_count': len(selected),
        'web_row_count': sum(x['rows'] for x in selected),
        'selection': selection,
    }


def target_identity(db, lab_schema_map=None):
    identity = ddl.rows(db, 'SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid', ())[0]
    schema = identity['schema_name']
    if schema == 'web_dev':
        if lab_schema_map is not None:
            raise Stop('LIVE_WEB_TARGET_CANNOT_USE_LAB_MAPPING')
    elif re.fullmatch(r'migration_lab_[A-Za-z0-9_]+', schema or ''):
        if not isinstance(lab_schema_map, dict) or lab_schema_map.get('web_dev') != schema:
            raise Stop('WEB_LAB_MAPPING_DIFFERS_FROM_HIGHWATER_TARGET')
    else:
        raise Stop('WEB_FINALIZATION_TARGET_NOT_APPROVED')
    if not isinstance(identity['server_uuid'], str) or not identity['server_uuid']:
        raise Stop('WEB_TARGET_SERVER_IDENTITY_REQUIRED')
    return {'schema': schema, 'server_uuid': identity['server_uuid'].lower()}


def verification_complete(result, binding):
    expected = binding['web_tables']
    if result.get('mode') != 'verify' or result.get('review_required') is not False or \
            result.get('all_selected_batches_visited') is not True or \
            result.get('selected_tables') != expected or \
            result.get('batches_verified') != binding['web_batch_count'] or \
            result.get('selected_batch_count') != binding['web_batch_count'] or \
            result.get('selected_row_count') != binding['web_row_count']:
        raise Stop('WEB_PACKAGE_VERIFICATION_INCOMPLETE')
    for key in ('missing', 'divergent', 'inserted', 'unresolved_snapshot_conflict_rows'):
        if result.get(key) != 0:
            raise Stop('WEB_PACKAGE_VERIFICATION_HAS_UNRESOLVED_ROWS')
    # Identity is supplied by the existing verifier for each actual connection.
    identities = result.get('target_identity')
    if not isinstance(identities, dict) or set(identities) != {'web_dev'}:
        raise Stop('WEB_VERIFIER_TARGET_IDENTITY_REQUIRED')
    return identities['web_dev']


def _under_lock(db, writers_quiesced, operation):
    if writers_quiesced is not True:
        raise Stop('ALL_IDPAG_WRITERS_MUST_BE_QUIESCED')
    from pymysql.constants.SERVER_STATUS import SERVER_STATUS_IN_TRANS
    if ddl.rows(db, 'SELECT @@SESSION.autocommit AS a', ())[0]['a'] != 1 or \
            db.server_status & SERVER_STATUS_IN_TRANS:
        raise Stop('WEB_FINALIZATION_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION')
    if ddl.rows(db, 'SELECT GET_LOCK(%s,0) AS locked', (ALLOCATOR_LOCK,))[0]['locked'] != 1:
        raise Stop('IDPAG_ALLOCATOR_LOCKED')
    try:
        return operation()
    finally:
        ddl.rows(db, 'SELECT RELEASE_LOCK(%s) AS released', (ALLOCATOR_LOCK,))


def _fresh_plan(db, bundle, lab_schema_map, preparation_report):
    binding = package_binding(bundle, preparation_report)
    identity = target_identity(db, lab_schema_map)
    structure = prerequisite.plan(db)
    if structure['state'] != 'ALREADY_PRESENT' or structure.get('action') != 'NONE':
        raise Stop('WEB_IDPAG_STRUCTURE_PREREQUISITE_NOT_COMPLETE')
    result = batches.process(Path(bundle), 'verify', None, 0,
                             lab_schema_map=lab_schema_map, only_tables=binding['web_tables'])
    verified_identity = verification_complete(result, binding)
    if verified_identity != identity or target_identity(db, lab_schema_map) != identity:
        raise Stop('WEB_VERIFIER_AND_HIGHWATER_TARGET_DIFFER')
    if package_binding(bundle, preparation_report) != binding:
        raise Stop('WEB_PACKAGE_CHANGED_DURING_VERIFICATION')
    counter = highwater.plan(db)
    if counter['state'] == 'REVIEW':
        raise Stop('WEB_IDPAG_HIGHWATER_REQUIRES_REVIEW')
    body = {
        'format': FORMAT, 'scope': 'WEB_PACKAGE_ROWS_ONLY', 'target': identity,
        'package': binding, 'idpag_structure_plan_sha256': structure['plan_sha256'],
        'highwater_plan': counter,
        'verification': {'mode': 'verify', 'batches_verified': result['batches_verified'],
                         'selected_tables': result['selected_tables'],
                         'missing': 0, 'divergent': 0, 'review_required': False,
                         'fresh_verification_performed': True},
        'historical_reconciliation_complete': False, 'allocator_enabled': False,
        'no_id_reserved': True,
        'remaining_requirement': 'FRESH_FULL_SOURCE_AND_TARGET_RECONCILIATION_INCLUDING_ROWS_OUTSIDE_PACKAGE',
    }
    return {**body, 'plan_sha256': ddl.digest(body)}


def plan(db, bundle, *, writers_quiesced=False, lab_schema_map=None, preparation_report=None):
    return _under_lock(db, writers_quiesced,
                       lambda: _fresh_plan(db, bundle, lab_schema_map, preparation_report))


def apply(db, bundle, reviewed, *, writers_quiesced=False, lab_schema_map=None,
          preparation_report=None):
    def operation():
        current = _fresh_plan(db, bundle, lab_schema_map, preparation_report)
        if current != reviewed:
            raise Stop('WEB_FINALIZATION_REVIEWED_PLAN_CHANGED')
        # The reconciler takes the same named lock reentrantly on this session.
        # Its finally releases its own acquisition; _under_lock releases ours.
        outcome = highwater.apply(db, current['highwater_plan'], writers_quiesced=True)
        return {'updated': outcome['updated'], 'scope': 'WEB_PACKAGE_ROWS_ONLY',
                'no_id_reserved': True, 'allocator_enabled': False,
                'historical_reconciliation_complete': False,
                'target': current['target'], 'postflight': outcome['postflight']}
    return _under_lock(db, writers_quiesced, operation)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=('plan', 'apply'), required=True)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--schema', required=True)
    parser.add_argument('--private-plan', type=Path, required=True)
    parser.add_argument('--preparation-report', type=Path)
    parser.add_argument('--confirm')
    args = parser.parse_args()
    db = None
    try:
        if os.getenv('PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED') != 'YES':
            raise Stop('ALL_IDPAG_WRITERS_MUST_BE_QUIESCED')
        if args.mode == 'apply' and args.confirm != 'APPLY_REVIEWED_WEB_DATA_HIGHWATER':
            raise Stop('WEB_FINALIZATION_EXPLICIT_CONFIRMATION_REQUIRED')
        path = private_io.outside(args.private_plan)
        mapping = {'web_dev': args.schema} if re.fullmatch(r'migration_lab_[A-Za-z0-9_]+', args.schema) else None
        db = ddl.connection(args.schema)
        if args.mode == 'plan':
            result = plan(db, args.bundle, writers_quiesced=True, lab_schema_map=mapping,
                          preparation_report=args.preparation_report)
            private_io.write(path, json.dumps(result, indent=2) + '\n')
            print(json.dumps({'ok': True, 'scope': result['scope'],
                              'historical_reconciliation_complete': False,
                              'allocator_enabled': False, 'no_id_reserved': True}))
        else:
            result = apply(db, args.bundle, json.loads(path.read_text()), writers_quiesced=True,
                           lab_schema_map=mapping, preparation_report=args.preparation_report)
            print(json.dumps({'ok': True, 'updated': result['updated'], 'scope': result['scope'],
                              'historical_reconciliation_complete': False,
                              'allocator_enabled': False, 'no_id_reserved': True}))
        return 0
    except Exception:
        print(json.dumps({'ok': False, 'code': 'WEB_FINALIZATION_BLOCKED_REVIEW_REQUIRED'}), file=sys.stderr)
        return 2
    finally:
        if db is not None:
            db.close()


if __name__ == '__main__':
    raise SystemExit(main())
