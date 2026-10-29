#!/usr/bin/env python3
"""Export/check INTRA structure phases from the existing physical contract."""
from __future__ import annotations
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
RUNTIME = REPO / 'scripts/migration/4bd-2026-10-29'
sys.path.insert(0, str(RUNTIME))
import additive_schema_runner as ddl

DIAGNOSTIC = 'intranet/database/diagnostics/2026_10_29_intra_dev_constraints_readonly.sql'

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def phase_sql(operations, optional=False):
    lines = ['-- STRUCTURE ONLY / SOURCE FOR REVIEW. Do not import unconditionally.',
             '-- Use additive_schema_runner.py --domain intra with the reviewed physical plan.',
             '-- No database selected; no seeds, roles, notifications, SIF events or ledger writes.']
    if optional:
        lines += ['-- OPTIONAL UC130 OWNER/DBA REVIEW; excluded from the default core phase.']
    for op in operations:
        lines += ['', '-- Operation: ' + op['id'], '-- Source: ' + op['source'],
                  '-- SHA256: ' + op['source_sha256']]
        lines += [sql + ';' for sql in ddl.source_sql(op)]
    return '\n'.join(lines) + '\n'

def outputs():
    contract = ddl.load_contract('intra', True)
    core = [op for op in contract['operations'] if not op.get('optional_phase')]
    optional = [op for op in contract['operations'] if op.get('optional_phase')]
    if len(core) != 5 or len(optional) != 10:
        raise ValueError('Unexpected INTRA phase membership')
    diagnostics = (REPO / DIAGNOSTIC).read_text()
    diagnostics = diagnostics.replace("TABLE_SCHEMA='intra_dev'", 'TABLE_SCHEMA=DATABASE()')
    diagnostics = diagnostics.replace('FROM intra_dev.', 'FROM ')
    if re.search(r'\bintra_dev\.', diagnostics, re.I):
        raise ValueError('Qualified diagnostic schema')
    pins = json.loads((RUNTIME / 'source_snapshots_2026_10_29.json').read_text())['sources']
    manifest = {
        'format': 'PRISMA_STRUCTURE_DELIVERY_V1', 'domain': 'intra', 'as_of': '2026-10-29',
        'basis': pins['intra_dev'], 'contains_personal_data': False,
        'required': core, 'optional_review_only': optional,
        'summary': {'snapshot_tables': 17, 'required_create_tables': 0, 'required_alter_operations': 5,
            'required_new_columns': 1, 'required_new_indexes': 1, 'required_new_checks': 5,
            'optional_uc130_create_tables': 10, 'tables_after_core': 17, 'tables_with_uc130': 27},
        'contract': 'scripts/migration/4bd-2026-10-29/intra_schema_contract.json',
        'contract_sha256': sha(RUNTIME / 'intra_schema_contract.json'),
        'sql_phases': {'required': '01_core_delta_SOURCE_ONLY.sql',
                       'optional_uc130': '90_optional_uc130_REVIEW_ONLY.sql'},
        'already_present': ['Existing source administrative tables, motiu_canvi and journal/notification tables are preserved.'],
        'excluded': ['gestio.intranet is an unrelated retired system and is never an INTRA migration source.'],
        'limits': ['SQL exports are review sources; the canonical runner validates exact existing definitions.',
            'Unknown or partially matching objects require review; they are not overwritten.',
            'ORIGEN_UPDATED_AT remains NULL for historical rows; no timestamp is fabricated.',
            'UC130 candidate tables require owner and DBA review and do not enable the feature.',
            'No SQL execution on DEV or production is authorized by this delivery.'],
        'runtime_dependencies': ['scripts/migration/4bd-2026-10-29/additive_schema_runner.py',
            'scripts/migration/4bd-2026-10-29/intra_schema_contract.json'] + sorted({op['source'] for op in contract['operations']}),
    }
    return {'01_core_delta_SOURCE_ONLY.sql': phase_sql(core),
            '90_optional_uc130_REVIEW_ONLY.sql': phase_sql(optional, True),
            '00_prepostflight_readonly.sql': '-- SELECT ONLY. Select the intended schema in the client.\n' + diagnostics,
            'manifest.json': json.dumps(manifest, ensure_ascii=False, indent=2, sort_keys=True) + '\n'}

def main():
    p = argparse.ArgumentParser(description=__doc__)
    group = p.add_mutually_exclusive_group(required=True)
    group.add_argument('--write', action='store_true'); group.add_argument('--check', action='store_true')
    args = p.parse_args()
    generated = outputs()
    for name, content in generated.items():
        path = HERE / name
        if args.write:
            path.write_text(content)
        elif not path.exists() or path.read_text() != content:
            raise SystemExit('STRUCTURE_EXPORT_DRIFT: ' + name)
    print(json.dumps({'ok': True, 'domain': 'intra', 'files': len(generated), 'database_connected': False}))

if __name__ == '__main__':
    main()
