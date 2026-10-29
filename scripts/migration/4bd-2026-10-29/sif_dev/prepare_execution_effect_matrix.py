#!/usr/bin/env python3
"""Compose the existing SIF inventories into a file-level execution review.

Offline metadata only. Reuse the structural exporter and its SQL inspection;
do not parse SQL again, split mixed files, connect, execute or adopt a ledger.
The matrix describes prerequisites and recovery work, never an execution gate.
"""
from __future__ import annotations

import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
STRUCTURE_REL = Path('scripts/migration/structure-2026-10-29/sif_dev')
NOTES = HERE / 'execution_effect_review_notes.json'
FORMAT = 'PRISMA_SIF_EXECUTION_EFFECT_REVIEW_V1'


class Stop(RuntimeError):
    pass


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def exporter(repo):
    # This is the existing structural inspector, not a second SQL classifier.
    # Treat a comparison checkout as data; do not execute its Python sources.
    path = REPO / STRUCTURE_REL / 'export_structure_sources.py'
    spec = importlib.util.spec_from_file_location('prisma_existing_sif_structure_export', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def evidence(repo, ref):
    path = repo / ref['path']
    if path.is_symlink() or not path.is_file() or repo not in path.resolve().parents:
        raise Stop('EVIDENCE_SOURCE_OUTSIDE_CHECKOUT')
    raw = path.read_bytes()
    lines = raw.decode('utf8').splitlines()
    start, end = ref['lines']
    if not (1 <= start <= end <= len(lines)):
        raise Stop('EVIDENCE_LINE_RANGE_CHANGED')
    excerpt = '\n'.join(lines[start - 1:end])
    if ref['anchor'] not in excerpt:
        raise Stop('EVIDENCE_ANCHOR_CHANGED')
    return {**ref, 'source_sha256': sha(raw)}


def prerequisites(record, snapshot, creators):
    """Describe only the declarations already extracted by the existing exporter."""
    result = []
    seen = set()
    for obj in record['direct_structure_objects'] + record['literal_prepared_structure_objects']:
        targets = [(obj['table'], 'ALTER_OR_INDEX_TARGET')] if obj['kind'] != 'CREATE_TABLE' else []
        targets += [(table, 'DECLARED_FOREIGN_KEY_PARENT') for table in obj['references']]
        for table, relation in targets:
            key = (table, relation, tuple(obj['source_lines']))
            if key in seen:
                continue
            seen.add(key)
            prior = [x for x in creators.get(table, []) if x['step'] < record['step']]
            same = [x for x in creators.get(table, []) if x['step'] == record['step']]
            future = [x for x in creators.get(table, []) if x['step'] > record['step']]
            if table in snapshot['tables']:
                state = 'PRESENT_IN_INITIAL_SNAPSHOT_ONLY'
            elif prior:
                state = 'DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION'
            elif same:
                state = 'DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW'
            elif future:
                state = 'DECLARED_ONLY_BY_LATER_FILE_ORDER_REVIEW_REQUIRED'
            else:
                state = 'UNKNOWN_REQUIRES_OWNER_EVIDENCE'
            result.append({'table': table, 'relation': relation,
                           'source_lines': obj['source_lines'], 'state': state,
                           'earlier_declarations': prior, 'same_file_declarations': same,
                           'later_declarations': future,
                           'physical_compatibility_verified': False})
    return result


def compose(repo, reviewed_plan=None, expected_plan_sha256=None):
    repo = Path(repo).resolve()
    structure_dir = repo / STRUCTURE_REL
    baseline_path = structure_dir / 'pending_baseline.json'
    baseline_raw = baseline_path.read_bytes()
    baseline = json.loads(baseline_raw)
    if baseline != json.loads((REPO / STRUCTURE_REL / 'pending_baseline.json').read_text()):
        raise Stop('COMPARISON_BASELINE_NOT_REVIEWED')
    inventory_path = HERE / 'migration_ledger_gap_2026_10_28.json'
    inventory = json.loads(inventory_path.read_text())
    expected_names = sorted(inventory['applied_ledger_filenames'] + inventory['pending_unregistered_filenames'])
    canonical_paths = sorted((repo / 'sif/database/migrations').glob('*.sql'))
    if len(expected_names) != len(set(expected_names)) or [x.name for x in canonical_paths] != expected_names:
        raise Stop('CANONICAL_FILE_INVENTORY_CHANGED')
    if any(x.is_symlink() or not x.is_file() for x in canonical_paths):
        raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
    if reviewed_plan is None:
        if expected_plan_sha256 is not None:
            raise Stop('EXPECTED_PLAN_SHA_REQUIRES_EXPLICIT_PLAN')
        reviewed_raw = baseline_raw
    else:
        reviewed_raw = Path(reviewed_plan).read_bytes()
        if not isinstance(expected_plan_sha256, str) or sha(reviewed_raw) != expected_plan_sha256:
            raise Stop('REVIEWED_PLAN_SHA_MISMATCH')
    reviewed = json.loads(reviewed_raw)
    if reviewed != baseline:
        raise Stop('REVIEWED_PLAN_DIFFERS_FROM_VERSIONED_BASELINE')
    existing = exporter(repo)
    generated = existing.export(repo)
    generated_manifest = generated['structure_manifest.json']
    manifest_path = structure_dir / 'structure_manifest.json'
    if generated_manifest != manifest_path.read_text():
        raise Stop('EXISTING_STRUCTURE_MANIFEST_STALE')
    manifest = json.loads(generated_manifest)
    snapshot_path = structure_dir / 'snapshot_structure.json'
    snapshot = json.loads(snapshot_path.read_text())
    if snapshot != json.loads((REPO / STRUCTURE_REL / 'snapshot_structure.json').read_text()):
        raise Stop('COMPARISON_SNAPSHOT_NOT_REVIEWED')
    if snapshot['source_sha256'] != manifest['source_snapshot_sha256']:
        raise Stop('SNAPSHOT_SOURCE_PIN_CHANGED')
    records = manifest['files']
    names = [x['migration_file'] for x in records]
    if (len(records) != 88 or names != sorted(set(names)) or
            [x['step'] for x in records] != list(range(1, len(records) + 1)) or
            manifest['source_snapshot_sha256'] != reviewed['source_sif_sha256']):
        raise Stop('SOURCE_ORDER_OR_SNAPSHOT_CHANGED')
    notes_path = repo / NOTES.relative_to(REPO)
    notes_raw = notes_path.read_bytes()
    notes = json.loads(notes_raw)
    if notes != json.loads(NOTES.read_text()):
        raise Stop('COMPARISON_REVIEW_NOTES_NOT_REVIEWED')
    if notes['format'] != 'PRISMA_SIF_EXECUTION_REVIEW_NOTES_V1':
        raise Stop('UNKNOWN_REVIEW_NOTE_FORMAT')
    source_inventory = [[path.name, sha(path.read_bytes())] for path in canonical_paths]
    source_inventory_sha = sha(json.dumps(source_inventory, separators=(',', ':')).encode())
    expected_inventory = notes['reviewed_canonical_source_inventory']
    if (expected_inventory['files'] != len(canonical_paths) or
            expected_inventory['sha256'] != source_inventory_sha):
        raise Stop('REVIEWED_CANONICAL_SOURCE_BYTES_CHANGED')
    if not set(notes['files']).issubset(names):
        raise Stop('REVIEW_NOTE_REFERENCES_UNKNOWN_FILE')
    refs = {key: evidence(repo, value) for key, value in notes['evidence'].items()}
    routing = notes['owner_routing']
    if any(not set(item['migration_files']).issubset(names) for item in routing):
        raise Stop('OWNER_ROUTING_REFERENCES_UNKNOWN_FILE')
    creators = {}
    for record in records:
        for obj in record['direct_structure_objects']:
            if obj['kind'] == 'CREATE_TABLE':
                creators.setdefault(obj['table'], []).append(
                    {'step': record['step'], 'migration_file': record['migration_file']})
    rows = []
    previous = None
    for record in records:
        name = record['migration_file']
        path = repo / record['canonical_path']
        if path.is_symlink() or repo not in path.resolve().parents:
            raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
        raw = path.read_bytes()
        if sha(raw) != record['sha256']:
            raise Stop('CANONICAL_SOURCE_CHANGED')
        line_count = len(raw.decode('utf8').splitlines())
        special = notes['files'].get(name, {})
        local_refs = [evidence(repo, ref) for ref in special.get('evidence', [])]
        owners = [{k: v for k, v in item.items() if k != 'migration_files'}
                  for item in routing if name in item['migration_files']]
        for owner in owners:
            owner['evidence'] = [refs[key] for key in owner['evidence']]
            owner['execution_authority_granted'] = False
        blockers = ['CANONICAL_EXECUTION_COORDINATION_NOT_IMPLEMENTED',
                    'FULL_FILE_RECOVERY_REQUIRES_OWNER_REVIEW']
        if record['drop_operations_omitted']:
            blockers.append('DROP_PROHIBITED_BY_CURRENT_TASK')
        if record['data_write_targets']:
            blockers.append('PERSISTENT_DATA_EFFECT_REQUIRES_SPECIFIC_SCOPE_REVIEW')
        if record['dynamic_ddl_requires_canonical_source_review']:
            blockers.append('DYNAMIC_DDL_REQUIRES_METADATA_DEPENDENT_REVIEW')
        if record['existing_create_names'] or record['already_present_added_columns']:
            blockers.append('PREEXISTING_OBJECT_EQUIVALENCE_NOT_ESTABLISHED')
        if not owners:
            blockers.append('FUNCTIONAL_OWNER_NOT_ACCREDITED')
        row = {
            'step': record['step'], 'migration_file': name,
            'canonical_full_file': {'path': record['canonical_path'], 'sha256': record['sha256'],
                                    'lines': [1, line_count],
                                    'scope': 'WHOLE_FILE_MUST_BE_REVIEWED_AND_REGISTERED_TOGETHER'},
            'runner_order_predecessor': previous,
            'runtime_owner': {'component': 'MigrationRunner', 'evidence': refs['runner_full_file']},
            'review_owner_routing': owners or [{'status': 'UNKNOWN',
                                                   'execution_authority_granted': False}],
            'effects_from_existing_inventory': {
                'direct_structure_objects': record['direct_structure_objects'],
                'literal_prepared_structure_objects': record['literal_prepared_structure_objects'],
                'metadata_dependent_structure_change': record['metadata_dependent_structure_change'],
                'persistent_data_write_targets': record['data_write_targets'],
                'trigger_definitions': record['trigger_definitions_referenced_only'],
                'drop_operations': record['drop_operations_omitted'],
                'dynamic_ddl': record['dynamic_ddl_requires_canonical_source_review'],
                'snapshot_replay_review': {key: record[key] for key in (
                    'existing_create_names', 'already_present_added_columns',
                    'missing_alter_targets', 'foreign_key_collation_issues')},
            },
            'declared_ddl_prerequisites': prerequisites(record, snapshot, creators),
            'dependency_scope': 'DECLARED_TABLE_AND_FOREIGN_KEY_DEPENDENCIES_ONLY_NOT_FULL_SQL_GRAPH',
            'preconditions': list(notes['common_preconditions']),
            'file_specific_review': special.get('review', []),
            'file_specific_evidence': local_refs,
            'partial_failure_recovery': {
                'status': 'REQUIRES_REVIEW_NOT_AUTOMATIC_REPLAY',
                'steps': list(notes['common_recovery']),
                'evidence': [refs['runner_full_file'], refs['guard_interruption']],
                'rollback_or_replay_proven': False,
            },
            'blockers': blockers, 'application_allowed': False,
            'ledger_adoption_allowed': False, 'semantic_effects_approved': False,
        }
        rows.append(row)
        previous = name
    first = rows[0]
    if first['effects_from_existing_inventory']['drop_operations'] < 1:
        raise Stop('FIRST_PENDING_DROP_BASELINE_CHANGED')
    return {
        'format': FORMAT, 'mode': 'OFFLINE_SOURCE_REVIEW_ONLY',
        'application_allowed': False, 'ledger_adoption_allowed': False,
        'source_file_coverage_complete': True, 'semantic_effects_approved': False,
        'complete_execution_dependency_graph_established': False,
        'partial_failure_recovery_proven': False,
        'full_package_certified_complete': False, 'no_connections_made': True,
        'canonical_files': len(rows), 'snapshot_ledger_rows': reviewed['source_applied_count'],
        'all_canonical_source_files_checked': len(canonical_paths),
        'canonical_source_inventory_sha256': source_inventory_sha,
        'actual_database_ledger_revalidated': False,
        'snapshot_tables': snapshot['table_count'],
        'source_snapshot_sha256': manifest['source_snapshot_sha256'],
        'input_sha256': {'reviewed_plan': sha(reviewed_raw), 'versioned_structure_manifest': sha(manifest_path.read_bytes()),
                         'snapshot_structure': sha(snapshot_path.read_bytes()), 'review_notes': sha(notes_raw),
                         'existing_ledger_name_inventory': sha(inventory_path.read_bytes()),
                         'existing_exporter': sha((REPO / STRUCTURE_REL / 'export_structure_sources.py').read_bytes())},
        'summary': {'files_with_drop': sum(bool(x['effects_from_existing_inventory']['drop_operations']) for x in rows),
                    'files_with_persistent_data_writes': sum(bool(x['effects_from_existing_inventory']['persistent_data_write_targets']) for x in rows),
                    'files_with_trigger_definitions': sum(bool(x['effects_from_existing_inventory']['trigger_definitions']) for x in rows),
                    'files_with_dynamic_ddl': sum(bool(x['effects_from_existing_inventory']['dynamic_ddl']) for x in rows),
                    'files_without_accredited_review_routing': sum(x['review_owner_routing'][0].get('status') == 'UNKNOWN' for x in rows)},
        'current_authorized_canonical_prefix': 0,
        'bounded_recovery_mode': {
            'canonical_runner_method': 'MigrationRunner::migrateStructurePrefix',
            'maximum_supported_initial_prefix': 37,
            'maximum_without_trigger_replacement': 14,
            'scope': 'FIRST_THIRTY_SEVEN_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',
            'prefix_above14_isolated_lab_only': True,
            'source_evidence': [refs['bounded_prefix_executor'], refs['first_block_recovery_contract'],
                                refs['additive_prefix_recovery_contract'], refs['technical_identity_backfill_contract'],
                                refs['governance_prefix_recovery_contract'], refs['dashboard_prefix_recovery_contract']],
            'ordinary_source_effects_and_prohibitions_unchanged': True,
            'current_target_qualified': False, 'all_pending_files_supported': False,
            'application_allowed': False},
        'first_execution_blocker': {'migration_file': first['migration_file'],
                                    'reason': 'FIRST_PENDING_FILE_CONTAINS_PROHIBITED_DROP_CHECK',
                                    'source': first['canonical_full_file']},
        'general_evidence': refs, 'files': rows,
    }


def markdown(report):
    summary = report['summary']
    lines = ['# Matriu executiva SIF: fonts pendents i revisió per fitxer', '',
             'Inventari offline de 88 fitxers, sense connexió, execució, seeds o ledger. '
             'Reutilitza el manifest estructural existent; no és un executor ni una nova anàlisi SQL.', '',
             f"Snapshot inicial: {report['snapshot_tables']} taules i {report['snapshot_ledger_rows']} migracions al ledger. "
             f"Fitxers amb DROP: {summary['files_with_drop']}; DML persistent: {summary['files_with_persistent_data_writes']}; "
             f"triggers: {summary['files_with_trigger_definitions']}; DDL dinàmic: {summary['files_with_dynamic_ddl']}. "
             f"Routing de revisió encara no acreditat per a {summary['files_without_accredited_review_routing']} fitxers.", '',
             '**Prefix canònic original autoritzat: 0.** El primer pendent conté DROP CHECK. '
             'No es pot saltar ni registrar-ne només fragments. La modalitat acotada del mateix runner '
             'suporta els primers37 en laboratori: governança buida, additius i backfill tècnic d’identitats; '
             '15/16/18 només substitucions dels cinc triggers autoritzats per EXEC17, sense DROP CHECK/TABLE o UPDATE de declaracions. '
             '21 crea traces immutables sense DROP;22–24/26 són additius,25 pot ser no-op amb vuit CHECKs encara diferits al88;27–37 són onze CREATE comercials sense backfill. '
             'Per sobre de14 el destí és exclusivament un laboratori aïllat. No acredita el destí actual ni els51 restants. '
             'El conjunt continua sense autorització d’aplicació real.', '',
             'Presència inicial no acredita equivalència física, dependències completes o represa. '
             'El propietari funcional UNKNOWN requereix acreditació; el routing documentat tampoc autoritza aplicar.', '',
             '| Pas | Font canònica completa | Efectes inventariats | Routing acreditat | DDL prèviament declarat |',
             '| --- | --- | --- | --- | --- |']
    for row in report['files']:
        effects = row['effects_from_existing_inventory']
        tables = sorted({x['table'] for x in effects['direct_structure_objects'] + effects['literal_prepared_structure_objects']})
        bits = [', '.join(tables)] if tables else []
        if effects['drop_operations']: bits.append('DROP:' + str(effects['drop_operations']))
        if effects['persistent_data_write_targets']: bits.append('DML:' + ', '.join(effects['persistent_data_write_targets']))
        if effects['trigger_definitions']: bits.append('triggers:' + str(len(effects['trigger_definitions'])))
        if effects['dynamic_ddl']: bits.append('DDL dinàmic')
        owners = ', '.join(x.get('route', 'UNKNOWN') for x in row['review_owner_routing'])
        dependencies = '; '.join(x['table'] + ': ' + x['state'] for x in row['declared_ddl_prerequisites']) or 'Revisar font completa'
        source = row['canonical_full_file']
        lines.append(f"| {row['step']} | [{row['migration_file']}](../../{source['path']}) | {'; '.join(bits) or 'Veure font completa'} | {owners} | {dependencies} |")
    lines += ['', '## Precondicions i recuperació', '',
              'Cada fitxer necessita inventari actual, prova d’equivalència, dades compatibles, '
              'guards canònics i autorització dels efectes complets. MySQL DDL fa commits implícits: '
              'una interrupció no implica rollback. El lock del runner només serialitza runners.', '',
              'Després d’un error: conservar el diagnòstic privat; aturar el procés; capturar estat de lectura '
              'de tots els objectes/dades del fitxer i ledger; revisar amb el propietari. '
              'No repetir DROP/UPDATE/CREATE, reparar dades o marcar aplicat manualment. '
              'La recuperació de tots 88 fitxers encara no s’ha assajat.', '',
              '## Casos que exigeixen una revisió específica', '']
    for row in report['files']:
        if row['file_specific_review']:
            lines.append('**`' + row['migration_file'] + '`**')
            lines.append('')
            for note in row['file_specific_review']:
                lines.append('- ' + note)
            lines.append('')
    lines += ['[Procediment del compositor](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md). '
              'Sense migració real, adopció del ledger o certificació global.', '']
    return '\n'.join(lines)


def write_new(path, raw):
    # Metadata only; refuse replacement to preserve review provenance.
    target = Path(path)
    if target.is_symlink():
        raise Stop('OUTPUT_SYMLINK_REFUSED')
    with target.open('x', encoding='utf8') as stream:
        stream.write(raw)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--checkout', type=Path, default=REPO)
    parser.add_argument('--reviewed-plan', type=Path)
    parser.add_argument('--expected-plan-sha256')
    parser.add_argument('--out-report', type=Path)
    parser.add_argument('--out-matrix', type=Path)
    args = parser.parse_args()
    try:
        for target in (args.out_report, args.out_matrix):
            if target is not None and (target.exists() or target.is_symlink()):
                raise Stop('REVIEW_OUTPUT_ALREADY_EXISTS')
        if args.out_report is not None and args.out_matrix is not None and args.out_report.resolve() == args.out_matrix.resolve():
            raise Stop('OUTPUT_PATHS_COLLIDE')
        report = compose(args.checkout, args.reviewed_plan, args.expected_plan_sha256)
        if args.out_report is not None:
            write_new(args.out_report, json.dumps(report, ensure_ascii=False, indent=2) + '\n')
        if args.out_matrix is not None:
            write_new(args.out_matrix, markdown(report))
        print(json.dumps({'ok': True, 'files': report['canonical_files'], **report['summary'],
                          'current_authorized_canonical_prefix': 0, 'application_allowed': False}))
        return 0
    except (Stop, OSError, ValueError, KeyError, TypeError, RuntimeError):
        print(json.dumps({'ok': False, 'code': 'SIF_EFFECT_MATRIX_BLOCKED_REVIEW_INPUTS'}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
