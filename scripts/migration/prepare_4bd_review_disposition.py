#!/usr/bin/env python3
"""Consolidate private review dispositions without changing any owner input.

The R10 source verifier remains the authority for source checks. This reader only
joins its externally pinned result to existing source identities. It grants no
import capability, writes no SQL, and never invokes a database or a writer.
"""
from __future__ import annotations

import argparse
from collections import Counter
import csv
import io
import hashlib
import json
import os
from pathlib import Path
import re
import sys

from reproduce_4bd_release import (GuardError, REPO, file_digest, identity,
                                  load_kit, no_symlinks, read_json, relative,
                                  require, sha_value, unique_pairs)
from verify_4bd_reviewed_supplements import Reader, PREFIX

FORMAT = 'PRISMA_C45_PRIVATE_REVIEW_DISPOSITION_V1'
REPORT_FORMAT = 'PRISMA_C45_SOURCE_BACKED_R10_VERIFICATION_V1'
REPORT_STATUSES = {'VERIFIED_INPUTS_ONLY_NOT_IMPORT_AUTHORITY',
                   'PASS_CURRENT_CORE_TEN_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY'}
ARCHIVE = 'invoice_source_archive_candidates/'
INVOICE_COLUMNS = {'id', 'factura_relacionada', 'tipus', 'any', 'ordre', 'num',
                   'data', 'data_pagament', 'num_comanda', 'generada', 'rao', 'cif',
                   'adreca', 'cp', 'poblacio', 'concepte1', 'concepte2', 'import',
                   'entitat', 'forma_pagament', 'curs', 'hores', 'observacions', 'E_FACT'}
ADMIN_FIELDS = {
    frozenset({'ordre'}): ('SOURCE_INTERNAL_ORDER_INCONSISTENCY_PRINTED_NUM_UNCHANGED_TARGET_COHERENT', False),
    frozenset({'data_pagament'}): ('SOURCE_ZERO_DATE_TARGET_NULL_DOCUMENTARY_REPRESENTATION_NOT_PAYMENT', False),
    frozenset({'data_pagament', 'forma_pagament'}): ('SOURCE_PAYMENT_ANNOTATION_ABSENT_TARGET_NOT_FINANCIAL_EVENT', False),
    frozenset({'observacions'}): ('SOURCE_ANNOTATION_ABSENT_TARGET', False),
    frozenset({'factura_relacionada'}): ('RELATED_ORIGINAL_ID_DIVERGENCE_OWNER_RECONCILIATION', True),
    frozenset({'data'}): ('ISSUE_DATE_DIVERGENCE_SAME_VISIBLE_2016_NUMBER_SOURCE_DATE_2015', True),
    frozenset({'import', 'observacions'}): ('AMOUNT_AND_SOURCE_REFUND_ANNOTATION_DIVERGENCE_OWNER_RECONCILIATION', True),
}


def positive(value):
    require(type(value) is int and 0 < value <= 2147483647, 'POSITIVE_SOURCE_ID_REQUIRED')
    return value


def safe_report(report, expected):
    require(isinstance(report, dict) and report.get('format') == REPORT_FORMAT
            and report.get('profile') == 'c45-source-backed-r10' and report.get('status') in REPORT_STATUSES, 'VERIFIED_R10_SOURCE_REPORT_REQUIRED')
    require(report.get('r10_manifest_sha256') == sha_value(expected)
            and report.get('current_core_source_closure_checked') is True
            and report.get('source_facts_original_match') is True,
            'R10_SOURCE_REPORT_BINDING_DIFFERENT')
    require(all(type(report.get(k)) is int and report[k] == 10 for k in
                ('cases', 'source_backed_r10_cases', 'current_pure_requalification_cases')),
            'EXACT_TEN_SOURCE_CASES_REQUIRED')
    require(report.get('application_allowed') is False and report.get('ready_for_import') is False
            and report.get('SQL_executed') is False and report.get('owner_writer_invoked') is False
            and type(report.get('database_connections')) is int and report['database_connections'] == 0,
            'SOURCE_REPORT_MUST_NOT_GRANT_AUTHORITY')
    return sha_value(report.get('kit_manifest_sha256'))


def json_lines(reader, name, expected):
    path = reader.check(name, expected)
    require(path.stat().st_size <= 8 * 1024 * 1024, 'PRIVATE_INDEX_TOO_LARGE')
    try:
        rows = [json.loads(line, object_pairs_hook=unique_pairs) for line in path.read_text().splitlines()]
    except (ValueError, UnicodeError):
        raise GuardError('PRIVATE_INDEX_NOT_UNIQUE_JSON') from None
    require(all(isinstance(row, dict) for row in rows), 'PRIVATE_INDEX_OBJECT_ROWS_REQUIRED')
    return rows


