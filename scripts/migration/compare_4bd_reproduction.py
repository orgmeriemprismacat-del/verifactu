#!/usr/bin/env python3
"""Compare two externally anchored preparations without importing or repairing data.

Only four producer metadata files may vary, under their exact field contracts.
The existing package verifier owns transferred-package integrity and code pins.
"""
from __future__ import annotations

import argparse
import copy
import datetime
import hashlib
import importlib
import json
import os
from pathlib import Path
import re
import stat
import sys

HERE = Path(__file__).resolve().parent
TOOLS_REPO = HERE.parents[1]
preparation = None
_canonical_checkout = None
_canonical_modules = None
_canonical_namespaces = None

REPORT = 'preparation_report.json'
ADMIN = 'administrative_missing_copy/manifest.json'
PLAN = 'authoritative_nonfiscal_updates/source_authoritative_updates.json'
SUMMARY = 'authoritative_nonfiscal_updates/summary.json'
BASELINE = 'sif_registered_baseline58_data_review.json'
EXCEPTIONS = frozenset({ADMIN, PLAN, SUMMARY, BASELINE})
PLAN_NAME = 'source_authoritative_updates.json'
ADMIN_KEYS = frozenset({'legacy_gestio', 'gestio_dev'})
UPDATE_KEYS = frozenset({'legacy_gestio', 'gestio_dev', 'web_dev', 'intranet_original', 'intra_dev'})
HEX = re.compile(r'[a-f0-9]{64}\Z')
UTC = re.compile(r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|\+00:00)\Z')


class ComparisonError(ValueError):
    pass


def require(condition, code):
    if not condition:
        raise ComparisonError(code)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def _helper_origins():
    for name, allowed in _canonical_namespaces.items():
        module = sys.modules.get(name)
        if module is not None:
            locations = getattr(module, '__path__', ())
            require(bool(locations) and all(Path(path).resolve() == allowed for path in locations),
                    'FOREIGN_PRELOADED_PREPARATION_NAMESPACE')
            location = getattr(module, '__file__', None)
            require(location is None or Path(location).resolve() == allowed / '__init__.py',
                    'FOREIGN_PRELOADED_PREPARATION_NAMESPACE')
    for name, allowed in _canonical_modules.items():
        module = sys.modules.get(name)
        if module is not None:
            location = getattr(module, '__file__', None)
            require(location is not None and Path(location).resolve() in allowed,
                    'FOREIGN_PRELOADED_PREPARATION_HELPER')


def canonical_root(canonical_checkout):
    raw = Path(canonical_checkout).absolute()
    require(not any(path.is_symlink() for path in (raw, *raw.parents)), 'CANONICAL_HELPER_ALIAS_REFUSED')
    selected = raw.resolve(strict=True)
    require(raw == selected and selected.is_dir(), 'CANONICAL_HELPER_CHECKOUT_REQUIRED')
    return selected


def configure_preparation(canonical_checkout):
    """Load one explicitly selected canonical helper closure, never reimport it."""
    global preparation, _canonical_checkout, _canonical_modules, _canonical_namespaces
    selected = canonical_root(canonical_checkout)
    if preparation is not None:
        require(selected == _canonical_checkout, 'CANONICAL_HELPER_RECONFIGURATION_REFUSED')
        _helper_origins()
        return preparation
    directory = selected / 'scripts/migration/4bd-2026-10-29'
    require(directory.is_dir() and (directory / 'prepare_four_db_migration.py').is_file(),
            'CANONICAL_PREPARATION_HELPER_REQUIRED')
    modules, namespaces = {}, {}
    for path in directory.rglob('*.py'):
        if '__pycache__' not in path.parts:
            modules.setdefault(path.stem, set()).add(path.resolve())
            relative = path.relative_to(directory).with_suffix('')
            modules.setdefault('.'.join(relative.parts), set()).add(path.resolve())
            for parent in relative.parents:
                if parent != Path('.'):
                    namespaces['.'.join(parent.parts)] = (directory / parent).resolve()
    sibling = selected / 'scripts/migration/prepare_intra_rbac_backfill.py'
    modules.setdefault(sibling.stem, set()).add(sibling.resolve())
    _canonical_modules = modules
    _canonical_namespaces = namespaces
    _helper_origins()
    sys.path.insert(0, str(directory))
    loaded = importlib.import_module('prepare_four_db_migration')
    _helper_origins()
    require(Path(loaded.__file__).resolve() == directory / 'prepare_four_db_migration.py',
            'CANONICAL_PREPARATION_HELPER_DIFFERS')
    preparation, _canonical_checkout = loaded, selected
    return preparation


