#!/usr/bin/env python3
"""Prepare private CSV inputs for the existing UC011 economic read-model.

Offline projection only. No owner code, HMAC secret, database or financial
operation is invoked. The original 126b consumer selection is unchanged.
"""
from __future__ import annotations

import argparse
from collections import Counter
import csv
from decimal import Decimal, InvalidOperation
import hashlib
import io
import json
import os
from pathlib import Path
import re
import stat

import build_table_migration_plan as schema
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as scalar
import private_io
import sif_snapshot

HERE = Path(__file__).resolve().parent
PINS = HERE / 'source_snapshots_2026_10_29.json'
CONTRACT = HERE / 'uc011_student_history_handoff_contract.json'
CONTRACT_SHA256 = '9c25f611df62441d67cd5f27fe4b19dffc90d356aeb89105af0fc0e072cd7d9e'
FORMAT = 'PRISMA_UC011_STUDENT_HISTORY_HANDOFF_V1'
MAX_BYTES = 100 * 1024 * 1024
MAX_LITERAL_BYTES = 256 * 1024 * 1024
HEX = re.compile(r'[a-f0-9]{64}\Z')
ASCII_UPPER = str.maketrans('abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ')
PHP_TRIM = ' \t\r\n\0\x0b'
DNI_TRANSPORT_OBSERVATIONS = frozenset({'DNI_NONASCII_SQL_ORDER_UNQUALIFIED',
                                        'DNI_SQL_PHP_TRIM_DIFFERENCE'})
MODE = re.compile(r'^SET\s+SQL_MODE\s*=\s*([\'"])([A-Z_,]*)\1\s*;\s*$', re.I)
# Exact metadata emitted by the reviewed official mysqldump 8.0.40 client.
# Other executable comments and SQL expressions are not SQL-mode declarations.
MYSQLDUMP_MODE_SAVE = re.compile(
    r"^/\*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' \*/;$")
MYSQLDUMP_MODE_RESTORE = re.compile(r'^/\*!40101 SET SQL_MODE=@OLD_SQL_MODE \*/;$')
SAFE_MODES = frozenset({'NO_AUTO_VALUE_ON_ZERO', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES',
                        'NO_ZERO_IN_DATE', 'NO_ZERO_DATE', 'ONLY_FULL_GROUP_BY',
                        'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION'})
IMPLEMENTATION = ('prepare_uc011_student_history_handoff.py', 'generate_private_commercial_delta.py',
                  'nonfiscal_batch_runner.py', 'sif_snapshot.py', 'private_io.py',
                  'build_table_migration_plan.py', 'additive_schema_runner.py')


class Stop(RuntimeError):
    pass


def _json(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':')) + '\n'


def _no_symlinks(raw):
    path = Path(raw).absolute()
    if any(item.is_symlink() for item in (path, *path.parents)):
        raise Stop('HISTORY_HANDOFF_SYMLINK_REFUSED')
    return path


def _identity(path, *, directory=False):
    _no_symlinks(path)
    info = path.lstat()
    if not (stat.S_ISDIR(info.st_mode) if directory else stat.S_ISREG(info.st_mode)):
        raise Stop('HISTORY_HANDOFF_REGULAR_FILE_OR_DIRECTORY_REQUIRED')
    if directory:
        return info.st_dev, info.st_ino
    return info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_ctime_ns


def _contract():
    _identity(CONTRACT)
    if source.sha256(CONTRACT) != CONTRACT_SHA256:
        raise Stop('HISTORY_HANDOFF_OWNER_CONTRACT_CHANGED')
    data = json.loads(CONTRACT.read_text())
    if data['format'] != 'PRISMA_UC011_STUDENT_HISTORY_HANDOFF_CONTRACT_V1' or \
            set(data['projections']) != {'inscriptions', 'invoices', 'relations', 'payments', 'allocations'}:
        raise Stop('HISTORY_HANDOFF_OWNER_CONTRACT_INVALID')
    return data


def implementation_hashes():
    paths = [HERE / name for name in IMPLEMENTATION] + [PINS, CONTRACT]
    for path in paths:
        _identity(path)
    return {path.name: source.sha256(path) for path in paths}


def _source_path(raw, expected):
    path = private_io.outside(_no_symlinks(raw))
    identity = _identity(path)
    if not isinstance(expected, str) or HEX.fullmatch(expected) is None or source.sha256(path) != expected:
        raise Stop('HISTORY_HANDOFF_EXPLICIT_SOURCE_SHA_MISMATCH')
    return path, identity


