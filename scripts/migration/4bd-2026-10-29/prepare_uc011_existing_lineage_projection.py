#!/usr/bin/env python3
"""Private snapshot projection for the owner's existing rectification CSV.

No database, owner execution, classification or fiscal import. Preserve every
source row and its four original SQL literals beside the owner-compatible CSV.
"""
from __future__ import annotations

import argparse
from collections import Counter
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import stat

import build_table_migration_plan as table_plan
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as scalar
import private_io
import reconcile_current_references as references
import sif_snapshot

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
FORMAT = 'PRISMA_UC011_EXISTING_LINEAGE_PROJECTION_V1'
SOURCE_TABLE = 'factura_rectificacio'
FIELDS = ('UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA', 'MODE_RECTIFICACIO', 'MOTIU')
CONTRACT_REF = 'dd905b3f04d3baa5ed69561690adacf43d93ff2b'
SAME_CONTRACT_OBSERVED_REF = '35a99ab9f570690cf3efe928e8e7815c5bb7861f'
SUPPORT_ASSESSMENT_REF = '126b54e3f1051af3ef550e44be46d2d2eb60da3c'
CONTRACT_FILES = {
    'scripts/migration/build_uc011_r_review_bundle.py':
        'fef4109d24de0ad56b6a2a19e66fbd9a625682e34f899dd0b31c4e0e46b9a1ff',
    'sif/database/diagnostics/2026_10_29_uc011_r_existing_lineage_readonly.sql':
        '106d6a4c3ad1c2258b083b4dbaba7490dee7ae4a9a27ed177902964504f883f9',
}
IMPLEMENTATION = (
    'prepare_uc011_existing_lineage_projection.py', 'sif_snapshot.py',
    'generate_private_commercial_delta.py', 'nonfiscal_batch_runner.py',
    'private_io.py', 'reconcile_current_references.py',
    'build_table_migration_plan.py', 'additive_schema_runner.py',
)
MAX_ROWS = 120_000
MAX_BYTES = 100 * 1024 * 1024


class Stop(RuntimeError):
    pass


def _no_symlinks(raw):
    path = Path(raw).absolute()
    if any(part.is_symlink() for part in (path, *path.parents)):
        raise Stop('LINEAGE_PROJECTION_SYMLINK_REFUSED')
    return path


def _identity(path, *, directory=False):
    _no_symlinks(path)
    info = path.lstat()
    if not (stat.S_ISDIR(info.st_mode) if directory else stat.S_ISREG(info.st_mode)):
        raise Stop('LINEAGE_PROJECTION_REGULAR_INPUT_OR_DIRECTORY_REQUIRED')
    return info.st_dev, info.st_ino


def implementation_hashes():
    paths = [HERE / name for name in IMPLEMENTATION] + [PINS]
    for path in paths:
        _identity(path)
    return {str(path.relative_to(private_io.REPO)) if private_io.REPO in path.parents else path.name:
            source.sha256(path) for path in paths}


def _json(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':'))


def _fingerprint(values):
    # Only counts are published; never identifiers or free-text values.
    return hashlib.sha256(_json(values).encode('utf8')).hexdigest()


def _csv_line(values):
    stream = io.StringIO(newline='')
    csv.writer(stream).writerow(values)
    return stream.getvalue()


