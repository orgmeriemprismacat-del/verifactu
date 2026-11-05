#!/usr/bin/env python3
"""Private initial-snapshot differences for material owner review, offline only.

Reuse the pinned conflict reconstruction and existing scalar/PK comparators.
The JSONL contains personal business fields and must never be committed. It is
not an authority decision, resolution contract, migration or SQL instruction.
"""
from __future__ import annotations

import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import re

import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import private_io
import snapshot_conflict_resolution as conflicts

FORMAT = 'PRISMA_PRIVATE_INITIAL_DIVERGENCE_DOSSIER_V1'
HERE = Path(__file__).resolve().parent
SECRET_WORDS = frozenset({'PASS', 'PWD', 'CLAU', 'CLAUS', 'CLAVE', 'CLAVES', 'KEY',
                          'KEYS', 'CREDENTIAL', 'CREDENTIALS', 'AUTH', 'AUTHORIZATION',
                          'HASH', 'SALT', 'PEPPER', 'COOKIE', 'SESSION'})
SECRET_FRAGMENTS = ('PASSWORD', 'PASSWD', 'CONTRASEN', 'SECRET', 'TOKEN', 'CREDENTIAL',
                    'CREDENCIAL', 'APIKEY', 'ACCESSKEY', 'PRIVATEKEY', 'ENCRYPT', 'ENCRIPT')


class Stop(RuntimeError):
    pass


def _secret_column(name):
    upper = name.upper()
    tokens = set(re.findall(r'[A-Z0-9]+', upper))
    compact = ''.join(re.findall(r'[A-Z0-9]+', upper))
    return bool(tokens & SECRET_WORDS) or any(fragment in compact for fragment in SECRET_FRAGMENTS)


def _scope(only_tables):
    scope = conflicts._scope(only_tables)
    if any(name.rsplit('.', 1)[1].lower() == 'params' for name in scope):
        raise Stop('DOSSIER_CONFIGURATION_TABLE_EXCLUDED')
    return scope


def _implementation():
    return {**conflicts._implementation(), Path(__file__).name: commercial.sha256(Path(__file__))}


def _key(schema, record, primary):
    if any(_secret_column(column) for column in primary):
        raise Stop('DOSSIER_SENSITIVE_PRIMARY_KEY_REFUSED')
    if schema == 'intra_dev':
        if primary != ['ID']:
            raise Stop('DOSSIER_INTRA_PRIMARY_KEY_UNREVIEWED')
        return (intra.scalar_id(record['ID']),)
    return commercial.key_of(record, primary)


def _target_rows(paths, expected):
    """Join only captured conflicts, with each generator's original PK rules."""
    import nonfiscal_batch_runner as batches
    reviewed_keys = batches.key_map(conflicts.HERE)
    wanted, layouts = {}, {}
    for name, records in expected.items():
        schema, table = name.split('.', 1)
        wanted[name] = set()
        for record in records:
            primary = record['pk']
            if primary != reviewed_keys.get(schema, {}).get(table):
                raise Stop('DOSSIER_CAPTURE_PRIMARY_KEY_NOT_REVIEWED')
            if name in layouts and layouts[name] != primary:
                raise Stop('DOSSIER_CAPTURE_PRIMARY_KEY_DRIFT')
            layouts[name] = primary
            row = dict(zip(record['columns'], record['values']))
            key = _key(schema, row, primary)
            if key in wanted[name]:
                raise Stop('DOSSIER_CAPTURE_PRIMARY_KEY_DUPLICATED')
            wanted[name].add(key)
    found = {name: {} for name in expected}
    for schema in ('web_dev', 'gestio_dev', 'intra_dev'):
        names = {name.split('.', 1)[1] for name in expected
                 if name.startswith(schema + '.') and wanted[name]}
        if not names:
            continue
        for table, row in commercial.dump_rows(paths[schema], names):
            name = schema + '.' + table
            key = _key(schema, row, layouts[name])
            if key not in wanted[name]:
                continue
            if key in found[name]:
                raise Stop('DOSSIER_INITIAL_TARGET_PK_DUPLICATED')
            found[name][key] = row
    if any(set(found[name]) != wanted[name] for name in expected):
        raise Stop('DOSSIER_CAPTURED_INITIAL_TARGET_ROW_ABSENT')
    return found


def _cell(raw=None, *, absent=False, redacted=False):
    if redacted:
        return {'redacted': True}
    if absent:
        return {'state': 'COLUMN_ABSENT'}
    return {'state': 'NULL' if raw == 'NULL' else 'SQL_LITERAL', 'sql_literal': raw}


