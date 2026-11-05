#!/usr/bin/env python3
"""Verify transported C44 supplement inputs; optionally requalify eight R in pure PHP.

This reader does not execute archived scripts, connect to a database, write a plan,
change a manifest, or certify the whole kit or its historical documentary writer.
"""
from __future__ import annotations

import argparse
from datetime import datetime
from decimal import Decimal
import hashlib
import json
import os
from pathlib import Path
import re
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
C45_PROFILE = 'c45-source-backed-r10'
C45_FORMAT = 'PRISMA_C45_SOURCE_BACKED_R10_PROFILE_V1'
C41_POLICY = '00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md'
C45_RESULT = 'PRISMA_C45_SOURCE_BACKED_R10_VERIFICATION_V1'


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


def jsonl(reader, name):
    """Read already pinned review data, without executing its archived producer."""
    path = reader.path(name)
    require(path in reader.seen, 'REVIEW_JSONL_NOT_PINNED')
    rows = []
    for line in path.read_text(encoding='utf-8').splitlines():
        row = json.loads(line, object_pairs_hook=unique_pairs)
        require(isinstance(row, dict), 'REVIEW_JSONL_OBJECT_REQUIRED')
        rows.append(row)
    return rows


def c45_source_case(review, original, context, canonical, normalizer):
    """Check a frozen independent review; do not classify free-text refund notes."""
    require(isinstance(review, dict) and review.get('format') == 'PRISMA_C45_PRIVATE_SOURCE_REVIEWED_R_PREPARATION_V1'
            and review.get('source_case') == original
            and review.get('old_checks_preserved_unchanged') is True,
            'C45_ORIGINAL_REVIEW_CHANGED')
    check_no_authority(review)
    row = original['legacy_invoice_source']
    parent = original['parent_evidence']['parent_source']
    header = original['parent_evidence']['parent_SIF_header']
    old_checks = original['checks']
    require(original.get('blockers') == ['all_contexts_document_refund_decision_or_action']
            and old_checks.get('all_contexts_document_refund_decision_or_action') is False
            and all(value is True for key, value in old_checks.items()
                    if key != 'all_contexts_document_refund_decision_or_action')
            and len(original['original_context_reviews']) == 1,
            'C45_FROZEN_STRICT_SOURCE_CHECKS_DIFFERENT')
    context_row = context['legacy_invoice_source']
    # The old context reader serialized an unquoted SQL integer as exact text.
    # Preserve that documented representation boundary, without normalizing
    # quoted text, NULL, decimals, leading zeroes or a single invoice value.
    same_cells = set(context_row) == set(row) and all(
        str(value) == context_row[key] if type(value) is int and type(context_row[key]) is str
        else value == context_row[key] for key, value in row.items())
    require(review.get('source_original_all24_unchanged') == row and len(row) == 24
            and same_cells,
            'C45_ORIGINAL_INVOICE_CHANGED')
    enrollment = original['original_context_reviews'][0]['original_context']
    contexts = context['same_explicit_original_invoice_group_context']
    require(len(contexts) == 1 and contexts[0]['original']['row'] == enrollment
            and review['source_raw_sql_literals']['context'] == contexts[0]['original']['raw_SQL_literals'],
            'C45_ORIGINAL_CONTEXT_CHANGED')
    basis = review['independent_source_category_review']
    require(basis.get('documented_cancellation_and_agreed_refund') is True
            and basis.get('exact_note') == enrollment['MOTIU_BAIXA']
            and basis.get('scope_policy') == C41_POLICY
            and basis.get('no_new_R1_category_approval_required') is True
            and basis.get('old_narrow_lexeme_audit_is_not_fiscal_policy') is True,
            'C45_INDEPENDENT_SOURCE_REVIEW_DIFFERENT')
    fact = review['chronology_fact']
    for flag, expected in {'only_dates_or_E_FACT_used': False, 'user_SI_from_C43_extended': False,
                           'bank_refund_execution_asserted': False, 'new_cash_event_created': False,
                           'source_fields_modified': False, 'original_enrollment_paid_before_R_issue': True}.items():
        require(fact.get(flag) is expected, 'C45_SOURCE_CHRONOLOGY_AUTHORITY_DIFFERENT')
    require(fact.get('original_enrollment_FRACCIO') == enrollment['FRACCIO']
            and fact.get('original_enrollment_MOTIU_BAIXA') == enrollment['MOTIU_BAIXA']
            and fact.get('original_enrollment_pag_observacions') == enrollment['pag_observacions']
            and fact.get('parent_original_payment_document') == {
                'num_comanda': parent['num_comanda'], 'forma_pagament': parent['forma_pagament'],
                'data_pagament': parent['data_pagament'], 'amount': parent['import']},
            'C45_SOURCE_PAYMENT_FACT_CHANGED')
    require(datetime.fromisoformat(parent['data_pagament']) < datetime.fromisoformat(row['data'])
            and Decimal(row['import']) == -Decimal(parent['import']) < 0,
            'C45_ORIGINAL_CHRONOLOGY_OR_AMOUNT_DIFFERENT')
    kind = fact.get('kind')
    require(kind in {'EXPLICIT_PAID_PREFIX_PLUS_TPV_ORIGINAL',
                     'DATED_FRACTION_PAID_EVENT_AND_EXPLICIT_HAD_PAID',
                     'DATED_FRACTION_PAID_EVENT', 'TPV_SUCCESS_DOCUMENT_AND_ORDER'},
            'C45_UNREVIEWED_SOURCE_FACT_KIND')
    if kind.startswith('DATED_FRACTION_'):
        match = re.fullmatch(r'\((\d+) € (\d{2}/\d{2}/\d{4})(?: (\d{2}:\d{2}:\d{2}))?\)', enrollment['FRACCIO'])
        require(match is not None and fact.get('fraction_exact_amount_date_matches_original') is True,
                'C45_DATED_PAYMENT_RECORD_REQUIRED')
        paid = datetime.strptime(match[2] + ' ' + (match[3] or '00:00:00'), '%d/%m/%Y %H:%M:%S')
        require(Decimal(match[1]) == Decimal(parent['import'])
                and paid == datetime.fromisoformat(parent['data_pagament']),
                'C45_DATED_PAYMENT_RECORD_DIFFERENT')
    if kind in {'TPV_SUCCESS_DOCUMENT_AND_ORDER', 'EXPLICIT_PAID_PREFIX_PLUS_TPV_ORIGINAL'}:
        require(parent['forma_pagament'] == 'TPV' and type(parent['num_comanda']) is int
                and parent['num_comanda'] > 0, 'C45_ORIGINAL_TPV_DOCUMENT_REQUIRED')
    require(canonical.get('legacy_id') == row['id'] and canonical.get('num_visible') == row['num']
            and canonical.get('emesa_abans_cobrament') == 0
            and canonical.get('payment_status') == 'UNKNOWN' and canonical.get('actor_type') == 'PROCESS'
            and canonical.get('type') == 'R1' and canonical.get('series') == 'R'
            and canonical.get('issue_date') == row['data'] and canonical.get('payment_date') == row['data_pagament']
            and canonical.get('E_FACT') == row['E_FACT']
            and canonical.get('totals', {}).get('total') == row['import'],
            'C45_CANONICAL_SOURCE_VALUES_DIFFERENT')
    evidence = normalizer['evidence']['rectification']
    require(normalizer.get('legacy_rectification_id') == row['id']
            and evidence.get('original_legacy_id') == parent['id']
            and evidence.get('original_uuid_factura') == header['UUID_FACTURA']
            and evidence.get('original_num_visible') == parent['num']
            and evidence.get('mode') == 'DIFERENCIES'
            and evidence.get('reason') == 'WITHDRAWAL_WITH_DOCUMENTED_REFUND',
            'C45_REVIEWED_ORIGINAL_OR_MODE_CHANGED')