def source_index(rows, series, count):
    require(len(rows) == count, 'RAW_SOURCE_COHORT_COUNT_DIFFERENT')
    result = {}
    for row in rows:
        src = row.get('source', {})
        require(isinstance(src, dict) and isinstance(src.get('invoice'), dict), 'RAW_SOURCE_OBJECT_REQUIRED')
        invoice = src['invoice']
        ident = positive(src.get('legacy_id'))
        require(type(invoice.get('id')) is int and invoice['id'] == ident and invoice.get('tipus') in series
                and ident not in result, 'RAW_SOURCE_IDENTITY_AMBIGUOUS')
        require(row.get('application_allowed') is False and row.get('ready_for_import') is False,
                'RAW_INDEX_MUST_NOT_GRANT_AUTHORITY')
        result[ident] = row
    return result


def consolidate(ordinary, raw_review, excluded, old_ids, r10_ids):
    """An identity join only; these sets cannot create fiscal classifications."""
    require(len(ordinary) == 64 and len(raw_review) == 310 and len(excluded) == 121
            and len(old_ids) == 8 and len(r10_ids) == 10, 'FINITE_DISPOSITION_SCOPE_DIFFERENT')
    require(not (set(ordinary) & set(raw_review) or set(ordinary) & set(excluded)
                 or set(raw_review) & set(excluded)), 'SOURCE_COHORTS_OVERLAP')
    require(not (old_ids & r10_ids) and (old_ids | r10_ids) <= set(raw_review),
            'QUALIFIED_R_IDS_OVERLAP_OR_ARE_OUTSIDE_RAW_REVIEW')
    require(Counter(row['source']['invoice']['tipus'] for row in raw_review.values()) == {'R': 293, 'A': 17}
            and all(raw_review[i]['source']['invoice']['tipus'] == 'R' for i in old_ids | r10_ids),
            'QUALIFIED_IDS_MUST_BE_RECTIFICATIONS_IN_RAW_INDEX')
    remaining_before = set(raw_review) - old_ids
    remaining = remaining_before - r10_ids
    records = []
    for group, status in ((ordinary, 'PREVIOUS_SOURCE_PREPARED_ORDINARY'),
                          (excluded, 'APPROVED_SIF_EXCLUSION_PRESERVE_GESTIO'),
                          (raw_review, None)):
        for ident, row in group.items():
            disposition = status or ('PREVIOUS_SEPARATE_R_SOURCE_PREPARED' if ident in old_ids else
                                     'C45_SEPARATE_R_SOURCE_PREPARED' if ident in r10_ids else
                                     'MATERIAL_REVIEW_REMAINS')
            records.append({'legacy_source_id': ident, 'source_series': row['source']['invoice']['tipus'],
                            'disposition': disposition, 'original_review_codes': row.get('review_codes', []),
                            'ready_for_import': False, 'application_allowed': False})
    records.sort(key=lambda row: row['legacy_source_id'])
    return {'counts': {'original_identity_gaps': len(records), 'raw_review_unchanged': len(raw_review),
                       'raw_review_R_unchanged': 293, 'raw_review_A_unchanged': 17,
                       'previous_material_pending': len(remaining_before),
                       'previous_material_pending_R': 285, 'previous_material_pending_A': 17,
                       'remaining_material_pending': len(remaining), 'remaining_material_pending_R': 275,
                       'remaining_material_pending_A': 17, 'approved_SIF_excluded_preserve_GESTIO': len(excluded),
                       'previous_source_prepared_ordinary': len(ordinary), 'previous_source_prepared_R': len(old_ids),
                       'additional_source_prepared_R': len(r10_ids), 'source_prepared_total': len(ordinary) + len(old_ids) + len(r10_ids)},
            'records_PRIVATE': records}