def _row(name, record, current, source_types, target_types,
         source_metadata=None, target_metadata=None):
    schema, _ = name.split('.', 1)
    projected = dict(zip(record['columns'], record['values']))
    _key(schema, projected, record['pk'])
    changed, equivalent, temporal_equivalent = [], [], []
    for column, before in projected.items():
        absent = column not in current
        after = None if absent else current[column]
        if not absent and before == after:
            continue
        temporal = (not absent and commercial._temporal_literals_match(
            before, after, (source_metadata or {}).get(column, {}),
            (target_metadata or {}).get(column, {})))
        normalized = False
        if not absent and schema != 'intra_dev':
            same, normalized = commercial.records_match(projected, current, [column],
                                                        source_types, target_types)
            if same and not normalized:
                raise Stop('DOSSIER_UNCLASSIFIED_COMPARISON')
        else:
            same = False
        redacted = _secret_column(column)
        item = {
            'column': column,
            'source_type': source_types.get(column), 'target_type': target_types.get(column),
            'comparison': ('EXACT_TEMPORAL_EQUIVALENCE' if temporal else
                           'APPROVED_INTEGER_TO_TEXT_PROJECTION' if same else
                           'TARGET_COLUMN_ABSENT' if absent else 'DIVERGENT_LITERAL_OR_TYPE'),
            'source_projected': _cell(before, redacted=redacted),
            'initial_target': _cell(after, absent=absent, redacted=redacted),
        }
        (temporal_equivalent if temporal else equivalent if same else changed).append(item)
    if not changed:
        raise Stop('DOSSIER_CAPTURE_HAS_NO_DIVERGENT_FIELD')
    row = {
        'table': name,
        'primary_key': {column: projected[column] for column in record['pk']},
        'initial_classification_reason': record['reason'],
        'changed_fields': changed,
        'approved_projection_fields': equivalent,
        'initial_target_only_columns': sorted(set(current) - set(projected)),
        'target_only_columns_are_not_source_authority': True,
        'material_owner_decision_pending': True,
        'approval_or_resolution_record': False,
    }
    if temporal_equivalent:
        row['temporal_equivalent_fields'] = temporal_equivalent
    return row


def _guard(document, paths, manifest, implementation):
    for name, path in paths.items():
        if path.is_symlink() or path.resolve() != path or \
                commercial.sha256(path) != document['original_source_sha256'][name]:
            raise Stop('DOSSIER_PINNED_INPUT_CHANGED_DURING_RUN')
    if manifest.is_symlink() or commercial.sha256(manifest) != document['batch_manifest_sha256'] or \
            _implementation() != implementation:
        raise Stop('DOSSIER_MANIFEST_OR_IMPLEMENTATION_CHANGED_DURING_RUN')


def _output_guard(path, identity):
    actual = path.lstat()
    if path.is_symlink() or path.resolve() != path or (actual.st_dev, actual.st_ino) != identity:
        raise Stop('DOSSIER_OUTPUT_DIRECTORY_CHANGED')


