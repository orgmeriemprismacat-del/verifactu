#!/usr/bin/env python3
"""Verify transported C44 supplement inputs; optionally requalify eight R in pure PHP.

This reader does not execute archived scripts, connect to a database, write a plan,
change a manifest, or certify the whole kit or its historical documentary writer.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

from reproduce_4bd_release import (GuardError, file_digest, identity, no_symlinks,
                                  read_json, relative, require, sha_value, unique_pairs)

PREFIX = 'sources/reviewed-supplement-provenance'
FORMAT = 'PRISMA_C44_REVIEWED_SUPPLEMENT_INPUT_CLOSURE_V1'
INDEX_FORMAT = 'PRISMA_C44_REVIEWED_SUPPLEMENT_REPRODUCTION_INPUTS_V1'
CORE_REF = 'b09f9272d346cfb4f387a211ea3e6f71e151e852'
CORE_FILES = frozenset({
    'sif/src/autoload.php',
    'sif/src/Service/HistoricalRectificationEvidence.php',
    'sif/src/Service/HistoricalInvoicePayloadBuilder.php',
    'sif/src/Service/HistoricalInvoiceDecimal.php',
    'sif/src/Repository/HistoricalInvoiceMigrationRepository.php',
    'sif/src/Domain/UuidGenerator.php',
    'sif/src/Service/PayloadIdempotencyValidator.php',
    'sif/src/Contract/PayloadIdempotencyValidatorInterface.php',
    'sif/src/Exception/SifException.php',
})
JOB_FILES = ('normalizer_input', 'canonical_input', 'expected_normalized',
             'expected_flat', 'expected_payload')


def zero(value):
    return type(value) is int and value == 0


class Reader:
    """Reuse the kit's private-file guards; remember every consumed byte profile."""
    def __init__(self, root, canonical):
        self.root = no_symlinks(root)
        self.canonical = no_symlinks(canonical)
        identity(self.root, directory=True)
        identity(self.canonical, directory=True, private=False)
        self.seen = {}

    def path(self, name, *, canonical=False):
        return no_symlinks((self.canonical if canonical else self.root) / relative(name))

    def check(self, name, expected, size=None, *, canonical=False):
        path = self.path(name, canonical=canonical)
        digest, ident = file_digest(path, private=not canonical)
        require(digest == sha_value(expected), 'DECLARED_INPUT_SHA_DIFFERENT')
        require(size is None or type(size) is int and size >= 0 and path.stat().st_size == size,
                'DECLARED_INPUT_SIZE_DIFFERENT')
        old = self.seen.get(path)
        require(old is None or old == (digest, ident, canonical), 'INPUT_CHANGED_BETWEEN_READS')
        self.seen[path] = (digest, ident, canonical)
        return path

    def data(self, name, expected=None):
        path = self.path(name)
        value, digest, ident = read_json(path)
        require(expected is None or digest == sha_value(expected), 'JSON_INPUT_SHA_DIFFERENT')
        old = self.seen.get(path)
        require(old is None or old == (digest, ident, False), 'JSON_INPUT_CHANGED_BETWEEN_READS')
        self.seen[path] = (digest, ident, False)
        return value

    def recheck(self):
        for path, (digest, ident, canonical) in self.seen.items():
            actual, current = file_digest(path, private=not canonical)
            require((actual, current) == (digest, ident), 'INPUT_CHANGED_DURING_VERIFICATION')


def check_no_authority(value):
    require(isinstance(value, dict), 'OBJECT_MANIFEST_REQUIRED')
    for key in ('application_allowed', 'ready_for_import'):
        if key in value:
            require(value[key] is False, 'SUPPLEMENT_MUST_NOT_GRANT_AUTHORITY')
    if 'database_connections' in value:
        require(zero(value['database_connections']), 'OFFLINE_SUPPLEMENT_REQUIRED')