def administrative_disposition(reader, kit, path, expected):
    """Check explicit compiled evidence against the unchanged private review.

    This is a documentary disposition of protected existing invoices. Neither
    the supplied audit nor this join certifies a fiscal correction or payment.
    """
    path = no_symlinks(path)
    require(path != REPO and REPO not in path.parents, 'PRIVATE_REVIEW_INSIDE_REPOSITORY')
    audit, digest, before = read_json(path)
    require(digest == sha_value(expected), 'ADMINISTRATIVE_REVIEW_SHA_DIFFERENT')
    name = 'migracio-C43/postflight_LAB_REVIEW/administrative_history/administrative_invoice_history_review.jsonl'
    raw_sha = kit.manifest['files'][name]['sha256']
    raw = json_lines(reader, name, raw_sha)
    source_hashes = audit.get('source_sha256')
    original_hashes = {desc['sha256'] for member, desc in kit.manifest['files'].items()
                       if member.startswith(relative(kit.manifest['source_dir']) + '/')}
    require(isinstance(source_hashes, dict)
            and set(source_hashes) == {'original_gestio', 'initial_gestio_dev', 'initial_sif_dev'}
            and len(set(source_hashes.values())) == 3 and set(source_hashes.values()) <= original_hashes
            and audit.get('review_sha256') == raw_sha, 'ADMIN_COMPILED_SOURCE_PROVENANCE_DIFFERENT')
    require(len(raw) == 31, 'EXACT_THIRTY_ONE_PROTECTED_ROWS_REQUIRED')
    pending = {r['raw_pk']['id']: r for r in raw if not r.get('snapshot_alias_explanation')}
    require(len(pending) == 14 and audit.get('format') == 'C45_ADMIN14_READONLY_AUDIT_V1'
            and audit.get('SQL_executed') is False and isinstance(audit.get('cases'), list)
            and len(audit['cases']) == 14, 'EXACT_COMPILED_ADMIN_FOURTEEN_REQUIRED')
    seen = set(); records = []; material = 0
    for case in audit['cases']:
        review = case.get('review', {})
        ident = review.get('raw_pk', {}).get('id')
        require(ident in pending and ident not in seen and review == pending[ident], 'ADMIN_REVIEW_IDENTITY_OR_RAW_DIFF_CHANGED')
        seen.add(ident)
        original, target = case.get('original24', {}), case.get('initial_target24', {})
        require(set(original) == set(target) == INVOICE_COLUMNS and original['id'] == target['id'] == ident,
                'ADMIN_24_CELL_IDENTITY_DIFFERENT')
        diffs = review['differing_fields']; fields = frozenset(diffs)
        require(fields in ADMIN_FIELDS and {k for k in original if original[k] != target[k]} == fields,
                'ADMIN_DIFF_FIELDS_DIFFERENT')
        require(all(original[k] == v['original_literal'] and target[k] == v['target_literal'] for k, v in diffs.items()),
                'ADMIN_LITERAL_EVIDENCE_DIFFERENT')
        category, needs_material = ADMIN_FIELDS[fields]
        require(case.get('classification') == category and case.get('no_update_authorized') is True,
                'ADMIN_DIAGNOSTIC_CLASSIFICATION_DIFFERENT')
        relations, docs = case.get('sif_origin_relations'), case.get('sif_documents')
        require(isinstance(relations, list) and len(relations) == 1 and isinstance(docs, list) and len(docs) == 1,
                'ADMIN_EXISTING_SIF_ORIGIN_NOT_UNIQUE')
        rel, doc = relations[0], docs[0]
        require(rel.get('SOURCE_TYPE') == "'HISTORIC_WEB_FACTURES'" and rel.get('SOURCE_ID') == ident
                and rel.get('RELATION_TYPE') == "'HISTORIC_LINK'" and rel.get('UUID_FACTURA') == doc.get('UUID_FACTURA')
                and doc.get('ESTAT_FACTURA') == "'HISTORICAL'" and doc.get('ESTAT_AEAT') == "'NO_VERIFACTU'"
                and doc.get('SOURCE_CHANNEL') == "'MIGRACIO'", 'ADMIN_EXISTING_SIF_IDENTITY_DIFFERENT')
        if fields == {'ordre'}:
            number = re.fullmatch(r"'A([0-9]{4})/([1-9][0-9]*)'", original['num'])
            require(number is not None and target['num'] == original['num'] == doc.get('NUM_VISIBLE')
                    and target['ordre'] == number[2] == doc.get('NUM_SEQ') and original['ordre'] != target['ordre'],
                    'ADMIN_SOURCE_ORDER_DIAGNOSIS_UNPROVEN')
        if fields == {'data_pagament'}:
            require(original['data_pagament'] == "'0000-00-00 00:00:00'" and target['data_pagament'] == 'NULL',
                    'ADMIN_ZERO_DATE_DIAGNOSIS_UNPROVEN')
        material += needs_material
        # FACTURA_RELACIONADA is a legacy business group, never an original-invoice FK.
        output_category = ('RELATED_BUSINESS_GROUP_DIVERGENCE_OWNER_RECONCILIATION'
                           if fields == {'factura_relacionada'} else category)
        records.append({'legacy_source_id': ident, 'classification': output_category, 'preserve_existing_GESTIO_and_SIF': True,
                        'material_reconciliation_remains': needs_material, 'fiscal_resolution_claimed': False})
    require(seen == set(pending) and material == 5, 'ADMIN_NINE_FIVE_PARTITION_DIFFERENT')
    require((file_digest(path)[0], identity(path)) == (digest, before), 'ADMIN_REVIEW_CHANGED_DURING_READ')
    return {'raw_protected_divergences_unchanged': 31, 'previously_explained_archive_aliases': 17,
            'documented_protected_cases': 14, 'documentary_order_or_zero_date_differences': 9,
            'amount_date_or_related_group_material_differences': 5, 'new_user_decision_required_to_preserve': False,
            'compiled_review_sha256': digest, 'compiled_evidence_not_independent_fiscal_certification': True,
            'records_PRIVATE': records}