def prepare(sif_snapshot_path, out_private):
    path = private_io.outside(_no_symlinks(sif_snapshot_path))
    source_identity = _identity(path)
    output = private_io.outside(_no_symlinks(out_private))
    if output.exists():
        raise Stop('LINEAGE_PROJECTION_NEW_PRIVATE_OUTPUT_REQUIRED')
    implementation = implementation_hashes()
    pins = json.loads(PINS.read_text())['sources']['sif_dev']
    digest = source.sha256(path)
    if digest not in {record['sha256'] for record in [pins, *pins.get('accepted_alternatives', [])]}:
        raise Stop('LINEAGE_PROJECTION_SOURCE_SHA_MISMATCH')

    def guard():
        if _identity(path) != source_identity or source.sha256(path) != digest or \
                implementation_hashes() != implementation:
            raise Stop('LINEAGE_PROJECTION_SOURCE_OR_IMPLEMENTATION_CHANGED')

    # Reuse both existing readers: duplicate physical CREATE is rejected by
    # the inventory, while every INSERT header must contain the four fields.
    catalog = table_plan.inventory(path)
    physical = catalog['tables'].get(SOURCE_TABLE)
    if physical is None or not set(FIELDS).issubset(physical['columns']):
        raise Stop('LINEAGE_PROJECTION_DDL_COVERAGE_INCOMPLETE')
    coverage = references._require_columns(path, {SOURCE_TABLE: FIELDS})
    guard()

    csv_text = io.StringIO(newline='')
    csv_text.write(_csv_line(FIELDS))
    csv_bytes = len(csv_text.getvalue().encode('utf8'))
    if csv_bytes > MAX_BYTES:
        raise Stop('LINEAGE_PROJECTION_BYTE_LIMIT_EXCEEDED')
    lossless_text = io.StringIO()
    lossless_bytes = 0
    count = 0
    child_counts, pair_counts, row_counts = Counter(), Counter(), Counter()
    null_counts, empty_counts = Counter(), Counter()
    with sif_snapshot.open_sql(path) as stream:
        for _, record in source.stream_dump_rows(stream, {SOURCE_TABLE}):
            if count >= MAX_ROWS or not set(FIELDS).issubset(record):
                raise Stop('LINEAGE_PROJECTION_ROW_LIMIT_OR_COLUMNS_INVALID')
            literals = {name: record[name] for name in FIELDS}
            # Existing decoder retains strings and NULL. Numeric literals, if
            # present, stay text in CSV and exact literals in the private JSONL.
            decoded = [scalar.decode_sql(literals[name]) for name in FIELDS]
            cells = ['' if value is None else str(value) for value in decoded]
            typed = [None if value is None else str(value) for value in decoded]
            count += 1
            line = _csv_line(cells)
            raw = _json({'source_ordinal': count, 'source_sql_literals': literals}) + '\n'
            csv_bytes += len(line.encode('utf8'))
            lossless_bytes += len(raw.encode('utf8'))
            if csv_bytes > MAX_BYTES or lossless_bytes > MAX_BYTES:
                raise Stop('LINEAGE_PROJECTION_BYTE_LIMIT_EXCEEDED')
            csv_text.write(line)
            lossless_text.write(raw)
            row_counts[_fingerprint(typed)] += 1
            pair_counts[_fingerprint(typed[:2])] += 1
            if typed[0] not in (None, ''):
                child_counts[_fingerprint(typed[0])] += 1
            for name, value in zip(FIELDS, decoded):
                if value is None:
                    null_counts[name] += 1
                elif value == '':
                    empty_counts[name] += 1
    guard()
    review_codes = ['PRIVATE_TECHNICAL_PROJECTION_NOT_IMPORT_APPROVAL',
                    'OWNER_LINEAGE_CONSUMER_NOT_SELECTED']
    duplicate_pairs = sum(value - 1 for value in pair_counts.values() if value > 1)
    duplicate_rows = sum(value - 1 for value in row_counts.values() if value > 1)
    repeated_children = sum(value > 1 for value in child_counts.values())
    if repeated_children:
        review_codes.append('REPEATED_CHILD_UUID_ALL_RELATIONS_PRESERVED_REVIEW')
    if duplicate_pairs or duplicate_rows:
        review_codes.append('DUPLICATE_OR_DIVERGENT_RELATION_PAIR_PRESERVED_REVIEW')
    if any(null_counts[name] or empty_counts[name] for name in FIELDS[:2]):
        review_codes.append('NULL_OR_EMPTY_RELATION_UUID_PRESERVED_REVIEW')
    if null_counts['MODE_RECTIFICACIO'] or empty_counts['MODE_RECTIFICACIO'] or \
            null_counts['MOTIU'] or empty_counts['MOTIU']:
        review_codes.append('NULL_OR_EMPTY_MODE_OR_REASON_PRESERVED_REVIEW')
    if not count:
        review_codes.append('EMPTY_SOURCE_TABLE_REQUIRES_OWNER_REVIEW')

    payloads = {'sif-rectifications.csv': csv_text.getvalue(),
                'source-literals.jsonl': lossless_text.getvalue()}
    output = private_io.directory(output)
    output_identity = _identity(output, directory=True)
    directory_fd = os.open(output, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)

    def output_guard():
        info = os.fstat(directory_fd)
        if (info.st_dev, info.st_ino) != output_identity or _identity(output, directory=True) != output_identity:
            raise Stop('LINEAGE_PROJECTION_OUTPUT_DIRECTORY_CHANGED')

    def write(name, text):
        guard()
        output_guard()
        data = text.encode('utf8')
        fd = os.open(name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=directory_fd)
        with os.fdopen(fd, 'wb') as stream:
            stream.write(data)
        output_guard()
        return hashlib.sha256(data).hexdigest()

    try:
        files = {name: write(name, text) for name, text in payloads.items()}
        manifest = {
            'format': FORMAT, 'status': 'PREPARED_PRIVATE_TECHNICAL_PROJECTION_REVIEW_ONLY',
            'source_sha256': {'sif_dev': digest}, 'source_table': SOURCE_TABLE,
            'source_fields': list(FIELDS), 'implementation_sha256': implementation,
            'schema_and_insert_column_coverage': coverage,
            'source_column_types': {name: physical['columns'][name]['type'] for name in FIELDS},
            'owner_projection_contract': {'owner_pr': 870, 'reference': CONTRACT_REF,
                'same_contract_bytes_observed_at': SAME_CONTRACT_OBSERVED_REF,
                'reference_kind': 'REVIEWED_COLUMN_CONTRACT_NOT_CONSUMER_SELECTION',
                'source_sha256': CONTRACT_FILES},
            'row_counts': {'source_rows': count, 'csv_rows': count, 'lossless_rows': count,
                'distinct_nonempty_child_uuid_values': len(child_counts),
                'repeated_child_uuid_groups': repeated_children,
                'duplicate_child_parent_pair_extra_rows': duplicate_pairs,
                'duplicate_exact_extra_rows': duplicate_rows},
            'null_counts': {name: null_counts[name] for name in FIELDS},
            'empty_string_counts': {name: empty_counts[name] for name in FIELDS},
            'files_sha256': files, 'files_bytes': {name: len(text.encode('utf8')) for name, text in payloads.items()},
            'csv_null_encoding': 'EMPTY_STRING_FOR_OWNER_CSV_COMPATIBILITY',
            'lossless_null_and_literals_preserved_in': 'source-literals.jsonl',
            'all_source_rows_and_multiplicities_preserved': True,
            'duplicate_or_ambiguous_relations_require_owner_review': True,
            'consumer_selected_for_this_handoff': False, 'owner_code_invoked': False,
            'selected_consumer_supports_third_csv': False,
            'support_assessment_ref': SUPPORT_ASSESSMENT_REF,
            'support_assessment_scope': 'EXISTING_126B_DESCRIPTOR_ONLY_OTHER_REFS_NOT_SELECTED',
            'existing_four_csv_or_descriptor_modified': False,
            'review_codes': review_codes, 'database_connections_made': False,
            'fiscal_payload_generated': False, 'fiscal_mode_inferred': False, 'reason_inferred': False,
            'ready_for_import': False, 'eligible_for_import': False, 'application_allowed': False,
            'existing_links_approved_for_import': False, 'historical_reconciliation_complete': False,
        }
        manifest_digest = write('manifest.json', json.dumps(manifest, ensure_ascii=False, indent=2) + '\n')
        guard()
        output_guard()
        published = {**files, 'manifest.json': manifest_digest}
        if {item.name for item in output.iterdir()} != set(published) or any(
                (output / name).is_symlink() or source.sha256(output / name) != expected
                for name, expected in published.items()):
            raise Stop('LINEAGE_PROJECTION_OUTPUT_CHANGED')
        return manifest
    finally:
        os.close(directory_fd)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sif-snapshot', type=Path, required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    try:
        report = prepare(args.sif_snapshot, args.out_private)
        print(json.dumps({'prepared': True, 'row_counts': report['row_counts'],
                          'consumer_selected_for_this_handoff': False, 'ready_for_import': False}))
        return 0
    except Exception:
        print('UC011_LINEAGE_PROJECTION_BLOCKED_REVIEW_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
