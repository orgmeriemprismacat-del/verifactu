#!/usr/bin/env python3
"""Verify a private reproduction kit and invoke the existing offline 4BD CLI.

This launcher contains no SQL executor, importer or data transformation.
"""
from __future__ import annotations

import argparse
import copy
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
from dataclasses import dataclass

REPO = Path(__file__).resolve().parents[2]
CANONICAL_RELATIVE = 'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py'
MANIFEST_NAME = 'reproduction_manifest.json'
OWNER_REF = '126b54e3f1051af3ef550e44be46d2d2eb60da3c'
PREPARED_SHA = 'e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d'
TARGET_SHA = '2dd8325eef1f5e8a19736ea0673272b5d7eb88fb11943e2e220a8ef5f7c38e4a'
CODE_BASE = 'b09f9272d346cfb4f387a211ea3e6f71e151e852'
TARGETS = {'web_dev', 'gestio_dev', 'intra_dev', 'sif_dev'}


class GuardError(ValueError):
    """A fixed diagnostic code, never a private record or configuration value."""


def require(condition, code):
    if not condition:
        raise GuardError(code)


def sha_value(value):
    require(isinstance(value, str) and re.fullmatch('[a-f0-9]{64}', value) is not None,
            'LOWERCASE_EXTERNAL_SHA256_REQUIRED')
    return value


def relative(value):
    require(isinstance(value, str) and bool(value) and '\\' not in value and ':' not in value
            and not any(ord(c) < 32 or ord(c) == 127 for c in value)
            and not value.startswith('/') and all(p not in ('', '.', '..') for p in value.split('/')),
            'UNSAFE_RELATIVE_PATH')
    return value


def no_symlinks(path):
    path = Path(os.path.abspath(path))
    for part in (path, *path.parents):
        require(not part.is_symlink(), 'SYMLINK_PATH_FORBIDDEN')
    return path


def identity(path, *, directory=False, private=True):
    s = path.lstat()
    require(stat.S_ISDIR(s.st_mode) if directory else stat.S_ISREG(s.st_mode),
            'REGULAR_PRIVATE_DIRECTORY_OR_FILE_REQUIRED')
    if private:
        require(stat.S_IMODE(s.st_mode) == (0o700 if directory else 0o600),
                'PRIVATE_MODE_700_OR_600_REQUIRED')
    if not directory:
        require(s.st_nlink == 1, 'HARDLINK_INPUT_FORBIDDEN')
    return (s.st_dev, s.st_ino, s.st_size, s.st_mtime_ns, s.st_ctime_ns, s.st_mode, s.st_nlink)


def file_digest(path, *, private=True):
    no_symlinks(path)
    before = identity(path, private=private)
    h = hashlib.sha256()
    fd = os.open(path, os.O_RDONLY | getattr(os, 'O_NOFOLLOW', 0))
    with os.fdopen(fd, 'rb') as stream:
        opened = os.fstat(stream.fileno())
        require((opened.st_dev, opened.st_ino, opened.st_size, opened.st_mtime_ns,
                 opened.st_ctime_ns, opened.st_mode, opened.st_nlink) == before,
                'OPENED_FILE_IDENTITY_DIFFERS')
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(block)
        after = os.fstat(stream.fileno())
        require((after.st_dev, after.st_ino, after.st_size, after.st_mtime_ns,
                 after.st_ctime_ns, after.st_mode, after.st_nlink) == before,
                'OPENED_FILE_CHANGED_WHILE_HASHING')
    require(identity(path, private=private) == before, 'FILE_CHANGED_WHILE_HASHING')
    return h.hexdigest(), before


def unique_pairs(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'DUPLICATE_JSON_KEY')
        result[key] = value
    return result


def read_json(path):
    require(path.stat().st_size <= 8 * 1024 * 1024, 'MANIFEST_TOO_LARGE')
    before = identity(path)
    raw = path.read_bytes()
    require(identity(path) == before, 'JSON_CHANGED_WHILE_READING')
    return json.loads(raw, object_pairs_hook=unique_pairs), hashlib.sha256(raw).hexdigest(), before


@dataclass
class Kit:
    root: Path
    manifest: dict
    manifest_sha256: str
    identities: dict
    directories: dict

    def path(self, name):
        return self.root / relative(name)

    def recheck(self):
        other = load_kit(self.root, self.manifest_sha256)
        require(other.identities == self.identities and other.directories == self.directories,
                'KIT_CHANGED_DURING_REPRODUCTION')