def build_review_disposition(kit_root, r10_root, expected_r10_manifest_sha256, *, validated_source_report,
                             administrative_review=None, expected_administrative_review_sha256=None):
    kit_sha = safe_report(validated_source_report, expected_r10_manifest_sha256)
    kit = load_kit(kit_root, kit_sha)
    reader = Reader(kit.root, REPO)
    r10 = Reader(r10_root, REPO)
    manifest = r10.data('manifest.json', expected_r10_manifest_sha256)
    require(isinstance(manifest, dict), 'R10_MANIFEST_OBJECT_REQUIRED')
    require(manifest.get('format') == 'PRISMA_C45_PRIVATE_R_SOURCE_REVIEW_AND_PURE_QUALIFICATION_V1'
            and manifest.get('application_allowed') is False and manifest.get('ready_for_import') is False
            and type(manifest.get('database_connections')) is int and manifest['database_connections'] == 0
            and manifest.get('writer_invoked') is False, 'R10_MANIFEST_SCOPE_DIFFERENT')
    declared = {}
    require(isinstance(manifest.get('files'), list), 'R10_FILE_DESCRIPTORS_REQUIRED')
    for desc in manifest['files']:
        require(isinstance(desc, dict) and set(desc) == {'file', 'sha256', 'bytes'}, 'R10_FILE_DESCRIPTOR_DIFFERENT')
        sha_value(desc['sha256'])
        require(type(desc['bytes']) is int and desc['bytes'] >= 0, 'R10_FILE_BYTES_REQUIRED')
        name = relative(desc['file'])
        require(name not in declared, 'R10_DUPLICATE_MANIFEST_MEMBER')
        declared[name] = desc
    new_ids = set()
    for name, desc in declared.items():
        if re.fullmatch(r'cases/case-[0-9]{5}/owner-normalizer-input_PRIVATE\.json', name):
            item = r10.data(name, desc['sha256'])
            ident = positive(item.get('legacy_rectification_id'))
            require(ident not in new_ids, 'R10_DUPLICATE_SOURCE_ID')
            new_ids.add(ident)
    index_name = PREFIX + '/relocation-and-reproduction-index_PRIVATE.json'
    index = reader.data(index_name, kit.manifest['files'][index_name]['sha256'])
    old_ids = set()
    jobs = index.get('current_pure_requalification_jobs', [])
    require(len(jobs) == 8, 'EXACT_EIGHT_PREVIOUS_R_REQUIRED')
    for job in jobs:
        name = PREFIX + '/' + relative(job['expected_flat'])
        item = reader.data(name, kit.manifest['files'][name]['sha256'])
        ident = positive(item.get('legacy_id'))
        require(ident not in old_ids, 'PREVIOUS_R_DUPLICATE_SOURCE_ID')
        old_ids.add(ident)
    prefix = relative(kit.manifest['prepared_dir']) + '/' + ARCHIVE
    groups = []
    for name, series, count in (('source-archive-candidates.jsonl', {'A'}, 64),
                                ('source-archive-review.jsonl', {'R', 'A'}, 310),
                                ('source-archive-exclusions.jsonl', {'A'}, 121)):
        key = prefix + name
        groups.append(source_index(json_lines(reader, key, kit.manifest['files'][key]['sha256']), series, count))
    require(all(row.get('exclusion_code') == 'SL_2015_ORIGINAL_ARCHIVE_GESTIO_ONLY'
                and row.get('status') == 'EXCLUDED_FROM_SIF_KEEP_GESTIO' for row in groups[2].values()),
            'APPROVED_SIF_EXCLUSION_PROFILE_DIFFERENT')
    result = {'format': FORMAT, 'status': 'PREPARED_REVIEW_DISPOSITION_NOT_IMPORT_AUTHORITY',
              'application_allowed': False, 'ready_for_import': False, 'source_qualification_is_admission': False,
              'fiscal_or_material_approval_invented': False, 'historical_inputs_modified': False,
              'SQL_executed': False, 'database_connections': 0, 'writer_invoked': False,
              'contains_personal_data': True, 'store_outside_git': True,
              'kit_manifest_sha256': kit_sha, 'r10_manifest_sha256': expected_r10_manifest_sha256,
              **consolidate(*groups, old_ids, new_ids)}
    require((administrative_review is None) == (expected_administrative_review_sha256 is None),
            'ADMIN_REVIEW_PATH_AND_EXTERNAL_SHA_REQUIRED_TOGETHER')
    if administrative_review is not None:
        result['administrative_existing_invoice_disposition'] = administrative_disposition(
            reader, kit, administrative_review, expected_administrative_review_sha256)
    r10.recheck(); reader.recheck(); kit.recheck()
    return result