def _requirements(projections, name):
    result = {}
    for spec in projections.values():
        if spec['source'] != name:
            continue
        aliases = spec['aliases']
        fields = [aliases.get(field, field) for field in spec['columns']]
        fields += [aliases.get(field, field) for field in spec['sort_columns']]
        result[spec['table']] = tuple(dict.fromkeys(fields))
    return result


def _mode_lines(stream):
    # Only literals under supported SQL modes are decoded. This is a closed
    # metadata check, never an SQL evaluator or general dump executor. Existing
    # plain phpMyAdmin declarations retain their original allowlist behaviour.
    known_mode = None
    saved_mode = None
    native_open = native_seen = False
    for line in stream:
        text = line.strip()
        if MYSQLDUMP_MODE_SAVE.fullmatch(text):
            if native_seen:
                raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')
            saved_mode, known_mode = known_mode, 'NO_AUTO_VALUE_ON_ZERO'
            native_open = native_seen = True
            # Feed the existing downstream declaration guard a qualified plain
            # SET. This changes only the in-memory metadata stream, not the dump.
            yield "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n"
            continue
        if MYSQLDUMP_MODE_RESTORE.fullmatch(text):
            if not native_open:
                raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')
            known_mode, native_open = saved_mode, False
            yield line
            continue
        match = MODE.fullmatch(text)
        if match is not None:
            if not set(filter(None, match[2].upper().split(','))).issubset(SAFE_MODES):
                raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')
            known_mode = match[2].upper()
        else:
            # Row literals and quoted DDL columns can contain the words SET or
            # SQL_MODE as data. Reject unrecognised metadata directives, including
            # split/misplaced saves and statements hidden behind a comment prefix.
            row_or_comment = text.startswith(('(', '`', '--', '#')) or \
                re.match(r'^INSERT\s+INTO\b', text, re.I) or \
                re.fullmatch(r'/\*(?!!)(?:(?!\*/).)*\*/', text)
            if not row_or_comment and (re.search(r'\bSET\b.*\b(?:OLD_)?SQL_MODE\b', text, re.I) or
                                      re.match(r'^(?:@{0,2}(?:(?:SESSION|GLOBAL)\.)?|'
                                               r'(?:SESSION|GLOBAL)\s+)(?:OLD_)?SQL_MODE\b', text, re.I)):
                raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')
            # The native footer restores a connection value not present in its
            # dump. It is safe at EOF, not a basis for decoding later statements.
            if native_seen and not native_open and known_mode is None and text and \
                    not text.startswith(('--', '#', '/*')):
                raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')
        yield line
    if native_open:
        raise Stop('HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED')


def _cell(raw):
    if raw.startswith("'"):
        # The shared decoder deliberately follows ordinary MySQL escapes.
        # Unknown escapes (including LIKE-only \%/\_) are not silently lost.
        index = 1
        while index < len(raw) - 1:
            if raw[index] == '\\':
                index += 1
                if index >= len(raw) - 1 or raw[index] not in "0bnrtZ'\"\\":
                    raise Stop('HISTORY_HANDOFF_SQL_ESCAPE_UNSUPPORTED')
            index += 1
    value = scalar.decode_sql(raw)
    return '' if value is None else str(value)


def _number(cell, *, nullable=False):
    if nullable and cell == '':
        return (0, 0)
    if not isinstance(cell, str) or re.fullmatch(r'-?[0-9]+', cell) is None or len(cell.lstrip('-0')) > 18:
        raise Stop('HISTORY_HANDOFF_NUMERIC_ORDER_UNSUPPORTED')
    return (1, int(cell))


