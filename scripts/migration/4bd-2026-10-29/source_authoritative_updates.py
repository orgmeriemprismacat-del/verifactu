#!/usr/bin/env python3
"""Reviewed, reconstructable nonfiscal source-refresh contract; no DB writer.

Execution belongs to nonfiscal_batch_runner. Private source rows and before
images never belong in Git, stdout or the aggregate execution journal.
"""
from __future__ import annotations

import hashlib
import json
import os
from pathlib import Path
import re
import stat

import private_io

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
PINS = HERE / 'source_snapshots_2026_10_29.json'
FORMAT = 'PRISMA_NONFISCAL_SOURCE_UPDATES_V1'
AUTHORITY = 'ORIGINALS_NONFISCAL_FIELDS'
DECISION = '00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md'
INPUT_KEYS = frozenset({'legacy_gestio', 'web_dev', 'gestio_dev', 'intranet_original', 'intra_dev'})
ALLOWED_TABLES = frozenset(
    'web_dev.' + table for table in (
        'inscripcions', 'cursos', 'curs', 'aula', 'mailing', 'packs', 'honoraris',
        'inscripcions_reptes', 'perfils', 'info_pack', 'rel_cuho', 'pagina',
        'informacio', 'personal', 'recent_titulat')) | frozenset(
    'gestio_dev.' + table for table in ('mailing_centres', 'cobraments', 'informe_tutor'))
HEX = re.compile(r'[0-9a-f]{64}\Z')
TOP_KEYS = frozenset({'format', 'decision_id', 'source_authority', 'batch_manifest_sha256',
                      'source_paths', 'source_snapshots', 'implementation_sha256', 'rows'})
ROW_KEYS = frozenset({'schema', 'table', 'columns', 'pk', 'before_values', 'after_values',
                      'update_columns'})


class Stop(RuntimeError):
    pass


def protected_column(column, pk=()):
    from prepare_private_divergence_dossier import _secret_column
    if not isinstance(column,str):raise Stop('SOURCE_UPDATE_COLUMN_NAME_INVALID')
    upper = column.upper()
    return (column in pk or 'IDPAG' in upper or _secret_column(column) or
            upper in {'VALOR', 'ROLS', 'PERMISSION', 'PERMISSIONS'} or
            upper.startswith(('ROLS_', 'PERMISSION_')))


def implementation():
    names = ('nonfiscal_batch_runner.py', 'source_authoritative_updates.py',
             'prepare_private_authoritative_updates.py', 'snapshot_conflict_resolution.py',
             'prepare_private_divergence_dossier.py', 'generate_private_commercial_delta.py',
             'generate_private_intra_delta.py', 'private_io.py',
             'reconcile_current_copy_targets.py', 'source_snapshots_2026_10_29.json',
             'verified_pk_map.json')
    files = {name: HERE / name for name in names}
    files[DECISION] = ROOT / DECISION
    return {name: hashlib.sha256(path.read_bytes()).hexdigest()
            for name, path in sorted(files.items())}


