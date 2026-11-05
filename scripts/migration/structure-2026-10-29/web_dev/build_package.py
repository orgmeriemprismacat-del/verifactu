#!/usr/bin/env python3
"""Export the already reviewed WEB DDL contract without connecting to MySQL.

The SQL exports are SOURCE_ONLY. Apply the original pinned SQL with the guarded
4bd runners; a CREATE IF NOT EXISTS alone cannot establish schema equivalence.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
RUNTIME = REPO / 'scripts/migration/4bd-2026-10-29'
sys.path.insert(0, str(RUNTIME))
import additive_schema_runner as ddl
import prepare_idpag_sequence_schema as singleton


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def encoded(value):
    return json.dumps(value, ensure_ascii=False, indent=2, sort_keys=True) + '\n'


def sql_file(title, operations):
    result = [f'-- WEB · {title}',
              '-- SOURCE_ONLY: DDL canònic per revisar; NO importar aquest fitxer directament.',
              '-- Aplicació: additive_schema_runner.py amb pla físic revisat.',
              '-- L\'executor conserva objectes equivalents i atura parcials/divergents.',
              '-- Cap dades, seed, recompte IDPAG ni escriptura al ledger.\n']
    for op in operations:
        result += [f"-- operation: {op['id']}",
                   f"-- source: {op['source']}",
                   f"-- source_sha256: {op['source_sha256']}"]
        for text in ddl.source_sql(op):
            if op['kind'] == 'TRIGGER':
                result += ['DELIMITER $$', text + '$$', 'DELIMITER ;\n']
            else:
                result.append(text + ';\n')
    return '\n'.join(result).rstrip() + '\n'


def literal(value):
    return "'" + str(value).replace("'", "''") + "'"


def diagnostic(contract):
    operations = contract['operations']
    tables = sorted({op['table'] for op in operations} | {'idpag_sequence'})
    new = [op['table'] for op in operations if op['kind'] == 'CREATE']
    names = ',\n  '.join(literal(t) for t in tables)
    pending = '\nUNION ALL\n'.join('SELECT ' + literal(t) + ' AS expected_table' for t in new)
    columns = []
    for op in operations:
        if op['kind'] == 'ALTER':
            columns.extend((op['table'], c['COLUMN_NAME']) for c in op['expected']['columns'])
    expected_cols = '\nUNION ALL\n'.join(
        'SELECT ' + literal(t) + ' AS expected_table, ' + literal(c) + ' AS expected_column'
        for t, c in columns)
    return f"""-- SELECT-only, compatible amb phpMyAdmin/MySQL 8.0+.
-- Seleccionar explícitament la BD; no USE, SET, DDL, dades personals ni comptadors.
-- ABSENT/PRESENT només comprova presència. L'equivalència física la valida el runner.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       @@character_set_database AS database_charset, @@collation_database AS database_collation,
       @@SESSION.sql_mode AS session_sql_mode,
       @@character_set_client AS client_charset, @@collation_connection AS connection_collation;

SELECT expected.expected_table,
       CASE WHEN actual.TABLE_NAME IS NULL THEN 'ABSENT' ELSE 'PRESENT_REQUIRES_PHYSICAL_COMPARISON' END AS presence
FROM (
{pending}
) AS expected
LEFT JOIN information_schema.TABLES AS actual
 ON actual.TABLE_SCHEMA=DATABASE() AND actual.TABLE_NAME=expected.expected_table
ORDER BY expected.expected_table;

SELECT expected.expected_table, expected.expected_column,
       CASE WHEN actual.COLUMN_NAME IS NULL THEN 'ABSENT' ELSE 'PRESENT_REQUIRES_PHYSICAL_COMPARISON' END AS presence,
       actual.COLUMN_TYPE, actual.IS_NULLABLE, actual.COLUMN_DEFAULT,
       actual.CHARACTER_SET_NAME, actual.COLLATION_NAME, actual.EXTRA
FROM (
{expected_cols}
) AS expected
LEFT JOIN information_schema.COLUMNS AS actual
 ON actual.TABLE_SCHEMA=DATABASE() AND actual.TABLE_NAME=expected.expected_table
 AND actual.COLUMN_NAME=expected.expected_column
ORDER BY expected.expected_table, expected.expected_column;