WORKSHEET_FORMAT = 'PRISMA_C45_PRIVATE_HUMAN_REVIEW_WORKSHEET_V1'
HUMAN_FIELDS = ('responsible_resolution', 'confirmed_reason', 'confirmed_original', 'chronology_evidence')
WORKSHEET_FIELDS = ('legacy_source_id', 'invoice_number', 'series', 'issue_date',
                    'documentary_payment_date', 'amount', 'legacy_business_group', 'E_FACT_electronic_flag',
                    'original_review_codes', 'recorded_blocker_codes', 'source_invoice_observations',
                    'source_cancellation_and_payment_notes', 'parent_candidates_not_approved',
                    'known_SIF_links_for_candidates', 'recorded_owner_candidate_status', 'link_status',
                    *HUMAN_FIELDS, 'review_aid_only', 'display_escaped_fields')



def worksheet_invoice_match(original, recorded):
    # Old documentary JSON encoded the integer hours field as a string.
    # No monetary/date/text normalization or source mutation is allowed.
    if set(original) != set(recorded):
        return False
    for key in original:
        if original[key] == recorded[key]:
            continue
        if key != 'hores' or not ((type(original[key]) is int and isinstance(recorded[key], str)
                                   and str(original[key]) == recorded[key])
                                  or (type(recorded[key]) is int and isinstance(original[key], str)
                                      and str(recorded[key]) == original[key])):
            return False
    return True


def worksheet_records(raw_review, disposition, dossiers, prior_reviews, deferred_numbers, extra_contexts=None):
    """Expose recorded facts only; human resolution fields intentionally stay blank."""
    pending = {positive(r['legacy_source_id']): r for r in disposition['records_PRIVATE']
               if r['disposition'] == 'MATERIAL_REVIEW_REMAINS'}
    require(len(pending) == 292 and set(pending) <= set(raw_review), 'EXACT_PENDING_WORKSHEET_SCOPE_REQUIRED')
    require(Counter(raw_review[i]['source']['invoice']['tipus'] for i in pending) == {'R': 275, 'A': 17},
            'WORKSHEET_SERIES_COUNTS_DIFFERENT')
    extra_contexts = extra_contexts or {}
    records = []; deferred = 0
    compact = lambda value: json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(',', ':'))
    for ident in sorted(pending):
        raw = raw_review[ident]; invoice = raw['source']['invoice']; dossier = dossiers.get(ident)
        require(raw.get('application_allowed') is False and raw.get('ready_for_import') is False,
                'WORKSHEET_SOURCE_MUST_NOT_GRANT_AUTHORITY')
        if dossier is not None:
            require(worksheet_invoice_match(invoice, dossier['legacy_invoice_source']), 'WORKSHEET_DOSSIER_INVOICE_DIFFERENT')
        previous = prior_reviews.get(ident, {})
        require(not previous or worksheet_invoice_match(invoice, previous['legacy_invoice_source']), 'WORKSHEET_PRIOR_SOURCE_DIFFERENT')
        contexts = ([c['original']['row'] for c in dossier['same_explicit_original_invoice_group_context']]
                    if dossier is not None else extra_contexts.get(ident, []))
        notes = [{key: context.get(key) for key in ('ID', 'DATA_BAIXA', 'MOTIU_BAIXA', 'pag_observacions',
                  'OBSERVACIONS', 'COMENTARIS', 'DATA PAG', 'PAGAMENT')} for context in contexts]
        candidates = []; links = []
        for candidate in dossier.get('candidate_parents_not_approved', []) if dossier else []:
            parent = candidate['source']['row']
            candidates.append({key: parent.get(key) for key in ('id', 'num', 'data', 'import')})
            links.append({'candidate_legacy_id': parent['id'],
                          'existing_SIF_historical_origin_matches': candidate.get('SIF_historical_origin_matches', []),
                          'existing_rectifications': candidate.get('existing_rectifications_linked_to_this_candidate_parent', [])})
        is_deferred = invoice['num'] in deferred_numbers
        deferred += is_deferred
        require(not is_deferred or invoice['tipus'] == 'A', 'DEFERRED_LINK_CASE_MUST_REMAIN_ORDINARY_UNKNOWN')
        amount = str(invoice['import'])
        require(re.fullmatch(r'-?[0-9]+(?:\.[0-9]+)?', amount) is not None, 'EXACT_DECIMAL_WORKSHEET_AMOUNT_REQUIRED')
        records.append({'legacy_source_id': ident, 'invoice_number': invoice['num'], 'series': invoice['tipus'],
            'issue_date': invoice.get('data'), 'documentary_payment_date': invoice.get('data_pagament'),
            'amount': amount, 'legacy_business_group': invoice.get('factura_relacionada'),
            'E_FACT_electronic_flag': invoice.get('E_FACT'), 'original_review_codes': compact(raw.get('review_codes', [])),
            'recorded_blocker_codes': compact(previous.get('blockers', [])),
            'source_invoice_observations': invoice.get('observacions'),
            'source_cancellation_and_payment_notes': compact(notes),
            'parent_candidates_not_approved': compact(candidates), 'known_SIF_links_for_candidates': compact(links),
            'recorded_owner_candidate_status': (dossier.get('owner_R_candidate_result') or {}).get('status', '') if dossier else '',
            'link_status': ('DEFERRED_UNKNOWN_LINKS_NOT_MANUAL_INVOICE' if is_deferred else
                            'DOCUMENTARY_CANDIDATES_NOT_APPROVED' if candidates else
                            'SOURCE_GROUP_CONTEXT_ONLY' if contexts else 'NO_EXPLICIT_SOURCE_GROUP_CONTEXT'),
            **dict.fromkeys(HUMAN_FIELDS, ''), 'review_aid_only': 'NO_IMPORT_OR_APPROVAL_AUTHORITY'})
    require(deferred == len(deferred_numbers) == 6, 'EXACT_SIX_DEFERRED_LINK_CASES_REQUIRED')
    return records