def outside_repositories(raw):
    path = preparation.private_io.outside(raw)
    require(path != TOOLS_REPO and TOOLS_REPO not in path.parents, 'PRIVATE_PATH_INSIDE_TOOLS_REPOSITORY')
    return path


def checked_file(path, *, retain=False, limit=None):
    """Small stdlib bootstrap before any selected canonical Python executes."""
    path = Path(path).absolute()
    require(not any(item.is_symlink() for item in (path, *path.parents)), 'BOOTSTRAP_FILE_ALIAS_REFUSED')
    before = path.lstat()
    require(stat.S_ISREG(before.st_mode) and before.st_nlink == 1 and
            (limit is None or before.st_size <= limit), 'BOOTSTRAP_FILE_LAYOUT_INVALID')
    hashed, parts = hashlib.sha256(), []
    with os.fdopen(os.open(path, os.O_RDONLY | os.O_NOFOLLOW), 'rb') as source:
        require((os.fstat(source.fileno()).st_dev, os.fstat(source.fileno()).st_ino) ==
                (before.st_dev, before.st_ino), 'BOOTSTRAP_FILE_CHANGED')
        for block in iter(lambda: source.read(1024 * 1024), b''):
            hashed.update(block)
            if retain:
                parts.append(block)
        after = os.fstat(source.fileno())
    keys = ('st_dev', 'st_ino', 'st_mode', 'st_nlink', 'st_size', 'st_mtime_ns', 'st_ctime_ns')
    require(all(getattr(before, key) == getattr(after, key) == getattr(path.lstat(), key) for key in keys),
            'BOOTSTRAP_FILE_CHANGED')
    return hashed.hexdigest(), b''.join(parts) if retain else None


def canonical_preflight(canonical_checkout, reference_prepared_dir, reference_report_sha256):
    selected = canonical_root(canonical_checkout)
    require(isinstance(reference_report_sha256, str) and HEX.fullmatch(reference_report_sha256),
            'EXTERNAL_REPORT_SHA_REQUIRED')
    report_path = Path(reference_prepared_dir).absolute() / REPORT
    require(all(root != report_path.resolve() and root not in report_path.resolve().parents
                for root in (selected, TOOLS_REPO)), 'REFERENCE_REPORT_INSIDE_REPOSITORY')
    actual, raw = checked_file(report_path, retain=True, limit=16 * 1024 * 1024)
    require(actual == reference_report_sha256, 'EXTERNAL_REPORT_SHA_DIFFERS')
    report = json_document(raw)
    implementation, contracts = report.get('implementation_sha256'), report.get('contract_sha256')
    require(isinstance(implementation, dict) and len(implementation) == 90 and
            isinstance(contracts, dict) and len(contracts) == 58 and
            'prepare_four_db_migration.py' in implementation, 'BOOTSTRAP90_58_PINS_REQUIRED')
    directory = selected / 'scripts/migration/4bd-2026-10-29'
    for mapping in (implementation, contracts):
        for name, expected in mapping.items():
            require(isinstance(name, str) and name and not Path(name).is_absolute() and '\\' not in name and
                    isinstance(expected, str) and HEX.fullmatch(expected), 'BOOTSTRAP_PIN_LAYOUT_INVALID')
            path = directory / name
            resolved = path.resolve(strict=True)
            require(selected in resolved.parents, 'BOOTSTRAP_PIN_OUTSIDE_CANONICAL_CHECKOUT')
            require(checked_file(path)[0] == expected, 'BOOTSTRAP_CANONICAL_SOURCE_DIFFERS')
    require(checked_file(report_path, retain=True, limit=16 * 1024 * 1024) == (actual, raw),
            'BOOTSTRAP_REFERENCE_REPORT_CHANGED')
    return selected


def unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'DUPLICATE_JSON_KEY')
        result[key] = value
    return result


def json_document(raw):
    def invalid_constant(_):
        raise ComparisonError('NONFINITE_JSON_VALUE')
    value = json.loads(raw, object_pairs_hook=unique, parse_constant=invalid_constant)
    require(isinstance(value, dict), 'JSON_OBJECT_REQUIRED')
    return value