def load_kit(kit_root, expected_manifest_sha256):
    expected = sha_value(expected_manifest_sha256)
    root = no_symlinks(kit_root)
    identity(root, directory=True)
    require(root != REPO and REPO not in root.parents, 'PRIVATE_KIT_INSIDE_REPOSITORY')
    mp = root / MANIFEST_NAME
    require(file_digest(mp)[0] == expected, 'EXTERNAL_MANIFEST_SHA_MISMATCH')
    manifest, digest, mid = read_json(mp)
    require(digest == expected, 'EXTERNAL_MANIFEST_SHA_MISMATCH')
    keys = {'format', 'files', 'source_dir', 'owner_checkout', 'owner_ref', 'prepared_dir',
            'prepared_report_sha256', 'current_targets', 'intra_as_of',
            'reference_runtime_pins', 'reference_contract_pins', 'reference_code_files',
            'reviewed_supplement_provenance', 'code_public_base', 'repo_code_input_pins'}
    require(isinstance(manifest, dict) and set(manifest) == keys
            and manifest['format'] == 'PRISMA_4BD_REPRODUCTION_KIT_V1', 'KIT_MANIFEST_FORMAT_INVALID')
    files = manifest['files']
    require(isinstance(files, dict) and bool(files) and MANIFEST_NAME not in files,
            'EXACT_KIT_FILE_SET_REQUIRED')
    for name, record in files.items():
        relative(name)
        require(isinstance(record, dict) and set(record) == {'sha256', 'bytes'}
                and type(record['bytes']) is int and record['bytes'] >= 0,
                'KIT_FILE_RECORD_INVALID')
        sha_value(record['sha256'])
    observed = {}; directories = {}
    for folder, children, names in os.walk(root, followlinks=False):
        folder = Path(folder)
        directories[str(folder.relative_to(root))] = identity(folder, directory=True)
        for child in children:
            no_symlinks(folder / child)
            identity(folder / child, directory=True)
        for name in names:
            path = folder / name
            rel = path.relative_to(root).as_posix()
            wanted = {'sha256': expected, 'bytes': mid[2]} if rel == MANIFEST_NAME else files.get(rel)
            require(wanted is not None, 'UNMANIFESTED_KIT_FILE')
            actual, fid = file_digest(path)
            require(actual == wanted['sha256'] and fid[2] == wanted['bytes'], 'KIT_FILE_SIZE_OR_SHA_MISMATCH')
            observed[rel] = fid
    require(set(observed) == set(files) | {MANIFEST_NAME}, 'KIT_FILE_SET_INCOMPLETE')
    for key in ('source_dir', 'owner_checkout', 'prepared_dir', 'reviewed_supplement_provenance'):
        path = root / relative(manifest[key])
        identity(path, directory=True)
        require(any(name.startswith(manifest[key] + '/') for name in files), 'EMPTY_REQUIRED_KIT_DIRECTORY')
    require(manifest['owner_ref'] == OWNER_REF and manifest['prepared_report_sha256'] == PREPARED_SHA,
            'C43_REVIEWED_OWNER_AND_PREPARED_REPORT_REQUIRED')
    prepared_report = manifest['prepared_dir'] + '/preparation_report.json'
    require(prepared_report in files and files[prepared_report]['sha256'] == PREPARED_SHA,
            'C43_PREPARED_REPORT_NOT_MANIFEST_BOUND')
    require(manifest['intra_as_of'] == '2026-11-04 16:00:00', 'C43_EXPLICIT_INTRA_AS_OF_REQUIRED')
    require(manifest['code_public_base'] == CODE_BASE and isinstance(manifest['repo_code_input_pins'], dict)
            and len(manifest['repo_code_input_pins']) == 350, 'C43_CLASSIFICATION_CODE_CLOSURE_REQUIRED')
    for name, value in manifest['repo_code_input_pins'].items():
        relative(name); sha_value(value)
    for key, count in (('reference_runtime_pins', 90), ('reference_contract_pins', 58)):
        require(isinstance(manifest[key], dict) and len(manifest[key]) == count, 'C43_EXACT_90_58_PINS_REQUIRED')
        for value in manifest[key].values():
            sha_value(value)
    current = manifest['current_targets']
    require(isinstance(current, dict) and set(current) == {'template', 'template_sha256', 'target_files'}
            and current['template_sha256'] == TARGET_SHA and isinstance(current['target_files'], dict)
            and set(current['target_files']) == TARGETS,
            'C43_CURRENT_TARGET_BINDING_REQUIRED')
    for name in (current['template'], *current['target_files'].values()):
        require(relative(name) in files, 'CURRENT_TARGET_FILE_NOT_MANIFEST_BOUND')
    require(files[current['template']]['sha256'] == TARGET_SHA, 'ORIGINAL_TARGET_TEMPLATE_SHA_DIFFERS')
    refs = manifest['reference_code_files']
    require(isinstance(refs, dict) and bool(refs), 'CANONICAL_REFERENCE_CODE_REQUIRED')
    for name, record in refs.items():
        relative(name)
        require(isinstance(record, dict) and set(record) == {'sha256', 'bytes', 'delivery_path'},
                'REFERENCE_CODE_RECORD_INVALID')
        sha_value(record['sha256'])
        require(type(record['bytes']) is int and record['bytes'] >= 0, 'REFERENCE_CODE_RECORD_INVALID')
        delivery = relative(record['delivery_path'])
        require(delivery in files and {k: record[k] for k in ('sha256', 'bytes')} == files[delivery],
                'REFERENCE_CODE_COPY_NOT_MANIFEST_BOUND')
    return Kit(root, manifest, expected, observed, directories)