def worksheet_csv(records):
    """Reversible apostrophe display escape; amounts remain strict decimal text."""
    stream = io.StringIO(newline='')
    writer = csv.DictWriter(stream, fieldnames=WORKSHEET_FIELDS, lineterminator='\n')
    writer.writeheader()
    for record in records:
        row = dict(record); escaped = []
        for key, value in row.items():
            text = '' if value is None else str(value)
            if key == 'amount':
                require(re.fullmatch(r'-?[0-9]+(?:\.[0-9]+)?', text) is not None, 'EXACT_DECIMAL_WORKSHEET_AMOUNT_REQUIRED')
            dangerous = (text.startswith(("'", '\ufeff')) or bool(text and ord(text[0]) < 32)
                         or text.lstrip().startswith(('=', '+', '-', '@')))
            if key != 'amount' and dangerous:
                text = "'" + text; escaped.append(key)
            row[key] = text
        row['display_escaped_fields'] = ';'.join(escaped)
        writer.writerow(row)
    return ('\ufeff' + stream.getvalue()).encode('utf8')


def build_review_worksheet(kit_root, disposition_path, expected_disposition_sha256):
    path = no_symlinks(disposition_path)
    disposition, digest, before = read_json(path)
    require(digest == sha_value(expected_disposition_sha256) and disposition.get('format') == FORMAT
            and disposition.get('application_allowed') is False and disposition.get('ready_for_import') is False,
            'WORKSHEET_REVIEWED_DISPOSITION_REQUIRED')
    kit = load_kit(kit_root, sha_value(disposition['kit_manifest_sha256']))
    reader = Reader(kit.root, REPO)
    def data(name):
        require(name in kit.manifest['files'], 'WORKSHEET_INPUT_NOT_IN_FROZEN_KIT')
        return reader.data(name, kit.manifest['files'][name]['sha256'])
    def lines(name):
        require(name in kit.manifest['files'], 'WORKSHEET_INPUT_NOT_IN_FROZEN_KIT')
        return json_lines(reader, name, kit.manifest['files'][name]['sha256'])
    prefix = relative(kit.manifest['prepared_dir']) + '/' + ARCHIVE
    raw = source_index(lines(prefix + 'source-archive-review.jsonl'), {'A', 'R'}, 310)
    historical = PREFIX + '/historical/'
    dossiers = {}
    for filename in ('293R-documentary-context_PRIVATE.jsonl', '16A-beforepayment-documentary-context_PRIVATE.jsonl'):
        for item in lines(historical + 'full495-context/' + filename):
            ident = positive(item['legacy_invoice_source']['id'])
            require(ident not in dossiers, 'DUPLICATE_WORKSHEET_DOSSIER')
            dossiers[ident] = item
    previous = {positive(r['legacy_source_id']): r for r in lines(historical + 'old-seven-evidence/case-review_PRIVATE.jsonl')}
    require(len(previous) == 293, 'EXACT_PREVIOUS_R_REVIEW_SCOPE_REQUIRED')
    deferred = data(PREFIX + '/archived/c42/prepared-r1/deferred-links-reference_PRIVATE.json')
    require(deferred.get('cases') == 6 and deferred.get('status') == 'DEFERRED_AWAITING_ORIGINAL_LINKS_FROM_RESPONSIBLE'
            and deferred.get('independent_manual_invoice_classification') is False,
            'SIX_DEFERRED_UNKNOWN_LINKS_MUST_NOT_BECOME_MANUAL')
    csv_name = historical + 'c42-inputs/ASSO6-contextless-business-review-PRIVATE.csv'
    csv_path = reader.check(csv_name, deferred['case_CSV_sha256'])
    with csv_path.open(newline='') as stream:
        deferred_numbers = {r['numero_factura'] for r in csv.DictReader(stream)}
    # One ordinary C40 case predates the additional16A dossier. Reuse the
    # existing original-dump reader for its explicit group, never a PII join.
    pending_ids = {r['legacy_source_id'] for r in disposition['records_PRIVATE'] if r['disposition'] == 'MATERIAL_REVIEW_REMAINS'}
    missing = pending_ids - set(dossiers)
    require(all(raw[i]['source']['invoice']['tipus'] == 'A' for i in missing), 'MISSING_R_CONTEXT_DOSSIER')
    extra = {i: [] for i in missing}
    if missing:
        sys.path.insert(0, str(REPO / 'scripts/migration/4bd-2026-10-29'))
        import generate_private_commercial_delta as original_reader
        import nonfiscal_batch_runner as scalar
        report = data(prefix + 'source-archive-candidates-report.json')
        original_sha = sha_value(report['source_sha256'])
        choices = [name for name, desc in kit.manifest['files'].items()
                   if name.startswith(kit.manifest['source_dir'] + '/') and desc['sha256'] == original_sha]
        require(len(choices) == 1, 'WORKSHEET_ORIGINAL_GESTIO_SOURCE_AMBIGUOUS')
        original = reader.check(choices[0], original_sha)
        groups = {raw[i]['source']['invoice']['factura_relacionada']: i for i in missing}
        require(None not in groups and len(groups) == len(missing), 'WORKSHEET_MISSING_CONTEXT_GROUP_AMBIGUOUS')
        for _, record in original_reader.dump_rows(original, {'inscripcions'}):
            group = scalar.decode_sql(record['FACTURA_RELACIONADA'])
            if group in groups:
                value = {key: scalar.decode_sql(record[key]) for key in
                         ('ID', 'DATA_BAIXA', 'MOTIU_BAIXA', 'pag_observacions', 'OBSERVACIONS', 'COMENTARIS', 'DATA PAG', 'PAGAMENT')}
                extra[groups[group]].append({k: int(v) if k == 'ID' else str(v) if v is not None else None for k, v in value.items()})
    records = worksheet_records(raw, disposition, dossiers, previous, deferred_numbers, extra)
    reader.recheck(); kit.recheck()
    require((file_digest(path)[0], identity(path)) == (digest, before), 'WORKSHEET_DISPOSITION_CHANGED_DURING_READ')
    return {'format': WORKSHEET_FORMAT, 'review_aid_only': True, 'application_allowed': False,
            'ready_for_import': False, 'SQL_executed': False, 'database_connections': 0,
            'disposition_sha256': digest, 'kit_manifest_sha256': disposition['kit_manifest_sha256'],
            'counts': {'rows': 292, 'R': 275, 'A': 17, 'deferred_unknown_links_not_manual': 6,
                       'excluded_121_included': 0, 'protected_existing_differences_included': 0},
            'human_resolution_fields_initially_blank': list(HUMAN_FIELDS),
            'contains_personal_data': True, 'store_outside_git': True, 'records_PRIVATE': records}