def producer_bytes(document, name):
    return (json.dumps(document, indent=2, ensure_ascii=name == BASELINE,
                       sort_keys=name == PLAN) + '\n').encode('utf8')


class BoundPackage:
    """Retain the existing binder's fresh inode guards throughout comparison."""
    def __init__(self, root, anchor):
        require(isinstance(anchor, str) and HEX.fullmatch(anchor), 'EXTERNAL_REPORT_SHA_REQUIRED')
        self.root = outside_repositories(preparation.student_history._no_symlinks(root))
        self.binding = preparation.GeneratedOutputBinding(self.root)
        self.anchor = anchor
        self.marker = self.binding._inspect(REPORT, retain=True)
        require(self.marker[0] == anchor and self.marker[1] <= 16 * 1024 * 1024,
                'REPORT_ANCHOR_DIFFERS')
        self.report = json_document(self.marker[3])
        declared = self.report['generated_artifacts']
        self.files = declared['files']
        require(isinstance(self.files, dict) and EXCEPTIONS.issubset(self.files), 'ARTIFACT_INDEX_REQUIRED')
        for directory in declared['directories']:
            self.binding.directory(directory)
        for name, record in sorted(self.files.items()):
            require(isinstance(record, dict) and set(record) == {'sha256', 'bytes'}, 'ARTIFACT_LAYOUT_CHANGED')
            self.binding.file(name, record['sha256'], record['bytes'])
        self.verify()

    def read(self, name):
        return self.binding.read(name)

    def verify(self):
        require(not os.path.lexists(self.root / '.preparation-report.pending'), 'PENDING_PACKAGE')
        require(stat.S_IMODE(self.root.stat().st_mode) == 0o700, 'PRIVATE_DIRECTORY_REQUIRED')
        for directory in self.binding.directories:
            require(stat.S_IMODE((self.root / directory).stat().st_mode) == 0o700, 'PRIVATE_DIRECTORY_REQUIRED')
        for name in (*self.files, REPORT):
            require(stat.S_IMODE((self.root / name).stat().st_mode) == 0o600, 'PRIVATE_FILE_REQUIRED')
        self.binding.verify(publication=True)
        require(self.binding._inspect(REPORT, retain=True) == self.marker, 'REPORT_CHANGED_DURING_COMPARISON')


def byte_identical(left, right, name):
    """Compare protected artifacts as streams; no personal values leave memory."""
    descriptors = []
    try:
        for package in (left, right):
            descriptor = os.open(package.root / name, os.O_RDONLY | os.O_NOFOLLOW)
            descriptors.append(descriptor)
            observed = os.fstat(descriptor)
            identity = (observed.st_dev, observed.st_ino, observed.st_size,
                        observed.st_mtime_ns, observed.st_ctime_ns)
            require(identity == package.binding.files[name]['identity'] and observed.st_nlink == 1,
                    'ARTIFACT_CHANGED_DURING_COMPARISON')
        while True:
            first, second = (os.read(descriptor, 1024 * 1024) for descriptor in descriptors)
            require(first == second, 'PROTECTED_ARTIFACT_BYTES_DIFFER')
            if not first:
                break
    finally:
        for descriptor in descriptors:
            os.close(descriptor)


def source_file(path, expected, cache):
    require(isinstance(path, str) and Path(path).is_absolute(), 'ABSOLUTE_SOURCE_PATH_REQUIRED')
    require(isinstance(expected, str) and HEX.fullmatch(expected), 'SOURCE_SHA_REQUIRED')
    raw = preparation.student_history._no_symlinks(path)
    actual = outside_repositories(raw)
    require(raw == actual, 'CANONICAL_SOURCE_PATH_REQUIRED')
    if path in cache:
        require(cache[path][1] == expected, 'SOURCE_BINDING_CONFLICT')
        return
    before = preparation.student_history._identity(actual)
    info = actual.lstat()
    require(stat.S_ISREG(info.st_mode) and info.st_nlink == 1, 'SINGLE_LINK_SOURCE_REQUIRED')
    descriptor = os.open(actual, os.O_RDONLY | os.O_NOFOLLOW)
    hashed = hashlib.sha256()
    with os.fdopen(descriptor, 'rb') as stream:
        opened = os.fstat(stream.fileno())
        require((opened.st_dev, opened.st_ino) == before[:2], 'SOURCE_CHANGED_DURING_COMPARISON')
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            hashed.update(block)
    require(hashed.hexdigest() == expected, 'SOURCE_FILE_SHA_DIFFERS')
    require(preparation.student_history._identity(actual) == before and actual.stat().st_nlink == 1,
            'SOURCE_CHANGED_DURING_COMPARISON')
    cache[path] = (before, expected)