def canonical_root(checkout):
    root = no_symlinks(checkout)
    identity(root, directory=True, private=False)
    return root


def canonical_script(checkout):
    return canonical_root(checkout) / CANONICAL_RELATIVE


def load_canonical(checkout):
    sys.dont_write_bytecode = True
    script = canonical_script(checkout)
    sys.path.insert(0, str(script.parent))
    spec = importlib.util.spec_from_file_location('_reviewed_4bd_canonical', script)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def inspect_kit(kit, canonical_checkout, canonical=None):
    checkout = canonical_root(canonical_checkout)
    require(kit.root != checkout and checkout not in kit.root.parents, 'PRIVATE_KIT_INSIDE_CANONICAL_CHECKOUT')
    # Check the complete selected source closure before importing any of it.
    code_pins = dict(kit.manifest['repo_code_input_pins'])
    for mapping in ('reference_runtime_pins', 'reference_contract_pins'):
        for name, expected in kit.manifest[mapping].items():
            require(isinstance(name, str) and not Path(name).is_absolute() and '\\' not in name,
                    'UNSAFE_CANONICAL_PIN_PATH')
            path = no_symlinks(canonical_script(checkout).parent / name)
            require(checkout in path.parents, 'CANONICAL_PIN_OUTSIDE_CHECKOUT')
            rel = path.relative_to(checkout).as_posix()
            require(rel not in code_pins or code_pins[rel] == expected, 'CONFLICTING_CANONICAL_CODE_PIN')
            code_pins[rel] = expected
    for name, expected in code_pins.items():
        path = checkout / name
        require(path.is_file(), 'REQUIRED_CANONICAL_CHECKOUT_CODE_INPUT_MISSING')
        require(file_digest(path, private=False)[0] == expected, 'CANONICAL_CLASSIFICATION_CODE_DIFFERS')
    for name, record in kit.manifest['reference_code_files'].items():
        path = checkout / name
        require(path.is_file(), 'REQUIRED_CANONICAL_CHECKOUT_REFERENCE_MISSING')
        actual, fid = file_digest(path, private=False)
        require(actual == record['sha256'] and fid[2] == record['bytes'], 'CANONICAL_REFERENCE_CODE_DIFFERS')
    canonical = load_canonical(checkout) if canonical is None else canonical
    runtime, contracts = canonical.preparation_source_pins()
    require(runtime == kit.manifest['reference_runtime_pins']
            and contracts == kit.manifest['reference_contract_pins'], 'CANONICAL_90_58_SOURCE_PINS_DIFFER')
    pinned = json.loads(canonical.POSTFLIGHT_PINS.read_text())['sources']
    inputs = {}
    for name, record in pinned.items():
        candidates = [kit.path(kit.manifest['source_dir']) / item['filename']
                      for item in [record, *record.get('accepted_alternatives', [])]]
        existing = [p for p in candidates if p.is_file()]
        require(len(existing) == 1 and existing[0].relative_to(kit.root).as_posix() in kit.manifest['files'],
                'CANONICAL_SOURCE_DELIVERY_MISSING_OR_AMBIGUOUS')
        inputs[name] = existing[0]
    canonical.validate_inputs(inputs, 'all')
    owner = canonical.invoice_material.owner_contract(kit.path(kit.manifest['owner_checkout']), OWNER_REF)
    require(owner['adapter']['owner_contract_status'] == 'REVIEWED_SOURCE_PROFILE_MATCH',
            'REVIEWED_OWNER_SOURCE_PROFILE_REQUIRED')
    return canonical


