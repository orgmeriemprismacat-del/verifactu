#!/usr/bin/env python3
"""Offline post-copy comparison of all original rows in the copy projections.

Reuse the existing delta comparators, including rows outside a prepared batch.
Current target exports require explicit hashes; they are never relabelled as
the old pinned targets. Generated deltas remain private diagnostic evidence.
"""
from __future__ import annotations
import argparse
import json
from pathlib import Path
import re

import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import private_io

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
PK_MAP = HERE / 'verified_pk_map.json'
ORIGINALS = frozenset({'legacy_gestio', 'intranet_original'})
TARGETS = frozenset({'web_dev', 'gestio_dev', 'intra_dev'})
NOT_COPY_AUTHORITY = frozenset({'web_dev.params', 'gestio_dev.factures', 'gestio_dev.facts_rels'})


class Stop(RuntimeError):
    pass


def _inputs(originals, targets, expected_targets):
    if set(originals) != ORIGINALS or set(targets) != TARGETS or set(expected_targets) != TARGETS:
        raise Stop('COPY_RECONCILIATION_INPUT_SET_INCOMPLETE')
    paths = {key: private_io.outside(path) for key, path in {**originals, **targets}.items()}
    pins = json.loads(PINS.read_text())['sources']
    hashes = {}
    for key, path in paths.items():
        expected = pins[key]['sha256'] if key in ORIGINALS else expected_targets[key]
        if not isinstance(expected, str) or re.fullmatch(r'[a-f0-9]{64}', expected) is None:
            raise Stop('EXPLICIT_CURRENT_TARGET_SHA256_REQUIRED')
        actual = commercial.sha256(path)
        if actual != expected:
            raise Stop('COPY_RECONCILIATION_INPUT_SHA_MISMATCH:' + key)
        hashes[key] = actual
    return paths, hashes


def _aggregate(commercial_report, intra_report, intra_source, intra_target):
    rows = {}
    ownership = json.loads(PK_MAP.read_text())['target_primary_keys']
    for schema, tables in ownership.items():
        for table in tables:
            name = schema + '.' + table
            if table in commercial.LEGACY_OUT_OF_SCOPE or name in NOT_COPY_AUTHORITY:
                continue
            counts = commercial_report['by_table'].get(name, {})
            recognized = {'matching', 'missing', 'changed_existing',
                          'source_columns_absent_in_target_review', 'zero_date_review'}
            rows[name] = {
                'source_rows': commercial_report['source_rows_by_table'].get(table, 0),
                'destination_rows': commercial_report['destination_rows_by_table'].get(name, 0),
                'matching_rows': counts.get('matching', 0), 'missing_rows': counts.get('missing', 0),
                'divergent_rows': counts.get('changed_existing', 0),
                'source_column_review_rows': counts.get('source_columns_absent_in_target_review', 0),
                'policy_review_rows': counts.get('zero_date_review', 0),
                'unclassified_review_rows': sum(v for k, v in counts.items() if k not in recognized),
                'target_only_rows': commercial_report['target_only_rows_by_table'].get(name, 0),
            }
    # Reuse the INTRA parser/PK scope solely to count target-only rows. No ACL
    # parser or new row matcher is introduced by this postflight.
    source, current = intra.prepare_sources(intra_source, intra_target)
    for table in sorted(intra.ALL):
        counts = {key.rsplit(':', 1)[1]: value for key, value in intra_report['counts'].items()
                  if key.rsplit(':', 1)[0] == table}
        recognized = {'already_present', 'missing', 'inert', 'disabled',
                      'existing_conflict_review', 'zero_date_review'}
        rows['intra_dev.' + table] = {
            'source_rows': intra_report['source_rows_by_table'][table],
            'destination_rows': intra_report['destination_rows_by_table'][table],
            'matching_rows': counts.get('already_present', 0),
            'missing_rows': sum(counts.get(k, 0) for k in ('missing', 'inert', 'disabled')),
            'divergent_rows': counts.get('existing_conflict_review', 0),
            'source_column_review_rows': 0, 'policy_review_rows': counts.get('zero_date_review', 0),
            'unclassified_review_rows': sum(v for k, v in counts.items() if k not in recognized),
            'target_only_rows': len(set(current[table]) - set(source[table])),
        }
    blockers = []
    accounted = ('matching_rows', 'missing_rows', 'divergent_rows',
                 'source_column_review_rows', 'policy_review_rows', 'unclassified_review_rows')
    for name, counts in rows.items():
        if sum(counts[k] for k in accounted) != counts['source_rows']:
            blockers.append('SOURCE_COPY_COMPARISON_INCOMPLETE:' + name)
    totals = {key: sum(row[key] for row in rows.values()) for key in next(iter(rows.values()))}
    return rows, totals, blockers


def _projection_coverage(paths):
    """Require every copy table, including empty ones, and its source fields."""
    ownership = json.loads(PK_MAP.read_text())['target_primary_keys']
    requirements = {
        schema: {table: columns for table, columns in tables.items()
                 if table not in commercial.LEGACY_OUT_OF_SCOPE
                 and schema + '.' + table not in NOT_COPY_AUTHORITY}
        for schema, tables in ownership.items()}
    source_keys = {table: columns for tables in requirements.values()
                   for table, columns in tables.items()}
    sources = {
        'legacy_gestio': commercial.validate_dump_projection(paths['legacy_gestio'], source_keys),
        'intranet_original': commercial.validate_dump_projection(paths['intranet_original'],
                                                                 {table: ('ID',) for table in intra.ALL})}
    for name, tables in (('legacy_gestio', source_keys), ('intranet_original', intra.ALL)):
        columns = sources[name]['column_types']
        sources[name] = commercial.validate_dump_projection(paths[name],
            {table: columns[table] for table in tables})
    coverage = {}
    for schema, tables in requirements.items():
        columns = sources['legacy_gestio']['column_types']
        coverage[schema] = commercial.validate_dump_projection(paths[schema],
            {table: columns[table] for table in tables})['required_column_coverage']
    intra_columns = sources['intranet_original']['column_types']
    coverage['intra_dev'] = commercial.validate_dump_projection(paths['intra_dev'],
        {table: intra_columns[table] for table in intra.ALL})['required_column_coverage']
    coverage.update({name: result['required_column_coverage'] for name, result in sources.items()})
    return coverage