def relocated(old, new, keys, fingerprint, origins, cache):
    old_paths, new_paths = old['source_paths'], new['source_paths']
    require(isinstance(old_paths, dict) and isinstance(new_paths, dict) and
            set(old_paths) == set(new_paths) == keys, 'SOURCE_PATH_KEYS_DIFFER')
    hashes = old[fingerprint]
    require(isinstance(hashes, dict) and set(hashes) == keys and new[fingerprint] == hashes,
            'SOURCE_FINGERPRINTS_DIFFER')
    for key in sorted(keys):
        require(isinstance(old_paths[key], str) and Path(old_paths[key]).is_absolute(), 'OLD_SOURCE_PATH_LAYOUT_INVALID')
        require(hashes[key] == origins[key], 'SOURCE_ORIGIN_BINDING_DIFFERS')
        source_file(new_paths[key], hashes[key], cache)
    expected = copy.deepcopy(old)
    expected['source_paths'] = copy.deepcopy(new_paths)
    return expected


def utc_timestamp(value):
    require(isinstance(value, str) and UTC.fullmatch(value), 'UTC_TIMESTAMP_REQUIRED')
    try:
        timestamp = datetime.datetime.fromisoformat(value.replace('Z', '+00:00'))
    except ValueError:
        raise ComparisonError('UTC_TIMESTAMP_REQUIRED') from None
    require(timestamp.utcoffset() == datetime.timedelta(0), 'UTC_TIMESTAMP_REQUIRED')


def production_profile(package):
    report = package.report
    require(len(package.files) == 860 and report.get('scope') == 'all', 'EXACT_C43_PROFILE_REQUIRED')
    require(isinstance(report.get('implementation_sha256'), dict) and len(report['implementation_sha256']) == 90 and
            isinstance(report.get('contract_sha256'), dict) and len(report['contract_sha256']) == 58,
            'EXACT_CODE_CONTRACT_PROFILE_REQUIRED')
    require(report.get('nonfiscal_batches') == {'batches': 60, 'rows': 3075, 'targets': 37}, 'CORE_COUNTS_DIFFER')
    authority = report['authoritative_nonfiscal_updates']
    require(authority.get('scoped_update_rows') == 976 and authority.get('approved_changed_fields') == 2790,
            'UPDATE_COUNTS_DIFFER')
    plan = json_document(package.read('sif_pending_plan.json'))
    require(plan.get('pending_migration_count') == 91 and plan.get('source_applied_count') == 58 and
            plan.get('review_profile') == 'current91-c43', 'SIF_PROFILE_DIFFERS')
    payloads = {f'invoice_source_archive_candidates/payload-inputs/case-{number:05}.json' for number in range(1, 65)}
    require({name for name in package.files if name.startswith('invoice_source_archive_candidates/payload-inputs/')} == payloads,
            'EXACT64_PAYLOADS_REQUIRED')
    required = {f'uc011_review_csv/{name}.csv' for name in ('legacy', 'sif', 'claims', 'relations')}
    required |= {f'uc011_student_history_handoff/{name}.csv' for name in
                 ('inscriptions', 'invoices', 'relations', 'payments', 'allocations')}
    require(required.issubset(package.files), 'UC011_CSV_CONTRACTS_REQUIRED')