def _money_cell(cell, numeric_column):
    """Qualify the owner's transport representation, never round an amount."""
    if len(cell) > 128:
        return cell, 'SOURCE_MONEY_RANGE_REQUIRES_REVIEW'
    ordinary = re.fullmatch(r'-?(0|[1-9][0-9]*)(?:\.[0-9]+)?', cell)
    scientific = numeric_column and re.fullmatch(r'-?(0|[1-9][0-9]*)(?:\.[0-9]+)?[eE][+-]?[0-9]+', cell)
    try:
        amount = Decimal(cell)
    except InvalidOperation:
        return cell, 'SOURCE_MONEY_FORMAT_REQUIRES_REVIEW'
    if not amount.is_finite() or not (ordinary or scientific):
        return cell, 'SOURCE_MONEY_FORMAT_REQUIRES_REVIEW'
    parts = amount.as_tuple()
    if len(parts.digits) > 64 or not -64 <= parts.exponent <= 32 or amount.copy_abs() > Decimal('9999999999.99'):
        return cell, 'SOURCE_MONEY_RANGE_REQUIRES_REVIEW'
    # Inspect digits directly; quantize/float/context rounding is not used.
    if parts.exponent < -2 and any(parts.digits[max(0, len(parts.digits) + parts.exponent + 2):]):
        return cell, 'SOURCE_MONEY_FRACTIONAL_CENT_REQUIRES_REVIEW'
    if re.fullmatch(r'-?(0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?', cell):
        return cell, None
    fixed = format(amount, 'f')
    if '.' in fixed:
        fixed = fixed.rstrip('0').rstrip('.')
    return fixed, None


def _byte_order(cell):
    # UUID/protocol columns use a closed ASCII profile; no MySQL Unicode
    # collation equivalence or inference is introduced by this projection.
    if not cell.isascii():
        raise Stop('HISTORY_HANDOFF_PROTOCOL_ORDER_UNSUPPORTED')
    return cell.encode('ascii')


def _sort_key(name, item):
    cells = item['cells']
    if name == 'inscriptions':
        return (cells[1].strip(PHP_TRIM).translate(ASCII_UPPER).encode('utf8'),
                _number(cells[0]), item['ordinal'])
    if name == 'relations':
        return (_byte_order(cells[0]), _byte_order(cells[1]),
                _number(cells[2], nullable=True), _number(item['sort_id']), item['ordinal'])
    if name == 'allocations':
        return (_number(cells[0]), item['ordinal'])
    return (_byte_order(cells[0]), item['ordinal'])


def _csv_text(columns, records):
    stream = io.StringIO(newline='')
    writer = csv.writer(stream)
    writer.writerow(columns)
    writer.writerows(item['cells'] for item in records)
    text = stream.getvalue()
    if len(text.encode('utf8')) > MAX_BYTES:
        raise Stop('HISTORY_HANDOFF_CSV_BYTE_LIMIT')
    return text


def _transport_blocking_counts(review):
    # EXEC25 qualifies only these two existing observations against the exact
    # owner reader. Unknown codes and every other review remain blocking.
    return {code: count for code, count in review.items() if code not in DNI_TRANSPORT_OBSERVATIONS}