def validate_document(document, bundle):
    """Fail closed on scope, scalar, source, code and immutable bundle drift."""
    import nonfiscal_batch_runner as runner
    if not isinstance(document, dict) or set(document) != TOP_KEYS:
        raise Stop('SOURCE_UPDATE_DOCUMENT_LAYOUT_INVALID')
    if document['format'] != FORMAT or document['decision_id'] != 'C37' or \
            document['source_authority'] != AUTHORITY:
        raise Stop('SOURCE_UPDATE_AUTHORITY_INVALID')
    manifest_path = private_io.outside(bundle) / 'manifest.json'
    if manifest_path.is_symlink() or document['batch_manifest_sha256'] != hashlib.sha256(manifest_path.read_bytes()).hexdigest():
        raise Stop('SOURCE_UPDATE_BATCH_MANIFEST_DIFFERS')
    pinned = json.loads(PINS.read_text())['sources']
    expected_sources = {key: pinned[key]['sha256'] for key in sorted(INPUT_KEYS)}
    if document['source_snapshots'] != expected_sources:
        raise Stop('SOURCE_UPDATE_SNAPSHOTS_DIFFER')
    paths = document['source_paths']
    if not isinstance(paths, dict) or set(paths) != INPUT_KEYS or any(
            not isinstance(value, str) or not Path(value).is_absolute() for value in paths.values()):
        raise Stop('SOURCE_UPDATE_SOURCE_PATHS_INVALID')
    for value in paths.values():
        private_io.outside(Path(value))
    if document['implementation_sha256'] != implementation():
        raise Stop('SOURCE_UPDATE_IMPLEMENTATION_DIFFERS')
    rows = document['rows']
    if not isinstance(rows, list) or not rows or len(rows) > 100000:
        raise Stop('SOURCE_UPDATE_ROWS_INVALID')
    approved = runner.key_map(HERE)
    seen = set()
    for record in rows:
        if not isinstance(record, dict) or set(record) != ROW_KEYS:
            raise Stop('SOURCE_UPDATE_RECORD_LAYOUT_INVALID')
        schema, table = record['schema'], record['table']
        if not isinstance(schema, str) or not isinstance(table, str) or schema + '.' + table not in ALLOWED_TABLES:
            raise Stop('SOURCE_UPDATE_TARGET_OUT_OF_SCOPE')
        cols, pk, changed = record['columns'], record['pk'], record['update_columns']
        before, after = record['before_values'], record['after_values']
        if any(not isinstance(value, list) for value in (cols, pk, changed, before, after)) or \
                not cols or not pk or not changed or any(not isinstance(c, str) or not runner.IDENT.fullmatch(c) for c in cols + pk + changed) or \
                len(cols) != len(set(cols)) or pk != approved.get(schema, {}).get(table) or \
                not set(pk).issubset(cols) or len(changed) != len(set(changed)) or \
                not set(changed).issubset(cols) or len(before) != len(cols) or len(after) != len(cols):
            raise Stop('SOURCE_UPDATE_RECORD_COLUMNS_INVALID')
        if any(protected_column(column, pk) for column in changed):
            raise Stop('SOURCE_UPDATE_PROTECTED_COLUMN')
        for value in before + after:
            if not isinstance(value, str):
                raise Stop('SOURCE_UPDATE_SCALAR_NOT_SQL_LITERAL')
            runner.decode_sql(value)
        differences = [column for column, old, new in zip(cols, before, after) if old != new]
        if differences != changed:
            raise Stop('SOURCE_UPDATE_CHANGED_COLUMNS_DIFFER')
        key = tuple(before[cols.index(column)] for column in pk)
        if any(value == 'NULL' for value in key) or any(
                before[cols.index(column)] != after[cols.index(column)] for column in pk):
            raise Stop('SOURCE_UPDATE_PRIMARY_KEY_CHANGED')
        if (schema, table, key) in seen:
            raise Stop('SOURCE_UPDATE_DUPLICATE_PRIMARY_KEY')
        seen.add((schema, table, key))


class Plan:
    def __init__(self, document, reviewed_sha256, path=None):
        self.document = document
        self.path = path
        self.binding = {'plan_sha256': reviewed_sha256,
                        'batch_manifest_sha256': document['batch_manifest_sha256'],
                        'source_authority': document['source_authority'],
                        'decision_id': document['decision_id'],
                        'source_snapshots': document['source_snapshots'],
                        'implementation_sha256': document['implementation_sha256']}

    def assert_unchanged(self):
        if self.path is not None and hashlib.sha256(_private_raw(self.path)).hexdigest()!=self.binding['plan_sha256']:
            raise Stop('SOURCE_UPDATE_PLAN_CHANGED_DURING_EXECUTION')

    def grouped_records(self):
        groups = {}
        for record in self.document['rows']:
            groups.setdefault(record['schema'] + '.' + record['table'], []).append(record)
        return dict(sorted(groups.items()))


def _private_raw(path):
    raw_path=Path(path).absolute()
    if any(candidate.is_symlink() for candidate in (raw_path,*raw_path.parents)):
        raise Stop('SOURCE_UPDATE_PLAN_SYMLINK_REFUSED')
    private_io.outside(raw_path)
    descriptor=os.open(raw_path,os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(descriptor,'rb') as source:
        details=os.fstat(source.fileno())
        if not stat.S_ISREG(details.st_mode) or stat.S_IMODE(details.st_mode)!=0o600:
            raise Stop('SOURCE_UPDATE_PLAN_PRIVATE_MODE_REQUIRED')
        return source.read()


def _unique_object(pairs):
    result={}
    for key,value in pairs:
        if key in result:raise Stop('SOURCE_UPDATE_DUPLICATE_JSON_KEY')
        result[key]=value
    return result


def load(path, expected_sha256, bundle):
    if not isinstance(expected_sha256, str) or not HEX.fullmatch(expected_sha256):
        raise Stop('SOURCE_UPDATE_EXTERNAL_SHA_REQUIRED')
    path = Path(path).absolute()
    raw = _private_raw(path)
    if hashlib.sha256(raw).hexdigest() != expected_sha256:
        raise Stop('SOURCE_UPDATE_PLAN_SHA_DIFFERS')
    document = json.loads(raw,object_pairs_hook=_unique_object)
    validate_document(document, bundle)
    # The plan is evidence to inspect, never a way to invent source values.
    from prepare_private_authoritative_updates import reconstruct
    inputs = {key: Path(value) for key, value in document['source_paths'].items()}
    scope = sorted({row['schema'] + '.' + row['table'] for row in document['rows']})
    if reconstruct(bundle, inputs, only_tables=scope) != document:
        raise Stop('SOURCE_UPDATE_RECONSTRUCTION_DIFFERS')
    if _private_raw(path) != raw:
        raise Stop('SOURCE_UPDATE_PLAN_CHANGED_DURING_RECONSTRUCTION')
    return Plan(document, expected_sha256, path)
