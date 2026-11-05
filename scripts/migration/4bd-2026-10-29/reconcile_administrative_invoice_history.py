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
COPY_FORMAT = 'PRISMA_ADMINISTRATIVE_INVOICE_COPY_BATCHES_V1'
COPY_CONFIRMATION = 'APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY'
COPY_SCHEMA, COPY_TABLE = 'gestio_dev', 'factures'
COPY_COLUMNS = tuple(material.INVOICE_COLUMNS)
COPY_DECISION = 'EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40'
COPY_AUTHORITY = 'ORIGINAL_GESTIO_FACTURES_MISSING_ADMINISTRATIVE_COPY'
COPY_GOVERNANCE = HERE.parents[2] / '00-control/01-governanca' / (COPY_DECISION + '.md')
COPY_JOURNAL = 'administrative_invoice_copy_execution_log.jsonl'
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
        self._header_identities = set()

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
                    identity = frozenset(names)
                    if identity not in self._header_identities:
                        self._header_identities.add(identity)
                        self.headers.append(set(names))
                yield line
        with self.path.open(*args, **kwargs) as stream:
            yield checked(stream)


def _coverage(path, columns, *, original, require_alias_mode=False, with_metadata=False):
    wrapped = _CoveredSource(path, require_alias_mode=require_alias_mode)
    metadata = source.dump_column_metadata(wrapped).get('factures', {})
    physical = {name: value['DATA_TYPE'] for name, value in metadata.items()}
    required = set(columns)
    if wrapped.creates != 1 or not required.issubset(physical):
        raise Stop('ADMIN_HISTORY_DDL_COVERAGE_INCOMPLETE_OR_AMBIGUOUS')
    if original and set(physical) != required:
        raise Stop('ADMIN_HISTORY_ORIGINAL_COLUMN_SET_CHANGED')
    for header in wrapped.headers:
        if not required.issubset(header) or not header.issubset(physical) or (original and header != required):
            raise Stop('ADMIN_HISTORY_INSERT_COVERAGE_INCOMPLETE')
    return (physical, metadata) if with_metadata else physical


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
        self._header_identities = defaultdict(set)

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
                    table = header.group(1)
                    identity = frozenset(names)
                    if identity not in self._header_identities[table]:
                        self._header_identities[table].add(identity)
                        self.headers[table].append(set(names))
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


def _copy_implementation():
    """The separate raw-copy profile does not authorize a fiscal import."""
    if not COPY_GOVERNANCE.is_file():
        raise Stop('ADMIN_COPY_C40_AUTHORITY_DOCUMENT_REQUIRED')
    return {**_implementation(), COPY_GOVERNANCE.name: source.sha256(COPY_GOVERNANCE)}


def _copy_file(raw_path):
    raw_path = Path(raw_path).absolute()
    if any(path.is_symlink() for path in (raw_path, *raw_path.parents)):
        raise Stop('ADMIN_COPY_SYMLINK_REFUSED')
    path = private_io.outside(raw_path)
    if not path.is_file() or not stat.S_ISREG(path.stat().st_mode):
        raise Stop('ADMIN_COPY_PRIVATE_FILE_REQUIRED')
    return path


def _copy_pk(row):
    value = row.get('id')
    if not isinstance(value, str) or not re.fullmatch(r'(?:0|[1-9][0-9]*)', value):
        raise Stop('ADMIN_COPY_CANONICAL_INTEGER_ID_REQUIRED')
    return value


def _copy_natural_keys(row):
    decoded = {name: scalar.decode_sql(row[name])
               for name in ('entitat', 'tipus', 'any', 'ordre', 'num')}
    entity, number = decoded['entitat'], decoded['num']
    if not isinstance(entity, str) or not entity or not isinstance(number, str) or not number:
        return []
    keys = [('NUMBER', entity, number)]
    kind, year, order = decoded['tipus'], decoded['any'], decoded['ordre']
    if isinstance(kind, str) and kind and isinstance(year, Decimal) and year == year.to_integral_value() and \
            isinstance(order, Decimal) and order == order.to_integral_value():
        keys.append(('SEQUENCE', entity, kind, str(int(year)), str(int(order))))
    return keys


