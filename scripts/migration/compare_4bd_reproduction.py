#!/usr/bin/env python3
"""Compare two externally anchored preparations without importing or repairing data.

By default only four producer metadata files may vary. An explicit C45/C46 source
profile additionally qualifies seven observed code-context metadata producers.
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
import subprocess
import sys

HERE = Path(__file__).resolve().parent
TOOLS_REPO = HERE.parents[1]
preparation = None
_canonical_checkout = None
_canonical_modules = None
_canonical_namespaces = None
_additional_repository_roots = ()

REPORT = 'preparation_report.json'
ADMIN = 'administrative_missing_copy/manifest.json'
PLAN = 'authoritative_nonfiscal_updates/source_authoritative_updates.json'
SUMMARY = 'authoritative_nonfiscal_updates/summary.json'
BASELINE = 'sif_registered_baseline58_data_review.json'
EXCEPTIONS = frozenset({ADMIN, PLAN, SUMMARY, BASELINE})
CATALOG = 'table_migration_plan.json'
REFERENCES = 'reference_diagnostics.json'
REVIEW_HANDOFF = 'uc011_review_csv/handoff.json'
LINEAGE = 'uc011_existing_lineage_projection/manifest.json'
RECTIFICATION = 'uc011_rectification_handoff/handoff-report.json'
STUDENT = 'uc011_student_history_handoff/handoff-report.json'
ARCHIVE_REPORT = 'invoice_source_archive_candidates/source-archive-candidates-report.json'
C45_METADATA = frozenset({CATALOG, REFERENCES, REVIEW_HANDOFF, LINEAGE, RECTIFICATION, STUDENT, ARCHIVE_REPORT})
CURRENT_SOURCE_PROFILES = {
    'current91-c45': 'current_source_profile_c45.json',
    'current91-c46': 'current_source_profile_c46.json',
    'current91-c50': 'current_source_profile_c50.json',
    'current91-c51': 'current_source_profile_c51.json',
}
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
    require(all(path != root and root not in path.parents for root in _additional_repository_roots),
            'PRIVATE_PATH_INSIDE_REPRODUCED_REPOSITORY')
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
    if name in {STUDENT, ARCHIVE_REPORT}:
        return (json.dumps(document, ensure_ascii=False, separators=(',', ':')) + '\n').encode('utf8')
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


def _runtime_leaf(document, keys, runtime_key, sources):
    parent = document
    for key in keys[:-1]:
        parent = parent[key]
    profile = sources['profile']
    require(parent[keys[-1]] == profile['baseline_runtime_pins'][runtime_key], 'C45_REFERENCE_RUNTIME_LEAF_DIFFERS')
    parent[keys[-1]] = profile['runtime_pins'][runtime_key]


def _c50_baseline_source_pins(document, sources):
    """Rebind two C50 provenance leaves and one additional, C51-only guard leaf.

    These are provenance hashes, not findings or permission to change data.
    Complete producer-byte equality still bounds every other baseline field.
    """
    profile, binding = sources['profile'], sources['binding']
    require(profile.get('profile') == binding.get('profile') and binding.get('profile') in ('current91-c50','current91-c51'),
            'C50_BASELINE_SOURCE_PROFILE_REQUIRED')
    reader = '../../../sif/src/Repository/InvoiceReadRepository.php'
    owner = '../../../sif/src/Service/HistoricalInvoiceMigrationService.php'
    reader_before = profile['contract_pins'][reader]
    reader_after = effective_contract_pins(profile, binding)[reader]
    owner_before = profile['baseline_runtime_pins'][owner]
    owner_after = profile['runtime_pins'][owner]
    require(profile.get('runtime_rebindings') == binding.get('runtime_rebindings') and
            isinstance(binding.get('runtime_rebindings'), dict) and
            binding['runtime_rebindings'].get(owner) == {'before': owner_before, 'after': owner_after},
            'C50_BASELINE_RUNTIME_REBINDING_DIFFERS')
    pins = document.get('contract_sources_sha256')
    require(isinstance(pins, dict), 'C50_BASELINE_SOURCE_PINS_REQUIRED')
    for source, before, after in (
            ('sif/src/Repository/InvoiceReadRepository.php', reader_before, reader_after),
            ('sif/src/Service/HistoricalInvoiceMigrationService.php', owner_before, owner_after)):
        require(isinstance(before, str) and HEX.fullmatch(before) and
                isinstance(after, str) and HEX.fullmatch(after) and before != after and
                pins.get(source) == before, 'C50_BASELINE_REFERENCE_SOURCE_PIN_DIFFERS')
        pins[source] = after
    if binding['profile'] == 'current91-c51':
        # This single existing baseline17 provenance path also changed when
        # the explicitly scoped C51 constructor context was added. Do not
        # broaden C50 or normalize any baseline finding/data field.
        source = 'sif/src/Database/Uc010MigrationSafetyGuard.php'
        key = '../../../' + source
        before = profile['baseline_runtime_pins'].get(key)
        after = profile['runtime_pins'].get(key)
        require(isinstance(before, str) and HEX.fullmatch(before) and
                isinstance(after, str) and HEX.fullmatch(after) and before != after and
                binding['runtime_rebindings'].get(key) == {'before': before, 'after': after},
                'C51_BASELINE_RUNTIME_REBINDING_DIFFERS')
        require(pins.get(source) == before, 'C51_BASELINE_REFERENCE_SOURCE_PIN_DIFFERS')
        pins[source] = after


def _handoff_leaf(document, keys, old_raw, new_raw):
    parent = document
    for key in keys[:-1]:
        parent = parent[key]
    require(parent[keys[-1]] == digest(old_raw), 'C45_REFERENCE_HANDOFF_LEAF_DIFFERS')
    parent[keys[-1]] = digest(new_raw)


def c45_expected_metadata(metadata, report, sources):
    """Only leaf changes observed in the completed C45 860-artifact run.

    No recursive replacement or ignored hashes. Every rebuilt producer document
    must equal the complete new bytes before a dependent digest is propagated.
    """
    binding = sources['binding']
    root = 'scripts/migration/4bd-2026-10-29/'

    def transformed(name, work):
        before, _, _, new_raw = metadata[name]
        wanted = copy.deepcopy(before)
        work(wanted)
        require(new_raw == producer_bytes(wanted, name), 'C45_METADATA_OUTSIDE_REVIEWED_LEAVES:' + name)
        return wanted

    def catalog(wanted):
        changes = {**binding['code_rebindings'], **binding['implementation_code_rebindings']}
        require(len(changes) == (6 if binding['profile']=='current91-c51' else 5 if binding['profile']=='current91-c50' else 4),
                'C45_EXACT_CATALOG_REBINDINGS_REQUIRED')
        for name, change in changes.items():
            item = wanted['evidence_files_sha256'][name]
            require(item == {'sha256': change['before'], 'authority': 'CANDIDATE_REPOSITORY'},
                    'C45_CATALOG_REFERENCE_LEAF_DIFFERS')
            item['sha256'] = change['after']
        require('current_source_profile' not in wanted and 'scope' in wanted, 'C45_CATALOG_PROFILE_LAYOUT_DIFFERS')
        # The existing compiler appends the profile immediately before scope.
        result = {}
        for key, value in wanted.items():
            if key == 'scope':
                result['current_source_profile'] = copy.deepcopy(binding)
            result[key] = value
        wanted.clear(); wanted.update(result)
    transformed(CATALOG, catalog)

    def references(wanted):
        _runtime_leaf(wanted, ['implementation_sha256', 'reconcile_current_references.py'],
                      'reconcile_current_references.py', sources)
        evidence = wanted['relationship_evidence']
        require('current_source_profile' not in evidence, 'C45_REFERENCE_PROFILE_ALREADY_PRESENT')
        leaves=[('explicit_enrollment_sources',0,None),('invoice_relation_uuid',0,None)]
        if binding['profile'] in ('current91-c50','current91-c51'):
            reader='sif/src/Service/WebSifInvoiceBridgeReadService.php'
            repository='sif/src/Repository/StudentEconomicReadRepository.php'
            service='sif/src/Service/StudentEconomicReadService.php'
            leaves=[('explicit_enrollment_sources',0,reader),('invoice_relation_uuid',0,reader),
                    ('explicit_enrollment_sources',1,repository),
                    ('student_economic_enrollment_reader',0,repository),
                    ('student_economic_enrollment_reader',1,service),
                    ('student_economic_enrollment_reader',2,service)]
        for key,index,expected_path in leaves:
            rows=evidence['references'][key]['evidence']
            require(isinstance(rows,list) and len(rows)>index,'C45_REFERENCE_PHP_LAYOUT_DIFFERS')
            item=rows[index]
            require(item['path'] in binding['reference_php_rebindings'] and
                    (expected_path is None or item['path']==expected_path), 'C45_REFERENCE_PHP_PATH_DIFFERS')
            replacement=binding['reference_php_rebindings'][item['path']]
            require(item['sha256']==replacement['before'],'C45_REFERENCE_PHP_LEAF_DIFFERS')
            item['sha256']=replacement['after']
        if binding['profile'] in ('current91-c50','current91-c51'):
            require(binding.get('reference_evidence_rebindings')==C50_REFERENCE_EVIDENCE_REBINDINGS and
                    sources['profile'].get('reference_evidence_rebindings')==C50_REFERENCE_EVIDENCE_REBINDINGS,
                    'C50_UNREVIEWED_REFERENCE_EVIDENCE_REBINDING')
            for location,change in C50_REFERENCE_EVIDENCE_REBINDINGS.items():
                key,index=location.rsplit(':',1)
                item=evidence['references'][key]['evidence'][int(index)]
                require(item['path']==change['path'] and item['anchor']==change['anchor'] and
                        item['lines']==change['before_lines'],'C50_REFERENCE_EVIDENCE_BASELINE_DIFFERS')
                item['lines']=list(change['after_lines'])
        evidence['current_source_profile'] = copy.deepcopy(binding)
    reference_expected = transformed(REFERENCES, references)
    require(report['reference_diagnostics'] == metadata[REFERENCES][0], 'C45_REFERENCE_TOP_BINDING_DIFFERS')
    report['reference_diagnostics'] = reference_expected

    technical_before = metadata[REVIEW_HANDOFF][2]
    technical_after = metadata[REVIEW_HANDOFF][3]
    transformed(REVIEW_HANDOFF, lambda wanted: _runtime_leaf(wanted,
        ['implementation_sha256', root + 'prepare_four_db_migration.py'], 'prepare_four_db_migration.py', sources))

    def lineage(wanted):
        for helper in ('build_table_migration_plan.py', 'reconcile_current_references.py'):
            _runtime_leaf(wanted, ['implementation_sha256', root + helper], helper, sources)
    lineage_expected = transformed(LINEAGE, lineage)
    require(report['uc011_existing_lineage_projection'] == metadata[LINEAGE][0], 'C45_LINEAGE_TOP_BINDING_DIFFERS')
    report['uc011_existing_lineage_projection'] = lineage_expected

    def rectification(wanted):
        _runtime_leaf(wanted, ['implementation_sha256', root + 'prepare_four_db_migration.py'],
                      'prepare_four_db_migration.py', sources)
        _handoff_leaf(wanted, ['technical_handoff_sha256'], technical_before, technical_after)
    transformed(RECTIFICATION, rectification)
    rectification(report['uc011_rectification_handoff'])

    student_expected = transformed(STUDENT, lambda wanted: _runtime_leaf(wanted,
        ['implementation_sha256', 'build_table_migration_plan.py'], 'build_table_migration_plan.py', sources))
    require(report['uc011_student_history_handoff'] == metadata[STUDENT][0], 'C45_STUDENT_TOP_BINDING_DIFFERS')
    report['uc011_student_history_handoff'] = student_expected
    _handoff_leaf(report, ['uc011_student_history_handoff_artifact_binding', 'artifacts_sha256', 'handoff-report.json'],
                  metadata[STUDENT][2], metadata[STUDENT][3])

    transformed(ARCHIVE_REPORT, lambda wanted: _handoff_leaf(wanted,
        ['SIF_identity_gap_selection', 'technical_handoff_sha256'], technical_before, technical_after))
    _handoff_leaf(report, ['SIF_invoice_identity_gap_selection', 'technical_handoff_sha256'], technical_before, technical_after)
    _handoff_leaf(report, ['uc011_source_archive_candidates', 'report_sha256'],
                  metadata[ARCHIVE_REPORT][2], metadata[ARCHIVE_REPORT][3])


def _compare_verified(reference, reproduced, current_sources=None):
    """Field-bounded comparison; synthetic fixtures may exercise this helper."""
    old, new = reference.report, reproduced.report
    require(set(reference.files) == set(reproduced.files), 'ARTIFACT_PATH_SET_DIFFERS')
    if current_sources is None:
        require(old['implementation_sha256'] == new['implementation_sha256'] and
                old['contract_sha256'] == new['contract_sha256'], 'CODE_OR_CONTRACT_PINS_DIFFER')
    else:
        profile, binding = current_sources['profile'], current_sources['binding']
        require(old['implementation_sha256'] == profile['baseline_runtime_pins'] and
                new['implementation_sha256'] == profile['runtime_pins'] and
                old['contract_sha256'] == profile['contract_pins'] and
                new['contract_sha256'] == effective_contract_pins(profile,binding),
                'C45_CODE_OR_CONTRACT_PROFILE_DIFFERS')
        require('current_source_profile' not in old and new.get('current_source_profile') == binding
                and binding['profile'] in CURRENT_SOURCE_PROFILES
                and binding['profile'] == profile['profile']
                and binding['sha256'] == current_sources['sha256'],
                'C45_REPORT_PROFILE_BINDING_DIFFERS')
    expected = copy.deepcopy(old)
    if current_sources is not None:
        for key in expected['implementation_sha256']:
            expected['implementation_sha256'][key] = current_sources['profile']['runtime_pins'][key]
        expected['current_source_profile'] = copy.deepcopy(current_sources['binding'])
        # The qualified profile may serialize its map alphabetically. Rebind
        # values in place to retain the producer/reference contract key order.
        expected['contract_sha256'].update(effective_contract_pins(current_sources['profile'],current_sources['binding']))
    source_cache = {}
    metadata = {}
    exceptions = EXCEPTIONS if current_sources is None else EXCEPTIONS | C45_METADATA
    for name in sorted(exceptions):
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
    if current_sources is not None and current_sources['binding']['profile'] in ('current91-c50','current91-c51'):
        _c50_baseline_source_pins(baseline, current_sources)
    require(new_baseline_raw == producer_bytes(baseline, BASELINE), 'BASELINE_OUTSIDE_ALLOWED_TIMESTAMP')
    require(baseline_before == old['sif_registered_baseline58_data_review'], 'REFERENCE_BASELINE_BINDING_DIFFERS')
    admin_report = old['administrative_missing_invoice_copy']
    require(admin_report['manifest_sha256'] == digest(old_admin_raw) and
            admin_report['files_sha256']['manifest.json'] == digest(old_admin_raw) and
            admin_report['files_bytes']['manifest.json'] == len(old_admin_raw), 'REFERENCE_ADMIN_BINDING_DIFFERS')
    if current_sources is not None:
        c45_expected_metadata(metadata, expected, current_sources)
    for name in sorted(reference.files):
        if name not in exceptions:
            byte_identical(reference, reproduced, name)
        else:
            raw = metadata[name][3]
            expected['generated_artifacts']['files'][name] = {'sha256': digest(raw), 'bytes': len(raw)}
    admin = expected['administrative_missing_invoice_copy']
    admin['manifest_sha256'] = digest(new_admin_raw)
    admin['files_sha256']['manifest.json'], admin['files_bytes']['manifest.json'] = digest(new_admin_raw), len(new_admin_raw)
    expected['authoritative_nonfiscal_updates']['files_sha256'][PLAN_NAME] = digest(new_plan_raw)
    expected['authoritative_nonfiscal_updates']['files_bytes'][PLAN_NAME] = len(new_plan_raw)
    expected['sif_registered_baseline58_data_review'] = copy.deepcopy(baseline)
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
        'artifact_count': len(reference.files), 'protected_byte_exact_artifacts': len(reference.files) - len(exceptions),
        'allowed_metadata_files': sorted(exceptions), 'validated_source_files': len(source_cache),
        'source_dump_parsing_performed': False, 'database_connections': 0, 'application_allowed': False,
        'all_data_migrated': False, 'runtime_readiness_certified': False}


def verify_current_package(canonical_checkout, prepared_dir, anchor, source_profile, profile_sha256):
    """Verify the selected current profile separately from frozen C43 imports."""
    require(source_profile in CURRENT_SOURCE_PROFILES and isinstance(profile_sha256, str) and HEX.fullmatch(profile_sha256),
            'EXPLICIT_C45_COMPARISON_PROFILE_REQUIRED')
    selected = canonical_preflight(canonical_checkout, prepared_dir, anchor)
    profile_path = selected / 'scripts/migration/4bd-2026-10-29' / CURRENT_SOURCE_PROFILES[source_profile]
    profile_digest, profile_raw = checked_file(profile_path, retain=True, limit=1024 * 1024)
    require(profile_digest == profile_sha256, 'C45_EXTERNAL_SOURCE_PROFILE_SHA_DIFFERS')
    profile = json_document(profile_raw)
    report_digest, report_raw = checked_file(Path(prepared_dir) / REPORT, retain=True, limit=16 * 1024 * 1024)
    report = json_document(report_raw)
    require(profile.get('profile') == source_profile and report_digest == anchor
            and report.get('implementation_sha256') == profile.get('runtime_pins')
            and report.get('contract_sha256') == effective_contract_pins(profile), 'C45_BOOTSTRAP_PROFILE_MAPS_DIFFER')
    child = '''import importlib.util,json,sys
try:
 spec=importlib.util.spec_from_file_location('isolated_current_comparator',sys.argv[1])
 module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
 selected=module.canonical_preflight(sys.argv[2],sys.argv[3],sys.argv[4])
 pipeline=module.configure_preparation(selected)
 binding=pipeline.table_plan.current_source_profile(sys.argv[5],sys.argv[6])
 verification=pipeline.verify_prepared_package(sys.argv[3],sys.argv[4],source_profile=sys.argv[5],source_profile_sha256=sys.argv[6])
 print(json.dumps({'ok':True,'binding':binding,'verification':verification,'verifier_sha256':module.digest(module.Path(pipeline.__file__).read_bytes())}))
except Exception:
 print(json.dumps({'ok':False,'code':'CURRENT_CANONICAL_VERIFICATION_BLOCKED'}));sys.exit(2)
'''
    run = subprocess.run([sys.executable, '-I', '-B', '-c', child, str(Path(__file__).resolve()),
        str(selected), str(Path(prepared_dir).absolute()), anchor, source_profile, profile_sha256],
        capture_output=True, timeout=60, env={'PATH': os.environ.get('PATH', '/usr/bin:/bin')})
    require(run.returncode == 0 and not run.stderr and len(run.stdout) <= 65536, 'C45_CANONICAL_CHILD_VERIFICATION_FAILED')
    result = json_document(run.stdout)
    checked = result.get('verification', {})
    require(result.get('ok') is True and checked.get('ok') is True and checked.get('external_report_anchor_verified') is True
            and checked.get('current_runtime_pin_count') == 90 and checked.get('current_contract_pin_count') == 58
            and checked.get('no_connections_made') is True and checked.get('no_files_written') is True
            and checked.get('application_allowed') is False, 'C45_CANONICAL_VERIFIER_RESULT_DIFFERS')
    require(result.get('binding') == report.get('current_source_profile') and
            result['binding']['sha256'] == profile_sha256 and result['binding']['profile'] == source_profile,
            'C45_CANONICAL_PROFILE_BINDING_DIFFERS')
    require(result.get('verifier_sha256') == profile['runtime_pins']['prepare_four_db_migration.py'],
            'C45_CANONICAL_VERIFIER_SOURCE_DIFFERS')
    require(checked_file(profile_path, retain=True, limit=1024 * 1024) == (profile_digest, profile_raw),
            'C45_SOURCE_PROFILE_CHANGED_DURING_VERIFICATION')
    canonical_preflight(selected, prepared_dir, anchor)
    return {'profile': profile, 'binding': result['binding'], 'sha256': profile_sha256,
            'verifier_sha256': result['verifier_sha256']}


C50_REFERENCE_EVIDENCE_REBINDINGS={
    'explicit_enrollment_sources:0':{
        'path':'sif/src/Service/WebSifInvoiceBridgeReadService.php',
        'anchor':"'INSCRIPCIO'",'before_lines':[59,97],'after_lines':[161,199]},
    'invoice_relation_uuid:0':{
        'path':'sif/src/Service/WebSifInvoiceBridgeReadService.php',
        'anchor':'WHERE UUID_FACTURA','before_lines':[37,61],'after_lines':[144,168]}}

C50_CONTRACT_REBINDINGS={
    '../../../sif/src/Repository/InvoiceReadRepository.php':{
        'before':'51a24fe059616b6fb4e8b84609a4ce4b81343142130c806416c7432f4596921a',
        'after':'8ccd6c5c4a6642b974d1a4b8101a675ed8928e468096cdffca9febeca04a038a'}}


def effective_contract_pins(profile, binding=None):
    """One reviewed C50 PHP reader overlay; frozen58 and SQL stay exact."""
    raw=profile.get('contract_pins')
    require(isinstance(raw,dict),'C45_CONTRACT_PIN_MAP_REQUIRED')
    result=dict(raw)
    if profile.get('profile') in ('current91-c50','current91-c51'):
        changes=profile.get('contract_rebindings')
        require(changes==C50_CONTRACT_REBINDINGS and
                (binding is None or binding.get('contract_rebindings')==changes),
                'C50_UNREVIEWED_CONTRACT_REBINDING')
        for name,change in changes.items():
            require(result.get(name)==change['before'],'C50_CONTRACT_REBINDING_BASELINE_DIFFERS')
            result[name]=change['after']
    else:
        require('contract_rebindings' not in profile and
                (binding is None or 'contract_rebindings' not in binding),
                'C45_UNEXPECTED_CONTRACT_REBINDING')
    return result


def recheck_current_code_closure(canonical_checkout, sources):
    """Rehash non-runtime classifier/authority inputs after comparing data."""
    root = canonical_root(canonical_checkout)
    expected = dict(sources['profile']['baseline_code_inputs'])
    changes = {**sources['binding']['code_rebindings'], **sources['binding']['implementation_code_rebindings']}
    require(len(expected) == 350 and len(changes) ==
            (6 if sources['binding']['profile']=='current91-c51' else 5 if sources['binding']['profile']=='current91-c50' else 4),
            'C45_FINAL_CODE_CLOSURE_LAYOUT_DIFFERS')
    for name, replacement in changes.items():
        require(expected.get(name) == replacement['before'], 'C45_FINAL_CODE_BASELINE_DIFFERS')
        expected[name] = replacement['after']
    for name, replacement in sources['binding']['reference_php_rebindings'].items():
        require(name not in expected, 'C45_FINAL_REFERENCE_PATH_COLLISION')
        expected[name] = replacement['after']
    authority = sources['binding']['authority']
    require(authority['path'] not in expected, 'C45_FINAL_AUTHORITY_PATH_COLLISION')
    expected[authority['path']] = authority['sha256']
    additional = sources['binding'].get('additional_authorities')
    if sources['binding']['profile'] in ('current91-c46','current91-c50','current91-c51'):
        require(isinstance(additional, dict) and additional
                and additional == sources['profile'].get('additional_authorities'),
                'C46_ADDITIONAL_AUTHORITY_BINDING_DIFFERS')
        for name, wanted in additional.items():
            require(isinstance(name, str) and name not in expected
                    and isinstance(wanted, str) and HEX.fullmatch(wanted),
                    'C46_ADDITIONAL_AUTHORITY_LAYOUT_DIFFERS')
            expected[name] = wanted
    else:
        require(additional is None and 'additional_authorities' not in sources['profile'],
                'C45_UNEXPECTED_ADDITIONAL_AUTHORITIES')
    if sources['binding']['profile'] in ('current91-c50','current91-c51'):
        parent=sources['binding'].get('parent_profile')
        expected_parent=({'profile':'current91-c50',
            'path':'scripts/migration/4bd-2026-10-29/current_source_profile_c50.json',
            'sha256':'8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97'}
            if sources['binding']['profile']=='current91-c51' else
            {'profile':'current91-c46',
             'path':'scripts/migration/4bd-2026-10-29/current_source_profile_c46.json',
             'sha256':'50caca236b576722d9d191b6e4e8c81d1597d8cdef8259308c85d1ed59755d64'})
        require(isinstance(parent,dict) and parent==sources['profile'].get('parent_profile')
                and parent==expected_parent and parent['path'] not in expected,
                'C50_FROZEN_PARENT_BINDING_DIFFERS')
        expected[parent['path']]=parent['sha256']
        effective_contract_pins(sources['profile'],sources['binding'])
        for name,change in C50_CONTRACT_REBINDINGS.items():
            relative=Path('scripts/migration/4bd-2026-10-29')/name
            clean=(root/relative).resolve(strict=True).relative_to(root).as_posix()
            require(clean not in expected,'C50_CONTRACT_SOURCE_COLLISION')
            expected[clean]=change['after']
        for key in ('additional_source_pins',):
            extra=sources['binding'].get(key)
            require(isinstance(extra,dict) and extra==sources['profile'].get(key),
                    'C50_EXTRA_SOURCE_BINDING_DIFFERS')
            for name,wanted in extra.items():
                require(isinstance(name,str) and name not in expected
                        and isinstance(wanted,str) and HEX.fullmatch(wanted),
                        'C50_EXTRA_SOURCE_COLLISION_OR_HASH_INVALID')
                expected[name]=wanted
    for name, wanted in expected.items():
        path = root / name
        require(not Path(name).is_absolute() and root in path.resolve(strict=True).parents,
                'C45_FINAL_SOURCE_OUTSIDE_CHECKOUT')
        require(checked_file(path)[0] == wanted, 'C45_CURRENT_CONTEXT_CHANGED_DURING_COMPARISON')
    return len(expected)


def compare(canonical_checkout, reference_prepared_dir, reference_report_sha256,
            reproduced_prepared_dir, reproduced_report_sha256, *, reproduced_canonical_checkout=None,
            source_profile=None, source_profile_sha256=None):
    global _additional_repository_roots
    try:
        options = (reproduced_canonical_checkout, source_profile, source_profile_sha256)
        require(all(value is None for value in options) or all(value is not None for value in options),
                'C45_COMPARISON_OPTIONS_REQUIRED_TOGETHER')
        _additional_repository_roots = ()
        comparator_source = digest(Path(__file__).read_bytes())
        selected = canonical_preflight(canonical_checkout, reference_prepared_dir, reference_report_sha256)
        configure_preparation(selected)
        current_sources = None
        if reproduced_canonical_checkout is None:
            for root, anchor in ((reference_prepared_dir, reference_report_sha256),
                                 (reproduced_prepared_dir, reproduced_report_sha256)):
                preparation.verify_prepared_package(root, anchor)
        else:
            current_root = canonical_root(reproduced_canonical_checkout)
            require(current_root != selected, 'DISTINCT_C45_CANONICAL_CONTEXT_REQUIRED')
            _additional_repository_roots = (current_root,)
            outside_repositories(Path(reference_prepared_dir).absolute())
            outside_repositories(Path(reproduced_prepared_dir).absolute())
            preparation.verify_prepared_package(reference_prepared_dir, reference_report_sha256)
            current_sources = verify_current_package(current_root, reproduced_prepared_dir,
                reproduced_report_sha256, source_profile, source_profile_sha256)
        pins = preparation.preparation_source_pins()
        reference = BoundPackage(reference_prepared_dir, reference_report_sha256)
        reproduced = BoundPackage(reproduced_prepared_dir, reproduced_report_sha256)
        production_profile(reference)
        production_profile(reproduced)
        result = _compare_verified(reference, reproduced, current_sources)
        if current_sources is not None:
            canonical_preflight(current_root, reproduced_prepared_dir, reproduced_report_sha256)
            final_source_count = recheck_current_code_closure(current_root, current_sources)
            require(checked_file(current_root / 'scripts/migration/4bd-2026-10-29' / CURRENT_SOURCE_PROFILES[source_profile])[0]
                    == source_profile_sha256, 'C45_SOURCE_PROFILE_CHANGED_DURING_COMPARISON')
            result.update({'format': 'PRISMA_4BD_CURRENT_SOURCE_COMPARISON_V1',
                'status': ('CURRENT_C51_PROFILE_WITH_EXACT_BOUNDED_METADATA_DIFFERENCES'
                           if source_profile == 'current91-c51' else
                           'CURRENT_C45_PROFILE_WITH_EXACT_BOUNDED_METADATA_DIFFERENCES'
                           if source_profile == 'current91-c45' else
                           'CURRENT_C46_PROFILE_WITH_EXACT_BOUNDED_METADATA_DIFFERENCES'),
                'current_source_profile': source_profile, 'current_source_profile_sha256': source_profile_sha256,
                'reproduced_canonical_verifier_sha256': current_sources['verifier_sha256'],
                'separate_current_canonical_verification': True,
                'reproduced_canonical90_58_prehash_verified_before_import': True,
                'current_source_profile350_checked_by_current_validator': True,
                'reproduced_code_closure_rechecked_paths': final_source_count,
                'source_profile_metadata_files': sorted(C45_METADATA)})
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
    parser.add_argument('--reproduced-canonical-checkout', type=Path)
    parser.add_argument('--source-profile', choices=tuple(CURRENT_SOURCE_PROFILES))
    parser.add_argument('--source-profile-sha256')
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args(argv)
    try:
        comparator_source = digest(Path(__file__).read_bytes())
        selected = canonical_root(args.canonical_checkout)
        output = Path(args.out_private).absolute()
        require(not any(path.is_symlink() for path in (output, *output.parents)), 'RECEIPT_ALIAS_REFUSED')
        output = output.resolve()
        roots = (selected, TOOLS_REPO) + (() if args.reproduced_canonical_checkout is None else
            (canonical_root(args.reproduced_canonical_checkout),))
        require(all(output != root and root not in output.parents for root in roots),
                'RECEIPT_INSIDE_REPOSITORY')
        require(not output.exists(), 'NEW_RECEIPT_PATH_REQUIRED')
        require(all(root.resolve() != output and root.resolve() not in output.parents for root in
                    (args.reference_prepared_dir, args.reproduced_prepared_dir)), 'RECEIPT_MUST_STAY_OUTSIDE_PACKAGES')
        current_options = {} if all(value is None for value in (args.reproduced_canonical_checkout,args.source_profile,args.source_profile_sha256)) else \
            {'reproduced_canonical_checkout':args.reproduced_canonical_checkout,
             'source_profile':args.source_profile,'source_profile_sha256':args.source_profile_sha256}
        result = compare(args.canonical_checkout, args.reference_prepared_dir, args.reference_report_sha256,
                         args.reproduced_prepared_dir, args.reproduced_report_sha256, **current_options)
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