def verify_c45_source_backed_r10(kit_root, expected_manifest_sha256, canonical_checkout, *,
                                r10_root, expected_r10_manifest_sha256, source_profile,
                                expected_source_profile_sha256, baseline_canonical_checkout,
                                php_binary=None):
    """Opt-in source review overlay. C44 inputs and their eight-case protocol stay intact."""
    baseline = verify_reviewed_supplements(kit_root, expected_manifest_sha256, baseline_canonical_checkout)
    kit = Reader(kit_root, canonical_checkout)
    r10 = Reader(r10_root, canonical_checkout)
    profile_path = no_symlinks(source_profile)
    profile_reader = Reader(profile_path.parent, canonical_checkout)
    profile = profile_reader.data(profile_path.name, expected_source_profile_sha256)
    require(isinstance(profile, dict) and profile.get('format') == C45_FORMAT and profile.get('profile') == C45_PROFILE,
            'C45_EXPLICIT_PROFILE_REQUIRED')
    check_no_authority(profile)
    require(profile.get('SQL_executed') is False and profile.get('writer_invoked') is False
            and profile.get('r10_manifest_sha256') == sha_value(expected_r10_manifest_sha256)
            and profile.get('baseline_supplement_manifest_sha256') == sha_value(expected_manifest_sha256),
            'C45_IMMUTABLE_BASELINE_BINDING_DIFFERENT')
    kit.check('reproduction_manifest.json', profile['kit_manifest_sha256'])
    manifest = kit.data(PREFIX + '/manifest.json', expected_manifest_sha256)
    index = kit.data(PREFIX + '/' + relative(manifest['index_file']), manifest['index_sha256'])
    core = profile.get('current_core_profile_sha256')
    require(isinstance(core, dict) and set(core) == CORE_FILES
            and profile.get('previous_c43_core_profile_sha256') == index['current_core_profile_sha256']
            and profile.get('previous_c43_public_source_ref') == CORE_REF
            and profile.get('original_owner_profile_ref') == index['owner_profile_ref']
            and profile.get('original_owner_profile_files_sha256') == index['owner_profile_files_sha256'],
            'C45_CURRENT_CORE_AND_OLD_OWNER_PROVENANCE_DIFFERENT')
    for name, digest in core.items():
        kit.check(name, digest, canonical=True)
    policies = profile['policies_sha256']
    require(isinstance(policies, dict) and len(policies) == 2
            and policies.get(C41_POLICY) == index['policies_sha256'][C41_POLICY],
            'C45_POLICY_SOURCE_SET_DIFFERENT')
    new_policy = [name for name in policies if name != C41_POLICY]
    require(len(new_policy) == 1 and relative(new_policy[0]).startswith('00-control/01-governanca/')
            and new_policy[0].endswith('-45.md'), 'C45_GOVERNANCE_POLICY_REQUIRED')
    for name, digest in policies.items():
        kit.check(name, digest, canonical=True)
    require(expected_r10_manifest_sha256 in kit.path(new_policy[0], canonical=True).read_text(encoding='utf-8'),
            'C45_POLICY_DOES_NOT_BIND_REVIEWED_R10_MANIFEST')
    old_manifest = r10.data('manifest.json', expected_r10_manifest_sha256)
    check_no_authority(old_manifest)
    require(old_manifest.get('format') == 'PRISMA_C45_PRIVATE_R_SOURCE_REVIEW_AND_PURE_QUALIFICATION_V1'
            and old_manifest.get('source_cases') == 10 and old_manifest.get('owner_input_files') == 10
            and old_manifest.get('writer_invoked') is False, 'C45_EXACT_TEN_REVIEWED_CASES_REQUIRED')
    declared = set()
    for desc in old_manifest['files']:
        require(isinstance(desc, dict) and set(desc) == {'file', 'bytes', 'sha256'}, 'C45_INPUT_DESCRIPTOR_DIFFERENT')
        name = relative(desc['file'])
        require(name not in declared and name != 'manifest.json', 'C45_DUPLICATE_INPUT_FILE')
        r10.check(name, desc['sha256'], desc['bytes']); declared.add(name)
    actual = set()
    for path in r10.root.rglob('*'):
        no_symlinks(path)
        identity(path, directory=True) if path.is_dir() else identity(path)
        if path.is_file(): actual.add(path.relative_to(r10.root).as_posix())
    require(actual == declared | {'manifest.json'}, 'C45_UNDECLARED_OR_MISSING_INPUT')
    semantic = profile['source_semantics_files']
    require(isinstance(semantic, list) and len(semantic) == 2, 'C45_PAYMENT_WRITER_SOURCE_CLOSURE_REQUIRED')
    semantic_hashes = {}
    for desc in semantic:
        require(isinstance(desc, dict) and set(desc) == {'file', 'canonical_path', 'sha256', 'bytes'}, 'C45_SOURCE_SEMANTICS_DESCRIPTOR_DIFFERENT')
        canonical_path = relative(desc['canonical_path'])
        require(canonical_path.startswith('original/') and canonical_path not in semantic_hashes,
                'C45_SOURCE_SEMANTICS_PATH_DIFFERENT')
        profile_reader.check(desc['file'], desc['sha256'], desc['bytes'])
        semantic_hashes[canonical_path] = desc['sha256']
    for name in ('historical/old-seven-evidence/case-review_PRIVATE.jsonl',
                 'historical/full495-context/293R-documentary-context_PRIVATE.jsonl'):
        desc = next(item for item in manifest['files'] if item['file'] == name)
        kit.check(PREFIX + '/' + name, desc['sha256'], desc['bytes'])
    prior = {row['legacy_source_id']: row for row in jsonl(kit, PREFIX + '/historical/old-seven-evidence/case-review_PRIVATE.jsonl')}
    contexts = {row['legacy_invoice_source']['id']: row for row in jsonl(kit, PREFIX + '/historical/full495-context/293R-documentary-context_PRIVATE.jsonl')}
    require(len(prior) == len(contexts) == 293, 'C45_FROZEN_REVIEW_COHORT_DIFFERENT')
    old_ids = {kit.data(PREFIX + '/' + job['expected_flat'])['legacy_id'] for job in index['current_pure_requalification_jobs']}
    request = {'format': 'PRISMA_C45_SOURCE_BACKED_R10_CURRENT_CORE_REQUEST_V1', 'profile': C45_PROFILE,
               'canonical_checkout': str(kit.canonical), 'core_profile_sha256': core, 'cases': []}
    jobs = profile.get('jobs')
    require(isinstance(jobs, list) and len(jobs) == 10, 'C45_EXACT_TEN_PURE_JOBS_REQUIRED')
    source_ids = set()
    for job in jobs:
        require(isinstance(job, dict) and set(job) == {'component', 'source_review', *JOB_FILES, 'expected_material_sha256'}
                and job['component'] == 'source_backed_r10', 'C45_PURE_JOB_SHAPE_DIFFERENT')
        case = {'component': job['component'], 'expected_material_sha256': sha_value(job['expected_material_sha256'])}
        for key in JOB_FILES:
            require(relative(job[key]) in declared, 'C45_PURE_JOB_INPUT_NOT_MANIFESTED')
            case[key] = r10.data(job[key])
        require(relative(job['source_review']) in declared, 'C45_SOURCE_REVIEW_NOT_MANIFESTED')
        review = r10.data(job['source_review'])
        require(all(isinstance(case[key], dict) for key in JOB_FILES), 'C45_PURE_JOB_OBJECTS_REQUIRED')
        source_id = case['canonical_input'].get('legacy_id')
        require(type(source_id) is int and source_id in prior and source_id not in old_ids
                and source_id not in source_ids, 'C45_SOURCE_ID_MISSING_DUPLICATED_OR_ALREADY_PREPARED')
        source_ids.add(source_id)
        c45_source_case(review, prior[source_id], contexts[source_id], case['canonical_input'], case['normalizer_input'])
        require(review['original_payment_callback_git_blob_sha256']
                == semantic_hashes.get('original/web/realitzaPagamentAutomatic.php')
                and semantic_hashes.get('original/intranet/Intranet.php')
                in review['source_bindings_sha256'].values(), 'C45_PAYMENT_WRITER_SEMANTICS_BINDING_DIFFERENT')
        proof_sha = file_digest(r10.path(job['source_review']))[0]
        require(case['normalizer_input']['evidence']['rectification']['review_reference']
                == 'EXEC41+C45-SOURCE-R1-DIF:' + proof_sha, 'C45_INDEPENDENT_REVIEW_REFERENCE_DIFFERENT')
        request['cases'].append(case)
    pure = None
    current_eight = None
    if php_binary is not None:
        executable = no_symlinks(php_binary)
        require(executable.is_absolute() and executable.is_file() and os.access(executable, os.X_OK),
                'EXPLICIT_PHP_EXECUTABLE_REQUIRED')
        companion = Path(__file__).resolve().with_suffix('.php')
        before = file_digest(companion, private=False)
        eight_request = {'format': 'PRISMA_C44_REVIEWED_SUPPLEMENT_CURRENT_CORE_REQUEST_V1',
                         'canonical_checkout': str(kit.canonical), 'core_profile_sha256': core, 'cases': []}
        for job in index['current_pure_requalification_jobs']:
            case = {'component': job['component'], 'expected_material_sha256': job['expected_material_sha256']}
            case.update({key: kit.data(PREFIX + '/' + job[key]) for key in JOB_FILES})
            eight_request['cases'].append(case)
        eight_run = subprocess.run([str(executable), str(companion)], input=json.dumps(eight_request, ensure_ascii=False).encode(),
                                   stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, check=False)
        require(eight_run.returncode == 0 and eight_run.stderr == b'', 'C45_CURRENT_EIGHT_REGRESSION_FAILED')
        current_eight = json.loads(eight_run.stdout, object_pairs_hook=unique_pairs)
        require(current_eight.get('status') == 'PASS_CURRENT_CORE_EIGHT_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY'
                and current_eight.get('cases') == 8 and current_eight.get('normalized_material_hash_matches') == 8
                and current_eight.get('owner_writer_invoked') is False and zero(current_eight.get('database_connections')),
                'C45_CURRENT_EIGHT_REGRESSION_SCOPE_DIFFERENT')
        run = subprocess.run([str(executable), str(companion)], input=json.dumps(request, ensure_ascii=False).encode(),
                             stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, check=False)
        require(run.returncode == 0 and run.stderr == b'', 'C45_CURRENT_PURE_REQUALIFICATION_FAILED')
        pure = json.loads(run.stdout, object_pairs_hook=unique_pairs)
        require(pure.get('status') == 'PASS_CURRENT_CORE_TEN_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY'
                and pure.get('cases') == 10 and pure.get('source_backed_r10') == 10
                and pure.get('strict_normalizer_input_and_payload_matches') == 10
                and pure.get('normalized_material_hash_matches') == 10
                and zero(pure.get('database_connections')) and pure.get('SQL_executed') is False
                and pure.get('owner_writer_invoked') is False and pure.get('application_allowed') is False,
                'C45_CURRENT_PURE_RESULT_DIFFERENT')
        require(file_digest(companion, private=False) == before, 'PURE_COMPANION_CHANGED_DURING_RUN')
    kit.recheck(); r10.recheck(); profile_reader.recheck()
    return {'format': C45_RESULT, 'profile': C45_PROFILE,
            'status': 'PASS_CURRENT_CORE_TEN_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY' if pure else 'VERIFIED_INPUTS_ONLY_NOT_IMPORT_AUTHORITY',
            'kit_manifest_sha256': profile['kit_manifest_sha256'], 'r10_manifest_sha256': expected_r10_manifest_sha256,
            'source_profile_sha256': expected_source_profile_sha256, 'cases': 10, 'source_backed_r10_cases': 10,
            'current_pure_requalification_cases': 10 if pure else 0, 'current_core_source_closure_checked': True,
            'source_facts_original_match': True, 'baseline_eight_case_verification': baseline,
            'current_core_eight_case_regression': current_eight,
            'current_pure_requalification': pure, 'old_126b_execution_relabelled_as_current': False,
            'frozen_C43_artifacts_modified': False, 'old_producer_raw_review_counts_changed': False,
            'material_source_review_is_SIF_admission': False, 'database_connections': 0, 'SQL_executed': False,
            'owner_writer_invoked': False, 'application_allowed': False, 'ready_for_import': False}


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
    parser.add_argument('--profile', choices=('c44', C45_PROFILE), default='c44')
    parser.add_argument('--baseline-canonical-checkout', type=Path)
    parser.add_argument('--r10-root', type=Path)
    parser.add_argument('--expected-r10-manifest-sha256')
    parser.add_argument('--source-profile', type=Path)
    parser.add_argument('--expected-source-profile-sha256')
    args = parser.parse_args(argv)
    try:
        extras = (args.baseline_canonical_checkout, args.r10_root, args.expected_r10_manifest_sha256,
                  args.source_profile, args.expected_source_profile_sha256)
        if args.profile == 'c44':
            require(all(value is None for value in extras), 'C45_ARGUMENTS_REQUIRE_EXPLICIT_PROFILE')
            result = verify_reviewed_supplements(args.kit_root, args.expected_manifest_sha256,
                                                args.canonical_checkout, php_binary=args.php_binary)
        else:
            require(all(value is not None for value in extras), 'C45_EXPLICIT_INPUT_ARGUMENTS_REQUIRED')
            result = verify_c45_source_backed_r10(
                args.kit_root, args.expected_manifest_sha256, args.canonical_checkout,
                r10_root=args.r10_root, expected_r10_manifest_sha256=args.expected_r10_manifest_sha256,
                source_profile=args.source_profile, expected_source_profile_sha256=args.expected_source_profile_sha256,
                baseline_canonical_checkout=args.baseline_canonical_checkout, php_binary=args.php_binary)
        print(json.dumps(result, sort_keys=True))
        return 0
    except (GuardError, OSError, ValueError, TypeError, KeyError, ArithmeticError,
            AttributeError, StopIteration, subprocess.SubprocessError):
        print(json.dumps({'format': C45_RESULT if args.profile == C45_PROFILE else 'PRISMA_C44_REVIEWED_SUPPLEMENTS_VERIFY_RESULT_V1',
                          'status': 'REVIEWED_SUPPLEMENT_VERIFICATION_FAILED',
                          'application_allowed': False, 'ready_for_import': False}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