def fresh_output(path, kit, canonical_checkout):
    path = no_symlinks(path)
    checkout = canonical_root(canonical_checkout)
    require(path != kit.root and kit.root not in path.parents and path != REPO and REPO not in path.parents,
            'OUTPUT_MUST_BE_OUTSIDE_KIT_AND_REPOSITORY')
    require(path != checkout and checkout not in path.parents, 'OUTPUT_INSIDE_CANONICAL_CHECKOUT')
    require(not path.exists(), 'FRESH_OUTPUT_REQUIRED')
    require(path.parent.is_dir(), 'EXISTING_OUTPUT_PARENT_REQUIRED')
    path.mkdir(mode=0o700, exist_ok=False)
    return path


def write_new(path, raw):
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(fd, 'wb') as stream:
        stream.write(raw)
        stream.flush()
        os.fsync(stream.fileno())


def rebind_targets(kit, output):
    current = kit.manifest['current_targets']
    template, digest, _ = read_json(kit.path(current['template']))
    require(digest == current['template_sha256'] and template.get('format') == 'PRISMA_CURRENT_TARGET_EXPORTS_V2'
            and template.get('context') == {'kind': 'ISOLATED_LABORATORY'}
            and set(template.get('targets', {})) == TARGETS, 'ORIGINAL_V2_TEMPLATE_INVALID')
    bound = copy.deepcopy(template)
    target_dir = output / 'targets'
    target_dir.mkdir(mode=0o700, exist_ok=False)
    for name in sorted(TARGETS):
        rel = current['target_files'][name]
        source = kit.path(rel)
        expected = kit.manifest['files'][rel]
        require(template['targets'][name]['sha256'] == expected['sha256'], 'TARGET_COPY_TEMPLATE_SHA_DIFFERS')
        suffix = source.suffix.lower()
        require(suffix in ('.sql', '.zip'), 'SUPPORTED_CANONICAL_EXPORT_SUFFIX_REQUIRED')
        dest = target_dir / (name + suffix)
        before = identity(source)
        require(before == kit.identities[rel], 'TARGET_INPUT_IDENTITY_CHANGED')
        h = hashlib.sha256(); size = 0
        fd = os.open(dest, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, 'wb') as sink, source.open('rb') as src:
            for block in iter(lambda: src.read(1024 * 1024), b''):
                sink.write(block); h.update(block); size += len(block)
            sink.flush(); os.fsync(sink.fileno())
        require(identity(source) == before and size == expected['bytes'] and h.hexdigest() == expected['sha256'],
                'TARGET_CHANGED_DURING_BYTE_COPY')
        require(file_digest(dest)[0] == expected['sha256'], 'TARGET_COPY_SHA_DIFFERS')
        bound['targets'][name]['path'] = dest.relative_to(output).as_posix()
    path = output / 'current_targets_manifest.json'
    raw = (json.dumps(bound, indent=2, sort_keys=True) + '\n').encode()
    write_new(path, raw)
    return path, hashlib.sha256(raw).hexdigest()


def child_command(mode, kit, canonical_checkout, output=None, binding=None):
    command = [sys.executable, '-B', str(canonical_script(canonical_checkout))]
    if mode == 'verify-prepared':
        return command + ['--mode', 'verify-package', '--prepared-dir', str(kit.path(kit.manifest['prepared_dir'])),
                          '--expected-report-sha256', kit.manifest['prepared_report_sha256']]
    command += ['--mode', mode, '--source-dir', str(kit.path(kit.manifest['source_dir'])),
                '--out-private', str(output / 'canonical'), '--scope', 'all', '--zero-date-policy', 'preserve-legacy']
    if mode == 'prepare':
        command += ['--batch-size', '100', '--uc011-owner-checkout', str(kit.path(kit.manifest['owner_checkout'])),
                    '--uc011-owner-ref', OWNER_REF, '--prepare-invoice-migration',
                    '--invoice-candidate-scope', 'all-sif-id-gaps']
    else:
        command += ['--current-targets-manifest', str(binding[0]), '--current-targets-manifest-sha256', binding[1],
                    '--intra-as-of', kit.manifest['intra_as_of']]
    return command


