#!/usr/bin/env python3
"""Export a current private INTRA SQL dump to the canonical RBAC review input.

Read-only, offline and credential-free. This adapter projects technical IDs,
the exact role catalog names needed by NotificationAudienceResolver, legacy role
fields and existing normalized grants. It never generates grant SQL,
infers a permission meaning, or replaces the canonical RBAC authorizer.
"""
from __future__ import annotations

import argparse
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import re
import sys

import generate_private_commercial_delta as dump
from nonfiscal_batch_runner import decode_sql
import private_io
import verify_uc011_handoff_schema as schema_reader

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import prepare_intra_rbac_backfill as rbac

TABLES = {
    'rols': ('ID', 'ROL'),
    'usuaris': ('ID', 'ROLS'),
    'apartats': ('ID', 'ROLS_VISUALITZAR', 'ROLS_EDITAR', 'ROLS_ENVIAR_MSG'),
    'funcionalitats': ('ID', 'ROLS'),
    'intra_user_role': ('USUARI_ID', 'ROL_ID'),
    'intra_apartat_permission': ('ROL_ID', 'APARTAT_ID', 'PERMISSION'),
    'intra_role_permission': ('ROL_ID', 'FUNCIONALITAT_ID', 'PERMISSION'),
}
PRIMARY = {
    name: ('ID',) if name in rbac.SOURCE_NAMES else columns
    for name, columns in TABLES.items()
}
TEXT_FIELDS = frozenset({'ROL', 'ROLS', 'ROLS_VISUALITZAR', 'ROLS_EDITAR',
                         'ROLS_ENVIAR_MSG', 'PERMISSION'})
HEADER = re.compile(
    r'^\s*--\s*(?:Database|Base de datos|Base de dades|Base de donn[ée]es):\s*`([^`]+)`\s*$',
    re.I,
)
USE = re.compile(r'^\s*USE\s+`([^`]+)`\s*;\s*$', re.I)
DIGEST = re.compile(r'^[a-f0-9]{64}$')


class Stop(RuntimeError):
    pass


def source_schema(path: Path, expected: str) -> None:
    if expected != 'intra_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+', expected):
        raise Stop('UNAPPROVED_PHYSICAL_SOURCE_SCHEMA')
    declarations = set()
    with path.open(encoding='utf8', errors='strict') as stream:
        for line in stream:
            found = HEADER.fullmatch(line.rstrip('\r\n')) or USE.fullmatch(line.rstrip('\r\n'))
            if found:
                declarations.add(found[1])
    if declarations != {expected}:
        raise Stop('SOURCE_SCHEMA_DECLARATION_MISSING_OR_DIFFERENT')


def verify_physical_shape(path: Path) -> None:
    fields, keys = schema_reader.inspect_ddl(path)
    types = dump.dump_column_types(path)
    for table, required in TABLES.items():
        if table not in fields or not set(required).issubset(fields[table]):
            raise Stop('REQUIRED_RBAC_TABLE_OR_COLUMN_MISSING:' + table)
        if tuple(keys.get(table, ())) != PRIMARY[table]:
            raise Stop('RBAC_PHYSICAL_PRIMARY_KEY_DIFF:' + table)
        for field in required:
            wanted = {'varchar'} if field in TEXT_FIELDS else {'int', 'integer'}
            if types.get(table, {}).get(field) not in wanted:
                raise Stop('RBAC_PHYSICAL_COLUMN_TYPE_DIFF:' + table + '.' + field)


def project_value(field: str, raw: str):
    value = decode_sql(raw)
    if field in TEXT_FIELDS:
        if value is None and field != 'PERMISSION':
            return None
        if not isinstance(value, str):
            raise Stop('RBAC_TEXT_FIELD_NOT_TEXT')
        return value  # preserve whitespace/unknown tokens for the owner review
    if not isinstance(value, Decimal) or not value.is_finite() or value != value.to_integral_value():
        raise Stop('RBAC_TECHNICAL_ID_NOT_INTEGER')
    number = int(value)
    if not 0 <= number <= rbac.MAX_ID:
        raise Stop('RBAC_TECHNICAL_ID_OUT_OF_RANGE')
    return number