def reconstruct_missing_copy(original, target, expected_target_sha256):
    """Derive only the initially absent raw IDs using the existing dump readers.

    The approved original and initial target snapshots define this finite copy
    cohort. Existing disagreements are counted and never become UPDATE rows.
    Current hosting rows are independently checked by the execution engine.
    """
    paths = {'legacy_gestio': _copy_file(original), 'gestio_dev': _copy_file(target)}
    identities = {name: _identity(path) for name, path in paths.items()}
    if identities['legacy_gestio'][:2] == identities['gestio_dev'][:2]:
        raise Stop('ADMIN_COPY_INPUT_ALIAS_REFUSED')
    pins = json.loads(PINS.read_text())['sources']
    if not isinstance(expected_target_sha256, str) or not HEX.fullmatch(expected_target_sha256):
        raise Stop('ADMIN_COPY_EXPLICIT_TARGET_SHA_REQUIRED')
    hashes = {name: source.sha256(path) for name, path in paths.items()}
    if hashes['legacy_gestio'] != pins['legacy_gestio']['sha256'] or \
            hashes['gestio_dev'] != expected_target_sha256 or \
            expected_target_sha256 != pins['gestio_dev']['sha256']:
        raise Stop('ADMIN_COPY_APPROVED_INITIAL_SNAPSHOTS_REQUIRED')
    implementation = _copy_implementation()
    columns, primary = _contract()
    if tuple(columns) != COPY_COLUMNS or primary != ('id',):
        raise Stop('ADMIN_COPY_24_COLUMN_ID_CONTRACT_CHANGED')
    _, target_metadata = _coverage(paths['gestio_dev'], columns, original=False,
                                   require_alias_mode=True, with_metadata=True)
    _coverage(paths['legacy_gestio'], columns, original=True, require_alias_mode=True)
    originals, source_count, source_null = _index(paths['legacy_gestio'], columns, primary, original=True)
    targets, target_count, target_null = _index(paths['gestio_dev'], columns, primary, original=False)
    if source_count == 0 or source_null or target_null or any(
            len(group) != 1 for groups in (originals, targets) for group in groups.values()):
        raise Stop('ADMIN_COPY_AMBIGUOUS_OR_EMPTY_SOURCE_REQUIRES_REVIEW')
    source_keys, target_keys = defaultdict(set), defaultdict(set)
    for groups, index in ((originals, source_keys), (targets, target_keys)):
        for group in groups.values():
            ident = _copy_pk(group[0])
            for key in _copy_natural_keys(group[0]):
                index[key].add(ident)
    records = []
    matching = divergent = target_only = 0
    for key in sorted(originals.keys() | targets.keys()):
        before, after = originals.get(key), targets.get(key)
        if before is None:
            target_only += 1
        elif after is not None:
            equal, projected = source.records_match(before[0], after[0], columns, {}, {})
            if projected:
                raise Stop('ADMIN_COPY_LITERAL_PROJECTION_REFUSED')
            matching += int(equal)
            divergent += int(not equal)
        else:
            row = before[0]
            ident = _copy_pk(row)
            natural = _copy_natural_keys(row)
            if not natural:
                raise Stop('ADMIN_COPY_SOURCE_INVOICE_IDENTITY_UNPROVEN')
            if any(source_keys[natural_key] != {ident} or target_keys.get(natural_key, set()) - {ident}
                   for natural_key in natural):
                raise Stop('ADMIN_COPY_SOURCE_OR_INITIAL_TARGET_NUMBER_COLLISION')
            values = [row[name] for name in columns]
            if scalar.tokens(','.join(values)) != values:
                raise Stop('ADMIN_COPY_LITERAL_LAYOUT_UNSUPPORTED')
            records.append({'columns': list(columns), 'pk': list(primary), 'values': values})
    if any(source.sha256(path) != hashes[name] or _identity(path) != identities[name]
           for name, path in paths.items()) or _copy_implementation() != implementation:
        raise Stop('ADMIN_COPY_INPUT_OR_CODE_CHANGED_DURING_RECONSTRUCTION')
    return {'records': records, 'source_paths': {name: str(path) for name, path in paths.items()},
            'source_sha256': hashes, 'implementation_sha256': implementation,
            'target_column_metadata': {name: target_metadata[name] for name in columns},
            'counts': {'source_rows': source_count, 'initial_destination_rows': target_count,
                       'initial_matching_rows': matching, 'initial_missing_rows': len(records),
                       'preserved_initial_divergent_rows': divergent, 'initial_target_only_rows': target_only}}


