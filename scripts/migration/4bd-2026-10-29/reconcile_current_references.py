#!/usr/bin/env python3
"""Compose existing relationship diagnostics for pinned originals/current exports.

Offline, aggregate-only and review-only. No new SQL parser, row matcher, physical
FK inference, connection or writer. The current exports need external SHA pins.
"""
from __future__ import annotations

import argparse
import json
from pathlib import Path
import re
import zipfile

import audit_existing_bridges as bridges
import generate_private_commercial_delta as dump
import private_io
import reconcile_nonfiscal_source_lineage as lineage
import build_table_migration_plan as reviewed_sources

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
EVIDENCE = HERE / 'reference_relationship_evidence.json'
ORIGINALS = frozenset({'legacy_gestio', 'intranet_original'})
CURRENT_REQUIRED = frozenset({'web_dev', 'intra_dev'})
HEX = re.compile(r'[a-f0-9]{64}\Z')
REFERENCE_CLASSES = {'enrollment_canonical_course': 'PHP_REFERENCE',
                     'recent_graduate_enrollment': 'PHP_REFERENCE',
                     'invoice_relation_uuid': 'EXPLICIT_REFERENCE',
                     'explicit_enrollment_sources': 'EXPLICIT_REFERENCE',
                     'student_economic_enrollment_reader': 'PHP_REFERENCE',
                     'billing_entity_temporal_responsible': 'PHP_REFERENCE'}
PHP_METRICS = {
    'canonical_curs_edition_candidate_not_found': 'enrollment_canonical_course',
    'canonical_curs_edition_ambiguous_enrollments': 'enrollment_canonical_course',
    'recent_titulat_enrollment_candidate_not_found': 'recent_graduate_enrollment',
}
CANDIDATE_METRICS = frozenset({
    'edition_candidate_not_found', 'pack_course_catalog_candidate_not_found',
    'pack_header_candidate_not_found', 'group_idpag_enrollment_candidate_not_found',
    'historical_group_enrollment_contact_absent_rows',
    'historical_group_enrollment_contact_ambiguous_rows',
    'course_change_source_enrollment_absent', 'canonical_curs_edition_duplicate_values',
    'legacy_cursos_edition_duplicate_values', 'pack_header_duplicate_business_id_values',
    'pack_component_repeated_pair_extra_rows', 'group_contact_duplicate_idpag_values',
    *[name + '_price_candidate_not_found' for name in
      ('curs', 'cursos', 'info_pack', 'descomptes', 'descomptes_grup')],
})
BRIDGE_ANOMALIES = frozenset({
    'web_bridge_incomplete_rows', 'web_duplicate_group_uuid_pairs',
    'sif_duplicate_invoice_uuid_rows', 'web_group_uuid_pairs_absent_in_sif_relations',
    'sif_group_uuid_pairs_absent_in_web', 'web_bridge_uuid_absent_in_sif_invoice',
    'fact_rels_invoice_orphans', 'factura_linia_invoice_orphans',
    'fact_rels_explicit_inscription_orphans', 'factura_linia_explicit_inscription_orphans',
    'fact_rels_invalid_inscription_source_id_review', 'factura_linia_invalid_inscription_source_id_review',
    *[table + '_enrollment_reader_' + metric for table in ('fact_rels', 'factura_linia')
      for metric in ('orphan_refs', 'source_id_review', 'source_type_review')],
})


class Stop(RuntimeError):
    pass


def _checked_inputs(originals, current, expected):
    if set(originals) != ORIGINALS or set(current) not in (CURRENT_REQUIRED, CURRENT_REQUIRED | {'sif_dev'}) \
            or set(expected) != set(current):
        raise Stop('REFERENCE_DIAGNOSTIC_INPUT_SET_INCOMPLETE')
    pins = json.loads(PINS.read_text())['sources']
    paths, hashes = {}, {}
    for name, raw in {**originals, **current}.items():
        raw = Path(raw)
        if raw.is_symlink():
            raise Stop('REFERENCE_DIAGNOSTIC_SYMLINK_REFUSED')
        path = private_io.outside(raw)
        wanted = pins[name]['sha256'] if name in ORIGINALS else expected[name]
        if not path.is_file() or not isinstance(wanted, str) or HEX.fullmatch(wanted) is None:
            raise Stop('REFERENCE_DIAGNOSTIC_EXPLICIT_SHA_OR_FILE_REQUIRED')
        actual = dump.sha256(path)
        if actual != wanted:
            raise Stop('REFERENCE_DIAGNOSTIC_INPUT_SHA_DIFFERS')
        paths[name], hashes[name] = path, actual
    return paths, hashes


