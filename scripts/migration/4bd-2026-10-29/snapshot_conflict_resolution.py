#!/usr/bin/env python3
"""Reconstruct pinned snapshot conflicts and verify exact current coincidences.

The offline review is evidence to inspect, never an approval of a divergent row.
Every load reconstructs the conflict rows with the existing delta comparators.
Live verification accepts a cursor owned by the caller and executes SELECT only.
No connection, data writer, transaction manager or migration ledger exists here.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re
import tempfile

import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import private_io
from reconcile_current_copy_targets import NOT_COPY_AUTHORITY

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
PK_MAP = HERE / 'verified_pk_map.json'
INPUT_KEYS = frozenset({'legacy_gestio', 'web_dev', 'gestio_dev',
                        'intranet_original', 'intra_dev'})
FORMAT = 'PRISMA_SNAPSHOT_CONFLICT_REVIEW_V1'
HEX = re.compile(r'[a-f0-9]{64}\Z')
UUID = re.compile(r'[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}\Z')


class Stop(RuntimeError):
    pass


def _digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=False,
                                     separators=(',', ':')).encode()).hexdigest()


def _file(path):
    raw = Path(path)
    if raw.is_symlink():
        raise Stop('CONFLICT_REVIEW_SYMLINK_REFUSED')
    path = private_io.outside(raw)
    if not path.is_file():
        raise Stop('CONFLICT_REVIEW_PRIVATE_FILE_REQUIRED')
    return path


def _scope(only_tables):
    import nonfiscal_batch_runner as batches
    if not isinstance(only_tables, (list, tuple, set, frozenset)) or not only_tables or \
            any(not isinstance(x, str) for x in only_tables) or len(set(only_tables)) != len(only_tables):
        raise Stop('CONFLICT_REVIEW_EXPLICIT_UNIQUE_SCOPE_REQUIRED')
    mapping = batches.key_map(HERE)
    allowed = {schema + '.' + table for schema, tables in mapping.items() for table in tables
               if (schema, table) not in batches.EXCLUDED and
               table not in commercial.LEGACY_OUT_OF_SCOPE and
               schema + '.' + table not in NOT_COPY_AUTHORITY}
    if not set(only_tables).issubset(allowed):
        raise Stop('CONFLICT_REVIEW_SCOPE_OUTSIDE_COPY_AUTHORITY')
    return sorted(only_tables)


def _implementation():
    names = ('snapshot_conflict_resolution.py', 'generate_private_commercial_delta.py',
             'generate_private_intra_delta.py', 'nonfiscal_batch_runner.py',
             'private_io.py', 'reconcile_current_copy_targets.py')
    paths = [HERE / name for name in names] + [PINS, PK_MAP]
    return {path.name: commercial.sha256(path) for path in paths}


def _reconstruct(bundle, inputs, only_tables):
    """Use the original comparators, including excluded review domains in counts."""
    scope = _scope(only_tables)
    if not isinstance(inputs, dict) or set(inputs) != INPUT_KEYS:
        raise Stop('CONFLICT_REVIEW_EXACT_INPUT_SET_REQUIRED')
    paths = {name: _file(path) for name, path in inputs.items()}
    pins = json.loads(PINS.read_text())['sources']
    hashes = {name: commercial.sha256(path) for name, path in paths.items()}
    if any(hashes[name] != pins[name]['sha256'] for name in INPUT_KEYS):
        raise Stop('CONFLICT_REVIEW_PINNED_INPUT_CHANGED')
    manifest_path = _file(Path(bundle) / 'manifest.json')
    manifest_raw = manifest_path.read_bytes()
    manifest = json.loads(manifest_raw)
    if manifest.get('format') != 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1':
        raise Stop('CONFLICT_REVIEW_BATCH_MANIFEST_REQUIRED')
    index = manifest.get('unresolved_source_vs_dest_conflicts')
    if not isinstance(index, dict) or any(not isinstance(k, str) or type(v) is not int or v < 0
                                          for k, v in index.items()):
        raise Stop('CONFLICT_REVIEW_INVALID_AUTHORITY_INDEX')
    index = {key: value for key, value in index.items() if value}
    implementation = _implementation()
    captured = {}
    seen = set()

    def capture(schema, table, projected_record, primary_key, reason):
        name = schema + '.' + table
        columns = list(projected_record)
        if not columns or not primary_key or not set(primary_key).issubset(columns):
            raise Stop('CONFLICT_REVIEW_CAPTURE_LAYOUT_INVALID')
        values = [projected_record[column] for column in columns]
        key = tuple(projected_record[column] for column in primary_key)
        if any(value == 'NULL' for value in key) or (name, key) in seen:
            raise Stop('CONFLICT_REVIEW_CAPTURE_PK_INVALID_OR_DUPLICATE')
        seen.add((name, key))
        record = {'columns': columns, 'pk': list(primary_key), 'values': values,
                  'reason': reason}
        captured.setdefault(name, []).append(record)

    # The temporary generated SQL is private, never applied, and removed when
    # comparison ends. No second SQL parser or conflict classifier is introduced.
    with tempfile.TemporaryDirectory(prefix='prisma-conflict-review-') as temporary:
        temp = Path(temporary)
        commercial.build(paths['legacy_gestio'], paths['web_dev'], paths['gestio_dev'],
                         temp / 'commercial', PK_MAP, on_conflict=capture)
        intra.build(paths['intranet_original'], paths['intra_dev'], temp / 'intra',
                    on_conflict=capture)
    actual = {name: len(records) for name, records in captured.items()}
    if actual != index:
        raise Stop('CONFLICT_REVIEW_CAPTURE_DIFFERS_FROM_IMMUTABLE_INDEX')
    if any(commercial.sha256(path) != hashes[name] for name, path in paths.items()) or \
            manifest_path.read_bytes() != manifest_raw or _implementation() != implementation:
        raise Stop('CONFLICT_REVIEW_INPUT_CHANGED_DURING_RECONSTRUCTION')
    fingerprints = {}
    selected = {}
    for name in scope:
        records = sorted(captured.get(name, []), key=lambda r: _digest(r))
        selected[name] = records
        fingerprints[name] = [_digest({'pk': record['pk'],
                                      'values': [record['values'][record['columns'].index(key)]
                                                 for key in record['pk']]}) for record in records]
    document = {
        'format': FORMAT,
        'batch_manifest_sha256': hashlib.sha256(manifest_raw).hexdigest(),
        'source_paths': {key: str(paths[key]) for key in sorted(paths)},
        'original_source_sha256': dict(sorted(hashes.items())),
        'implementation_sha256': implementation,
        'scope_tables': scope,
        'initial_conflicts_by_table': {name: len(selected[name]) for name in scope},
        'initial_global_conflicts_by_table': dict(sorted(index.items())),
        'conflict_pk_fingerprints': fingerprints,
        'projected_conflict_rows_sha256': {name: _digest(selected[name]) for name in scope},
        'live_verification_performed': False,
        'target_server_identity_verified': False,
        'manual_acceptance_of_divergent_values_allowed': False,
        'application_allowed': False,
        'historical_reconciliation_complete': False,
    }
    return document, selected


def prepare_review(bundle, inputs, only_tables, out_private):
    output = private_io.outside(out_private)
    if output.exists():
        raise Stop('CONFLICT_REVIEW_OUTPUT_ALREADY_EXISTS')
    document, _ = _reconstruct(bundle, inputs, only_tables)
    private_io.write(output, json.dumps(document, indent=2, ensure_ascii=False) + '\n')
    return document


class Resolution:
    """Recomputed expected rows; the review file alone never resolves a row."""
    def __init__(self, document, expected, review_sha256):
        self.tables = frozenset(document['scope_tables'])
        self._expected = expected
        self.binding = {
            'review_sha256': review_sha256,
            'batch_manifest_sha256': document['batch_manifest_sha256'],
            'scope_tables': document['scope_tables'],
            'initial_conflicts_by_table': document['initial_conflicts_by_table'],
            'original_source_sha256': document['original_source_sha256'],
            'implementation_sha256': document['implementation_sha256'],
            'global_initial_conflict_rows': sum(document['initial_global_conflicts_by_table'].values()),
        }

    @staticmethod
    def _identity(cur, schema, identity):
        if not isinstance(identity, dict) or set(identity) != {'schema', 'server_uuid'} or \
                not isinstance(identity['schema'], str) or not isinstance(identity['server_uuid'], str) or \
                UUID.fullmatch(identity['server_uuid']) is None or \
                (identity['schema'] != schema and
                 re.fullmatch(r'migration_lab_[A-Za-z0-9_]+', identity['schema']) is None):
            raise Stop('CONFLICT_REVIEW_TARGET_IDENTITY_INVALID')
        cur.execute('SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid, '
                    '@@SESSION.time_zone AS time_zone')
        actual = cur.fetchone()
        if not isinstance(actual, dict) or actual.get('schema_name') != identity['schema'] or \
                not isinstance(actual.get('server_uuid'), str) or \
                actual['server_uuid'].lower() != identity['server_uuid'].lower() or \
                actual.get('time_zone') != '+00:00':
            raise Stop('CONFLICT_REVIEW_TARGET_IDENTITY_OR_UTC_DIFFERS')

    def verify_table(self, cur, schema, table, identity, *, lock_rows=False):
        import nonfiscal_batch_runner as batches
        name = schema + '.' + table
        if name not in self.tables or type(lock_rows) is not bool:
            raise Stop('CONFLICT_REVIEW_TABLE_NOT_IN_REVIEWED_SCOPE')
        self._identity(cur, schema, identity)
        records = self._expected[name]
        if records:
            cur.execute('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s '
                        'AND TABLE_NAME=%s', (identity['schema'], table))
            engine = cur.fetchone()
            if not engine or engine.get('ENGINE') != 'InnoDB':
                raise Stop('CONFLICT_REVIEW_TARGET_NOT_INNODB')
            cur.execute('SELECT COLUMN_NAME FROM information_schema.STATISTICS '
                        "WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY' "
                        'ORDER BY SEQ_IN_INDEX', (identity['schema'], table))
            primary = [row['COLUMN_NAME'] for row in cur.fetchall()]
            cur.execute('SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION '
                        'FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s',
                        (identity['schema'], table))
            column_types = {row['COLUMN_NAME']: row for row in cur.fetchall()}
            for record in records:
                columns, pk = record['columns'], record['pk']
                if primary != pk or not set(columns).issubset(column_types):
                    raise Stop('CONFLICT_REVIEW_PHYSICAL_PK_OR_COLUMN_DRIFT')
                values = [batches.decode_sql(value) for value in record['values']]
                lookup = tuple(values[columns.index(key)] for key in pk)
                sql = 'SELECT ' + ', '.join(batches.safe_identifier(column) for column in columns) + \
                      ' FROM ' + batches.safe_identifier(table) + ' WHERE ' + \
                      ' AND '.join(batches.safe_identifier(key) + '=%s' for key in pk)
                if lock_rows:
                    sql += ' FOR UPDATE'
                cur.execute(sql, lookup)
                actual = cur.fetchone()
                if actual is None or not batches.verify_row_match(actual, columns, values, column_types):
                    raise Stop('CONFLICT_REVIEW_CURRENT_ROW_ABSENT_OR_DIVERGENT')
        self._identity(cur, schema, identity)
        return {'initial_conflict_rows': len(records), 'matching_conflict_rows': len(records),
                'target': {'schema': identity['schema'], 'server_uuid': identity['server_uuid'].lower()}}


def load_review(path, expected_sha256, bundle):
    if not isinstance(expected_sha256, str) or HEX.fullmatch(expected_sha256) is None:
        raise Stop('CONFLICT_REVIEW_EXTERNAL_SHA_REQUIRED')
    path = _file(path)
    raw = path.read_bytes()
    if hashlib.sha256(raw).hexdigest() != expected_sha256:
        raise Stop('CONFLICT_REVIEW_FILE_SHA_DIFFERS')
    document = json.loads(raw)
    if not isinstance(document, dict) or document.get('format') != FORMAT:
        raise Stop('CONFLICT_REVIEW_DOCUMENT_INVALID')
    fresh, expected = _reconstruct(bundle, document.get('source_paths', {}),
                                   document.get('scope_tables'))
    if document != fresh or path.read_bytes() != raw:
        raise Stop('CONFLICT_REVIEW_RECONSTRUCTED_EVIDENCE_DIFFERS')
    return Resolution(fresh, expected, expected_sha256)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dir', type=Path, required=True)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--only-table', action='append', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    try:
        pins = json.loads(PINS.read_text())['sources']
        inputs = {name: args.source_dir / pins[name]['filename'] for name in INPUT_KEYS}
        result = prepare_review(args.bundle, inputs, args.only_table, args.out_private)
        print(json.dumps({'prepared': True, 'initial_conflict_rows':
                          sum(result['initial_conflicts_by_table'].values()),
                          'live_verification_performed': False, 'application_allowed': False}))
        return 0
    except (Stop, commercial.Stop, OSError, ValueError, KeyError, TypeError):
        print('CONFLICT_REVIEW_BLOCKED_CHECK_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