def write_worksheet_outputs(path, worksheet, *, forbidden_roots=()):
    path = no_symlinks(path)
    companions = [path, Path(str(path) + '.source.json'), Path(str(path) + '.README.txt')]
    require(len(set(companions)) == 3 and all(not p.exists() for p in companions), 'WORKSHEET_OUTPUT_ALREADY_EXISTS')
    text = ("PRIVATE HUMAN REVIEW AID ONLY. No import, fiscal approval or payment authority.\n"
            "292 rows:275R+17A. The121 exclusions and protected existing invoices are absent.\n"
            "These are unresolved source reviews, not a claim that every row needs a new user decision. Reuse existing documented facts first.\n"
            "Six cases have unknown deferred links; they are not classified as manual invoices.\n"
            "E_FACT is the electronic flag, not proof of payment chronology. Payment dates and notes are documentary.\n"
            "FACTURA_RELACIONADA is a business group, not an original-invoice foreign key. Parent candidates are unapproved.\n"
            "The four human resolution fields are intentionally blank. Completing this CSV does not execute or approve an import.\n"
            "CSV display escaping: display_escaped_fields lists columns prefixed with exactly one apostrophe.\n"
            "Remove that one prefix ONLY for the listed columns to recover their exact text. Original leading apostrophes are escaped too.\n"
            "Strict decimal amount strings are never display-escaped. JSON cells preserve complete source notes without truncation.\n"
            "The adjacent source.json preserves unescaped worksheet facts; original source JSON/dumps remain immutable in the pinned kit.\n")
    digests = {}
    digests['csv_sha256'] = write_private_bytes(path, worksheet_csv(worksheet['records_PRIVATE']), forbidden_roots=forbidden_roots)
    digests['source_json_sha256'] = write_private_output(companions[1], worksheet, forbidden_roots=forbidden_roots)
    digests['readme_sha256'] = write_private_bytes(companions[2], text.encode(), forbidden_roots=forbidden_roots)
    return digests