def child_summary(raw):
    try:
        value = json.loads(raw, object_pairs_hook=unique_pairs)
        return value if isinstance(value, dict) else None
    except (ValueError, UnicodeError):
        return None


def qualify_child(mode, kit, canonical, output, binding, child_code, summary=None):
    """Require existing canonical final markers; exit2 alone is never REVIEW."""
    if mode == 'verify-prepared':
        require(child_code == 0 and isinstance(summary, dict) and summary.get('ok') is True
                and summary.get('status') == 'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED'
                and summary.get('no_connections_made') is True and summary.get('application_allowed') is False,
                'CANONICAL_PACKAGE_VERIFICATION_NOT_QUALIFIED')
        return summary
    expected_code = 2 if mode == 'postflight' else 0
    require(child_code == expected_code, 'UNEXPECTED_CANONICAL_CHILD_EXIT')
    root = output / 'canonical'
    profile = 'postflight' if mode == 'postflight' else 'preparation'
    pending, marker = canonical.PUBLICATION_PROFILES[profile]
    require(not os.path.lexists(root / pending), 'CANONICAL_PUBLICATION_STILL_PENDING')
    report, digest, rid = read_json(root / marker)
    require(report.get('no_connections_made') is True and report.get('application_allowed') is False
            and report.get('scope') == 'all', 'CANONICAL_FINAL_REPORT_BOUNDARY_INVALID')
    if mode == 'prepare':
        require(report.get('format') == 'PRISMA_FOUR_DB_PREPARATION_V1', 'CANONICAL_PREPARATION_MARKER_REQUIRED')
        verified = canonical.verify_prepared_package(root, digest)
        require(verified.get('ok') is True and verified.get('status') == 'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED'
                and verified.get('no_connections_made') is True, 'NEW_CANONICAL_PACKAGE_NOT_VERIFIED')
        return {'status': 'PREPARED_NOT_APPLIED', 'report_sha256': digest, 'canonical_verification': verified}
    require(report.get('format') == 'PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1'
            and report.get('mode') == 'postflight' and report.get('status') == 'POSTFLIGHT_PREPARED_REVIEW_REQUIRED'
            and report.get('ready_for_cutover') is False and report.get('review_required') is True
            and report.get('current_target_manifest_sha256') == binding[1]
            and report.get('current_target_sha256') == {n: kit.manifest['files'][r]['sha256']
                for n, r in kit.manifest['current_targets']['target_files'].items()}
            and report.get('implementation_sha256') == kit.manifest['reference_runtime_pins']
            and report.get('contract_sha256') == kit.manifest['reference_contract_pins'],
            'CANONICAL_POSTFLIGHT_REVIEW_MARKER_REQUIRED')
    declared = report.get('generated_artifacts')
    require(isinstance(declared, dict) and set(declared) == {'files', 'directories', 'scope', 'application_allowed'}
            and isinstance(declared['files'], dict) and bool(declared['files'])
            and isinstance(declared['directories'], list), 'CANONICAL_OUTPUT_DESCRIPTOR_REQUIRED')
    binder = canonical.GeneratedOutputBinding(root, publication_profile='postflight')
    for name in declared['directories']:
        identity(root / relative(name), directory=True)
        binder.directory(name)
    for name, record in declared['files'].items():
        identity(root / relative(name))
        require(isinstance(record, dict) and set(record) == {'sha256', 'bytes'}, 'CANONICAL_OUTPUT_RECORD_INVALID')
        binder.file(name, record['sha256'], record['bytes'])
    require(binder.report() == declared, 'CANONICAL_OUTPUT_DESCRIPTOR_DIFFERS')
    binder.verify(publication=True)
    require(identity(root / marker) == rid and file_digest(root / marker)[0] == digest
            and not os.path.lexists(root / pending), 'CANONICAL_FINAL_MARKER_CHANGED')
    return {'status': 'POSTFLIGHT_PREPARED_REVIEW_REQUIRED', 'report_sha256': digest,
            'verified_artifact_files': len(declared['files']), 'review_required': True, 'ready_for_cutover': False}