def _copy_bundle_document(reconstructed, batch_size):
    if type(batch_size) is not int or not 1 <= batch_size <= 1000:
        raise Stop('ADMIN_COPY_BATCH_SIZE_OUT_OF_RANGE')
    payloads, batches = {}, []
    records = reconstructed['records']
    for offset in range(0, len(records), batch_size):
        selected = records[offset:offset + batch_size]
        number = len(batches) + 1
        name = f'gestio_dev/factures/batch-{number:05}.jsonl'
        raw = ''.join(json.dumps(record, ensure_ascii=False, separators=(',', ':')) + '\n'
                      for record in selected).encode('utf8')
        payloads[name] = raw
        batches.append({'id': number, 'schema': COPY_SCHEMA, 'table': COPY_TABLE, 'kind': 'REVIEW',
                        'file': name, 'sha256': hashlib.sha256(raw).hexdigest(),
                        'rows': len(selected), 'unresolved_snapshot_conflicts': 0})
    manifest = {'format': COPY_FORMAT, 'status': 'PREPARED_NOT_EXECUTED',
        'decision_id': COPY_DECISION, 'source_authority': COPY_AUTHORITY,
        'source_paths': reconstructed['source_paths'], 'source_sha256': reconstructed['source_sha256'],
        'implementation_sha256': reconstructed['implementation_sha256'],
        'target_column_metadata': reconstructed['target_column_metadata'], 'counts': reconstructed['counts'],
        'copy_columns': list(COPY_COLUMNS), 'copy_primary_key': ['id'],
        'total_rows': len(records), 'batch_size': batch_size, 'batches': batches,
        'unresolved_source_vs_dest_conflicts': {},
        'existing_rows_may_be_overwritten': False, 'SIF_connection_or_import_authorized': False,
        'fiscal_or_material_approval_granted': False, 'application_allowed': False,
        'fresh_hosting_export_or_server_identity_verified': False}
    return manifest, payloads


def _copy_unique_json(raw):
    def unique(pairs):
        result = {}
        for key, value in pairs:
            if key in result:
                raise Stop('ADMIN_COPY_DUPLICATE_JSON_KEY')
            result[key] = value
        return result
    return json.loads(raw, object_pairs_hook=unique)