def _require_columns(path, requirements):
    # Compatibility entrypoint, sharing export validation with all diagnostics.
    try:
        return dump.validate_dump_projection(path, requirements)['required_column_coverage']
    except dump.Stop as exc:
        raise Stop('REFERENCE_DIAGNOSTIC_' + str(exc).removeprefix('DUMP_PROJECTION_')) from None
    except (zipfile.BadZipFile, RuntimeError):
        raise Stop('REFERENCE_DIAGNOSTIC_ARCHIVE_REVIEW_REQUIRED') from None


def _source_evidence(*,source_profile='current91-c43',source_profile_sha256=None):
    source_binding=reviewed_sources.current_source_profile(source_profile,source_profile_sha256)
    data = json.loads(EVIDENCE.read_text())
    if not isinstance(data, dict) or data.get('format') != 'PRISMA_REFERENCE_DIAGNOSTIC_EVIDENCE_V1' or \
            not isinstance(data.get('references'), dict) or set(data['references']) != set(REFERENCE_CLASSES):
        raise Stop('REFERENCE_DIAGNOSTIC_EVIDENCE_SET_INCOMPLETE')
    for name, reference in data['references'].items():
        if not isinstance(reference, dict) or reference.get('classification') != REFERENCE_CLASSES[name] or \
                reference.get('physical_fk_inferred') is not False or \
                not isinstance(reference.get('evidence'), list) or not reference['evidence']:
            raise Stop('REFERENCE_DIAGNOSTIC_EVIDENCE_CLASS_OR_PROOF_INCOMPLETE')
        for index,item in enumerate(reference['evidence']):
            if source_binding is not None and item['path'] in source_binding['reference_php_rebindings']:
                replacement=source_binding['reference_php_rebindings'][item['path']]
                if item['sha256']!=replacement['before']:raise Stop('C45_REFERENCE_BASELINE_CHANGED')
                item['sha256']=replacement['after']
            if source_binding is not None and source_binding['profile'] in ('current91-c50','current91-c51'):
                change=source_binding['reference_evidence_rebindings'].get(name+':'+str(index))
                if change is not None:
                    if item['path']!=change['path'] or item['anchor']!=change['anchor'] or item['lines']!=change['before_lines']:
                        raise Stop('C50_REFERENCE_EVIDENCE_BASELINE_CHANGED')
                    item['lines']=list(change['after_lines'])
            path = private_io.REPO / item['path']
            if not path.is_file() or path.is_symlink() or private_io.REPO not in path.resolve().parents \
                    or dump.sha256(path) != item['sha256']:
                raise Stop('REFERENCE_DIAGNOSTIC_PHP_EVIDENCE_CHANGED')
            lines = path.read_text().splitlines()
            start, end = item['lines']
            if not (1 <= start <= end <= len(lines)) or item['anchor'] not in '\n'.join(lines[start - 1:end]):
                raise Stop('REFERENCE_DIAGNOSTIC_PHP_ANCHOR_CHANGED')
    if source_binding is not None:data['current_source_profile']=source_binding
    return data


def _metric_comparison(original, current):
    metrics = sorted(set(original) | set(current) | set(PHP_METRICS) | CANDIDATE_METRICS)
    rows = {}
    for name in metrics:
        kind = ('PHP_REFERENCE_DIAGNOSTIC' if name in PHP_METRICS else
                'CANDIDATE_RELATION_DIAGNOSTIC' if name in CANDIDATE_METRICS else 'CONTEXT_METRIC')
        rows[name] = {'original': original.get(name, 0), 'current': current.get(name, 0),
                      'delta': current.get(name, 0) - original.get(name, 0), 'classification': kind}
        if name in PHP_METRICS:
            rows[name]['reference_evidence_id'] = PHP_METRICS[name]
    return rows