def write_private_bytes(path, raw, *, forbidden_roots=()):
    path = no_symlinks(path)
    require(path != REPO and REPO not in path.parents, 'PRIVATE_OUTPUT_INSIDE_REPOSITORY')
    require(not any((parent / '.git').exists() for parent in path.parents), 'PRIVATE_OUTPUT_INSIDE_GIT_CHECKOUT')
    for root in forbidden_roots:
        root = no_symlinks(root)
        require(path != root and root not in path.parents, 'OUTPUT_INSIDE_IMMUTABLE_INPUT_TREE')
    identity(path.parent, directory=True)
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | getattr(os, 'O_NOFOLLOW', 0), 0o600)
    with os.fdopen(fd, 'wb') as stream:
        stream.write(raw)
    return hashlib.sha256(raw).hexdigest()


def write_private_output(path, result, *, forbidden_roots=()):
    raw = (json.dumps(result, ensure_ascii=False, sort_keys=True, indent=2) + '\n').encode()
    return write_private_bytes(path, raw, forbidden_roots=forbidden_roots)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--kit-root', required=True, type=Path)
    parser.add_argument('--r10-root', required=True, type=Path)
    parser.add_argument('--expected-r10-manifest-sha256', required=True)
    parser.add_argument('--validated-source-report', required=True, type=Path)
    parser.add_argument('--expected-validated-source-report-sha256', required=True)
    parser.add_argument('--administrative-review', type=Path)
    parser.add_argument('--expected-administrative-review-sha256')
    parser.add_argument('--output', required=True, type=Path)
    parser.add_argument('--worksheet-csv', type=Path)
    parser.add_argument('--worksheet-disposition', type=Path)
    parser.add_argument('--expected-worksheet-disposition-sha256')
    args = parser.parse_args()
    try:
        report_path = no_symlinks(args.validated_source_report)
        report, digest, before = read_json(report_path)
        require(digest == sha_value(args.expected_validated_source_report_sha256), 'SOURCE_REPORT_EXTERNAL_SHA_DIFFERENT')
        result = build_review_disposition(args.kit_root, args.r10_root, args.expected_r10_manifest_sha256,
                                         validated_source_report=report, administrative_review=args.administrative_review,
                                         expected_administrative_review_sha256=args.expected_administrative_review_sha256)
        require((file_digest(report_path)[0], identity(report_path)) == (digest, before), 'SOURCE_REPORT_CHANGED_DURING_PREPARATION')
        worksheet = None
        if args.worksheet_csv is not None:
            require(args.worksheet_disposition is not None and args.expected_worksheet_disposition_sha256 is not None,
                    'WORKSHEET_DISPOSITION_AND_EXTERNAL_SHA_REQUIRED')
            regenerated = hashlib.sha256((json.dumps(result, ensure_ascii=False, sort_keys=True, indent=2) + '\n').encode()).hexdigest()
            require(regenerated == sha_value(args.expected_worksheet_disposition_sha256), 'WORKSHEET_COHORT_DIFFERS_FROM_REVIEWED_DISPOSITION')
            worksheet = build_review_worksheet(args.kit_root, args.worksheet_disposition, args.expected_worksheet_disposition_sha256)
        else:
            require(args.worksheet_disposition is None and args.expected_worksheet_disposition_sha256 is None, 'WORKSHEET_CSV_PATH_REQUIRED')
        require((file_digest(report_path)[0], identity(report_path)) == (digest, before), 'SOURCE_REPORT_CHANGED_DURING_PREPARATION')
        output_sha = write_private_output(args.output, result, forbidden_roots=(args.kit_root, args.r10_root))
        public = {'format': FORMAT, 'counts': result['counts'], 'private_output_sha256': output_sha,
                  'application_allowed': False, 'ready_for_import': False, 'database_connections': 0}
        if worksheet is not None:
            public['worksheet'] = {'counts': worksheet['counts'], **write_worksheet_outputs(args.worksheet_csv, worksheet, forbidden_roots=(args.kit_root, args.r10_root))}
        print(json.dumps(public, sort_keys=True))
    except (GuardError, OSError, ValueError, TypeError, KeyError, AttributeError) as error:
        print(json.dumps({'ok': False, 'code': str(error) if isinstance(error, GuardError) else 'REVIEW_DISPOSITION_GUARD_FAILED'}))
        return 2
    return 0


if __name__ == '__main__':
    sys.exit(main())