class MissingCopyPlan:
    def __init__(self, bundle, manifest_raw, document, payloads):
        self.bundle = bundle
        self.directory_identity = (bundle.stat().st_dev, bundle.stat().st_ino)
        self.manifest_raw = manifest_raw
        self.manifest = document
        self.payloads = payloads
        self.manifest_sha256 = hashlib.sha256(manifest_raw).hexdigest()
        self.inputs = {name: _copy_file(path) for name, path in document['source_paths'].items()}
        self.identities = {name: _identity(path) for name, path in self.inputs.items()}
        self.binding = {'profile': COPY_FORMAT, 'decision_id': COPY_DECISION,
                        'manifest_sha256': self.manifest_sha256,
                        'source_authority': COPY_AUTHORITY, 'copy_rows': document['total_rows'],
                        'preserved_initial_divergent_rows': document['counts']['preserved_initial_divergent_rows'],
                        'external_manifest_anchor_verified': True,
                        'source_records_reconstructed': True, 'fiscal_or_material_approval_granted': False}

    def validate_record(self, record):
        if not isinstance(record, dict) or set(record) != {'columns', 'pk', 'values'} or \
                record['columns'] != list(COPY_COLUMNS) or record['pk'] != ['id'] or \
                not isinstance(record['values'], list) or len(record['values']) != len(COPY_COLUMNS) or \
                any(not isinstance(value, str) for value in record['values']):
            raise Stop('ADMIN_COPY_RECORD_OUTSIDE_EXACT_SCOPE')
        if scalar.tokens(','.join(record['values'])) != record['values']:
            raise Stop('ADMIN_COPY_RECORD_LITERAL_LAYOUT_CHANGED')
        row = dict(zip(COPY_COLUMNS, record['values']))
        _copy_pk(row)
        if not _copy_natural_keys(row):
            raise Stop('ADMIN_COPY_RECORD_IDENTITY_UNPROVEN')

    def validate_metadata(self, columns):
        for name in set(columns) - set(COPY_COLUMNS):
            observed = columns[name]
            if observed.get('IS_NULLABLE') != 'YES' or observed.get('COLUMN_DEFAULT') is not None or \
                    observed.get('EXTRA') or observed.get('GENERATION_EXPRESSION'):
                raise Stop('ADMIN_COPY_NEW_RUNTIME_COLUMN_REQUIRES_REVIEW')
        for name, expected in self.manifest['target_column_metadata'].items():
            observed = columns.get(name, {})
            if observed.get('DATA_TYPE') != expected['DATA_TYPE'] or \
                    observed.get('GENERATION_EXPRESSION') or \
                    (expected['DATA_TYPE'] in ('date', 'datetime', 'timestamp') and
                     (expected.get('TEMPORAL_DECLARATION_VALID') is not True or
                      observed.get('DATETIME_PRECISION') != expected['DATETIME_PRECISION'])):
                raise Stop('ADMIN_COPY_TARGET_COLUMN_TYPE_OR_PRECISION_CHANGED')

    def assert_unchanged(self):
        if self.bundle.is_symlink() or stat.S_IMODE(self.bundle.stat().st_mode) != 0o700 or \
                (self.bundle.stat().st_dev, self.bundle.stat().st_ino) != self.directory_identity:
            raise Stop('ADMIN_COPY_BUNDLE_DIRECTORY_CHANGED')
        actual, directories = set(), set()
        for path in self.bundle.rglob('*'):
            if path.is_symlink():
                raise Stop('ADMIN_COPY_BUNDLE_SYMLINK_REFUSED')
            if path.is_dir():
                if stat.S_IMODE(path.stat().st_mode) != 0o700:
                    raise Stop('ADMIN_COPY_BUNDLE_DIRECTORY_MODE_CHANGED')
                directories.add(path.relative_to(self.bundle).as_posix())
                continue
            relative = path.relative_to(self.bundle).as_posix()
            if not stat.S_ISREG(path.stat().st_mode) or path.stat().st_nlink != 1 or \
                    stat.S_IMODE(path.stat().st_mode) != 0o600:
                raise Stop('ADMIN_COPY_PRIVATE_ARTIFACT_CHANGED')
            actual.add(relative)
        expected = {'manifest.json', *self.payloads}
        expected_directories = {str(parent) for name in self.payloads for parent in Path(name).parents
                                if parent != Path('.')}
        if actual - {COPY_JOURNAL} != expected or directories != expected_directories:
            raise Stop('ADMIN_COPY_BUNDLE_FILE_SET_CHANGED')
        if (self.bundle / 'manifest.json').read_bytes() != self.manifest_raw or any(
                (self.bundle / name).read_bytes() != raw for name, raw in self.payloads.items()):
            raise Stop('ADMIN_COPY_ARTIFACT_BYTES_CHANGED')
        if any(source.sha256(path) != self.manifest['source_sha256'][name] or
               _identity(path) != self.identities[name] for name, path in self.inputs.items()) or \
                _copy_implementation() != self.manifest['implementation_sha256']:
            raise Stop('ADMIN_COPY_SOURCE_OR_CODE_CHANGED')