def prepare(gestio_dump, sif_snapshot_path, out_private, *, expected_gestio_sha256,
            expected_sif_sha256, current_sif_sha256=None):
    contract = _contract()
    projections = contract['projections']
    implementation = implementation_hashes()
    pins = json.loads(PINS.read_text())['sources']
    expected = {'legacy_gestio': expected_gestio_sha256, 'sif_dev': expected_sif_sha256}
    if expected_gestio_sha256 != pins['legacy_gestio']['sha256']:
        raise Stop('HISTORY_HANDOFF_ORIGINAL_GESTIO_PIN_REQUIRED')
    approved_sif = {entry['sha256'] for entry in
                    [pins['sif_dev'], *pins['sif_dev'].get('accepted_alternatives', [])]}
    if current_sif_sha256 is not None:
        if not isinstance(current_sif_sha256, str) or HEX.fullmatch(current_sif_sha256) is None or \
                current_sif_sha256 != expected_sif_sha256:
            raise Stop('HISTORY_HANDOFF_CURRENT_SIF_PIN_MISMATCH')
        sif_kind = 'EXTERNAL_CURRENT_EXPORT'
    else:
        if expected_sif_sha256 not in approved_sif:
            raise Stop('HISTORY_HANDOFF_APPROVED_SIF_PIN_REQUIRED')
        sif_kind = 'APPROVED_INITIAL_SNAPSHOT'
    inputs = {'legacy_gestio': gestio_dump, 'sif_dev': sif_snapshot_path}
    paths, identities = {}, {}
    for name, raw in inputs.items():
        paths[name], identities[name] = _source_path(raw, expected[name])
    output = private_io.outside(_no_symlinks(out_private))
    if output.exists() or output == paths['legacy_gestio'] or output == paths['sif_dev']:
        raise Stop('HISTORY_HANDOFF_NEW_PRIVATE_OUTPUT_REQUIRED')

    def guard():
        if any(_identity(path) != identities[name] or source.sha256(path) != expected[name]
               for name, path in paths.items()) or implementation_hashes() != implementation:
            raise Stop('HISTORY_HANDOFF_SOURCE_OR_CODE_CHANGED')

    coverage, physical = {}, {}
    for name, path in paths.items():
        requirements = _requirements(projections, name)
        # Reuse both existing metadata readers, including duplicate CREATE
        # rejection and validation of unrelated INSERT table/column headers.
        physical[name] = schema.inventory(path)['tables']
        coverage[name] = source.validate_dump_projection(path, requirements)['required_column_coverage']
    records = {name: [] for name in projections}
    keys = {name: Counter() for name in projections}
    counts = {name: {'source_rows': 0, 'csv_rows': 0, 'excluded_rows': 0} for name in projections}
    nulls, empties, money_normalizations = Counter(), Counter(), Counter()
    review = Counter()
    literals = io.StringIO()
    literal_bytes = 0
    for origin, path in paths.items():
        by_table = {spec['table']: name for name, spec in projections.items() if spec['source'] == origin}
        with sif_snapshot.open_sql(path) as stream:
            for table, raw in source.stream_dump_rows(_mode_lines(stream), set(by_table)):
                name = by_table[table]
                spec = projections[name]
                counts[name]['source_rows'] += 1
                ordinal = counts[name]['source_rows']
                if ordinal > spec['max_rows']:
                    raise Stop('HISTORY_HANDOFF_SOURCE_ROW_LIMIT')
                wanted = _requirements({name: spec}, origin)[table]
                original = {field: raw[field] for field in wanted}
                decoded = {field: _cell(value) for field, value in original.items()}
                cells = [decoded[spec['aliases'].get(field, field)] for field in spec['columns']]
                for field in spec['money_columns']:
                    column = spec['aliases'].get(field, field)
                    numeric = physical[origin][table]['columns'][column]['data_type'] in \
                        source.INTEGER_TYPES | {'decimal', 'numeric', 'float', 'double', 'real'}
                    position = spec['columns'].index(field)
                    normalized, issue = _money_cell(cells[position], numeric)
                    if issue is not None:
                        review[issue] += 1
                    elif normalized != cells[position]:
                        money_normalizations[name + '.' + field] += 1
                        cells[position] = normalized
                include = True
                if name == 'relations':
                    token = decoded['SOURCE_TYPE']
                    allowed = spec['where_source_type_in']
                    if not token.isascii() or (token not in allowed and token.rstrip(' ').translate(ASCII_UPPER) in allowed):
                        raise Stop('HISTORY_HANDOFF_RELATION_FILTER_COLLATION_UNSUPPORTED')
                    include = token in allowed
                literal = _json({'source': origin, 'table': table, 'source_ordinal': ordinal,
                                 'included_in_owner_csv': include, 'source_sql_literals': original})
                literal_bytes += len(literal.encode('utf8'))
                if literal_bytes > MAX_LITERAL_BYTES:
                    raise Stop('HISTORY_HANDOFF_LITERAL_BYTE_LIMIT')
                literals.write(literal)
                for field, raw_value in original.items():
                    if raw_value == 'NULL':
                        nulls[name + '.' + field] += 1
                    elif decoded[field] == '':
                        empties[name + '.' + field] += 1
                if not include:
                    counts[name]['excluded_rows'] += 1
                    continue
                if name == 'inscriptions':
                    dni = cells[1]
                    if not dni.isascii():
                        review['DNI_NONASCII_SQL_ORDER_UNQUALIFIED'] += 1
                    if dni.strip(' ') != dni.strip(PHP_TRIM):
                        review['DNI_SQL_PHP_TRIM_DIFFERENCE'] += 1
                key_value = decoded[spec['key']]
                if spec['key'] == 'ID':
                    normalized_key = str(_number(key_value)[1])
                else:
                    normalized_key = key_value
                if normalized_key == '' or (spec['key'] == 'ID' and int(normalized_key) <= 0):
                    review['INVALID_OR_EMPTY_SOURCE_KEY_OWNER_REVIEW'] += 1
                keys[name][normalized_key] += 1
                item = {'cells': cells, 'ordinal': ordinal, 'sort_id': decoded.get('ID', '')}
                _sort_key(name, item)  # Reject unsupported order before output.
                records[name].append(item)
                counts[name]['csv_rows'] += 1
    guard()
    for name, values in keys.items():
        counts[name]['duplicate_key_groups'] = sum(value > 1 for value in values.values())
        counts[name]['duplicate_extra_rows'] = sum(value - 1 for value in values.values() if value > 1)
        if counts[name]['duplicate_key_groups']:
            review['DUPLICATE_SOURCE_KEYS_ALL_ROWS_PRESERVED'] += counts[name]['duplicate_key_groups']
    if not records['inscriptions']:
        review['EMPTY_INSCRIPTIONS_OWNER_REVIEW'] += 1
    payloads = {name + '.csv': _csv_text(projections[name]['columns'], sorted(items, key=lambda item: _sort_key(name, item)))
                for name, items in records.items()}
    payloads['source-literals.jsonl'] = literals.getvalue()
    # Preparing the source manifest is separate from validating identity or
    # approving history. The producer never invokes the owner preflight.
    transport_blocking = _transport_blocking_counts(review)
    transport_observations = {code: count for code, count in review.items() if code in DNI_TRANSPORT_OBSERVATIONS}
    manifest_ready = not transport_blocking
    csv_hashes = {name: hashlib.sha256(payloads[name + '.csv'].encode('utf8')).hexdigest() for name in projections}
    owner_manifest = {'contract': contract['owner_contract'],
                      'gestio_source_sha256': expected['legacy_gestio'],
                      'sif_source_sha256': expected['sif_dev'], 'sha256': csv_hashes}
    descriptor = {
        'owner_pr': 870, 'owner_ref': contract['owner_ref'], 'owner_reader': contract['owner_reader'],
        'owner_source_sha256': contract['owner_sources'],
        'reference_kind': 'REVIEWED_SOURCE_CONTRACT_NOT_CONSUMER_SELECTION',
        'owner_manifest_written': manifest_ready, 'command_enabled': False,
        'invocation_allowed': False,
        'ready_for_owner_source_preflight': manifest_ready,
        'owner_preflight_executed': False,
        'source_identity_review_required': True, 'material_review_required': True,
        'source_manifest_path': '{handoff_dir}/source-manifest.json' if manifest_ready else None,
        'command_template': ['php', '{reviewed_owner_checkout}/' + contract['owner_reader'],
                             *['--' + name + '={handoff_dir}/' + name + '.csv' for name in projections],
                             '--manifest={handoff_dir}/source-manifest.json'] if manifest_ready else None,
        'hmac_secret': 'Operator supplies UC011_HISTORY_HMAC_KEY separately; never generated, read or serialized here.',
        'owner_code_invoked': False, 'selected_126b_profile_changed': False,
        'ready_for_import': False, 'eligible_for_import': False, 'application_allowed': False,
    }
    payloads['owner-reader.json'] = _json(descriptor)
    report = {
        'format': FORMAT, 'status': 'PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED' if manifest_ready else 'REVIEW_NO_ACCEPTED_OWNER_MANIFEST',
        'source_sha256': expected, 'sif_source_kind': sif_kind,
        'source_freshness_or_server_identity_certified': False, 'simultaneous_snapshot_certified': False,
        'implementation_sha256': implementation, 'owner_ref': contract['owner_ref'],
        'schema_and_insert_column_coverage': coverage, 'row_counts': counts,
        'null_counts': dict(nulls), 'empty_string_counts': dict(empties), 'review_counts': dict(review),
        'transport_observation_counts': transport_observations,
        'transport_blocking_review_counts': transport_blocking,
        'exact_value_money_normalization_counts': dict(money_normalizations),
        'owner_manifest_written': manifest_ready, 'owner_preflight_executed': False,
        'ready_for_owner_source_preflight': manifest_ready,
        'source_quality_review_required': bool(review),
        'source_identity_review_required': True,
        'source_identity_validation_status': 'OWNER_PREFLIGHT_NOT_EXECUTED',
        'material_review_required': True,
        'source_manifest_path': 'source-manifest.json' if manifest_ready else None,
        'owner_source_contract_reviewed_not_selected': True,
        'csv_null_encoding': contract['csv_null_encoding'], 'sort_policy': contract['sort_policy'],
        'date_policy': contract['date_policy'], 'money_policy': contract['money_policy'],
        'relations_filter_policy': contract['relations_filter_policy'],
        'all_source_rows_accounted_for': all(row['source_rows'] == row['csv_rows'] + row['excluded_rows'] for row in counts.values()),
        'all_selected_multiplicities_preserved': True, 'unselected_relation_rows_preserved_in_lossless_jsonl': True,
        'database_connections_made': False, 'owner_code_invoked': False, 'selected_126b_profile_changed': False,
        'existing_four_csv_or_descriptor_modified': False, 'hmac_secret_accessed_or_generated': False,
        'fiscal_payload_generated': False, 'payer_inferred': False, 'payment_proven': False,
        'ready_for_import': False, 'eligible_for_import': False, 'application_allowed': False,
        'historical_reconciliation_complete': False,
    }
    output = private_io.directory(output)
    output_identity = _identity(output, directory=True)
    directory_fd = os.open(output, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)

    def output_guard():
        info = os.fstat(directory_fd)
        if (info.st_dev, info.st_ino) != output_identity or _identity(output, directory=True) != output_identity:
            raise Stop('HISTORY_HANDOFF_OUTPUT_DIRECTORY_CHANGED')

    def write(name, text):
        output_guard()
        data = text.encode('utf8')
        fd = os.open(name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=directory_fd)
        with os.fdopen(fd, 'wb') as handle:
            handle.write(data)
        output_guard()
        return hashlib.sha256(data).hexdigest()

    owned_manifest = False
    try:
        files = {name: write(name, text) for name, text in payloads.items()}
        guard()
        if manifest_ready:
            # Publish the owner entry point atomically only after every CSV
            # and source guard succeeds. A partial write is never readable
            # under the owner's accepted manifest filename.
            digest = write('.source-manifest.pending', _json(owner_manifest))
            guard()
            output_guard()
            os.link('.source-manifest.pending', 'source-manifest.json',
                    src_dir_fd=directory_fd, dst_dir_fd=directory_fd, follow_symlinks=False)
            owned_manifest = True
            os.unlink('.source-manifest.pending', dir_fd=directory_fd)
            files['source-manifest.json'] = digest
            guard()
        report['files_sha256'] = files
        report['files_bytes'] = {name: len(text.encode('utf8')) for name, text in payloads.items()}
        if manifest_ready:
            report['files_bytes']['source-manifest.json'] = len(_json(owner_manifest).encode('utf8'))
        report_sha = write('handoff-report.json', _json(report))
        guard()
        output_guard()
        published = {**files, 'handoff-report.json': report_sha}
        if {path.name for path in output.iterdir()} != set(published) or any(
                (output / name).is_symlink() or source.sha256(output / name) != digest
                for name, digest in published.items()):
            raise Stop('HISTORY_HANDOFF_OUTPUT_CHANGED')
        return report
    except BaseException:
        # Invalidate only the complete marker created by this call, and only
        # while the output directory and its bytes are still ours. Partial
        # private artifacts remain available for review, never adoption.
        if owned_manifest:
            try:
                output_guard()
                marker = output / 'source-manifest.json'
                if not marker.is_symlink() and source.sha256(marker) == digest:
                    os.unlink('source-manifest.json', dir_fd=directory_fd)
            except (OSError, Stop):
                pass
        raise
    finally:
        os.close(directory_fd)


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--gestio-dump', type=Path, required=True)
    parser.add_argument('--sif-snapshot', type=Path, required=True)
    parser.add_argument('--expected-gestio-sha256', required=True)
    parser.add_argument('--expected-sif-sha256', required=True)
    parser.add_argument('--current-sif-sha256')
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args(argv)
    try:
        report = prepare(args.gestio_dump, args.sif_snapshot, args.out_private,
                         expected_gestio_sha256=args.expected_gestio_sha256,
                         expected_sif_sha256=args.expected_sif_sha256,
                         current_sif_sha256=args.current_sif_sha256)
        print(json.dumps({key: report[key] for key in ('status', 'row_counts', 'review_counts',
                         'transport_observation_counts', 'transport_blocking_review_counts',
                         'ready_for_owner_source_preflight', 'source_quality_review_required',
                         'source_identity_review_required', 'material_review_required',
                         'owner_manifest_written', 'ready_for_import')}))
        return 0 if report['ready_for_owner_source_preflight'] else 2
    except Exception:
        # No private path, ID, DNI, amounts, SQL or untrusted exception details.
        print('UC011_STUDENT_HISTORY_HANDOFF_BLOCKED_REVIEW_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