def _compare_verified(reference, reproduced):
    """Field-bounded comparison; synthetic fixtures may exercise this helper."""
    old, new = reference.report, reproduced.report
    require(set(reference.files) == set(reproduced.files), 'ARTIFACT_PATH_SET_DIFFERS')
    require(old['implementation_sha256'] == new['implementation_sha256'] and
            old['contract_sha256'] == new['contract_sha256'], 'CODE_OR_CONTRACT_PINS_DIFFER')
    expected = copy.deepcopy(old)
    source_cache = {}
    metadata = {}
    for name in sorted(EXCEPTIONS):
        old_raw, new_raw = reference.read(name), reproduced.read(name)
        before, after = json_document(old_raw), json_document(new_raw)
        require(old_raw == producer_bytes(before, name), 'REFERENCE_METADATA_ENCODING_DIFFERS')
        metadata[name] = (before, after, old_raw, new_raw)
    for name, keys, fingerprint in ((ADMIN, ADMIN_KEYS, 'source_sha256'), (PLAN, UPDATE_KEYS, 'source_snapshots')):
        before, after, _, raw = metadata[name]
        wanted = relocated(before, after, keys, fingerprint, old['source_sha256'], source_cache)
        require(raw == producer_bytes(wanted, name), 'SOURCE_RELOCATION_OUTSIDE_ALLOWED_FIELDS')
    admin_before, _, old_admin_raw, new_admin_raw = metadata[ADMIN]
    plan_before, _, old_plan_raw, new_plan_raw = metadata[PLAN]
    summary_before, _, _, new_summary_raw = metadata[SUMMARY]
    require(summary_before == old['authoritative_nonfiscal_updates'] and
            summary_before['files_sha256'] == {PLAN_NAME: digest(old_plan_raw)} and
            summary_before['files_bytes'] == {PLAN_NAME: len(old_plan_raw)}, 'REFERENCE_PLAN_SUMMARY_BINDING_DIFFERS')
    summary = copy.deepcopy(summary_before)
    summary['files_sha256'][PLAN_NAME], summary['files_bytes'][PLAN_NAME] = digest(new_plan_raw), len(new_plan_raw)
    require(new_summary_raw == producer_bytes(summary, SUMMARY), 'PLAN_SUMMARY_OUTSIDE_ALLOWED_FIELDS')
    baseline_before, baseline_after, _, new_baseline_raw = metadata[BASELINE]
    utc_timestamp(baseline_before['completed_at_utc'])
    utc_timestamp(baseline_after['completed_at_utc'])
    baseline = copy.deepcopy(baseline_before)
    baseline['completed_at_utc'] = baseline_after['completed_at_utc']
    require(new_baseline_raw == producer_bytes(baseline, BASELINE), 'BASELINE_OUTSIDE_ALLOWED_TIMESTAMP')
    require(baseline_before == old['sif_registered_baseline58_data_review'], 'REFERENCE_BASELINE_BINDING_DIFFERS')
    admin_report = old['administrative_missing_invoice_copy']
    require(admin_report['manifest_sha256'] == digest(old_admin_raw) and
            admin_report['files_sha256']['manifest.json'] == digest(old_admin_raw) and
            admin_report['files_bytes']['manifest.json'] == len(old_admin_raw), 'REFERENCE_ADMIN_BINDING_DIFFERS')
    for name in sorted(reference.files):
        if name not in EXCEPTIONS:
            byte_identical(reference, reproduced, name)
        else:
            raw = metadata[name][3]
            expected['generated_artifacts']['files'][name] = {'sha256': digest(raw), 'bytes': len(raw)}
    admin = expected['administrative_missing_invoice_copy']
    admin['manifest_sha256'] = digest(new_admin_raw)
    admin['files_sha256']['manifest.json'], admin['files_bytes']['manifest.json'] = digest(new_admin_raw), len(new_admin_raw)
    expected['authoritative_nonfiscal_updates']['files_sha256'][PLAN_NAME] = digest(new_plan_raw)
    expected['authoritative_nonfiscal_updates']['files_bytes'][PLAN_NAME] = len(new_plan_raw)
    expected['sif_registered_baseline58_data_review']['completed_at_utc'] = baseline_after['completed_at_utc']
    identity_path = 'uc011_student_history_handoff_artifact_binding'
    old_identity = old[identity_path]['directory_identity']
    require(isinstance(old_identity, list) and len(old_identity) == 2 and
            all(type(value) is int and value >= 0 for value in old_identity), 'REFERENCE_DIRECTORY_IDENTITY_INVALID')
    expected[identity_path]['directory_identity'] = list(preparation.student_history._identity(
        reproduced.root / 'uc011_student_history_handoff', directory=True))
    require(new == expected and reproduced.marker[3] == producer_bytes(expected, REPORT), 'TOP_REPORT_OUTSIDE_ALLOWED_CASCADES')
    for path, (identity, _) in source_cache.items():
        require(preparation.student_history._identity(Path(path)) == identity and Path(path).stat().st_nlink == 1,
                'SOURCE_CHANGED_DURING_COMPARISON')
    reference.verify()
    reproduced.verify()
    return {'format': 'PRISMA_4BD_REPRODUCTION_COMPARISON_V1', 'status': 'REPRODUCED_WITH_EXACT_BOUNDED_METADATA_DIFFERENCES',
        'reference_report_sha256': reference.anchor, 'reproduced_report_sha256': reproduced.anchor,
        'artifact_count': len(reference.files), 'protected_byte_exact_artifacts': len(reference.files) - len(EXCEPTIONS),
        'allowed_metadata_files': sorted(EXCEPTIONS), 'validated_source_files': len(source_cache),
        'source_dump_parsing_performed': False, 'database_connections': 0, 'application_allowed': False,
        'all_data_migrated': False, 'runtime_readiness_certified': False}


