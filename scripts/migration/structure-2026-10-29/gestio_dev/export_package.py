#!/usr/bin/env python3
"""Export/check the reviewed GESTIO structure delta; never connect to a database."""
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
import prepare_gestio_estat_engine as engine

OPTIONAL = 'gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql'
DIAGNOSTIC = 'scripts/migration/4bd-2026-10-29/gestio_dev/04_estat_engine_prepostflight_readonly.sql'

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def outputs():
    source = engine.SOURCE.relative_to(REPO).as_posix()
    required = engine.canonical_alter()
    optional = ddl.statements(re.sub(r'(?m)^USE `gestio_dev`;\s*$', '', (REPO / OPTIONAL).read_text()))
    if len(optional) != 1 or not optional[0].startswith('CREATE TABLE IF NOT EXISTS `legacy_facts_rels_snapshot`'):
        raise ValueError('Unexpected optional staging source')
    pins = json.loads((RUNTIME / 'source_snapshots_2026_10_29.json').read_text())['sources']
    manifest = {
        'format': 'PRISMA_STRUCTURE_DELIVERY_V1', 'domain': 'gestio', 'as_of': '2026-10-29',
        'basis': pins['gestio_dev'], 'contains_personal_data': False,
        'required': [{'id': 'engine:estat', 'kind': 'ENGINE', 'table': 'estat',
            'before_engine': 'MyISAM', 'after_engine': 'InnoDB', 'source': source,
            'source_sha256': engine.SOURCE_SHA256, 'review_sql': '01_estat_engine_SOURCE_ONLY.sql',
            'runner': 'scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py',
            'contract': json.loads(engine.CONTRACT.read_text())['expected'],
            'preserve': ['all rows and original IDs', 'all columns/defaults/collations',
                         'indexes', 'comments', 'AUTO_INCREMENT'],
            'requires': ['reviewed private plan', 'backup', 'all estat writers quiesced']}],
        'optional_review_only': [{'id': 'create:legacy_facts_rels_snapshot', 'kind': 'CREATE',
            'table': 'legacy_facts_rels_snapshot', 'source': OPTIONAL,
            'source_sha256': sha(REPO / OPTIONAL), 'review_sql': '90_optional_uc011_staging_REVIEW_ONLY.sql',
            'owner': 'UC011 / PR #870', 'automated_apply': False,
            'reason': 'Optional historical relations staging; no legacy source rows in supplied dump.'}],
        'already_present': [
            {'table': 'estat', 'changes': ['DNI varchar(20)', 'SITUACIO varchar(400)', 'observacions text', 'utf8mb4_0900_ai_ci']},
            {'table': 'factures', 'changes': ['import decimal(12,2)', 'three historical lookup indexes']},
            {'tables': ['info_pack', 'reptes_enquestes', 'informe_tutor'], 'changes': ['original primary keys']}],
        'excluded': [{'table': 'intranet', 'reason': 'Retired unrelated intranet; no copy, DDL, removal or identity derivation.'}],
        'limits': ['No new required tables or columns identified against the supplied GESTIO target dump.',
                   'This is a structure delta, not a data migration or UC011 import certification.',
                   'SQL exports are review sources; apply only with the guarded canonical runner.',
                   'No SQL execution on DEV or production is authorized by this delivery.'],
        'runtime_dependencies': ['scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py',
            'scripts/migration/4bd-2026-10-29/gestio_estat_engine_contract.json',
            'scripts/migration/4bd-2026-10-29/additive_schema_runner.py',
            'scripts/migration/4bd-2026-10-29/private_io.py', source],
    }
    banner = ('-- STRUCTURE ONLY / SOURCE FOR REVIEW. Do not import unconditionally.\n'
              '-- Use the guarded runner and reviewed private plan described in README.md.\n'
              '-- No database selected here; no rows, identifiers or ledger entries changed.\n')
    return {
        '01_estat_engine_SOURCE_ONLY.sql': banner + '-- Source: ' + source + '\n' + required + ';\n',
        '90_optional_uc011_staging_REVIEW_ONLY.sql':
            '-- OPTIONAL UC011 OWNER REVIEW ONLY; excluded from required application.\n'
            '-- IF NOT EXISTS does not validate an existing physical table.\n'
            '-- Source: ' + OPTIONAL + '\n' + optional[0] + ';\n',
        '00_prepostflight_readonly.sql': (REPO / DIAGNOSTIC).read_text(),
        'manifest.json': json.dumps(manifest, ensure_ascii=False, indent=2, sort_keys=True) + '\n',
    }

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
    print(json.dumps({'ok': True, 'domain': 'gestio', 'files': len(generated), 'database_connected': False}))

if __name__ == '__main__':
    main()