def execute(mode, kit, canonical_checkout, output=None):
    env = os.environ.copy(); env['PYTHONDONTWRITEBYTECODE'] = '1'
    receipt = {'format': 'PRISMA_4BD_REPRODUCTION_LAUNCH_RECEIPT_V1', 'mode': mode,
               'manifest_sha256': kit.manifest_sha256, 'application_allowed': False,
               'all_data_migrated': False, 'hosting_verified': False, 'child_returncode': None}
    if mode == 'verify-prepared':
        child = subprocess.run(child_command(mode, kit, canonical_checkout), capture_output=True, env=env)
        receipt['child_returncode'] = child.returncode
        try:
            kit.recheck(); canonical = inspect_kit(kit, canonical_checkout)
            receipt['canonical_result'] = qualify_child(mode, kit, canonical, None, None,
                                                        child.returncode, child_summary(child.stdout))
            receipt['status'] = 'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED'
            return child.returncode, receipt
        except Exception:
            receipt['status'] = 'CANONICAL_VERIFICATION_FAILED_REVIEW_REQUIRED'
            return child.returncode or 2, receipt
    output = fresh_output(output, kit, canonical_checkout)
    try:
        binding = rebind_targets(kit, output) if mode == 'postflight' else None
        command = child_command(mode, kit, canonical_checkout, output, binding)
        stdout_fd = os.open(output / 'child.stdout.log', os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        stderr_fd = os.open(output / 'child.stderr.log', os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(stdout_fd, 'wb') as stdout, os.fdopen(stderr_fd, 'wb') as stderr:
            child = subprocess.run(command, stdout=stdout, stderr=stderr, env=env)
        for name in ('child.stdout.log', 'child.stderr.log'):
            (output / name).chmod(0o600)
        receipt.update(child_returncode=child.returncode, command=command)
        kit.recheck(); canonical = inspect_kit(kit, canonical_checkout)
        if binding:
            receipt['rebound_current_targets_manifest_sha256'] = binding[1]
            receipt['original_current_targets_template_sha256'] = kit.manifest['current_targets']['template_sha256']
        try:
            receipt['canonical_result'] = qualify_child(mode, kit, canonical, output, binding, child.returncode)
            receipt['status'] = receipt['canonical_result']['status']
            wrapper_code = child.returncode
        except Exception:
            receipt['status'] = 'CANONICAL_FINAL_REPORT_NOT_QUALIFIED_REVIEW_REQUIRED'
            wrapper_code = child.returncode or 2
        write_new(output / 'reproduction_receipt.json', (json.dumps(receipt, indent=2) + '\n').encode())
        return wrapper_code, {k: v for k, v in receipt.items() if k != 'command'}
    except Exception:
        receipt['status'] = 'WRAPPER_GUARD_BLOCKED_REVIEW_PRIVATE_OUTPUT'
        if not (output / 'reproduction_receipt.json').exists():
            write_new(output / 'reproduction_receipt.json', (json.dumps(receipt, indent=2) + '\n').encode())
        raise


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', required=True, choices=('inspect', 'verify-prepared', 'prepare', 'postflight'))
    parser.add_argument('--kit-root', type=Path, required=True)
    parser.add_argument('--canonical-checkout', type=Path, required=True)
    parser.add_argument('--expected-manifest-sha256', required=True)
    parser.add_argument('--out-private', type=Path)
    args = parser.parse_args(argv)
    try:
        require((args.out_private is not None) == (args.mode in ('prepare', 'postflight')),
                'OUTPUT_ONLY_REQUIRED_FOR_PREPARE_OR_POSTFLIGHT')
        kit = load_kit(args.kit_root, args.expected_manifest_sha256)
        inspect_kit(kit, args.canonical_checkout)
        if args.mode == 'inspect':
            kit.recheck()
            result = {'mode': 'inspect', 'status': 'KIT_AND_CANONICAL_INPUT_CONTRACTS_VERIFIED_NOT_APPLIED',
                      'files': len(kit.manifest['files']), 'runtime_pins': 90, 'contract_pins': 58,
                      'application_allowed': False, 'all_data_migrated': False}
            code = 0
        else:
            code, result = execute(args.mode, kit, args.canonical_checkout, args.out_private)
        print(json.dumps(result))
        return code
    except Exception as exc:
        print(json.dumps({'ok': False, 'code': str(exc) if isinstance(exc, GuardError) else 'REPRODUCTION_GUARD_BLOCKED',
                          'application_allowed': False, 'all_data_migrated': False}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