def export_snapshot(source_path: Path, output: Path, expected_sha256: str,
                    *, physical_schema: str = 'intra_dev', report_path: Path | None = None):
    source_path = private_io.outside(source_path)
    output = private_io.outside(output)
    report_path = private_io.outside(report_path or output.with_suffix('.provenance.json'))
    if len({source_path, output, report_path}) != 3:
        raise Stop('PRIVATE_INPUT_OUTPUT_PATH_COLLISION')
    if output.exists() or report_path.exists():
        raise Stop('PRIVATE_OUTPUT_ALREADY_EXISTS')
    if not source_path.is_file() or not DIGEST.fullmatch(expected_sha256):
        raise Stop('PRIVATE_SOURCE_OR_EXPECTED_SHA_INVALID')
    actual = dump.sha256(source_path)
    if actual != expected_sha256:
        raise Stop('CURRENT_TARGET_DUMP_SHA_MISMATCH')
    source_schema(source_path, physical_schema)
    verify_physical_shape(source_path)
    snapshot = {'schema': 'intra_dev', **{table: [] for table in TABLES}}
    seen = {table: set() for table in TABLES}
    for table, row in dump.dump_rows(source_path, set(TABLES)):
        required = TABLES[table]
        if not set(required).issubset(row):
            raise Stop('SOURCE_INSERT_REQUIRED_COLUMN_MISSING:' + table)
        # Only rols.ROL is exported for role-catalog authorization integrity.
        # Never export usuaris identity names/passwords, secrets or configuration;
        # the SQL tuple scanner still walks their delimiters.
        projected = {field: project_value(field, row[field]) for field in required}
        if table == 'rols' and (not isinstance(projected['ROL'], str)
                                or not projected['ROL'] or len(projected['ROL']) > 20):
            raise Stop('ROLE_CATALOG_NAME_NOT_VALID_FOR_PIN')
        key = tuple(projected[field] for field in PRIMARY[table])
        if key in seen[table]:
            raise Stop('DUPLICATED_TECHNICAL_PRIMARY_KEY:' + table)
        seen[table].add(key)
        snapshot[table].append(projected)
    if dump.sha256(source_path) != actual:
        raise Stop('CURRENT_TARGET_DUMP_CHANGED_DURING_EXPORT')
    for table in TABLES:
        snapshot[table].sort(key=lambda row: tuple(row[field] for field in PRIMARY[table]))
    payload = json.dumps(snapshot, ensure_ascii=False, indent=2) + '\n'
    # Validate the same canonical snapshot contract IN MEMORY before creating
    # a private output. Never leave a newly written but rejected snapshot.
    # Deliberately not analyze(): ambiguous ACLs are exportable for review.
    rbac.validate_snapshot_contract(snapshot)
    report = {
        'format': 'PRISMA_CURRENT_INTRA_RBAC_EXPORT_V1',
        'operation': 'OFFLINE_CURRENT_TARGET_PROJECTION_NO_GRANTS',
        'physical_source_schema': physical_schema,
        'logical_schema': 'intra_dev',
        'current_target_dump_sha256': actual,
        'snapshot_sha256': hashlib.sha256(payload.encode('utf8')).hexdigest(),
        'columns_exported': {table: list(columns) for table, columns in TABLES.items()},
        'rows_exported': {table: len(snapshot[table]) for table in TABLES},
        'base_tables_populated': all(snapshot[name] for name in rbac.SOURCE_NAMES),
        'role_catalog_names_pinned': bool(snapshot['rols']) and all('ROL' in r for r in snapshot['rols']),
        'role_catalog_name_semantics_approved': False,
        'technical_authorization_ids_are_private': True,
        'direct_identity_and_secret_fields_exported': False,
        'rbac_analyzer': 'scripts/migration/prepare_intra_rbac_backfill.py',
        'implementation_sha256': {
            'export_intra_rbac_snapshot.py': dump.sha256(Path(__file__)),
            'prepare_intra_rbac_backfill.py': dump.sha256(Path(rbac.__file__)),
            'generate_private_commercial_delta.py': dump.sha256(Path(dump.__file__)),
            'verify_uc011_handoff_schema.py': dump.sha256(Path(schema_reader.__file__)),
        },
        'unknown_role_tokens_not_changed': True,
        'permission_meaning_not_inferred': True,
        'grant_sql_emitted': False,
        'authorization_applied': False,
        'ready_for_cutover': False,
        'no_database_connection': True,
    }
    # All validation and report construction must finish before first write.
    # Exclusive-create private artifacts are retained if a physical write
    # fails; they must never be silently overwritten or treated as complete.
    private_io.write(output, payload)
    private_io.write(report_path, json.dumps(report, ensure_ascii=False, indent=2) + '\n')
    return report


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--current-target-dump', type=Path, required=True)
    p.add_argument('--expected-sha256', required=True)
    p.add_argument('--source-schema', default='intra_dev',
                   help='Explicit physical source, intra_dev or a migration_lab_* clone')
    p.add_argument('--out-private', type=Path, required=True)
    p.add_argument('--private-report', type=Path)
    a = p.parse_args()
    try:
        r = export_snapshot(a.current_target_dump, a.out_private, a.expected_sha256,
                            physical_schema=a.source_schema, report_path=a.private_report)
        print(json.dumps({'ok': True, 'mode': r['operation'],
                          'rows_exported': r['rows_exported'],
                          'base_tables_populated': r['base_tables_populated'],
                          'authorization_applied': False, 'ready_for_cutover': False}))
        return 0
    except Exception:
        # SQL driver/source literals, user IDs and paths never enter stdout/stderr.
        print(json.dumps({'ok': False, 'code': 'CURRENT_INTRA_RBAC_EXPORT_BLOCKED'}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