def reconcile(originals, current_targets, expected_current_sha256, out_private, *, intra_as_of=None,
              source_profile='current91-c43',source_profile_sha256=None):
    paths, hashes = _checked_inputs(originals, current_targets, expected_current_sha256)
    code = [Path(__file__), HERE / 'reconcile_nonfiscal_source_lineage.py',
            HERE / 'audit_existing_bridges.py', HERE / 'generate_private_commercial_delta.py',
            HERE / 'nonfiscal_batch_runner.py', HERE / 'sif_snapshot.py',
            HERE / 'private_io.py', PINS, EVIDENCE,
            HERE / '02_declared_fk_orphan_queries_readonly.sql']
    code_paths = {path.name: path for path in code}
    if len(code_paths) != len(code):
        raise Stop('REFERENCE_DIAGNOSTIC_DUPLICATE_IMPLEMENTATION_NAME')
    implementation = {name: dump.sha256(path) for name, path in code_paths.items()}
    evidence = _source_evidence(source_profile=source_profile,source_profile_sha256=source_profile_sha256)
    web_requirements = {name: lineage.TECHNICAL_FIELDS[name] for name in lineage.TABLES_WEB}
    intra_requirements = {'motiu_canvi': lineage.TECHNICAL_FIELDS['motiu_canvi']}
    coverage = {}
    for name in ('legacy_gestio', 'web_dev'):
        coverage[name] = _require_columns(paths[name], web_requirements)
    for name in ('intranet_original', 'intra_dev'):
        coverage[name] = _require_columns(paths[name], intra_requirements)
    original = lineage.build(paths['legacy_gestio'], paths['intranet_original'])
    current = lineage.build(paths['web_dev'], paths['intra_dev'])
    metrics = _metric_comparison(original['counts'], current['counts'])
    temporal = {'status': 'NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED', 'as_of_literal': None,
                'original': None, 'current': None, 'comparison': None,
                'timezone_authority': 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON'}
    if intra_as_of is not None:
        original_temporal = lineage.intra_entity_temporal_diagnostics(paths['intranet_original'], intra_as_of)
        current_temporal = lineage.intra_entity_temporal_diagnostics(paths['intra_dev'], intra_as_of)
        comparison = {}
        for name in sorted(original_temporal['counts']):
            before, after = original_temporal['counts'][name], current_temporal['counts'][name]
            complete = before is not None and after is not None
            comparison[name] = {'original': before, 'current': after,
                'delta': after - before if complete else None,
                'status': 'QUALIFIED_COUNT' if complete else 'UNQUALIFIED_REVIEW'}
        temporal = {'status': 'PHP_REFERENCE_DIAGNOSTIC_PREPARED_REVIEW_ONLY',
                    'as_of_literal': intra_as_of, 'original': original_temporal,
                    'current': current_temporal, 'comparison': comparison,
                    'timezone_authority': 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON'}
    bridge_raw = None
    bridge = {'status': 'NOT_ASSESSED_SIF_EXPORT_NOT_PROVIDED', 'counts': None}
    if 'sif_dev' in paths:
        _require_columns(paths['web_dev'], {'fact_rels': ('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')})
        coverage['sif_dev'] = _require_columns(paths['sif_dev'], {
            'factura': ('UUID_FACTURA',),
            'fact_rels': ('UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'),
            'factura_linia': ('UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID'),
        })
        actual = bridges.audit(paths['web_dev'], paths['sif_dev'])
        bridge_raw = actual
        bridge = {'status': 'EXPLICIT_REFERENCE_DIAGNOSTIC_PREPARED', 'counts': actual['counts'],
                  'classification': 'EXPLICIT_REFERENCE_NOT_PHYSICAL_FK_INVENTORY',
                  'comparison': 'CANONICAL_POSITIVE_ENROLLMENT_INTEGER_AND_EXACT_UUID_NOT_MYSQL_COLLATION_EQUIVALENCE',
                  'comparison_policy_version': actual['comparison_policy_version'],
                  'invalid_source_ids_are_review_not_absent_enrollments': True,
                  'reference_evidence_ids': ['invoice_relation_uuid', 'explicit_enrollment_sources',
                                             'student_economic_enrollment_reader'],
                  'source_type_scope': actual['source_type_scope'],
                  'source_type_ENROLLMENT_not_assessed': False,
                  'enrollment_reader_reference_scope': actual['enrollment_reader_reference_scope'],
                  'source_types_outside_scope_not_assessed': True,
                  'group_membership_does_not_prove_inscription_entitlement': True,
                  'not_an_invoice_material_reconciliation': True}
    if any(dump.sha256(path) != hashes[name] for name, path in paths.items()):
        raise Stop('REFERENCE_DIAGNOSTIC_INPUT_CHANGED_DURING_RUN')
    if any(dump.sha256(code_paths[name]) != digest for name, digest in implementation.items()):
        raise Stop('REFERENCE_DIAGNOSTIC_IMPLEMENTATION_CHANGED_DURING_RUN')
    if _source_evidence(source_profile=source_profile,source_profile_sha256=source_profile_sha256) != evidence:
        raise Stop('REFERENCE_DIAGNOSTIC_PHP_EVIDENCE_CHANGED_DURING_RUN')
    observed = any(row['current'] for row in metrics.values()
                   if row['classification'] != 'CONTEXT_METRIC')
    if bridge['counts'] is not None:
        observed = observed or any(bridge['counts'].get(name, 0) for name in BRIDGE_ANOMALIES)
    if temporal['current'] is not None:
        observed = observed or temporal['current']['anomalies_observed']
    report = {
        'format': 'PRISMA_CURRENT_REFERENCE_DIAGNOSTICS_V1',
        'scope': 'ACADEMIC_CANDIDATES_AND_OPTIONAL_WEB_SIF_AND_INTRA_TEMPORAL_REFERENCES',
        'status': 'PREPARED_REVIEW_REQUIRED_NOT_TARGET_ACCEPTANCE',
        'original_source_sha256': {name: hashes[name] for name in sorted(ORIGINALS)},
        'current_export_sha256': {name: hashes[name] for name in sorted(current_targets)},
        'implementation_sha256': implementation, 'required_ddl_column_coverage': coverage,
        'relationship_evidence': evidence, 'academic_metric_comparison': metrics,
        'academic_comparison': 'REUSED_SQL_LITERAL_KEYS_NOT_MYSQL_COLLATION_OR_TYPE_COERCION_EQUIVALENCE',
        'current_web_sif_references': bridge,
        'intra_entity_temporal_references': temporal,
        'reused_aggregate_reports': {'original_lineage': original, 'current_lineage': current,
                                     'web_sif_bridges': bridge_raw},
        'reused_builder_metadata_is_not_snapshot_role_authority': True,
        'current_reference_anomalies_observed': bool(observed),
        'physical_fk_orphan_counts': None,
        'physical_fk_coverage': 'NOT_ASSESSED_RUN_DECLARED_FK_SELECT_DIAGNOSTIC_SEPARATELY',
        'candidate_relations_are_not_physical_foreign_keys': True,
        'fewer_current_anomalies_does_not_prove_preserved_source_rows': True,
        'copied_row_reconciliation_still_required': True,
        'current_export_freshness_or_server_identity_verified': False,
        'complete_relationship_inventory_certified': False,
        'full_reference_orphan_postflight_complete': False,
        'historical_reconciliation_complete': False,
        'contains_personal_data': False, 'review_required': True,
        'no_connections_made': True, 'application_allowed': False,
    }
    output = private_io.outside(out_private)
    if output.exists():
        raise Stop('REFERENCE_DIAGNOSTIC_OUTPUT_ALREADY_EXISTS')
    private_io.write(output, json.dumps(report, indent=2, ensure_ascii=False) + '\n')
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--legacy-gestio', type=Path, required=True)
    parser.add_argument('--intranet-original', type=Path, required=True)
    for schema in ('web-dev', 'intra-dev', 'sif-dev'):
        parser.add_argument('--' + schema, type=Path, required=schema != 'sif-dev')
        parser.add_argument('--' + schema + '-sha256', required=schema != 'sif-dev')
    parser.add_argument('--out-private', type=Path, required=True)
    parser.add_argument('--source-profile',choices=('current91-c43','current91-c45','current91-c46','current91-c50','current91-c51'),default='current91-c43')
    parser.add_argument('--source-profile-sha256')
    parser.add_argument('--intra-as-of',
        help='Explicit DATETIME literal YYYY-MM-DD HH:MM:SS[.ffffff]; no timezone conversion or current-time default')
    args = parser.parse_args()
    try:
        current = {'web_dev': args.web_dev, 'intra_dev': args.intra_dev}
        expected = {'web_dev': args.web_dev_sha256, 'intra_dev': args.intra_dev_sha256}
        if (args.sif_dev is None) != (args.sif_dev_sha256 is None):
            raise Stop('REFERENCE_DIAGNOSTIC_SIF_PATH_AND_SHA_REQUIRED_TOGETHER')
        if args.sif_dev is not None:
            current['sif_dev'], expected['sif_dev'] = args.sif_dev, args.sif_dev_sha256
        report = reconcile({'legacy_gestio': args.legacy_gestio, 'intranet_original': args.intranet_original},
                           current, expected, args.out_private, intra_as_of=args.intra_as_of,
                           source_profile=args.source_profile,source_profile_sha256=args.source_profile_sha256)
        print(json.dumps({'status': report['status'], 'review_required': True,
                          'current_reference_anomalies_observed': report['current_reference_anomalies_observed'],
                          'full_reference_orphan_postflight_complete': False, 'application_allowed': False}))
        return 0  # Diagnostic produced, never an execution or acceptance GO.
    except (Stop, dump.Stop, OSError, ValueError, KeyError, TypeError, zipfile.BadZipFile):
        print('REFERENCE_DIAGNOSTICS_BLOCKED_REVIEW_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
