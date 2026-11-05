#!/usr/bin/env python3
"""Prepare technical CSV for the existing UC011 owner's R-review builder.

Consumes verified private preparation artifacts, not databases or dumps. The
owner remains the only candidate classifier. This module never imports owner
Python/PHP, infers a fiscal original/mode/reason, or authorizes an import.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import re
import stat

import prepare_uc011_material_handoff as material
import private_io

HERE = Path(__file__).resolve().parent
FORMAT = 'PRISMA_UC011_RECTIFICATION_HANDOFF_V1'
OWNER_BUILDER = 'scripts/migration/build_uc011_r_review_bundle.py'
OWNER_PREVIEW = 'sif/scripts/preview-uc011-rectification-candidates.php'
EXPORTER = 'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py'
LEGACY_FIELDS = ('id', 'tipus', 'entitat', 'factura_relacionada', 'num')
TECHNICAL_FIELDS = {
    'legacy': ('id', 'num', 'tipus', 'any', 'ordre'),
    'sif': ('UUID_FACTURA', 'IDEMPOTENCY_KEY', 'NUM_VISIBLE', 'TIPUS_SERIE',
            'ANY_FACT', 'NUM_SEQ', 'ESTAT_FACTURA', 'ESTAT_AEAT', 'SOURCE_CHANNEL'),
    'claims': ('SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA', 'IDEMPOTENCY_KEY'),
    'relations': ('SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'UUID_FACTURA'),
}
SIF_FIELDS = ('SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'UUID_FACTURA',
              'NUM_VISIBLE', 'TIPUS_SERIE', 'ESTAT_FACTURA', 'ESTAT_AEAT', 'SOURCE_CHANNEL')
MAX_ROWS = 120_000
MAX_CSV_BYTES = 100 * 1024 * 1024
MAX_PREVIEW_BYTES = 64 * 1024 * 1024
HEX = re.compile(r'[a-f0-9]{64}\Z')


class Stop(RuntimeError):
    pass


def _sha(path):
    return material.source.sha256(path)


def _without_symlink_components(raw):
    raw = Path(raw).absolute()
    if any(path.is_symlink() for path in (raw, *raw.parents)):
        raise Stop('R_HANDOFF_DIRECTORY_SYMLINK_REFUSED')
    return raw


def _directory_identity(path):
    _without_symlink_components(path)
    info = path.lstat()
    if not stat.S_ISDIR(info.st_mode):
        raise Stop('R_HANDOFF_PRIVATE_DIRECTORY_REQUIRED')
    return info.st_dev, info.st_ino


def _private_directory(raw):
    raw = _without_symlink_components(raw)
    root = private_io.outside(raw)
    if not root.is_dir() or any(path.is_symlink() for path in root.rglob('*')):
        raise Stop('R_HANDOFF_PRIVATE_DIRECTORY_REQUIRED')
    return root


def _read(root, name, observed, *, expected=None, size=None):
    relative = Path(name)
    path = root / relative
    if relative.is_absolute() or '..' in relative.parts or path.is_symlink() or \
            root not in path.resolve().parents or not path.is_file():
        raise Stop('R_HANDOFF_UNSAFE_INPUT_ARTIFACT')
    raw = path.read_bytes()
    digest = hashlib.sha256(raw).hexdigest()
    if expected is not None and (not isinstance(expected, str) or HEX.fullmatch(expected) is None or digest != expected):
        raise Stop('R_HANDOFF_INPUT_SHA_DIFFERS')
    if size is not None and (type(size) is not int or size != len(raw)):
        raise Stop('R_HANDOFF_INPUT_SIZE_DIFFERS')
    observed[path] = digest
    return raw


def _count(value):
    if type(value) is not int or value < 0:
        raise Stop('R_HANDOFF_INVALID_COUNT')
    return value


def _cell(value):
    if value is None:
        return ''
    if type(value) not in (str, int):
        raise Stop('R_HANDOFF_NONSCALAR_SOURCE_FIELD')
    return str(value)


def _csv_rows(raw, fields):
    if len(raw) > MAX_CSV_BYTES:
        raise Stop('R_HANDOFF_CSV_TOO_LARGE')
    reader = csv.DictReader(io.StringIO(raw.decode('utf-8-sig'), newline=''), strict=True)
    if reader.fieldnames != list(fields):
        raise Stop('R_HANDOFF_TECHNICAL_CSV_HEADER_DIFFERS')
    result = []
    for row in reader:
        if len(result) >= MAX_ROWS or None in row or any(value is None for value in row.values()):
            raise Stop('R_HANDOFF_TECHNICAL_CSV_ROW_INVALID')
        result.append(row)
    return result


def _csv_text(fields, rows):
    stream = io.StringIO(newline='')
    writer = csv.DictWriter(stream, fieldnames=fields)
    writer.writeheader()
    writer.writerows(rows)
    return stream.getvalue()


def _implementation():
    paths = (Path(__file__), HERE / 'prepare_uc011_material_handoff.py',
             HERE / 'private_io.py', material.SNAPSHOTS, private_io.REPO / EXPORTER)
    return {str(path.relative_to(private_io.REPO)) if private_io.REPO in path.parents else path.name: _sha(path)
            for path in paths}


def prepare(material_dir, technical_dir, owner_checkout, owner_ref, out_private):
    roots = {'material': _private_directory(material_dir), 'technical': _private_directory(technical_dir)}
    root_identity = {role: _directory_identity(root) for role, root in roots.items()}
    output_raw = _without_symlink_components(out_private)
    output = private_io.outside(output_raw)
    owner_root = _without_symlink_components(owner_checkout).resolve()
    if output.exists() or any(root == output or root in output.parents for root in (*roots.values(), owner_root)):
        raise Stop('R_HANDOFF_NEW_OUTPUT_OUTSIDE_INPUTS_REQUIRED')
    owner = material.owner_contract(owner_checkout, owner_ref)
    if owner_ref != material.REVIEWED_PDO_R_OWNER_REF or \
            owner['adapter']['owner_contract_status'] != 'REVIEWED_SOURCE_PROFILE_MATCH' or \
            not {OWNER_BUILDER, OWNER_PREVIEW}.issubset(owner['reviewed_owner_files']):
        raise Stop('R_HANDOFF_REVIEWED_OWNER_BUILDER_REQUIRED')
    implementation = _implementation()
    observed = {}
    manifest_raw = _read(roots['material'], 'manifest.json', observed)
    manifest = json.loads(manifest_raw)
    handoff_raw = _read(roots['technical'], 'handoff.json', observed)
    handoff = json.loads(handoff_raw)
    pins = json.loads(material.SNAPSHOTS.read_text())['sources']
    accepted_sif = {record['sha256'] for record in [pins['sif_dev'], *pins['sif_dev'].get('accepted_alternatives', [])]}
    if manifest.get('format') != material.FORMAT or manifest.get('source_sha256') != pins['legacy_gestio']['sha256'] or \
            manifest.get('owner_adapter') != owner['adapter'] or \
            manifest.get('reviewed_owner_files') != owner['reviewed_owner_files'] or \
            manifest.get('implementation_sha256') != material.implementation_hashes():
        raise Stop('R_HANDOFF_MATERIAL_PROVENANCE_DIFFERS')
    for field in ('ready_for_import', 'eligible_for_import', 'fully_reconciled', 'fiscal_payload_generated', 'database_connections_made'):
        if manifest.get(field) is not False:
            raise Stop('R_HANDOFF_MATERIAL_APPROVAL_NOT_SOURCE_INPUT')
    if manifest.get('source_column_contract') != {'factures': list(material.INVOICE_COLUMNS), 'facts_rels': list(material.LINK_COLUMNS)}:
        raise Stop('R_HANDOFF_MATERIAL_COLUMN_CONTRACT_DIFFERS')
    if handoff.get('format') != 'PRISMA_UC011_CSV_HANDOFF_V1' or handoff.get('ready_for_import') is not False or \
            handoff.get('fiscal_writes_allowed') is not False or \
            handoff.get('source_sha256', {}).get('legacy_gestio') != manifest['source_sha256'] or \
            handoff.get('source_sha256', {}).get('sif_dev') not in accepted_sif or \
            set(handoff.get('source_sha256', {})) != {'legacy_gestio', 'sif_dev'} or \
            handoff.get('implementation_sha256') != {EXPORTER: _sha(private_io.REPO / EXPORTER)}:
        raise Stop('R_HANDOFF_TECHNICAL_PROVENANCE_DIFFERS')
    if set(handoff.get('files_sha256', {})) != set(TECHNICAL_FIELDS) or \
            set(handoff.get('row_counts', {})) != set(TECHNICAL_FIELDS):
        raise Stop('R_HANDOFF_TECHNICAL_FILE_SET_INCOMPLETE')
    technical = {}
    for key, fields in TECHNICAL_FIELDS.items():
        if not isinstance(handoff['files_sha256'][key], str) or HEX.fullmatch(handoff['files_sha256'][key]) is None:
            raise Stop('R_HANDOFF_TECHNICAL_FILE_DIGEST_REQUIRED')
        raw = _read(roots['technical'], key + '.csv', observed, expected=handoff['files_sha256'][key])
        technical[key] = _csv_rows(raw, fields)
        if len(technical[key]) != _count(handoff['row_counts'][key]):
            raise Stop('R_HANDOFF_TECHNICAL_ROW_COUNT_DIFFERS')
    entries = manifest.get('files')
    if not isinstance(entries, list):
        raise Stop('R_HANDOFF_MATERIAL_FILE_SET_INVALID')
    source_rows = []
    names = set()
    batch_count = 0
    unmatched_count = 0
    for entry in entries:
        if not isinstance(entry, dict):
            raise Stop('R_HANDOFF_MATERIAL_FILE_ENTRY_INVALID')
        name = entry.get('file')
        if not isinstance(name, str) or name in names:
            raise Stop('R_HANDOFF_DUPLICATE_MATERIAL_FILE')
        if not isinstance(entry.get('sha256'), str) or HEX.fullmatch(entry['sha256']) is None or \
                type(entry.get('bytes')) is not int or entry['bytes'] < 0:
            raise Stop('R_HANDOFF_MATERIAL_FILE_DIGEST_REQUIRED')
        names.add(name)
        raw = _read(roots['material'], name, observed, expected=entry.get('sha256'), size=entry.get('bytes'))
        if name == 'evidence-required.json':
            if entry.get('kind') != 'ADAPTER_EVIDENCE_CONTRACT' or _count(entry.get('records')) != 1 or \
                    hashlib.sha256(raw).hexdigest() != manifest.get('evidence_contract_sha256') or \
                    json.loads(raw) != material.evidence_contract(owner):
                raise Stop('R_HANDOFF_EVIDENCE_CONTRACT_DIFFERS')
            continue
        records = [json.loads(line) for line in raw.decode('utf8').splitlines() if line.strip()]
        if len(records) != _count(entry.get('records')):
            raise Stop('R_HANDOFF_MATERIAL_RECORD_COUNT_DIFFERS')
        if name == 'unmatched-original-relations.jsonl':
            if entry.get('kind') != 'ORIGINAL_UNMATCHED_RELATIONS':
                raise Stop('R_HANDOFF_UNMATCHED_RELATION_KIND_DIFFERS')
            unmatched_count = len(records)
            continue
        if re.fullmatch(r'items/batch-[0-9]{5}\.jsonl', name) is None or entry.get('kind') != 'ORIGINAL_ADAPTER_ARGUMENTS':
            raise Stop('R_HANDOFF_UNEXPECTED_MATERIAL_FILE')
        batch_count += 1
        for item in records:
            if not isinstance(item, dict) or not isinstance(item.get('source'), dict) or \
                    not isinstance(item['source'].get('invoice'), dict):
                raise Stop('R_HANDOFF_MATERIAL_ITEM_SHAPE_DIFFERS')
            invoice = item['source']['invoice']
            if item.get('format') != material.FORMAT or set(invoice) != set(material.INVOICE_COLUMNS) or \
                    item.get('source', {}).get('legacy_id') != invoice.get('id') or item.get('evidence') != {} or \
                    any(item.get(field) is not False for field in ('ready_for_import', 'eligible_for_import', 'fully_reconciled', 'fiscal_payload_generated')):
                raise Stop('R_HANDOFF_MATERIAL_ITEM_IS_NOT_UNAPPROVED_SOURCE')
            source_rows.append(invoice)
            if len(source_rows) > MAX_ROWS:
                raise Stop('R_HANDOFF_TOO_MANY_SOURCE_ROWS')
    if not {'evidence-required.json', 'unmatched-original-relations.jsonl'}.issubset(names) or \
            len(source_rows) != _count(manifest.get('source_invoice_rows')) or \
            len(source_rows) != _count(manifest.get('material_items')) or batch_count != _count(manifest.get('item_batches')) or \
            unmatched_count != _count(manifest.get('unmatched_original_relation_rows')):
        raise Stop('R_HANDOFF_MATERIAL_INVENTORY_INCOMPLETE')
    legacy_keys = TECHNICAL_FIELDS['legacy']
    expected = Counter(tuple(_cell(row[key]) for key in legacy_keys) for row in source_rows)
    actual = Counter(tuple(row[key] for key in legacy_keys) for row in technical['legacy'])
    if expected != actual:
        raise Stop('R_HANDOFF_LEGACY_CSV_AND_MATERIAL_IDENTITIES_DIFFER')
    legacy = [{key: _cell(row[key]) for key in LEGACY_FIELDS} for row in source_rows
              if _cell(row['tipus']).strip().upper() in ('A', 'R')]
    if not legacy:
        raise Stop('R_HANDOFF_EMPTY_A_R_SOURCE_REQUIRES_OWNER_REVIEW')
    by_uuid = defaultdict(list)
    for row in technical['sif']:
        if row['UUID_FACTURA'] != '':
            by_uuid[row['UUID_FACTURA']].append(row)
    joined = []
    historical_relations = 0
    orphan_relations = 0
    for relation in technical['relations']:
        if relation['SOURCE_TYPE'].strip().upper() != 'HISTORIC_WEB_FACTURES':
            continue
        historical_relations += 1
        parents = by_uuid.get(relation['UUID_FACTURA'], []) if relation['UUID_FACTURA'] != '' else []
        if not parents:
            orphan_relations += 1
        for invoice in parents or [None]:
            if len(joined) >= MAX_ROWS:
                raise Stop('R_HANDOFF_JOIN_EXCEEDS_OWNER_ROW_LIMIT')
            joined.append({key: relation[key] if key in relation else ('' if invoice is None else invoice[key])
                           for key in SIF_FIELDS})
    material_files = names | {'manifest.json'}
    technical_files = {key + '.csv' for key in TECHNICAL_FIELDS} | {'handoff.json'}

    def guard():
        for role, wanted in (('material', material_files), ('technical', technical_files)):
            if _directory_identity(roots[role]) != root_identity[role]:
                raise Stop('R_HANDOFF_INPUT_DIRECTORY_CHANGED')
            paths = list(roots[role].rglob('*'))
            if any(path.is_symlink() for path in paths) or \
                    {str(path.relative_to(roots[role])) for path in paths if path.is_file()} != wanted:
                raise Stop('R_HANDOFF_INPUT_INVENTORY_CHANGED')
        if any(path.is_symlink() or _sha(path) != digest for path, digest in observed.items()) or \
                _implementation() != implementation or material.owner_contract(owner_checkout, owner_ref) != owner:
            raise Stop('R_HANDOFF_INPUT_OR_IMPLEMENTATION_CHANGED')

    descriptor = {
        'owner_pr': 870, 'owner_ref': owner_ref,
        'owner_builder': OWNER_BUILDER, 'owner_builder_sha256': owner['reviewed_owner_files'][OWNER_BUILDER],
        'argv_template': ['python3', '{owner_checkout}/' + OWNER_BUILDER,
                          '--legacy-csv', '{handoff_dir}/legacy-r-candidates.csv',
                          '--sif-origins-csv', '{handoff_dir}/sif-r-origins.csv',
                          '--out-private', '{new_private_r_bundle_json}', '--confirm-private-output'],
        'candidate_preview_argv_template': ['php', '{owner_checkout}/' + OWNER_PREVIEW,
                                            '{private_r_bundle_json}', '--after-id=0', '--limit=500'],
        'preview_stdout_contains_source_ids_keep_private': True,
        'empty_sif_requires_explicit_owner_review': not joined,
        'empty_sif_review_flag_not_added_automatically': True,
        'owner_code_invoked_by_preparer': False, 'ready_for_import': False,
    }
    payloads = {'legacy-r-candidates.csv': _csv_text(LEGACY_FIELDS, legacy),
                'sif-r-origins.csv': _csv_text(SIF_FIELDS, joined),
                'owner-builder.json': json.dumps(descriptor, ensure_ascii=False, indent=2) + '\n'}
    if any(len(payloads[name].encode('utf8')) > MAX_CSV_BYTES for name in ('legacy-r-candidates.csv', 'sif-r-origins.csv')):
        raise Stop('R_HANDOFF_CSV_EXCEEDS_OWNER_BYTE_LIMIT')
    owner_bundle_bytes = len((json.dumps({'invoices': legacy, 'sif_origins': joined}, ensure_ascii=False,
                                        separators=(',', ':')) + '\n').encode('utf8'))
    if owner_bundle_bytes > MAX_PREVIEW_BYTES:
        raise Stop('R_HANDOFF_JSON_EXCEEDS_OWNER_PREVIEW_BYTE_LIMIT')
    guard()
    output = private_io.directory(output)
    output_identity = _directory_identity(output)
    directory_fd = os.open(output, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)

    def output_guard():
        info = os.fstat(directory_fd)
        if (info.st_dev, info.st_ino) != output_identity or _directory_identity(output) != output_identity:
            raise Stop('R_HANDOFF_OUTPUT_DIRECTORY_CHANGED')

    def write_output(name, text):
        guard()
        output_guard()
        data = text.encode('utf8')
        fd = os.open(name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=directory_fd)
        with os.fdopen(fd, 'wb') as stream:
            stream.write(data)
        output_guard()
        return hashlib.sha256(data).hexdigest()

    files = {}
    try:
        for name, text in payloads.items():
            files[name] = write_output(name, text)
    except BaseException:
        os.close(directory_fd)
        raise
    report = {
        'format': FORMAT, 'owner_ref': owner_ref, 'owner_pr': 870,
        'source_sha256': handoff['source_sha256'], 'implementation_sha256': implementation,
        'material_manifest_sha256': hashlib.sha256(manifest_raw).hexdigest(),
        'technical_handoff_sha256': hashlib.sha256(handoff_raw).hexdigest(),
        'owner_source_sha256': owner['reviewed_owner_files'], 'files_sha256': files,
        'row_counts': {'source_material_invoices': len(source_rows), 'invoices': len(legacy),
                       'rectifications': sum(row['tipus'].strip().upper() == 'R' for row in legacy),
                       'sif_origins': len(joined), 'historical_origin_relations': historical_relations,
                       'orphan_origin_uuid_rows': orphan_relations},
        'duplicate_source_invoice_id_rows': sum(count - 1 for count in Counter(_cell(row['id']) for row in source_rows).values() if count > 1),
        'duplicate_sif_invoice_uuid_rows': sum(len(rows) - 1 for rows in by_uuid.values() if len(rows) > 1),
        'non_ar_source_rows_excluded_by_owner_query': len(source_rows) - len(legacy),
        'empty_sif_requires_explicit_owner_review': not joined,
        'estimated_owner_bundle_json_bytes': owner_bundle_bytes,
        'join_policy': 'EXACT_EXPORTED_UUID_BYTES_NOT_MYSQL_COLLATION_EQUIVALENCE',
        'duplicate_and_orphan_join_rows_preserved': True,
        'csv_null_encoding': 'EMPTY_STRING_AS_IN_EXISTING_TECHNICAL_HANDOFF_ORIGINAL_MATERIAL_RETAINED',
        'payload_contains_only_owner_technical_projection': True,
        'owner_builder_descriptor': descriptor,
        'owner_code_invoked_by_preparer': False, 'database_connections_made': False,
        'fiscal_payload_generated': False, 'ready_for_import': False,
        'original_link_verified': False, 'mode_inferred': False, 'reason_inferred': False,
        'historical_reconciliation_complete': False, 'application_allowed': False,
    }
    try:
        guard()
        report_digest = write_output('handoff-report.json', json.dumps(report, ensure_ascii=False, indent=2) + '\n')
        guard()
        output_guard()
        published = {**files, 'handoff-report.json': report_digest}
        if {path.name for path in output.iterdir()} != set(published) or \
                any((output / name).is_symlink() or _sha(output / name) != digest for name, digest in published.items()):
            raise Stop('R_HANDOFF_OUTPUT_CHANGED')
    finally:
        os.close(directory_fd)
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--material-dir', type=Path, required=True)
    parser.add_argument('--technical-dir', type=Path, required=True)
    parser.add_argument('--owner-checkout', type=Path, required=True)
    parser.add_argument('--owner-ref', required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    args = parser.parse_args()
    try:
        report = prepare(args.material_dir, args.technical_dir, args.owner_checkout, args.owner_ref, args.out_private)
        print(json.dumps({'prepared': True, 'row_counts': report['row_counts'],
                          'owner_code_invoked_by_preparer': False, 'ready_for_import': False}))
        return 0
    except Exception:
        print('UC011_RECTIFICATION_HANDOFF_BLOCKED_REVIEW_PRIVATE_INPUTS')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