-- DNI no es redueix: el DDL guardat manté amplades >=30, collation, default i comentari.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
       CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='DNI';

SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  {names})
ORDER BY TABLE_NAME;

SELECT TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,
       EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  {names})
ORDER BY TABLE_NAME,ORDINAL_POSITION;

SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,
       INDEX_TYPE,IS_VISIBLE,EXPRESSION
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  {names})
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,
       IF(k.REFERENCED_TABLE_SCHEMA=DATABASE(),'$SELF',k.REFERENCED_TABLE_SCHEMA) AS referenced_schema,
       k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE AS k
JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
 ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME
 AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME IN (
  {names})
ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION;

-- Inclou tots els CHECK per detectar també col·lisions de nom entre taules.
SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,c.CHECK_CLAUSE,t.ENFORCED
FROM information_schema.TABLE_CONSTRAINTS AS t
JOIN information_schema.CHECK_CONSTRAINTS AS c
 ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK'
ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME;

SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,
       ACTION_STATEMENT,SQL_MODE,CHARACTER_SET_CLIENT,COLLATION_CONNECTION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN (
  {names})
ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME;
"""


def differences(contract):
    operations = contract['operations']
    lines = [
        '# WEB: diferències estructurals contra el dump fixat', '',
        '`web_dev (5).sql`, SHA256 `a2eed15fd013794088d3e9ed2e48a5c954c445c6b4de94606876d5e55bd0f4f3`.', '',
        'Foto: 68 taules. Destí del contracte additiu: 89 taules. Els 34 passos més el CHECK IDPAG separat',
        'no impliquen que el hosting actual conservi aquesta mateixa foto. El pla físic es refà abans d\'aplicar.', '',
        'El manifest conté tipus, defaults, nul·labilitat, collation, ordre dels índexs, CHECK, FK i triggers',
        'complets. Aquest resum enumera els objectes; no substitueix la comparació física del runner.', '',
        '## Taules absents al dump fixat', '',
        '| Taula nova | Columnes | Índexs (inclou PK/UNIQUE) | CHECK | FK |',
        '| --- | --- | --- | --- | --- |',
    ]
    for op in operations:
        if op['kind'] != 'CREATE':
            continue
        obj = op['expected']
        names = lambda field, key: ', '.join('`' + name + '`' for name in sorted({x[key] for x in obj[field]})) or '—'
        lines.append('| `' + op['table'] + '` | ' + names('columns', 'COLUMN_NAME') + ' | '
                     + names('indexes', 'INDEX_NAME') + ' | ' + names('checks', 'CONSTRAINT_NAME')
                     + ' | ' + names('foreign_keys', 'CONSTRAINT_NAME') + ' |')
    lines += ['', '## Canvis de taules existents', '',
              '| Taula | Addició | Propietats |', '| --- | --- | --- |']
    for op in operations:
        if op['kind'] != 'ALTER':
            continue
        for col in op['expected']['columns']:
            lines.append(f"| `{op['table']}` | `{col['COLUMN_NAME']}` | `{col['COLUMN_TYPE']}`, nullable={col['IS_NULLABLE']}, default=NULL |")
        if op.get('dni_guard'):
            lines.append('| `inscripcions` | ampliació guardada de `DNI` | `VARCHAR(max(30, longitud_actual)) NOT NULL`; conserva charset/collation/default/comentari |')
        for name in sorted({x['INDEX_NAME'] for x in op['expected']['indexes']}):
            cols = [x['COLUMN_NAME'] for x in op['expected']['indexes'] if x['INDEX_NAME'] == name]
            lines.append(f"| `{op['table']}` | índex `{name}` | `({', '.join(cols)})`, no únic |")
        for chk in op['expected']['checks']:
            lines.append(f"| `{op['table']}` | CHECK `{chk['CONSTRAINT_NAME']}` | `{chk['CHECK_CLAUSE']}` |")
    lines.append('| `idpag_sequence` | CHECK `chk_idpag_sequence_singleton` | `ID = 1`; fase guardada separada; no actualitza el comptador |')
    lines += ['', '## Triggers nous', '', '| Taula | Trigger | Moment / esdeveniment |', '| --- | --- | --- |']
    for op in operations:
        if op['kind'] == 'TRIGGER':
            lines.append(f"| `{op['table']}` | `{op['object_name']}` | {op['expected']['ACTION_TIMING']} {op['expected']['EVENT_MANIPULATION']} |")
    lines += ['', '## Dependències estructurals explícites', '',
              '- `subscriptors`: el writer de `web/ajax/mailingNou.php` no té model canònic. En revisió; cap taula inventada.',
              '- `factures`: dos callbacks legacy encara la consumeixen. És dependència de cutover SIF/UC011; no es crea a WEB.',
              '- `uc106_campus_enrollment_binding`: migració expressament obsoleta, preservada com a comentaris i exclosa.',
              '- Les 21 taules noves són infraestructura de runtime. Aquest paquet no reconstrueix snapshots històrics.',
              '- No es crea cap FK interbase, UNIQUE global IDPAG, estat fiscal, consentiment ni hash nou.', '']
    return '\n'.join(lines)


def files():
    contract = ddl.load_contract('web')
    ops = contract['operations']
    if len(ops) != 34:
        raise ddl.Stop('REVIEW_NEW_WEB_CONTRACT_BEFORE_EXPORT')
    phases = [
        ('01_new_tables_SOURCE_ONLY.sql', '21 taules noves', [o for o in ops if o['kind'] == 'CREATE']),
        ('02_existing_table_columns_SOURCE_ONLY.sql', 'camps i restriccions de taules existents',
         [o for o in ops if o['kind'] == 'ALTER' and not o.get('requires_dba_review')]),
        ('03_immutable_triggers_SOURCE_ONLY.sql', '8 triggers d\'immutabilitat', [o for o in ops if o['kind'] == 'TRIGGER']),
        ('04_uc091_index_SOURCE_ONLY.sql', 'índex de cerca de trams GRUP',
         [o for o in ops if o['id'] == 'alter:uc091_group_tier_lookup']),
    ]
    generated = {name: sql_file(title, group) for name, title, group in phases}
    generated['05_idpag_singleton_check_SOURCE_ONLY.sql'] = (
        '-- SOURCE_ONLY: aplicar amb prepare_idpag_sequence_schema.py, no amb import directe.\n'
        '-- Fase separada, amb writers IDPAG aturats, lock de l\'assignador i postflight.\n'
        '-- No canvia LAST_IDPAG, no crea files i no reserva cap ID.\n'
        f'-- source: {singleton.SOURCE.relative_to(REPO)}\n'
        f'-- source_sha256: {singleton.SOURCE_SHA256}\n'
        + singleton.canonical_alter() + ';\n')
    generated['00_prepostflight_readonly.sql'] = diagnostic(contract)
    generated['06_idpag_prepostflight_readonly.sql'] = (
        RUNTIME / 'web_dev/10_idpag_singleton_schema_prepostflight_readonly.sql').read_text()
    generated['SCHEMA_DIFF.md'] = differences(contract)
    snapshots = json.loads((RUNTIME / 'source_snapshots_2026_10_29.json').read_text())
    sources = {op['source']: op['source_sha256'] for op in ops}
    sources[str(singleton.SOURCE.relative_to(REPO))] = singleton.SOURCE_SHA256
    sources[str(singleton.CREATE_SOURCE.relative_to(REPO))] = singleton.CREATE_SOURCE_SHA256
    manifest = {
        'format': 'PRISMA_WEB_STRUCTURE_PACKAGE_V1', 'as_of': '2026-10-29', 'domain': 'web',
        'scope': 'STRUCTURE_ONLY_NO_DATA_NO_LEDGER_NO_FISCAL_ACTIVATION',
        'baseline': {**snapshots['sources']['web_dev'], 'tables': 68,
                     'after_ddl_tables': 89, 'reconstruction_ddl_statements': 202,
                     'meaning': 'Pinned dump DDL; not a statement about the current hosting schema.'},
        'contract': {'path': str((RUNTIME / 'web_schema_contract.json').relative_to(REPO)),
                     'file_sha256': sha(RUNTIME / 'web_schema_contract.json'),
                     'semantic_sha256': ddl.digest(contract)},
        'execution': {'additive_runner': str((RUNTIME / 'additive_schema_runner.py').relative_to(REPO)),
                      'additive_runner_sha256': sha(RUNTIME / 'additive_schema_runner.py'),
                      'singleton_runner': str((RUNTIME / 'prepare_idpag_sequence_schema.py').relative_to(REPO)),
                      'singleton_runner_sha256': sha(RUNTIME / 'prepare_idpag_sequence_schema.py'),
                      'raw_sql_policy': 'SOURCE_ONLY; apply pinned canonical sources through reviewed guarded runners.'},
        'counts': {'additive_operations': 34, 'new_tables': 21, 'new_columns_existing_tables': 9,
                   'existing_column_widen_guards': 1, 'triggers': 8,
                   'new_indexes_existing_tables': 2, 'new_foreign_keys': 2,
                   'new_checks_existing_tables': 2, 'separate_singleton_check_operations': 1,
                   'columns_in_new_tables': 227, 'indexes_in_new_tables_including_primary_unique': 52,
                   'checks_in_new_tables': 44},
        'canonical_sources': [{'path': p, 'sha256': s} for p, s in sorted(sources.items())],
        'phases': [{'file': name, 'execution_policy': 'SOURCE_ONLY',
                    'operation_ids': [o['id'] for o in group]} for name, _, group in phases],
        'operations': ops,
        'separate_singleton_check': {'table': 'idpag_sequence', 'name': singleton.CHECK_NAME,
            'source': str(singleton.SOURCE.relative_to(REPO)), 'source_sha256': singleton.SOURCE_SHA256,
            'check': 'ID = 1', 'changes_counter': False, 'creates_counter_row': False,
            'data_migration_prerequisite':True,
            'missing_table_source':str(singleton.CREATE_SOURCE.relative_to(REPO)),
            'missing_table_source_sha256':singleton.CREATE_SOURCE_SHA256,
            'missing_table_action':'CREATE_CANONICAL_EMPTY_TABLE'},
        'structural_dependencies': [
            {'object': 'subscriptors', 'status': 'REVIEW_MODEL_UNDEFINED',
             'consumer': 'web/ajax/mailingNou.php',
             'reason': 'Runtime INSERT has no canonical table DDL or source table; do not invent schema or consent history.'},
            {'object': 'factures', 'status': 'SIF_CUTOVER_DEPENDENCY_NOT_A_WEB_TABLE',
             'consumers': ['web/realitzaPagamentAutomatic.php', 'web/realitzaPagamentRegalAutomatic.php'],
             'reason': 'Historical billing ownership remains UC011/#870; legacy callbacks must not justify a second fiscal master.'},
            {'object': 'uc106_campus_enrollment_binding', 'status': 'OBSOLETE_DO_NOT_APPLY',
             'source': 'web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql',
             'reason': 'Canonical migration deprecated by DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02; automatic identity uses original USUARI.'},
        ],
        'exclusions': ['historical backfill into runtime snapshots', 'IDPAG highwater INSERT',
                       'payment/fiscal seeds', 'manual migration-ledger entries',
                       'obsolete UC106 binding table', 'subscriptors invented DDL', 'WEB factures table'],
        'other_canonical_migrations': [
            {'path': 'web/database/migrations/' + filename,
             'sha256': sha(REPO / 'web/database/migrations' / filename),
             'status': status}
            for filename, status in (
                ('2026_10_14_idpag_sequence.sql', 'BASELINE_TABLE_ALREADY_PRESENT_DO_NOT_RUN_SEED'),
                ('2026_10_17_uc106_verified_campus_binding.sql', 'OBSOLETE_COMMENTS_ONLY_DO_NOT_APPLY'))],
        'consumer_evidence': [{'path': p, 'sha256': sha(REPO / p)} for p in (
            'web/ajax/mailingNou.php', 'web/realitzaPagamentAutomatic.php',
            'web/realitzaPagamentRegalAutomatic.php')],
        'export_sha256': {name: hashlib.sha256(body.encode()).hexdigest() for name, body in sorted(generated.items())},
    }
    generated['manifest.json'] = encoded(manifest)
    return generated


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true', help='Validate checked-in exports without writing files.')
    args = parser.parse_args()
    generated = files()
    changed = []
    for name, content in generated.items():
        target = HERE / name
        if args.check:
            if not target.exists() or target.read_text() != content:
                changed.append(name)
        else:
            target.write_text(content, encoding='utf8')
    print(encoded({'ok': not changed, 'generated_files': len(generated), 'stale_files': changed}), end='')
    return 2 if changed else 0


if __name__ == '__main__':
    raise SystemExit(main())
