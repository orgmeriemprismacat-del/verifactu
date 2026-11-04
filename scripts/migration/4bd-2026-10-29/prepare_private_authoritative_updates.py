#!/usr/bin/env python3
"""Prepare reviewed original-source nonfiscal updates, without connections.

Reconstruct the immutable batch conflicts with their existing comparators and
recover the exact initial target rows. The private plan contains before/after
SQL literals for a later guarded operation; this command never executes SQL.
"""
from __future__ import annotations

import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path

import generate_private_commercial_delta as commercial
import prepare_private_divergence_dossier as dossier
import private_io
import snapshot_conflict_resolution as conflicts
import source_authoritative_updates as authority

FORMAT = authority.FORMAT
ALLOWED_TABLES = authority.ALLOWED_TABLES
DECISION_ID = 'C37'
SOURCE_AUTHORITY = 'ORIGINALS_NONFISCAL_FIELDS'
PLAN_FILE = 'source_authoritative_updates.json'


class Stop(RuntimeError):
    pass


def _scope(bundle, only_tables):
    if only_tables is None:
        manifest = json.loads(conflicts._file(Path(bundle) / 'manifest.json').read_text())
        index = manifest.get('unresolved_source_vs_dest_conflicts')
        if not isinstance(index, dict):
            raise Stop('SOURCE_UPDATES_IMMUTABLE_CONFLICT_INDEX_REQUIRED')
        only_tables = sorted(name for name, count in index.items()
                             if type(count) is int and count > 0 and name in ALLOWED_TABLES)
    if not isinstance(only_tables, (list, tuple, set, frozenset)) or not only_tables or \
            any(not isinstance(name, str) for name in only_tables) or \
            len(only_tables) != len(set(only_tables)) or not set(only_tables) <= ALLOWED_TABLES:
        raise Stop('SOURCE_UPDATES_EXPLICIT_APPROVED_SCOPE_REQUIRED')
    return sorted(only_tables)


def _guard(evidence, paths, manifest, implementation):
    for name, path in paths.items():
        if path.is_symlink() or path.resolve() != path or \
                commercial.sha256(path) != evidence['original_source_sha256'][name]:
            raise Stop('SOURCE_UPDATES_PINNED_INPUT_CHANGED_DURING_PREPARATION')
    if manifest.is_symlink() or commercial.sha256(manifest) != evidence['batch_manifest_sha256'] or \
            authority.implementation() != implementation:
        raise Stop('SOURCE_UPDATES_MANIFEST_OR_IMPLEMENTATION_CHANGED_DURING_PREPARATION')


def reconstruct(bundle, inputs, only_tables=None):
    """Return the deterministic plan; also used by the runtime plan loader.

    Unchanged source-projection columns retain their exact target literal. This
    includes approved integer/text and temporal equivalences: those are not new
    source updates. Target-only runtime columns never enter the update plan.
    """
    scope = _scope(bundle, only_tables)
    implementation = authority.implementation()
    evidence, expected = conflicts._reconstruct(bundle, inputs, scope)
    paths = {name: Path(path) for name, path in evidence['source_paths'].items()}
    manifest = conflicts._file(Path(bundle) / 'manifest.json')
    _guard(evidence, paths, manifest, implementation)
    current_rows = dossier._target_rows(paths, expected)
    original_metadata = commercial.dump_column_metadata(paths['legacy_gestio'])
    source_types = commercial._base_column_types(original_metadata)
    target_metadata = {schema: commercial.dump_column_metadata(paths[schema])
                       for schema in ('web_dev', 'gestio_dev')}
    target_types = {schema: commercial._base_column_types(metadata)
                    for schema, metadata in target_metadata.items()}
    rows = []
    for name, records in sorted(expected.items()):
        schema, table = name.split('.', 1)
        for record in records:
            columns, primary = record['columns'], record['pk']
            projected = dict(zip(columns, record['values']))
            current = current_rows[name][dossier._key(schema, projected, primary)]
            if not set(columns) <= set(current):
                raise Stop('SOURCE_UPDATES_INITIAL_TARGET_COLUMN_ABSENT')
            difference = dossier._row(
                name, record, current, source_types.get(table, {}),
                target_types[schema].get(table, {}), original_metadata.get(table, {}),
                target_metadata[schema].get(table, {}))
            changed = [item['column'] for item in difference['changed_fields']]
            if not changed or any(authority.protected_column(column, primary) for column in changed):
                raise Stop('SOURCE_UPDATES_PROTECTED_OR_EMPTY_CHANGE_REFUSED')
            before = [current[column] for column in columns]
            after = [projected[column] if column in changed else current[column] for column in columns]
            rows.append({'schema': schema, 'table': table, 'columns': list(columns),
                         'pk': list(primary), 'before_values': before, 'after_values': after,
                         'update_columns': changed})
    if not rows:
        raise Stop('SOURCE_UPDATES_NO_APPROVED_CONFLICT_ROWS')
    document = {
        'format': FORMAT, 'decision_id': DECISION_ID, 'source_authority': SOURCE_AUTHORITY,
        'batch_manifest_sha256': evidence['batch_manifest_sha256'],
        'source_paths': evidence['source_paths'],
        'source_snapshots': evidence['original_source_sha256'],
        'implementation_sha256': implementation, 'rows': rows,
    }
    _guard(evidence, paths, manifest, implementation)
    authority.validate_document(document, bundle)
    return document