def compare(canonical_checkout, reference_prepared_dir, reference_report_sha256,
            reproduced_prepared_dir, reproduced_report_sha256):
    try:
        comparator_source = digest(Path(__file__).read_bytes())
        selected = canonical_preflight(canonical_checkout, reference_prepared_dir, reference_report_sha256)
        configure_preparation(selected)
        for root, anchor in ((reference_prepared_dir, reference_report_sha256),
                             (reproduced_prepared_dir, reproduced_report_sha256)):
            preparation.verify_prepared_package(root, anchor)
        pins = preparation.preparation_source_pins()
        reference = BoundPackage(reference_prepared_dir, reference_report_sha256)
        reproduced = BoundPackage(reproduced_prepared_dir, reproduced_report_sha256)
        production_profile(reference)
        production_profile(reproduced)
        result = _compare_verified(reference, reproduced)
        require(preparation.preparation_source_pins() == pins, 'CURRENT_SOURCE_CHANGED_DURING_COMPARISON')
        _helper_origins()
        require(digest(Path(__file__).read_bytes()) == comparator_source, 'COMPARATOR_CHANGED_DURING_COMPARISON')
        result.update({'canonical_helper_loading_explicit': True,
            'canonical_verifier_sha256': digest(Path(preparation.__file__).read_bytes()),
            'comparator_sha256': comparator_source,
            'canonical90_58_prehash_verified_before_import': True,
            'current_classifier_inputs_recomputed': False})
        return result
    except Exception:
        raise ComparisonError('REPRODUCTION_COMPARISON_BLOCKED') from None


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--canonical-checkout', type=Path, required=True)
    parser.add_argument('--reference-prepared-dir', type=Path, required=True)
    parser.add_argument('--reference-report-sha256', required=True)
    parser.add_argument('--reproduced-prepared-dir', type=Path, required=True)
    parser.add_argument('--reproduced-report-sha256', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args(argv)
    try:
        comparator_source = digest(Path(__file__).read_bytes())
        selected = canonical_root(args.canonical_checkout)
        output = Path(args.out_private).absolute()
        require(not any(path.is_symlink() for path in (output, *output.parents)), 'RECEIPT_ALIAS_REFUSED')
        output = output.resolve()
        require(all(output != root and root not in output.parents for root in (selected, TOOLS_REPO)),
                'RECEIPT_INSIDE_REPOSITORY')
        require(not output.exists(), 'NEW_RECEIPT_PATH_REQUIRED')
        require(all(root.resolve() != output and root.resolve() not in output.parents for root in
                    (args.reference_prepared_dir, args.reproduced_prepared_dir)), 'RECEIPT_MUST_STAY_OUTSIDE_PACKAGES')
        result = compare(args.canonical_checkout, args.reference_prepared_dir, args.reference_report_sha256,
                         args.reproduced_prepared_dir, args.reproduced_report_sha256)
        require(digest(Path(__file__).read_bytes()) == comparator_source, 'COMPARATOR_CHANGED_DURING_COMPARISON')
        result['comparator_sha256'] = comparator_source
        preparation.private_io.write(output, json.dumps(result, indent=2) + '\n')
        print(json.dumps({'ok': True, 'status': result['status'], 'artifact_count': result['artifact_count'],
                          'application_allowed': False}))
        return 0
    except Exception:
        print(json.dumps({'ok': False, 'code': 'REPRODUCTION_COMPARISON_BLOCKED'}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