def load_missing_copy_bundle(bundle, expected_manifest_sha256):
    bundle = Path(bundle).absolute()
    if any(path.is_symlink() for path in (bundle, *bundle.parents)):
        raise Stop('ADMIN_COPY_BUNDLE_SYMLINK_REFUSED')
    bundle = private_io.outside(bundle)
    if not isinstance(expected_manifest_sha256, str) or not HEX.fullmatch(expected_manifest_sha256):
        raise Stop('ADMIN_COPY_EXTERNAL_MANIFEST_SHA_REQUIRED')
    manifest_path = _copy_file(bundle / 'manifest.json')
    raw = manifest_path.read_bytes()
    if len(raw) > 16 * 1024 * 1024 or hashlib.sha256(raw).hexdigest() != expected_manifest_sha256:
        raise Stop('ADMIN_COPY_EXTERNAL_MANIFEST_SHA_DIFFERS')
    document = _copy_unique_json(raw)
    if not isinstance(document, dict) or document.get('format') != COPY_FORMAT or \
            set(document.get('source_paths', {})) != {'legacy_gestio', 'gestio_dev'} or \
            set(document.get('source_sha256', {})) != {'legacy_gestio', 'gestio_dev'}:
        raise Stop('ADMIN_COPY_PROFILE_OR_SOURCE_BINDING_CHANGED')
    reconstructed = reconstruct_missing_copy(document['source_paths']['legacy_gestio'],
        document['source_paths']['gestio_dev'], document['source_sha256']['gestio_dev'])
    expected, payloads = _copy_bundle_document(reconstructed, document.get('batch_size'))
    if document != expected:
        raise Stop('ADMIN_COPY_MANIFEST_NOT_RECONSTRUCTED_FROM_APPROVED_SOURCE')
    plan = MissingCopyPlan(bundle, raw, document, payloads)
    plan.assert_unchanged()
    for name, payload in payloads.items():
        for line in payload.decode('utf8').splitlines():
            plan.validate_record(_copy_unique_json(line))
    return plan


def prepare_missing_copy(original, target, expected_target_sha256, out_private, batch_size=100):
    raw_output = Path(out_private).absolute()
    if raw_output.exists() or any(path.is_symlink() for path in (raw_output, *raw_output.parents)):
        raise Stop('ADMIN_COPY_OUTPUT_MUST_BE_NEW')
    output = private_io.outside(raw_output)
    reconstructed = reconstruct_missing_copy(original, target, expected_target_sha256)
    manifest, payloads = _copy_bundle_document(reconstructed, batch_size)
    raw = (json.dumps(manifest, ensure_ascii=False, indent=2) + '\n').encode('utf8')
    private_io.directory(output)
    directories = {parent for name in payloads for parent in Path(name).parents if parent != Path('.')}
    for directory in sorted(directories, key=lambda item: (len(item.parts), str(item))):
        private_io.directory(output / directory)
    for name, content in payloads.items():
        path = output / name
        private_io.write(path, content.decode('utf8'))
    private_io.write(output / 'manifest.json', raw.decode('utf8'))
    plan = MissingCopyPlan(output, raw, manifest, payloads)
    plan.assert_unchanged()
    return {'format': COPY_FORMAT, 'status': 'PREPARED_RAW_ADMINISTRATIVE_COPY_NOT_EXECUTED',
            'target': COPY_SCHEMA + '.' + COPY_TABLE, 'counts': reconstructed['counts'],
            'batches': len(manifest['batches']), 'manifest_sha256': plan.manifest_sha256,
            'source_sha256': reconstructed['source_sha256'],
            'implementation_sha256': reconstructed['implementation_sha256'],
            'files_sha256': {'manifest.json': plan.manifest_sha256,
                             **{name: hashlib.sha256(content).hexdigest() for name, content in payloads.items()}},
            'files_bytes': {'manifest.json': len(raw), **{name: len(content) for name, content in payloads.items()}},
            'source_authority': COPY_AUTHORITY, 'existing_rows_may_be_overwritten': False,
            'SIF_connection_or_import_authorized': False, 'fiscal_or_material_approval_granted': False,
            'application_allowed': False, 'no_connections_made': True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--legacy-gestio', type=Path, required=True)
    parser.add_argument('--gestio-dev', type=Path, required=True)
    parser.add_argument('--gestio-dev-sha256', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    parser.add_argument('--sif-snapshot', type=Path)
    parser.add_argument('--sif-snapshot-sha256')
    parser.add_argument('--mode', choices=('reconcile', 'prepare-copy'), default='reconcile')
    parser.add_argument('--batch-size', type=int, default=100)
    args = parser.parse_args()
    try:
        if args.mode == 'prepare-copy':
            if args.sif_snapshot is not None or args.sif_snapshot_sha256 is not None:
                raise Stop('ADMIN_COPY_NEVER_USES_SIF_INPUT')
            report = prepare_missing_copy(args.legacy_gestio, args.gestio_dev,
                args.gestio_dev_sha256, args.out_private, args.batch_size)
            print(json.dumps({'ok': True, **report}))
            return 0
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