def build(bundle, inputs, out_private, only_tables=None):
    raw_output = Path(out_private)
    if raw_output.is_symlink():
        raise Stop('SOURCE_UPDATES_OUTPUT_SYMLINK_REFUSED')
    output = private_io.outside(raw_output)
    if output.exists():
        raise Stop('SOURCE_UPDATES_OUTPUT_ALREADY_EXISTS')
    document = reconstruct(bundle, inputs, only_tables)
    payload = json.dumps(document, ensure_ascii=False, sort_keys=True, indent=2) + '\n'
    payload_bytes = payload.encode()
    counts = Counter(row['schema'] + '.' + row['table'] for row in document['rows'])
    manifest = conflicts._file(Path(bundle) / 'manifest.json')
    index = json.loads(manifest.read_text())['unresolved_source_vs_dest_conflicts']
    global_count = sum(index.values())
    summary = {
        'format': 'PRISMA_PRIVATE_SOURCE_UPDATE_PREPARATION_V1',
        'status': 'PREPARED_NOT_APPLIED', 'decision_id': DECISION_ID,
        'source_authority': SOURCE_AUTHORITY,
        'scoped_update_rows': len(document['rows']), 'scoped_update_rows_by_table': dict(sorted(counts.items())),
        'approved_changed_fields': sum(len(row['update_columns']) for row in document['rows']),
        'global_initial_conflict_rows': global_count,
        'outside_scope_initial_conflict_rows': global_count - len(document['rows']),
        'files_sha256': {PLAN_FILE: hashlib.sha256(payload_bytes).hexdigest()},
        'files_bytes': {PLAN_FILE: len(payload_bytes)},
        'external_reviewed_plan_sha256_required': True,
        'source_reconstruction_required_at_load': True,
        'application_performed': False, 'live_verification_performed': False,
        'no_connections_made': True, 'historical_reconciliation_complete': False,
    }
    # Check all input/code pins again before publishing any private artifact.
    evidence = {'original_source_sha256': document['source_snapshots'],
                'batch_manifest_sha256': document['batch_manifest_sha256']}
    paths = {name: Path(path) for name, path in document['source_paths'].items()}
    _guard(evidence, paths, manifest, document['implementation_sha256'])
    output = private_io.directory(output)
    stat = output.lstat()
    identity = stat.st_dev, stat.st_ino
    path = private_io.write(output / PLAN_FILE, payload)
    dossier._output_guard(output, identity)
    if path.is_symlink() or path.read_bytes() != payload_bytes:
        raise Stop('SOURCE_UPDATES_PRIVATE_PLAN_CHANGED_AFTER_WRITE')
    summary_text = json.dumps(summary, ensure_ascii=False, indent=2) + '\n'
    summary_path = private_io.write(output / 'summary.json', summary_text)
    dossier._output_guard(output, identity)
    if path.is_symlink() or path.read_bytes() != payload_bytes or summary_path.is_symlink() or \
            summary_path.read_text() != summary_text:
        raise Stop('SOURCE_UPDATES_OUTPUT_CHANGED_AFTER_WRITE')
    _guard(evidence, paths, manifest, document['implementation_sha256'])
    return summary


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dir', type=Path, required=True)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--only-table', action='append')
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    try:
        pins = json.loads(conflicts.PINS.read_text())['sources']
        inputs = {name: args.source_dir / pins[name]['filename'] for name in conflicts.INPUT_KEYS}
        summary = build(args.bundle, inputs, args.out_private, args.only_table)
        print(json.dumps({'prepared': True, 'status': summary['status'],
                          'scoped_update_rows': summary['scoped_update_rows'],
                          'approved_changed_fields': summary['approved_changed_fields'],
                          'application_performed': False, 'no_connections_made': True}))
        return 0
    except Exception:
        print('PRIVATE_SOURCE_UPDATE_PREPARATION_BLOCKED_REVIEW_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