def build(bundle, inputs, only_tables, out_private):
    scope = _scope(only_tables)
    raw_output = Path(out_private)
    if raw_output.is_symlink():
        raise Stop('DOSSIER_OUTPUT_SYMLINK_REFUSED')
    output = private_io.outside(raw_output)
    if output.exists():
        raise Stop('DOSSIER_OUTPUT_ALREADY_EXISTS')
    implementation = _implementation()
    document, expected = conflicts._reconstruct(bundle, inputs, scope)
    paths = {name: Path(path) for name, path in document['source_paths'].items()}
    manifest = conflicts._file(Path(bundle) / 'manifest.json')
    _guard(document, paths, manifest, implementation)
    initial_rows = _target_rows(paths, expected)
    legacy_metadata = commercial.dump_column_metadata(paths['legacy_gestio'])
    internal_metadata = commercial.dump_column_metadata(paths['intranet_original'])
    source_metadata = {
        'web_dev': legacy_metadata,
        'gestio_dev': legacy_metadata,
        'intra_dev': internal_metadata,
    }
    target_metadata = {schema: commercial.dump_column_metadata(paths[schema])
                    for schema in ('web_dev', 'gestio_dev', 'intra_dev')}
    source_types = {schema: commercial._base_column_types(metadata)
                    for schema, metadata in source_metadata.items()}
    target_types = {schema: commercial._base_column_types(metadata)
                    for schema, metadata in target_metadata.items()}
    rows = []
    counts = Counter()
    by_table = {}
    for name, records in sorted(expected.items()):
        schema, table = name.split('.', 1)
        by_table[name] = len(records)
        for record in records:
            projected = dict(zip(record['columns'], record['values']))
            key = _key(schema, projected, record['pk'])
            row = _row(name, record, initial_rows[name][key],
                       source_types[schema].get(table, {}), target_types[schema].get(table, {}),
                       source_metadata[schema].get(table, {}), target_metadata[schema].get(table, {}))
            rows.append(row)
            counts['changed_fields'] += len(row['changed_fields'])
            counts['approved_projection_fields'] += len(row['approved_projection_fields'])
            if row.get('temporal_equivalent_fields'):
                counts['temporal_equivalent_fields'] += len(row['temporal_equivalent_fields'])
            counts['redacted_changed_fields'] += sum(
                item['source_projected'].get('redacted', False) for item in row['changed_fields'])
            counts['missing_target_columns'] += sum(
                item['comparison'] == 'TARGET_COLUMN_ABSENT' for item in row['changed_fields'])
            counts['target_only_column_occurrences'] += len(row['initial_target_only_columns'])
    expected_count = sum(document['initial_conflicts_by_table'].values())
    if by_table != document['initial_conflicts_by_table'] or len(rows) != expected_count:
        raise Stop('DOSSIER_SCOPED_CAPTURE_COUNT_DIFFERS')
    _guard(document, paths, manifest, implementation)
    payload = ''.join(json.dumps(row, ensure_ascii=False, separators=(',', ':')) + '\n' for row in rows)
    payload_sha = hashlib.sha256(payload.encode()).hexdigest()
    summary = {
        'format': FORMAT, 'scope_tables': scope,
        'batch_manifest_sha256': document['batch_manifest_sha256'],
        'original_source_sha256': document['original_source_sha256'],
        'implementation_sha256': implementation,
        'initial_global_conflicts_by_table': document['initial_global_conflicts_by_table'],
        'global_initial_conflict_rows': sum(document['initial_global_conflicts_by_table'].values()),
        'scoped_initial_conflict_rows': expected_count, 'dossier_rows': len(rows),
        'scoped_conflicts_by_table': by_table,
        'outside_scope_initial_conflict_rows': sum(document['initial_global_conflicts_by_table'].values()) - expected_count,
        'field_counts': dict(counts), 'data_file': 'divergences.jsonl', 'data_file_sha256': payload_sha,
        'values_format': 'SQL_LITERAL_STRINGS_NOT_EXECUTABLE_INSTRUCTIONS',
        'credential_cells_redacted_without_value_or_hash': True,
        'configuration_tables_excluded': True,
        'snapshot_phase': 'INITIAL_PINNED_SNAPSHOT_NOT_CURRENT_TARGET',
        'application_allowed': False, 'manual_acceptance_of_divergent_values_allowed': False,
        'historical_reconciliation_complete': False, 'ready_for_cutover': False,
        'live_verification_performed': False, 'no_connections_made': True,
    }
    output = private_io.directory(output)
    stat = output.lstat()
    identity = stat.st_dev, stat.st_ino
    data_path = private_io.write(output / 'divergences.jsonl', payload)
    _output_guard(output, identity)
    if data_path.is_symlink() or commercial.sha256(data_path) != payload_sha:
        raise Stop('DOSSIER_OUTPUT_DATA_CHANGED')
    _guard(document, paths, manifest, implementation)
    summary_text = json.dumps(summary, ensure_ascii=False, indent=2) + '\n'
    summary_path = private_io.write(output / 'dossier_summary.json', summary_text)
    _output_guard(output, identity)
    if data_path.is_symlink() or commercial.sha256(data_path) != payload_sha or summary_path.is_symlink() or \
            summary_path.read_text() != summary_text:
        raise Stop('DOSSIER_OUTPUT_CHANGED_AFTER_WRITE')
    _guard(document, paths, manifest, implementation)
    return summary


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dir', type=Path, required=True)
    parser.add_argument('--bundle', type=Path, required=True)
    selection = parser.add_mutually_exclusive_group(required=True)
    selection.add_argument('--only-table', action='append')
    selection.add_argument('--all-copy-conflicts', action='store_true')
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    try:
        pins = json.loads(conflicts.PINS.read_text())['sources']
        inputs = {name: args.source_dir / pins[name]['filename'] for name in conflicts.INPUT_KEYS}
        scope = args.only_table
        if args.all_copy_conflicts:
            index = json.loads(conflicts._file(args.bundle / 'manifest.json').read_text())[
                'unresolved_source_vs_dest_conflicts']
            scope = sorted(name for name, count in index.items()
                           if count and name.rsplit('.', 1)[1].lower() != 'params'
                           and name not in conflicts.NOT_COPY_AUTHORITY)
        report = build(args.bundle, inputs, scope, args.out_private)
        print(json.dumps({'prepared': True, 'dossier_rows': report['dossier_rows'],
                          'global_initial_conflict_rows': report['global_initial_conflict_rows'],
                          'application_allowed': False, 'no_connections_made': True}))
        return 0
    except Exception:
        print('PRIVATE_DIVERGENCE_DOSSIER_BLOCKED_REVIEW_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
