#!/usr/bin/env python3
"""Verify a complete, private four-DB nonfiscal batch package offline.

Read-only structural/integrity check, NOT MySQL authorization.
No private row data is printed, logged or committed to Git.
"""
from __future__ import annotations

import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import sys

import nonfiscal_batch_runner as runner

FORM = 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1'
MAX_BATCH_COUNT = 10000
ALLOWED_KEYS = {'columns', 'pk', 'values'}
KNOWN_EXECUTION_JOURNALS = frozenset({'batch_execution_log.jsonl', 'source_update_execution_log.jsonl'})


class PackageError(ValueError):
    pass


def reject_duplicate_object_keys(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise PackageError('DUPLICATED_JSON_OBJECT_KEY')
        result[key] = value
    return result


def json_strict(raw):
    return json.loads(raw, object_pairs_hook=reject_duplicate_object_keys,
                      parse_constant=lambda _: (_ for _ in ()).throw(
                          PackageError('INVALID_JSON_NUMBER')))


def int_count(value, *, allow_zero=True):
    return type(value) is int and value >= (0 if allow_zero else 1)


def verify(bundle: Path, contract_dir: Path | None = None,
           expected_manifest_sha256: str | None = None) -> dict:
    if bundle.is_symlink():
        raise PackageError('PRIVATE_BUNDLE_SYMLINK_REFUSED')
    bundle = bundle.resolve()
    if not bundle.is_dir():
        raise PackageError('PRIVATE_BUNDLE_DIRECTORY_REQUIRED')
    if contract_dir is None:
        contract_dir = Path(__file__).resolve().parent
    mapping = runner.key_map(contract_dir)
    manifest_path = bundle / 'manifest.json'
    if not manifest_path.is_file() or manifest_path.is_symlink():
        raise PackageError('MISSING_OR_SYMLINK_MANIFEST')
    manifest_bytes = manifest_path.read_bytes()
    manifest_sha = hashlib.sha256(manifest_bytes).hexdigest()
    if expected_manifest_sha256 is not None and (not runner.HEX.fullmatch(
            expected_manifest_sha256) or expected_manifest_sha256 != manifest_sha):
        raise PackageError('EXPECTED_MANIFEST_SHA_MISMATCH')
    manifest = json_strict(manifest_bytes.decode('utf-8'))
    if not isinstance(manifest, dict) or manifest.get('format') != FORM:
        raise PackageError('INVALID_PACKAGE_CONTRACT')
    if manifest.get('status') != 'PREPARED_NOT_EXECUTED' or \
       manifest.get('uc011_data_migrated') is not False or \
       manifest.get('no_implicit_permissions') is not True:
        raise PackageError('UNAUTHORIZED_PACKAGE_STATE')
    size = manifest.get('batch_size')
    expected_rows = manifest.get('total_rows')
    if not int_count(size, allow_zero=False) or size > 1000 or not int_count(expected_rows):
        raise PackageError('INVALID_MANIFEST_COUNTS')
    batches = manifest.get('batches')
    if not isinstance(batches, list) or len(batches) > MAX_BATCH_COUNT:
        raise PackageError('INVALID_BATCH_INDEX')
    sources = manifest.get('source_file_sha256')
    if not isinstance(sources, dict) or not sources or any(
            not isinstance(k, str) or not k or not isinstance(v, str)
            or not runner.HEX.fullmatch(v) for k, v in sources.items()):
        raise PackageError('MISSING_SOURCE_SQL_PROVENANCE')
    conflicts = manifest.get('unresolved_source_vs_dest_conflicts', {})
    if not isinstance(conflicts, dict) or any(
            not isinstance(k, str) or type(v) is not int or v < 0
            for k, v in conflicts.items()):
        raise PackageError('INVALID_AUTHORITY_INDEX')

    total = 0
    seen_pk = set()
    seen_paths = set()
    chunks = Counter()
    table_layouts = {}
    last_target = None
    tables = set()
    for seq, item in enumerate(batches, 1):
        if not isinstance(item, dict) or type(item.get('id')) is not int or item['id'] != seq:
            raise PackageError('NONCONTIGUOUS_BATCH_ID')
        schema, table = item.get('schema'), item.get('table')
        if not isinstance(schema, str) or not isinstance(table, str) or \
           schema not in runner.ALLOWED_SCHEMAS or (schema, table) in runner.EXCLUDED:
            raise PackageError('UNAPPROVED_BATCH_DESTINATION')
        expected_pk = mapping.get(schema, {}).get(table)
        if not expected_pk:
            raise PackageError('DESTINATION_WITHOUT_CANONICAL_PK')
        target = schema + '.' + table
        if last_target is not None and target < last_target:
            raise PackageError('NONDETERMINISTIC_TABLE_ORDER')
        last_target = target
        tables.add(target)
        chunks[target] += 1
        expected_path = f'{schema}/{table}/batch-{chunks[target]:05}.jsonl'
        if item.get('file') != expected_path or expected_path in seen_paths:
            raise PackageError('MISSING_REORDERED_OR_DUPLICATED_CHUNK')
        seen_paths.add(expected_path)
        classification = 'REVIEW' if (schema, table) in runner.SENSITIVE else 'CORE'
        if item.get('kind') != classification:
            raise PackageError('BATCH_REVIEW_CLASSIFICATION_CHANGED')
        rows = item.get('rows')
        if not int_count(rows, allow_zero=False) or rows > size:
            raise PackageError('BATCH_SIZE_OR_ROW_COUNT_INVALID')
        authority = item.get('unresolved_snapshot_conflicts', 0)
        if type(authority) is not int or authority != conflicts.get(target, 0):
            raise PackageError('BATCH_AUTHORITY_INDEX_TAMPERED')
        digest = item.get('sha256')
        if not isinstance(digest, str) or not runner.HEX.fullmatch(digest):
            raise PackageError('BATCH_SHA256_INVALID')
        file_path = bundle.joinpath(expected_path)
        if not file_path.is_file() or file_path.is_symlink() or \
           bundle not in file_path.resolve().parents:
            raise PackageError('BATCH_FILE_MISSING_OR_SYMLINK')
        h = hashlib.sha256()
        record_count = 0
        with file_path.open('rb') as stream:
            for raw_line in stream:
                h.update(raw_line)
                if not raw_line.endswith(b'\n'):
                    raise PackageError('TRUNCATED_OR_INVALID_CHUNK_LINE')
                record = json_strict(raw_line.decode('utf-8'))
                if not isinstance(record, dict) or set(record) != ALLOWED_KEYS:
                    raise PackageError('INVALID_RECORD_FIELDS')
                columns, keys, values = (record[k] for k in ('columns', 'pk', 'values'))
                if not isinstance(columns, list) or not columns or len(columns) != len(set(columns)) \
                   or not isinstance(keys, list) or keys != expected_pk \
                   or not set(keys).issubset(columns) or not isinstance(values, list) \
                   or len(values) != len(columns):
                    raise PackageError('INVALID_RECORD_PK_OR_COLUMNS')
                for col in columns:
                    runner.safe_identifier(col)
                if any(not isinstance(v, str) for v in values):
                    raise PackageError('NONSTRING_SQL_LITERAL')
                decoded = [runner.decode_sql(v) for v in values]
                primary = tuple(decoded[columns.index(k)] for k in keys)
                if any(v is None for v in primary):
                    raise PackageError('NULL_SOURCE_PRIMARY_KEY')
                identity = (target, primary)
                if identity in seen_pk:
                    raise PackageError('REPEATED_SOURCE_PK_ACROSS_BATCHES')
                seen_pk.add(identity)
                layout = (tuple(columns), tuple(keys))
                if target in table_layouts and table_layouts[target] != layout:
                    raise PackageError('CHANGED_COLUMN_LAYOUT_WITHIN_TABLE')
                table_layouts[target] = layout
                record_count += 1
        if h.hexdigest() != digest:
            raise PackageError('BATCH_CONTENT_SHA_MISMATCH')
        if record_count != rows:
            raise PackageError('BATCH_MANIFEST_ROW_COUNT_MISMATCH')
        total += record_count
    if total != expected_rows:
        raise PackageError('INCOMPLETE_OR_EXTRA_BATCH_COVERAGE')
    for extra in bundle.rglob('*.jsonl'):
        name = extra.relative_to(bundle).as_posix()
        if name in KNOWN_EXECUTION_JOURNALS and extra.is_file() and not extra.is_symlink():
            continue
        if name not in seen_paths:
            raise PackageError('UNLISTED_PRIVATE_JSONL_FILE')
    if manifest_path.read_bytes() != manifest_bytes:
        raise PackageError('MANIFEST_CHANGED_DURING_VERIFICATION')
    return {
        'status': 'INTEGRITY_VERIFIED_NOT_EXECUTION_APPROVAL',
        'manifest_sha256': manifest_sha,
        'verified_batches': len(batches),
        'verified_rows': total,
        'verified_tables': len(tables),
        'tables_with_unresolved_authority': sum(1 for v in conflicts.values() if v),
        'unresolved_conflict_rows': sum(conflicts.values()),
        'source_sql_hashes_present': len(sources),
        'requires_mysql8_preflight': True,
        'application_allowed': False,
        'uc011_data_migrated': False,
    }


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--expected-manifest-sha256')
    args = parser.parse_args(argv)
    try:
        result = verify(args.bundle, expected_manifest_sha256=args.expected_manifest_sha256)
        print(json.dumps({'ok': True, **result}, sort_keys=True))
        return 0
    except (PackageError, runner.Stop, OSError, UnicodeError, ValueError, KeyError, TypeError):
        print(json.dumps({'ok': False, 'code': 'BUNDLE_INTEGRITY_REVIEW_REQUIRED'}),
              file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
