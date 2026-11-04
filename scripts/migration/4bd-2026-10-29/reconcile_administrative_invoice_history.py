#!/usr/bin/env python3
"""Offline comparison of original invoices with the GESTIO administrative copy.

No connection, SQL delta, fiscal classification, writer or import is provided.
The fiscal identity/material reconciliation remains owned by UC011.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
from contextlib import contextmanager
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import re
import stat

import generate_private_commercial_delta as source
import nonfiscal_batch_runner as scalar
import prepare_uc011_material_handoff as material
import private_io
import sif_snapshot
import prepare_uc011_student_history_handoff as history_reader

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
PK_MAP = HERE / 'verified_pk_map.json'
TRANSFORMATIONS = HERE / 'data_transformations.json'
FORMAT = 'PRISMA_ADMINISTRATIVE_INVOICE_HISTORY_RECONCILIATION_V1'
MAX_ROWS = 1_000_000
MAX_PRIVATE_CASE_BYTES = 128 * 1024 * 1024
CASE_FILE = 'administrative_invoice_history_review.jsonl'
REPORT_FILE = 'administrative_invoice_history.json'
HEX = re.compile(r'[a-f0-9]{64}\Z')
ARCHIVE_DECISION = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01'
ARCHIVE_CLASSIFICATION = 'EXPLAINED_EXISTING_APPROVED_ARCHIVE_ALIAS_PRESERVE_TARGET'
UUID = re.compile(r'[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}\Z')
ALIAS_COLUMNS = {
    'fact_rels': ('SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'UUID_FACTURA'),
    'factura': ('UUID_FACTURA', 'NUM_VISIBLE', 'TIPUS_SERIE', 'ESTAT_FACTURA', 'ESTAT_AEAT', 'SOURCE_CHANNEL'),
    'operational_event': ('UUID_FACTURA', 'OPERATION_TYPE', 'SOURCE_TYPE', 'SOURCE_ID',
                          'REASON_CODE', 'STATUS', 'AFTER_SNAPSHOT_JSON'),
    'sif_audit_event': ('RESOURCE_TYPE', 'RESOURCE_ID', 'ACTION', 'RESULT',
                        'REASON_CODE', 'CHANGESET_JSON'),
}


class Stop(RuntimeError):
    pass


def _contract():
    columns = material.INVOICE_COLUMNS
    pk = json.loads(PK_MAP.read_text())['target_primary_keys']['gestio_dev']['factures']
    if len(columns) != 24 or len(set(columns)) != 24 or pk != ['id']:
        raise Stop('ADMIN_HISTORY_COLUMN_OR_ID_CONTRACT_CHANGED')
    transforms = json.loads(TRANSFORMATIONS.read_text())
    rules = [rule for rule in transforms['one_to_many_and_cross_service_rules']
             if rule.get('source') == 'gestio.factures' and rule.get('target') == 'gestio_dev.factures']
    source_rules = [rule for rule in transforms['source_table_rules']
                    if rule.get('source') == 'gestio.factures' and rule.get('target') == 'gestio_dev.factures']
    if len(rules) != 1 or rules[0].get('mode') != 'PRESERVE_EXISTING_READ_ONLY':
        raise Stop('ADMIN_HISTORY_READ_ONLY_POLICY_CHANGED')
    if len(source_rules) != 1 or source_rules[0].get('automatic_data_write') is not False or \
            source_rules[0].get('source_primary_key') != ['id'] or \
            source_rules[0].get('policy') != 'UC011_ECONOMIC_REVIEW_ONLY':
        raise Stop('ADMIN_HISTORY_OWNER_BOUNDARY_CHANGED')
    return tuple(columns), tuple(pk)


def _alias_mode_lines(stream):
    """Reuse the reviewed export-mode guard before decoding alias proof cells."""
    declared = False
    try:
        for line in history_reader._mode_lines(stream):
            if history_reader.MODE.fullmatch(line.strip()):
                declared = True
            if line.lstrip().startswith('INSERT INTO ') and not declared:
                raise Stop('ADMIN_ALIAS_SQL_MODE_EXPORT_CONTEXT_UNPROVEN')
            yield line
    except history_reader.Stop as error:
        raise Stop('ADMIN_ALIAS_SQL_MODE_UNSUPPORTED') from error
    if not declared:
        raise Stop('ADMIN_ALIAS_SQL_MODE_EXPORT_CONTEXT_UNPROVEN')


class _CoveredSource:
    """Compose the existing CREATE/header grammars without another SQL parser."""
    def __init__(self, path, *, require_alias_mode=False):
        self.path = path
        self.require_alias_mode = require_alias_mode
        self.creates = 0
        self.headers = []

    @contextmanager
    def open(self, *args, **kwargs):
        def checked(stream):
            in_invoice = False
            columns = set()
            for line in (_alias_mode_lines(stream) if self.require_alias_mode else stream):
                create = source.CREATE_TABLE.match(line)
                if create:
                    in_invoice = create.group(1) == 'factures'
                    if in_invoice:
                        self.creates += 1
                        columns = set()
                elif in_invoice:
                    column = source.COLUMN_TYPE.match(line)
                    if column:
                        if column.group(1) in columns:
                            raise Stop('ADMIN_HISTORY_DUPLICATE_DDL_COLUMN')
                        columns.add(column.group(1))
                    if line.rstrip().endswith(';'):
                        in_invoice = False
                header = source.HEADER.fullmatch(line.rstrip('\r\n'))
                if header and header.group(1) == 'factures':
                    names = source.IDENT.findall(header.group(2))
                    if len(names) != len(set(names)):
                        raise Stop('ADMIN_HISTORY_DUPLICATE_INSERT_COLUMN')
                    self.headers.append(set(names))
                yield line
        with self.path.open(*args, **kwargs) as stream:
            yield checked(stream)


def _coverage(path, columns, *, original, require_alias_mode=False):
    wrapped = _CoveredSource(path, require_alias_mode=require_alias_mode)
    physical = source.dump_column_types(wrapped).get('factures', {})
    required = set(columns)
    if wrapped.creates != 1 or not required.issubset(physical):
        raise Stop('ADMIN_HISTORY_DDL_COVERAGE_INCOMPLETE_OR_AMBIGUOUS')
    if original and set(physical) != required:
        raise Stop('ADMIN_HISTORY_ORIGINAL_COLUMN_SET_CHANGED')
    for header in wrapped.headers:
        if not required.issubset(header) or not header.issubset(physical) or (original and header != required):
            raise Stop('ADMIN_HISTORY_INSERT_COVERAGE_INCOMPLETE')
    return physical


def _index(path, columns, pk, *, original):
    groups = defaultdict(list)
    count = 0
    null_keys = []
    required = set(columns)
    for _, row in source.dump_rows(path, {'factures'}):
        count += 1
        if count > MAX_ROWS:
            raise Stop('ADMIN_HISTORY_ROW_LIMIT_EXCEEDED')
        if not required.issubset(row) or (original and set(row) != required):
            raise Stop('ADMIN_HISTORY_ROW_COLUMN_COVERAGE_INCOMPLETE')
        key = source.key_of(row, pk)
        if any(value == 'NULL' for value in key):
            null_keys.append(count)
        else:
            # Retain every member. A duplicate ID is never last-record-wins,
            # even if all members happen to contain the same values.
            groups[key].append(row)
    return groups, count, null_keys


def _identity(path):
    stat = path.stat()
    return stat.st_dev, stat.st_ino, stat.st_size, stat.st_mtime_ns


def _output_guard(output, expected_directory):
    if output.is_symlink() or not output.is_dir():
        raise Stop('ADMIN_HISTORY_OUTPUT_DIRECTORY_CHANGED')
    current = output.stat()
    if (current.st_dev, current.st_ino) != expected_directory or stat.S_IMODE(current.st_mode) != 0o700:
        raise Stop('ADMIN_HISTORY_OUTPUT_DIRECTORY_CHANGED')
    private_io.outside(output)


def _verify_private_cases(path, expected_sha, expected_bytes, expected_records):
    if path.is_symlink() or not path.is_file() or stat.S_IMODE(path.stat().st_mode) != 0o600:
        raise Stop('ADMIN_HISTORY_PRIVATE_CASE_FILE_UNSAFE')
    before = _identity(path)
    raw = path.read_bytes()
    if _identity(path) != before or len(raw) != expected_bytes or \
            hashlib.sha256(raw).hexdigest() != expected_sha or raw.count(b'\n') != expected_records:
        raise Stop('ADMIN_HISTORY_PRIVATE_CASE_FILE_CHANGED')


def _verify_aggregate(path, expected_text):
    if path.is_symlink() or not path.is_file() or stat.S_IMODE(path.stat().st_mode) != 0o600:
        raise Stop('ADMIN_HISTORY_AGGREGATE_FILE_UNSAFE')
    before = _identity(path)
    raw = path.read_bytes()
    if _identity(path) != before or raw != expected_text.encode('utf8'):
        raise Stop('ADMIN_HISTORY_AGGREGATE_FILE_CHANGED')


def _implementation():
    paths = (Path(__file__), Path(source.__file__), Path(material.__file__),
             HERE / 'nonfiscal_batch_runner.py', Path(private_io.__file__),
             Path(sif_snapshot.__file__), Path(history_reader.__file__), PINS, PK_MAP, TRANSFORMATIONS)
    if len({path.name for path in paths}) != len(paths):
        raise Stop('ADMIN_HISTORY_IMPLEMENTATION_NAME_COLLISION')
    return {path.name: source.sha256(path) for path in paths}


class _AliasSnapshot:
    """Use the existing SQL/ZIP reader and header grammars, with exact coverage."""
    def __init__(self, path):
        self.path = path
        self.creates = Counter()
        self.columns = {}
        self.headers = defaultdict(list)

    @contextmanager
    def open(self, *args, **kwargs):
        def checked(stream):
            current = None
            for line in _alias_mode_lines(stream):
                create = source.CREATE_TABLE.match(line)
                if create:
                    current = create.group(1) if create.group(1) in ALIAS_COLUMNS else None
                    if current:
                        self.creates[current] += 1
                        self.columns.setdefault(current, set())
                elif current:
                    column = source.COLUMN_TYPE.match(line)
                    if column:
                        if column.group(1) in self.columns[current]:
                            raise Stop('ADMIN_ALIAS_DUPLICATE_DDL_COLUMN')
                        self.columns[current].add(column.group(1))
                    if line.rstrip().endswith(';'):
                        current = None
                header = source.HEADER.fullmatch(line.rstrip('\r\n'))
                if header and header.group(1) in ALIAS_COLUMNS:
                    names = source.IDENT.findall(header.group(2))
                    if len(names) != len(set(names)):
                        raise Stop('ADMIN_ALIAS_DUPLICATE_INSERT_COLUMN')
                    self.headers[header.group(1)].append(set(names))
                yield line
        with sif_snapshot.open_sql(self.path) as stream:
            yield checked(stream)

    def verify(self):
        for table, columns in ALIAS_COLUMNS.items():
            physical = self.columns.get(table, set())
            if self.creates[table] != 1 or not set(columns).issubset(physical) or any(
                    not set(columns).issubset(header) or not header.issubset(physical)
                    for header in self.headers[table]):
                raise Stop('ADMIN_ALIAS_SIF_COVERAGE_INCOMPLETE_OR_AMBIGUOUS')


def _collision_uuid(value):
    # Case/padding variants identify an ambiguity to reject, never an accepted
    # identity normalization. Every qualifying value is checked literally below.
    if not isinstance(value, str):
        return None
    stripped = value.strip(' ')
    return stripped.lower() if UUID.fullmatch(stripped) else None


def _collision_id(value):
    if not isinstance(value, str):
        return None
    stripped = value.rstrip(' ')
    return stripped if re.fullmatch(r'[1-9][0-9]*', stripped) else None


def _relation_source_id(value):
    # SIF fact_rels.SOURCE_ID is BIGINT, while operational_event.SOURCE_ID is
    # VARCHAR. Preserve the latter's exact text. An integral numeric relation
    # key denotes its SQL integer identity, not a second invoice-number format.
    if isinstance(value, Decimal):
        if value.is_finite() and 0 < value <= 18446744073709551615 and value == value.to_integral_value():
            return str(int(value))
        return None
    return value


def _marker(value, expected):
    return isinstance(value, str) and value.isascii() and value.rstrip(' ').upper() == expected


def _unique_json(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError('DUPLICATE_ALIAS_JSON_KEY')
        result[key] = value
    return result


def _alias_payload(raw):
    if not isinstance(raw, str):
        return None
    try:
        value = json.loads(raw, object_pairs_hook=_unique_json,
                           parse_constant=lambda token: (_ for _ in ()).throw(ValueError(token)))
    except (ValueError, TypeError):
        return None
    return value if isinstance(value, dict) else None


def _archive_alias_explanations(path, candidates, divergent_rows):
    """Explain existing archive aliases only; never convert a difference to equality."""
    summary = {
        'status': 'NOT_REQUESTED' if path is None else 'CHECKED_PINNED_SIF_SNAPSHOT_NOT_LIVE',
        'eligible_num_only_rows': len(candidates), 'explained_archive_alias_rows': 0,
        'remaining_unexplained_divergent_rows': divergent_rows,
        'raw_literal_totals_unchanged': True, 'live_immutable_audit_verified': False,
        'fiscal_or_material_approval_granted': False, 'data_write_or_import_authorized': False,
        'decision': ARCHIVE_DECISION, 'counts_by_unexplained_reason': {},
    }
    if path is None:
        return summary, {}
    relations, origins, invoices, operation, audit = (defaultdict(list) for _ in range(5))
    wanted = {item['id'] for item in candidates}
    wrapped = _AliasSnapshot(path)
    scanned = 0
    # One existing parser pass; retain only technical proof cells, no billing
    # data. Count reverse origins and UUID collisions without discarding duplicates.
    for table, raw in source.dump_rows(wrapped, set(ALIAS_COLUMNS)):
        scanned += 1
        if scanned > MAX_ROWS:
            raise Stop('ADMIN_ALIAS_SIF_ROW_LIMIT_EXCEEDED')
        if not set(ALIAS_COLUMNS[table]).issubset(raw):
            raise Stop('ADMIN_ALIAS_SIF_ROW_COLUMNS_INCOMPLETE')
        row = {column: scalar.decode_sql(raw[column]) for column in ALIAS_COLUMNS[table]}
        if table == 'fact_rels':
            row['SOURCE_ID'] = _relation_source_id(row['SOURCE_ID'])
            if _marker(row['SOURCE_TYPE'], 'HISTORIC_WEB_FACTURES') and _marker(row['RELATION_TYPE'], 'HISTORIC_LINK'):
                key = _collision_id(row['SOURCE_ID'])
                origins[_collision_uuid(row['UUID_FACTURA'])].append(row)
                if key in wanted:
                    relations[key].append(row)
        elif table == 'factura':
            invoices[_collision_uuid(row['UUID_FACTURA'])].append(row)
        elif table == 'operational_event':
            if _marker(row['OPERATION_TYPE'], 'HISTORICAL_ALIAS_IMPORT') or _marker(row['REASON_CODE'], 'APPROVED_LEGACY_ALIAS'):
                operation[_collision_uuid(row['UUID_FACTURA'])].append(row)
        elif _marker(row['ACTION'], 'IMPORT_HISTORICAL_ALIAS') or _marker(row['REASON_CODE'], 'APPROVED_LEGACY_ALIAS'):
            audit[_collision_uuid(row['RESOURCE_ID'])].append(row)
    wrapped.verify()
    explained = {}
    reasons = Counter()
    for candidate in candidates:
        ident = candidate['id']
        linked = relations.get(ident, [])
        reason = 'SOURCE_ID_RELATION_ABSENT_OR_NONUNIQUE'
        if len(linked) == 1:
            relation = linked[0]
            uuid = relation['UUID_FACTURA']
            key = _collision_uuid(uuid)
            document = invoices.get(key, [])
            ops, audits = operation.get(key, []), audit.get(key, [])
            if relation['SOURCE_TYPE'] != 'HISTORIC_WEB_FACTURES' or relation['RELATION_TYPE'] != 'HISTORIC_LINK' or \
                    relation['SOURCE_ID'] != ident or not isinstance(uuid, str) or not UUID.fullmatch(uuid) or \
                    len(origins.get(key, [])) != 1:
                reason = 'SOURCE_PROVENANCE_NOT_EXACT_OR_NONUNIQUE'
            elif len(document) != 1:
                reason = 'SIF_INVOICE_ABSENT_OR_NONUNIQUE'
            elif document[0] != {'UUID_FACTURA': uuid, 'NUM_VISIBLE': candidate['target_number'],
                                 'TIPUS_SERIE': 'D', 'ESTAT_FACTURA': 'HISTORICAL',
                                 'ESTAT_AEAT': 'NO_VERIFACTU', 'SOURCE_CHANNEL': 'MIGRACIO'}:
                reason = 'SIF_ARCHIVE_DOCUMENT_DIFFERS'
            elif len(ops) != 1 or len(audits) != 1:
                reason = 'ALIAS_EVENTS_ABSENT_OR_NONUNIQUE'
            else:
                op, entry = ops[0], audits[0]
                left = _alias_payload(op['AFTER_SNAPSHOT_JSON'])
                right = _alias_payload(entry['CHANGESET_JSON'])
                if any(op[name] != value for name, value in {
                        'UUID_FACTURA': uuid, 'OPERATION_TYPE': 'HISTORICAL_ALIAS_IMPORT',
                        'SOURCE_TYPE': 'HISTORIC_WEB_FACTURES', 'SOURCE_ID': ident,
                        'REASON_CODE': 'APPROVED_LEGACY_ALIAS', 'STATUS': 'COMPLETED'}.items()) or \
                        any(entry[name] != value for name, value in {
                            'RESOURCE_TYPE': 'FACTURA', 'RESOURCE_ID': uuid,
                            'ACTION': 'IMPORT_HISTORICAL_ALIAS', 'REASON_CODE': 'APPROVED_LEGACY_ALIAS',
                            'RESULT': 'SUCCEEDED'}.items()):
                    reason = 'ALIAS_EVENT_IDENTITY_OR_STATUS_DIFFERS'
                elif left is None or right is None or \
                        json.dumps(left, sort_keys=True, ensure_ascii=True) != json.dumps(right, sort_keys=True, ensure_ascii=True) or \
                        left.get('decision') != ARCHIVE_DECISION or \
                        left.get('uuid_factura') != uuid or left.get('num_visible') != candidate['target_number'] or \
                        left.get('archive_namespace') != 'D' or not isinstance(left.get('legacy_source'), dict) or \
                        left['legacy_source'].get('original_number') != candidate['original_number']:
                    reason = 'ALIAS_EVENT_PAYLOAD_DIFFERS_OR_AMBIGUOUS'
                else:
                    explained[candidate['raw_id']] = {
                        'classification': ARCHIVE_CLASSIFICATION, 'decision': ARCHIVE_DECISION,
                        'two_successful_snapshot_events_bound_by_source_ID_UUID_and_numbers': True,
                        'unchanged_other_original_fields': True, 'preserve_existing_target': True,
                        'new_import_or_renumber_allowed': False, 'fiscal_or_material_approval_granted': False,
                        'live_immutable_audit_verified': False,
                    }
        if candidate['raw_id'] not in explained:
            reasons[reason] += 1
    summary.update(explained_archive_alias_rows=len(explained),
                   remaining_unexplained_divergent_rows=divergent_rows - len(explained),
                   counts_by_unexplained_reason=dict(sorted(reasons.items())))
    return summary, explained


def reconcile(original, target, expected_target_sha256, out_private, *,
              sif_snapshot_path=None, expected_sif_sha256=None):
    """Compare all24 original literals by raw original ID; emit aggregates only."""
    raw_paths = {'legacy_gestio': Path(original), 'gestio_dev': Path(target)}
    if (sif_snapshot_path is None) != (expected_sif_sha256 is None):
        raise Stop('ADMIN_ALIAS_SIF_PATH_AND_EXPLICIT_SHA_REQUIRED')
    if sif_snapshot_path is not None:
        if not isinstance(expected_sif_sha256, str) or HEX.fullmatch(expected_sif_sha256) is None:
            raise Stop('ADMIN_ALIAS_SIF_EXPLICIT_SHA_REQUIRED')
        raw_paths['sif_dev'] = Path(sif_snapshot_path)
    if any(path.is_symlink() for path in raw_paths.values()):
        raise Stop('ADMIN_HISTORY_INPUT_SYMLINK_REFUSED')
    paths = {name: private_io.outside(path) for name, path in raw_paths.items()}
    if any(not path.is_file() for path in paths.values()):
        raise Stop('ADMIN_HISTORY_INPUT_FILE_REQUIRED')
    if not isinstance(expected_target_sha256, str) or HEX.fullmatch(expected_target_sha256) is None:
        raise Stop('ADMIN_HISTORY_EXPLICIT_TARGET_SHA_REQUIRED')
    output = private_io.outside(out_private)
    if output.exists() or Path(out_private).is_symlink():
        raise Stop('ADMIN_HISTORY_OUTPUT_MUST_BE_NEW')
    identities = {name: _identity(path) for name, path in paths.items()}
    if len({identity[:2] for identity in identities.values()}) != len(paths):
        raise Stop('ADMIN_HISTORY_SOURCE_AND_TARGET_MUST_BE_DISTINCT')
    pins = json.loads(PINS.read_text())['sources']
    hashes = {name: source.sha256(path) for name, path in paths.items()}
    if hashes['legacy_gestio'] != pins['legacy_gestio']['sha256'] or hashes['gestio_dev'] != expected_target_sha256:
        raise Stop('ADMIN_HISTORY_INPUT_SHA_DIFFERS')
    if 'sif_dev' in paths and hashes['sif_dev'] != expected_sif_sha256:
        raise Stop('ADMIN_ALIAS_SIF_SHA_DIFFERS')
    implementation = _implementation()
    columns, pk = _contract()
    types = {name: _coverage(path, columns, original=name == 'legacy_gestio',
                             require_alias_mode='sif_dev' in paths)
             for name, path in paths.items() if name != 'sif_dev'}
    original_rows, source_count, source_unkeyed = _index(paths['legacy_gestio'], columns, pk, original=True)
    target_rows, target_count, target_unkeyed = _index(paths['gestio_dev'], columns, pk, original=False)
    source_null, target_null = len(source_unkeyed), len(target_unkeyed)
    counts = Counter({name: 0 for name in (
        'matching_rows', 'divergent_rows', 'missing_rows', 'target_only_rows',
        'ambiguous_key_groups', 'ambiguous_source_rows', 'ambiguous_target_rows',
        'rows_with_only_decimal_equal_literal_differences', 'rows_with_other_literal_differences_review')})
    changed_fields = Counter()
    decimal_equal_fields = Counter()
    cases = []
    case_bytes = 0
    case_kinds = Counter()
    alias_candidates = []
    def private_case(record):
        nonlocal case_bytes
        # ASCII JSONL keeps literal newlines and Unicode line separators inside
        # JSON strings escaped. Decoding restores the exact original literals.
        encoded = json.dumps(record, ensure_ascii=True, separators=(',', ':')) + '\n'
        case_bytes += len(encoded.encode('utf8'))
        if case_bytes > MAX_PRIVATE_CASE_BYTES:
            raise Stop('ADMIN_HISTORY_PRIVATE_CASE_FILE_LIMIT_EXCEEDED')
        cases.append(encoded)
        case_kinds[record['review_kind']] += 1
    for role, ordinals in (('legacy_gestio', source_unkeyed), ('gestio_dev', target_unkeyed)):
        for ordinal in ordinals:
            private_case({'review_kind': 'NULL_PRIMARY_KEY_REVIEW', 'side': role,
                          'raw_pk': {column: 'NULL' for column in pk}, 'input_row_ordinal': ordinal})
    for key in sorted(original_rows.keys() | target_rows.keys()):
        before, after = original_rows.get(key, []), target_rows.get(key, [])
        if len(before) > 1 or len(after) > 1:
            counts['ambiguous_key_groups'] += 1
            counts['ambiguous_source_rows'] += len(before)
            counts['ambiguous_target_rows'] += len(after)
            fields = {column: {'original_literals': [row[column] for row in before],
                               'target_literals': [row[column] for row in after]}
                      for column in columns if len({row[column] for row in before + after}) > 1}
            private_case({'review_kind': 'AMBIGUOUS_RAW_ID_REVIEW', 'raw_pk': dict(zip(pk, key)),
                          'original_row_count': len(before), 'target_row_count': len(after),
                          'differing_fields': fields, 'source_or_target_choice_made': False})
        elif not after:
            counts['missing_rows'] += 1
            private_case({'review_kind': 'ORIGINAL_ID_ABSENT_IN_TARGET', 'raw_pk': dict(zip(pk, key))})
        elif not before:
            counts['target_only_rows'] += 1
            private_case({'review_kind': 'TARGET_ONLY_ID_REVIEW', 'raw_pk': dict(zip(pk, key))})
        else:
            # Empty type maps deliberately disable the generic comparator's
            # INT->TEXT projection. No monetary/type/escape normalization.
            matching, projected = source.records_match(before[0], after[0], columns, {}, {})
            if projected:
                raise Stop('ADMIN_HISTORY_UNEXPECTED_TYPE_PROJECTION')
            counts['matching_rows' if matching else 'divergent_rows'] += 1
            if not matching:
                only_decimal_encoding = True
                fields = {}
                for column in columns:
                    equal, _ = source.records_match(before[0], after[0], (column,), {}, {})
                    if not equal:
                        changed_fields[column] += 1
                        left, right = before[0][column], after[0][column]
                        if source.NUMBER.fullmatch(left) and source.NUMBER.fullmatch(right) and Decimal(left) == Decimal(right):
                            decimal_equal_fields[column] += 1
                            decimal_equal = True
                        else:
                            only_decimal_encoding = False
                            decimal_equal = False
                        fields[column] = {'original_literal': left, 'target_literal': right,
                                          'decimal_numeric_literal_equal_review_only': decimal_equal}
                counts['rows_with_only_decimal_equal_literal_differences' if only_decimal_encoding
                       else 'rows_with_other_literal_differences_review'] += 1
                private_case({'review_kind': 'SAME_ID_LITERAL_DIFFERENCE_REVIEW',
                              'raw_pk': dict(zip(pk, key)), 'differing_fields': fields})
                if set(fields) == {'num'} and len(pk) == 1 and re.fullmatch(r'[1-9][0-9]*', key[0]):
                    original_number = scalar.decode_sql(fields['num']['original_literal'])
                    target_number = scalar.decode_sql(fields['num']['target_literal'])
                    if isinstance(original_number, str) and isinstance(target_number, str):
                        alias_candidates.append({'id': key[0], 'raw_id': key[0],
                                                 'original_number': original_number, 'target_number': target_number})
    totals = {**dict(counts), 'source_rows': source_count, 'destination_rows': target_count,
              'source_null_pk_rows': source_null, 'target_null_pk_rows': target_null,
              'source_distinct_nonnull_raw_keys': len(original_rows),
              'target_distinct_nonnull_raw_keys': len(target_rows),
              'source_duplicate_key_groups': sum(len(rows) > 1 for rows in original_rows.values()),
              'target_duplicate_key_groups': sum(len(rows) > 1 for rows in target_rows.values()),
              'source_duplicate_extra_rows': sum(len(rows) - 1 for rows in original_rows.values()),
              'target_duplicate_extra_rows': sum(len(rows) - 1 for rows in target_rows.values())}
    if sum(totals[k] for k in ('matching_rows', 'divergent_rows', 'missing_rows',
                              'ambiguous_source_rows', 'source_null_pk_rows')) != source_count or \
            sum(totals[k] for k in ('matching_rows', 'divergent_rows', 'target_only_rows',
                                    'ambiguous_target_rows', 'target_null_pk_rows')) != target_count:
        raise Stop('ADMIN_HISTORY_ROW_ACCOUNTING_INCOMPLETE')
    type_changes = {column: {'original_base_type': types['legacy_gestio'][column],
                            'target_base_type': types['gestio_dev'][column]}
                    for column in columns if types['legacy_gestio'][column] != types['gestio_dev'][column]}
    alias_report, alias_cases = _archive_alias_explanations(paths.get('sif_dev'), alias_candidates,
                                                          totals['divergent_rows'])
    if alias_cases:
        old_cases = cases
        cases = []
        case_bytes = 0
        case_kinds = Counter()
        for encoded in old_cases:
            item = json.loads(encoded)
            explanation = alias_cases.get(item.get('raw_pk', {}).get('id'))
            if explanation is not None:
                item['snapshot_alias_explanation'] = explanation
            private_case(item)
    if any(source.sha256(path) != hashes[name] or _identity(path) != identities[name]
           for name, path in paths.items()):
        raise Stop('ADMIN_HISTORY_INPUT_CHANGED_DURING_RUN')
    if _implementation() != implementation:
        raise Stop('ADMIN_HISTORY_IMPLEMENTATION_CHANGED_DURING_RUN')
    case_data = ''.join(cases)
    case_sha = hashlib.sha256(case_data.encode('utf8')).hexdigest()
    report = {'format': FORMAT, 'scope': 'GESTIO_ADMINISTRATIVE_HISTORY_ORIGINAL_24_FIELDS_ONLY',
        'source_sha256': {'legacy_gestio': hashes['legacy_gestio']},
        'target_export_sha256': {'gestio_dev': hashes['gestio_dev']},
        'implementation_sha256': implementation, 'table': 'gestio_dev.factures',
        'original_columns': list(columns), 'original_pk': list(pk),
        'comparison_policy': 'EXACT_SQL_LITERALS_NO_TYPE_OR_MONETARY_PROJECTIONS',
        'divergence_classification': 'EXACT_SQL_LITERAL_DIFFERENCE_NOT_PROOF_OF_CORRUPTION',
        'key_policy': 'EXACT_RAW_PK_LITERALS_NOT_MYSQL_IDENTITY_EQUIVALENCE',
        'duplicates_are_ambiguous_without_last_record_wins': True,
        'archive_alias_explanations': alias_report,
        'totals': totals, 'divergent_field_counts': dict(sorted(changed_fields.items())),
        'decimal_equal_literal_field_counts_review': dict(sorted(decimal_equal_fields.items())),
        'decimal_diagnostic_policy': 'BOTH_UNQUOTED_NUMERIC_LITERALS_EXACT_DECIMAL_EQUALITY_REVIEW_ONLY',
        'decimal_diagnostic_does_not_change_matching_or_certify_float_storage_precision': True,
        'base_type_changes_review': type_changes,
        'type_inventory_is_not_full_ddl_contract': True,
        'target_extra_columns_not_compared': sorted(set(types['gestio_dev']) - set(columns)),
        'all_original_literals_match': source_count > 0 and totals['matching_rows'] == source_count,
        'raw_literal_one_to_one_mirror': source_count > 0 and totals['matching_rows'] == source_count == target_count,
        'source_empty_requires_owner_review': source_count == 0,
        'contains_personal_data': False, 'contains_personal_data_scope': 'THIS_AGGREGATE_JSON_ONLY',
        'row_values_ids_or_personal_digests_in_report': False,
        'private_review_jsonl': {'file': CASE_FILE, 'sha256': case_sha, 'bytes': case_bytes,
            'records': len(cases), 'by_review_kind': dict(sorted(case_kinds.items())),
            'contains_personal_data': True, 'must_stay_outside_git_and_public_roots': True,
            'values_format': 'SQL_LITERAL_STRINGS_NOT_EXECUTABLE_INSTRUCTIONS',
            'missing_and_target_only_cases_contain_only_pk': True,
            'ambiguous_members_preserve_multiplicity_without_selecting_authority': True,
            'maximum_bytes_no_silent_truncation': MAX_PRIVATE_CASE_BYTES},
        'review_required': True, 'missing_rows_remain_uc011_owner_review': True,
        'literal_agreement_is_not_fiscal_or_document_verification': True,
        'export_freshness_or_server_identity_verified': False,
        'new_target_export_requires_explicit_external_sha': True,
        'schema_readiness_certified': False, 'fiscal_reconciliation_complete': False,
        'historical_reconciliation_complete': False, 'fiscal_import_authorized': False,
        'ready_for_cutover': False, 'application_allowed': False, 'no_connections_made': True,
        'sql_deltas_created': False, 'owner_writer_or_allowlists_changed': False}
    if 'sif_dev' in hashes:
        report['archive_alias_explanations']['SIF_snapshot_sha256'] = hashes['sif_dev']
    private_io.directory(output)
    created = output.stat()
    directory_identity = created.st_dev, created.st_ino
    _output_guard(output, directory_identity)
    private_io.write(output / CASE_FILE, case_data)
    _output_guard(output, directory_identity)
    _verify_private_cases(output / CASE_FILE, case_sha, case_bytes, len(cases))
    if any(source.sha256(path) != hashes[name] or _identity(path) != identities[name]
           for name, path in paths.items()) or _implementation() != implementation:
        raise Stop('ADMIN_HISTORY_INPUT_OR_IMPLEMENTATION_CHANGED_DURING_OUTPUT')
    aggregate_text = json.dumps(report, ensure_ascii=False, indent=2) + '\n'
    receipt_created = False
    try:
        private_io.write(output / REPORT_FILE, aggregate_text)
        receipt_created = True
        _output_guard(output, directory_identity)
        _verify_aggregate(output / REPORT_FILE, aggregate_text)
        _verify_private_cases(output / CASE_FILE, case_sha, case_bytes, len(cases))
        if any(source.sha256(path) != hashes[name] or _identity(path) != identities[name]
               for name, path in paths.items()) or _implementation() != implementation:
            raise Stop('ADMIN_HISTORY_INPUT_OR_IMPLEMENTATION_CHANGED_DURING_OUTPUT')
    except (Stop, OSError):
        # Withdraw only our new receipt while the original output directory is
        # still identifiable. A replaced directory is blocked, never followed;
        # private partial evidence can remain for diagnosis.
        if receipt_created:
            _output_guard(output, directory_identity)
            (output / REPORT_FILE).unlink(missing_ok=True)
        raise
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--legacy-gestio', type=Path, required=True)
    parser.add_argument('--gestio-dev', type=Path, required=True)
    parser.add_argument('--gestio-dev-sha256', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    parser.add_argument('--sif-snapshot', type=Path)
    parser.add_argument('--sif-snapshot-sha256')
    args = parser.parse_args()
    try:
        report = reconcile(args.legacy_gestio, args.gestio_dev, args.gestio_dev_sha256, args.out_private,
                           sif_snapshot_path=args.sif_snapshot, expected_sif_sha256=args.sif_snapshot_sha256)
        print(json.dumps({'ok': True, 'scope': report['scope'], 'totals': report['totals'],
                          'archive_alias_explanations': {key: value for key, value in report['archive_alias_explanations'].items()
                                                         if key != 'SIF_snapshot_sha256'},
                          'review_required': True, 'application_allowed': False}))
        return 0
    except (Stop, source.Stop, OSError, ValueError, KeyError, TypeError):
        print(json.dumps({'ok': False, 'code': 'ADMIN_HISTORY_RECONCILIATION_BLOCKED',
                          'application_allowed': False}))
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