def reconcile(originals, current_targets, expected_target_sha256, out_private,
              zero_date_policy='review', *, on_output=None):
    if zero_date_policy not in ('review', 'preserve-legacy'):
        raise Stop('UNAPPROVED_ZERO_DATE_POLICY')
    paths, hashes = _inputs(originals, current_targets, expected_target_sha256)
    code = (Path(__file__), HERE / 'generate_private_commercial_delta.py',
            HERE / 'generate_private_intra_delta.py', HERE / 'nonfiscal_batch_runner.py',
            HERE / 'private_io.py', HERE / 'sif_snapshot.py', PK_MAP, PINS)
    implementation = {path.name: commercial.sha256(path) for path in code}
    coverage = _projection_coverage(paths)
    output = private_io.directory(out_private)
    preserve = zero_date_policy == 'preserve-legacy'
    commerce = commercial.build(paths['legacy_gestio'], paths['web_dev'], paths['gestio_dev'],
                                output / 'commercial_diagnostic', PK_MAP, preserve)
    if on_output is not None:
        on_output('commercial', commerce)
    internal = intra.build(paths['intranet_original'], paths['intra_dev'],
                           output / 'intra_diagnostic', preserve)
    if on_output is not None:
        on_output('intra', internal)
    by_table, totals, blockers = _aggregate(commerce, internal, paths['intranet_original'], paths['intra_dev'])
    if any(commercial.sha256(path) != hashes[key] for key, path in paths.items()):
        raise Stop('COPY_RECONCILIATION_INPUT_CHANGED_DURING_RUN')
    if any(commercial.sha256(path) != implementation[path.name] for path in code):
        raise Stop('COPY_RECONCILIATION_IMPLEMENTATION_CHANGED_DURING_RUN')
    unresolved = sum(totals[key] for key in ('missing_rows', 'divergent_rows',
                     'source_column_review_rows', 'policy_review_rows', 'unclassified_review_rows'))
    aligned = not blockers and totals['source_rows'] > 0 and unresolved == 0
    report = {
        'format': 'PRISMA_CURRENT_COPY_TARGET_RECONCILIATION_V1', 'scope': 'COPY_PROJECTIONS_ONLY',
        'source_sha256': {k: hashes[k] for k in sorted(ORIGINALS)},
        'current_target_sha256': {k: hashes[k] for k in sorted(TARGETS)},
        'implementation_sha256': implementation,
        'required_ddl_insert_projection_coverage': coverage,
        'by_table': by_table, 'totals': totals, 'blocker_codes': blockers,
        'all_copied_rows_reconciled': aligned,
        'includes_rows_outside_prepared_batches': True,
        'review_required': not aligned or totals['target_only_rows'] > 0,
        'target_only_rows_require_owner_review': True,
        'excluded_review_domains': sorted(NOT_COPY_AUTHORITY),
        'excluded_legacy_gestio_tables': sorted(commercial.LEGACY_OUT_OF_SCOPE),
        'intra_projection': 'Original PASSWORD/VALOR replaced by approved inert values; other source fields compared.',
        'intra_divergence_includes_missing_source_columns': True,
        'zero_date_policy': zero_date_policy,
        'generated_deltas_are_diagnostics_not_execution_authority': True,
        'fresh_consistent_export_required': True, 'target_server_identity_verified': False,
        'files_alone_do_not_prove_export_freshness': True,
        'schema_readiness_certified': False, 'orphans_checked': False,
        'historical_reconciliation_complete': False, 'rbac_permissions_reviewed': False,
        'fiscal_import_authorized': False, 'ready_for_cutover': False,
        'application_allowed': False, 'no_connections_made': True,
    }
    private_io.write(output / 'copy_reconciliation.json', json.dumps(report, indent=2) + '\n')
    if on_output is not None:
        on_output('report', report)
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--legacy-gestio', type=Path, required=True)
    parser.add_argument('--intranet-original', type=Path, required=True)
    for key in sorted(TARGETS):
        parser.add_argument('--' + key.replace('_', '-'), type=Path, required=True)
        parser.add_argument('--' + key.replace('_', '-') + '-sha256', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    parser.add_argument('--zero-date-policy', choices=('review', 'preserve-legacy'), default='review')
    args = parser.parse_args()
    try:
        result = reconcile({'legacy_gestio': args.legacy_gestio, 'intranet_original': args.intranet_original},
            {key: getattr(args, key) for key in TARGETS},
            {key: getattr(args, key + '_sha256') for key in TARGETS},
            args.out_private, args.zero_date_policy)
        print(json.dumps({'ok': not result['review_required'], 'scope': result['scope'],
                          'all_copied_rows_reconciled': result['all_copied_rows_reconciled'],
                          'totals': result['totals'], 'review_required': result['review_required'],
                          'application_allowed': False}))
        return 2 if result['review_required'] else 0
    except (Stop, commercial.Stop, OSError, ValueError, KeyError):
        print('COPY_RECONCILIATION_BLOCKED_REVIEW_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
