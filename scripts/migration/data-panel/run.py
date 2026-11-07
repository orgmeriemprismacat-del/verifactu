#!/usr/bin/env python3
"""Panel adapter for canonical nonfiscal data tools; no SQL writer here."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import shutil
import sys
import time

ROOT = Path(__file__).resolve().parent
ACTIONS = {'prepare', 'check-updates', 'apply-updates', 'check-inserts',
           'apply-inserts', 'check-admin', 'apply-admin', 'verify'}


class Stop(RuntimeError):
    pass


def require(condition, code):
    if not condition:
        raise Stop(code)


def digest(path):
    with Path(path).open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def semantic(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=False,
                                     separators=(',', ':')).encode()).hexdigest()


def private_path(value):
    raw = Path(value).absolute()
    require(not any(p.is_symlink() for p in (raw, *raw.parents)), 'SYMLINK_REFUSED')
    return raw.resolve()


def verify_package(expected):
    require(len(expected) == 64 and digest(ROOT / 'package.json') == expected,
            'PACKAGE_MANIFEST_CHANGED')
    manifest = json.loads((ROOT / 'package.json').read_text())
    require(manifest['format'] == 'PRISMA_DATA_PANEL_V1', 'PACKAGE_FORMAT')
    for name, sha in manifest['files'].items():
        path = private_path(ROOT / name)
        require(ROOT in path.parents and path.is_file() and digest(path) == sha,
                'PACKAGE_FILE_CHANGED')
    return manifest


def save(path, document):
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'w') as stream:
        json.dump(document, stream, indent=2, ensure_ascii=False)
        stream.write('\n')


def validate_result(result, operation, mode):
    """The same bounded residual policy as C51 step 11, never a global PASS."""
    require(result['all_batches_visited'] is True and
            result['all_selected_batches_visited'] is True and result['divergent'] == 0,
            'BATCH_INCOMPLETE_OR_DIVERGENT')
    if operation == 'admin':
        require(result['operation'] == 'ADMINISTRATIVE_INVOICE_COPY_V1' and
                result['review_required'] is False, 'ADMIN_COPY_REVIEW')
        total = result['inserted'] + result['already_present'] + result['missing']
        require(total == 65, 'ADMIN_COUNT_DIFFERS')
    else:
        require(result['initial_snapshot_conflict_rows'] == 979, 'CONFLICT_COUNT_DIFFERS')
        if operation == 'updates':
            require(result['operation'] == 'SOURCE_UPDATE_V1' and result['missing'] == 0,
                    'UPDATE_OPERATION_DIFFERS')
            if mode == 'dry-run':
                require(result['pending_updates'] + result['already_present'] == 976,
                        'UPDATE_PREVIEW_COUNT_DIFFERS')
            else:
                require(result['pending_updates'] == 0 and
                        result['updated'] + result['already_present'] == 976 and
                        result['selected_review_required'] is False and
                        result['unresolved_snapshot_conflict_rows'] == 3, 'UPDATE_REVIEW')
        else:
            require(result['verified_matching_snapshot_conflict_rows'] == 964 and
                    result['unresolved_snapshot_conflict_rows'] == 15 and
                    result['selected_review_required'] is False, 'COPY_REVIEW')
            require(result['inserted'] + result['already_present'] + result['missing'] == 3075,
                    'COPY_COUNT_DIFFERS')
    if mode != 'dry-run':
        require(result['missing'] == 0, 'ROWS_STILL_MISSING')


def execute(config, expected_manifest):
    os.umask(0o077)
    manifest = verify_package(expected_manifest)
    action = config['action']
    require(action in ACTIONS, 'UNKNOWN_ACTION')
    public = private_path(config['document_root'])
    work = private_path(config['work_dir'])
    originals = private_path(config['originals_dir'])
    for path in (ROOT, work, originals):
        require(path != public and public not in path.parents, 'PRIVATE_FILES_IN_DOCUMENT_ROOT')
    require(work != ROOT and ROOT not in work.parents and work not in ROOT.parents,
            'WORK_MUST_BE_SEPARATE_FROM_PACKAGE')
    require(originals != work and work not in originals.parents, 'ORIGINALS_MUST_BE_SEPARATE')
    if not work.exists():
        require(action == 'prepare', 'PREPARE_REQUIRED')
        work.mkdir(mode=0o700)
    require(work.stat().st_mode & 0o777 == 0o700, 'WORK_DIRECTORY_MUST_BE_0700')
    lock_path = work / 'panel.lock'
    private_path(lock_path)
    with os.fdopen(os.open(lock_path, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW, 0o600), 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return locked_execute(config, manifest, work, originals)


def locked_execute(config, manifest, work, originals):
    sys.path.insert(0, str(ROOT / 'vendor'))
    sys.path.insert(0, str(ROOT / 'code/scripts/migration/4bd-2026-10-29'))
    import nonfiscal_batch_runner as runner
    import prepare_private_authoritative_updates as updates
    import snapshot_conflict_resolution as conflicts
    import reconcile_administrative_invoice_history as administrative
    import verify_nonfiscal_batch_bundle as verifier

    action = config['action']
    pinned = json.loads(conflicts.PINS.read_text())['sources']
    inputs = {name: private_path(originals / pinned[name]['filename']) for name in conflicts.INPUT_KEYS}
    require(all(path.is_file() and digest(path) == pinned[name]['sha256']
                for name, path in inputs.items()), 'ORIGINAL_SNAPSHOT_CHANGED')
    bundle = work / 'batches'
    update_plan = work / 'updates/source_authoritative_updates.json'
    review = work / 'conflicts.json'
    admin = work / 'administrative-copy'
    binding_file = work / 'prepared.json'
    files = {'batches/manifest.json': manifest['batch_manifest_sha256']}
    binding_context = {'package_manifest_sha256': digest(ROOT / 'package.json'),
                       'originals_dir': str(originals), 'work_dir': str(work)}
    if action == 'prepare' and not binding_file.exists():
        require(not any(p.exists() for p in (bundle, work / 'updates', review, admin)),
                'INCOMPLETE_PREPARATION_REQUIRES_REVIEW')
        shutil.copytree(ROOT / 'templates/batches', bundle)
        for path in bundle.rglob('*'):
            os.chmod(path, 0o700 if path.is_dir() else 0o600)
        os.chmod(bundle, 0o700)
        verifier.verify(bundle, expected_manifest_sha256=manifest['batch_manifest_sha256'])
        summary = updates.build(bundle, inputs, work / 'updates')
        document = json.loads(update_plan.read_text())
        require(summary['scoped_update_rows'] == 976 and
                summary['approved_changed_fields'] == 2790 and
                semantic(document['rows']) == manifest['update_rows_semantic_sha256'],
                'UPDATED_COHORT_DIFFERS_FROM_C51')
        conflicts.prepare_review(bundle, inputs, sorted(updates.ALLOWED_TABLES), review)
        administrative.prepare_missing_copy(inputs['legacy_gestio'], inputs['gestio_dev'],
            pinned['gestio_dev']['sha256'], admin, 100)
        administrative.load_missing_copy_bundle(admin, digest(admin / 'manifest.json'))
        actual = json.loads((admin / 'manifest.json').read_text())
        require(actual['total_rows'] == 65 and
                {r['file']: r['sha256'] for r in actual['batches']} == manifest['admin_payloads'],
                'ADMINISTRATIVE_COHORT_DIFFERS_FROM_C51')
        for path in (update_plan, review, admin / 'manifest.json'):
            files[str(path.relative_to(work))] = digest(path)
        save(binding_file, {**binding_context, 'files': files, 'database_writes': False})
    require(binding_file.is_file(), 'PREPARE_REQUIRED')
    binding = json.loads(binding_file.read_text())
    require(all(binding.get(k) == v for k, v in binding_context.items()), 'PREPARATION_BINDING_CHANGED')
    for name, sha in binding['files'].items():
        path = private_path(work / name)
        require(work in path.parents and digest(path) == sha, 'PREPARED_INPUT_CHANGED')
    verifier.verify(bundle, expected_manifest_sha256=manifest['batch_manifest_sha256'])
    if action == 'prepare':
        return {'status': 'PREPARED', 'database_writes': False, 'insert_rows': 3075,
                'update_rows': 976, 'administrative_copy_rows': 65}

    # Do not inherit unrelated terminal/hosting migration credentials or approvals.
    for key in list(os.environ):
        if key.startswith('PRISMA_MIGRATION_'):
            del os.environ[key]
    require(set(config['databases']) == {'WEB', 'GESTIO', 'INTRA'}, 'EXACT_DATABASE_ROUTES_REQUIRED')
    for channel, route in config['databases'].items():
        require(set(route) == {'HOST', 'PORT', 'USER', 'PASSWORD', 'SERVER_UUID'}, 'ROUTE_FIELDS_INVALID')
        for key, value in route.items():
            require(isinstance(value, (str, int)) and str(value) and '\x00' not in str(value),
                    'ROUTE_VALUE_INVALID')
            os.environ['PRISMA_MIGRATION_' + channel + '_DB_' + key] = str(value)
    runner.database_routes({'web_dev', 'gestio_dev', 'intra_dev'})
    writing = action.startswith('apply-')
    if writing:
        require(config.get('allow_writes') is True, 'WRITES_NOT_ENABLED')
        os.environ['PRISMA_MIGRATION_DEV_APPROVED'] = 'YES'
        os.environ['PRISMA_MIGRATION_REVIEWED_DATA_APPROVED'] = 'YES'
    if action == 'apply-admin':
        require(config.get('factures_writers_quiesced') is True, 'ADMIN_WRITERS_MUST_BE_STOPPED')
        os.environ['PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED'] = 'YES'
        os.environ['PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED'] = 'YES'
    reports = []

    def run(operation, mode):
        options = {}
        target = bundle
        confirmation = None
        if operation == 'updates':
            options.update(update_plan=update_plan,
                expected_update_plan_sha256=binding['files']['updates/source_authoritative_updates.json'])
            confirmation = 'APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES'
        elif operation == 'inserts':
            options.update(conflict_review=review, expected_conflict_review_sha256=binding['files']['conflicts.json'])
            confirmation = 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES'
        else:
            target = admin
            options.update(administrative_copy=True,
                expected_administrative_manifest_sha256=binding['files']['administrative-copy/manifest.json'])
            confirmation = 'APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY'
        result = runner.process(target, mode, confirmation if mode == 'apply' else None, 0, **options)
        save(work / (str(time.time_ns()) + '-' + operation + '-' + mode + '.json'), result)
        validate_result(result, operation, mode)
        reports.append({'operation': operation, 'mode': mode, 'result': result})

    if action == 'verify':
        for operation in ('updates', 'inserts', 'admin'):
            run(operation, 'verify')
    else:
        operation = action.split('-', 1)[1]
        if operation in {'inserts', 'admin'}:
            run('updates', 'verify')
        if operation == 'admin':
            run('inserts', 'verify')
        run(operation, 'dry-run')
        if writing:
            run(operation, 'apply')
            run(operation, 'verify')
    return {'status': 'SELECTED_DATA_PHASE_VERIFIED', 'action': action,
            'global_migration_complete': False, 'sif_data_modified': False, 'reports': reports}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--manifest-sha256', required=True)
    args = parser.parse_args()
    try:
        config = json.load(sys.stdin)
        result = execute(config, args.manifest_sha256)
        print(json.dumps(result, ensure_ascii=False))
        return 0
    except Exception as error:
        # No driver error, row, credential or traceback is written to panel logs.
        print(json.dumps({'status': 'BLOCKED', 'error_type': type(error).__name__,
              'code': str(error) if isinstance(error, Stop) else 'REVIEW_PRIVATE_JOURNAL',
              'global_migration_complete': False}))
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