def verify_reviewed_supplements(kit_root, expected_manifest_sha256, canonical_checkout, *, php_binary=None):
    reader = Reader(kit_root, canonical_checkout)
    base = PREFIX + '/'
    manifest_name = base + 'manifest.json'
    manifest = reader.data(manifest_name, sha_value(expected_manifest_sha256))
    require(manifest.get('format') == FORMAT
            and manifest.get('status') == 'PREPARED_OFFLINE_INPUT_CLOSURE_NOT_IMPORT_AUTHORITY',
            'REVIEWED_SUPPLEMENT_MANIFEST_FORMAT_DIFFERENT')
    check_no_authority(manifest)
    require(manifest.get('SQL_executed') is False
            and manifest.get('historical_documentary_writer_implemented') is False
            and manifest.get('old_scripts_modified') is False
            and manifest.get('current_pure_requalification_cases') == 8,
            'REVIEWED_SUPPLEMENT_SCOPE_DIFFERENT')
    files = manifest.get('files')
    require(isinstance(files, list) and len(files) > 0, 'INPUT_FILE_LIST_REQUIRED')
    declared = {}
    for item in files:
        require(isinstance(item, dict) and set(item) == {'file', 'sha256', 'bytes'},
                'INPUT_DESCRIPTOR_SHAPE_DIFFERENT')
        name = relative(item['file'])
        require(name not in declared and name != 'manifest.json', 'DUPLICATE_INPUT_FILE')
        reader.check(base + name, item['sha256'], item['bytes'])
        declared[name] = item
    actual = set()
    for path in reader.path(PREFIX).rglob('*'):
        no_symlinks(path)
        if path.is_dir():
            identity(path, directory=True)
        else:
            identity(path)
            actual.add(path.relative_to(reader.path(PREFIX)).as_posix())
    require(actual == set(declared) | {'manifest.json'}, 'SUPPLEMENT_TREE_HAS_UNDECLARED_OR_MISSING_FILES')
    index_file = relative(manifest.get('index_file'))
    require(index_file in declared, 'REPRODUCTION_INDEX_NOT_MANIFESTED')
    index = reader.data(base + index_file, manifest['index_sha256'])
    require(index.get('format') == INDEX_FORMAT and index.get('canonical_public_source_ref') == CORE_REF
            and index.get('canonical_checkout_argument_required') is True,
            'REPRODUCTION_INDEX_FORMAT_OR_CANONICAL_REF_DIFFERENT')
    check_no_authority(index)
    require(index.get('SQL_executed') is False and index.get('old_scripts_preserved_unmodified_not_automatically_executed') is True
            and index.get('original_manifests_not_rewritten') is True
            and index.get('current_core_profile_is_distinct_from_original_owner_126b_qualification') is True,
            'REPRODUCTION_HISTORY_OR_READ_ONLY_SCOPE_DIFFERENT')

    # Validate each original, relative manifest without modifying old paths/SHAs.
    original_manifests = index.get('archived_manifest_roots')
    require(isinstance(original_manifests, list) and len(original_manifests) == 6,
            'EXACT_ORIGINAL_MANIFEST_SET_REQUIRED')
    for item in original_manifests:
        root = relative(item['root'])
        old = reader.data(base + root + '/' + relative(item['manifest']))
        check_no_authority(old)
        require(isinstance(old.get('files'), list), 'ORIGINAL_FILE_LIST_REQUIRED')
        names = set()
        for desc in old['files']:
            name = relative(desc['file'])
            require(name not in names, 'DUPLICATE_ORIGINAL_MEMBER')
            names.add(name)
            member = root + '/' + name
            require(member in declared, 'ORIGINAL_MEMBER_NOT_IN_CLOSURE')
            reader.check(base + member, desc['sha256'], desc['bytes'])
    known = reader.data(base + 'archived/known-r/manifest.json')
    seven = reader.data(base + 'archived/seven-r/delivery-manifest.json')
    require(type(known.get('reviewed_known_cases')) is int and known['reviewed_known_cases'] == 1
            and type(seven.get('qualified_seven_cases')) is int and seven['qualified_seven_cases'] == 7
            and seven.get('historical_65_permit_extended') is False,
            'EXACT_REVIEWED_ONE_PLUS_SEVEN_SCOPE_REQUIRED')

    # The old facts producer consumed these 645 already delivered material parts.
    members = index.get('material_original_adapter_argument_members_reused_from_primary')
    require(isinstance(members, list) and len(members) == 645, 'ORIGINAL_MATERIAL_PART_SET_REQUIRED')
    names = set()
    for item in members:
        name = relative(item['file'])
        require(name.startswith('migracio-C43/preparat/continuation43-prepared-r1/uc011_material_handoff/')
                and name not in names, 'PRIMARY_MATERIAL_PATH_DIFFERENT')
        names.add(name)
        reader.check(name, item['sha256'], item['bytes'])
    owner = index.get('owner_profile_files_sha256')
    require(isinstance(owner, dict) and len(owner) == 32
            and index.get('owner_profile_ref') == '126b54e3f1051af3ef550e44be46d2d2eb60da3c'
            and index.get('owner_profile_prefix') == 'sources/uc011-reviewed-profile',
            'EXACT_REVIEWED_OWNER_SOURCE_PROFILE_REQUIRED')
    for name, digest in owner.items():
        reader.check('sources/uc011-reviewed-profile/' + relative(name), digest)
    core = index.get('current_core_profile_sha256')
    require(isinstance(core, dict) and set(core) == CORE_FILES, 'EXACT_CURRENT_PURE_CORE_SOURCE_CLOSURE_REQUIRED')
    for name, digest in core.items():
        reader.check(name, digest, canonical=True)
    policies = index.get('policies_sha256')
    require(isinstance(policies, dict) and len(policies) == 3, 'REVIEWED_POLICY_SOURCE_SET_REQUIRED')
    for name, digest in policies.items():
        require(relative(name).startswith('00-control/01-governanca/'), 'POLICY_PATH_DIFFERENT')
        reader.check(name, digest, canonical=True)

    # Resolve old C42 absolute references via exact data aliases, canonical files,
    # or the one original dump already delivered by the main kit. Never follow
    # or recreate the old absolute path itself and never execute its old script.
    aliases = index.get('original_absolute_path_relocation')
    bindings = index.get('original_C42_source_bindings_sha256')
    require(isinstance(aliases, dict) and isinstance(bindings, dict), 'C42_ORIGINAL_BINDING_INDEX_REQUIRED')
    source_dump_checks = 0
    for origin, digest in bindings.items():
        if origin in aliases:
            desc = aliases[origin]
            require(desc['sha256'] == digest and desc['file'] in declared, 'C42_RELOCATION_HASH_DIFFERENT')
            reader.check(base + relative(desc['file']), digest, desc['bytes'])
        elif '/repo/' in origin:
            reader.check(relative(origin.split('/repo/', 1)[1]), digest, canonical=True)
        elif '/private-sources/' in origin:
            candidates = []
            for path in reader.path('sources/originals').iterdir():
                if path.is_file() and file_digest(no_symlinks(path))[0] == digest:
                    candidates.append(path)
            require(len(candidates) == 1, 'C42_ORIGINAL_DUMP_MISSING_OR_AMBIGUOUS')
            reader.check(candidates[0].relative_to(reader.root).as_posix(), digest)
            source_dump_checks += 1
        else:
            raise GuardError('UNRESOLVED_C42_ORIGINAL_INPUT')
    require(source_dump_checks == 1, 'EXACT_C42_ORIGINAL_DUMP_BINDING_REQUIRED')
    for revision in ('prepared-r1', 'replay-r1'):
        report = reader.data(base + 'archived/c42/' + revision + '/verification.json')
        require(zero(report.get('checks_failed')) and type(report.get('cases')) is int and report['cases'] == 2
                and zero(report.get('new_candidates')) and report.get('SQL_executed') is False,
                'C42_PREPARED_SCOPE_OR_CHECKS_DIFFERENT')
        check_no_authority(report)
        require(all(isinstance(c, dict) and c.get('passed') is True for c in report.get('checks', [])),
                'C42_ORIGINAL_CHECK_NOT_TRUE')
        for desc in report['artifacts']:
            reader.check(base + 'archived/c42/' + revision + '/' + relative(desc['file']), desc['sha256'], desc['bytes'])

    jobs = index.get('current_pure_requalification_jobs')
    require(isinstance(jobs, list) and len(jobs) == 8, 'EXACT_EIGHT_CURRENT_PURE_CASES_REQUIRED')
    request = {'format': 'PRISMA_C44_REVIEWED_SUPPLEMENT_CURRENT_CORE_REQUEST_V1',
               'canonical_checkout': str(reader.canonical), 'core_profile_sha256': core, 'cases': []}
    components = []
    source_ids = set()
    for job in jobs:
        require(set(job) == {'component', *JOB_FILES, 'expected_material_sha256'}, 'PURE_JOB_SHAPE_DIFFERENT')
        components.append(job['component'])
        case = {'component': job['component'], 'expected_material_sha256': sha_value(job['expected_material_sha256'])}
        for key in JOB_FILES:
            require(relative(job[key]) in declared, 'PURE_JOB_INPUT_NOT_MANIFESTED')
            case[key] = reader.data(base + job[key])
        require(isinstance(case['normalizer_input'], dict) and isinstance(case['canonical_input'], dict)
                and isinstance(case['expected_flat'], dict) and isinstance(case['expected_payload'], dict)
                and type(case['expected_flat'].get('legacy_id')) is int
                and type(case['normalizer_input'].get('legacy_rectification_id')) is int
                and case['normalizer_input']['legacy_rectification_id'] == case['expected_flat']['legacy_id']
                and case['expected_flat']['legacy_id'] not in source_ids,
                'PURE_JOB_LEGACY_IDENTITY_DIFFERENT')
        source_ids.add(case['expected_flat']['legacy_id'])
        request['cases'].append(case)
    require(components.count('known_r') == 1 and components.count('separate_seven_r') == 7,
            'ONE_PLUS_SEVEN_PURE_JOB_SCOPE_DIFFERENT')
    pure = None
    if php_binary is not None:
        executable = no_symlinks(php_binary)
        require(executable.is_absolute() and executable.is_file() and os.access(executable, os.X_OK),
                'EXPLICIT_PHP_EXECUTABLE_REQUIRED')
        companion = Path(__file__).resolve().with_suffix('.php')
        before_companion = file_digest(companion, private=False)
        result = subprocess.run([str(executable), str(companion)],
                                input=json.dumps(request, ensure_ascii=False).encode(),
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, check=False)
        require(result.returncode == 0 and result.stderr == b'', 'CURRENT_PURE_REQUALIFICATION_FAILED')
        try:
            pure = json.loads(result.stdout, object_pairs_hook=unique_pairs)
        except (ValueError, UnicodeError):
            raise GuardError('CURRENT_PURE_RESULT_NOT_UNIQUE_JSON') from None
        require(pure.get('status') == 'PASS_CURRENT_CORE_EIGHT_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY'
                and type(pure.get('cases')) is int and pure['cases'] == 8
                and pure.get('strict_normalizer_input_and_payload_matches') == 8
                and pure.get('normalized_material_hash_matches') == 8
                and zero(pure.get('database_connections')) and pure.get('SQL_executed') is False
                and pure.get('owner_writer_invoked') is False and pure.get('application_allowed') is False,
                'CURRENT_PURE_RESULT_SCOPE_DIFFERENT')
        require(file_digest(companion, private=False) == before_companion, 'PURE_COMPANION_CHANGED_DURING_RUN')
    reader.recheck()
    return {
        'format': 'PRISMA_C44_REVIEWED_SUPPLEMENTS_VERIFY_RESULT_V1',
        'status': ('SUPPLEMENTS_VERIFIED_CURRENT_EIGHT_R_REQUALIFIED' if pure else
                   'SUPPLEMENT_INPUTS_VERIFIED_NOT_REQUALIFIED'),
        'archived_input_files': len(files), 'original_manifests_verified': len(original_manifests),
        'shared_primary_material_parts_verified': len(members), 'old_owner_source_files_verified': len(owner),
        'current_canonical_core_files_verified': len(core), 'current_pure_cases_available': 8,
        'current_pure_requalification': pure,
        'old_scripts_executed_or_rewritten': False, 'old_126b_execution_relabelled_as_current': False,
        'whole_kit_integrity_certified': False, 'future_target_profile_or_LAB_UUID_rebinding_executed': False,
        'historical_documentary_writer_implemented': False, 'database_connections': 0, 'SQL_executed': False,
        'application_allowed': False, 'ready_for_import': False,
    }


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--kit-root', type=Path, required=True)
    parser.add_argument('--expected-manifest-sha256', required=True,
                        help='External SHA of the supplement input manifest, not reproduction_manifest.json.')
    parser.add_argument('--canonical-checkout', type=Path, required=True)
    parser.add_argument('--php-binary', type=Path)
    args = parser.parse_args(argv)
    try:
        result = verify_reviewed_supplements(args.kit_root, args.expected_manifest_sha256,
                                            args.canonical_checkout, php_binary=args.php_binary)
        print(json.dumps(result, sort_keys=True))
        return 0
    except (GuardError, OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError):
        print(json.dumps({'format': 'PRISMA_C44_REVIEWED_SUPPLEMENTS_VERIFY_RESULT_V1',
                          'status': 'REVIEWED_SUPPLEMENT_VERIFICATION_FAILED',
                          'application_allowed': False, 'ready_for_import': False}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
