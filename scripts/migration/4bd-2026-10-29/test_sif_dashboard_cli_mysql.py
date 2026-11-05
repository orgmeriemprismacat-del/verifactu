#!/usr/bin/env python3
"""Adapt a completed C23 legacy dashboard case to the existing public CLI90 test.

Only the canonical-case validator differs. The real PHP CLI executor, named
container lifecycle and all-table preservation collector are reused unchanged.
"""
from __future__ import annotations
import argparse
import json
import os
from pathlib import Path
import uuid

import test_sif_dashboard_ordinary_mysql as dashboard
import test_sif_baseline_checks_cli_mysql as cli

prior = dashboard.prior
need, sha, save = dashboard.need, dashboard.sha, dashboard.save


def prepare(folder, canonical_folder):
    folder = prior.private_path(folder)
    canonical_folder, original = dashboard.load_case(canonical_folder)
    need(original['profile'] == 'legacy', 'COMPLETED_C23_LEGACY_PROFILE_REQUIRED')
    native_file = canonical_folder / 'native-final-result.json'
    need(native_file.is_file(), 'COMPLETED_C23_NATIVE_RESULT_REQUIRED')
    native = json.loads(native_file.read_text())
    staged = original.get('case_kind') == 'C23_STAGED_RECOVERY_V1'
    if staged:
        need(native.get('format') == 'STAGED_RECOVERY_V1' and native['status'] == 'PASS'
             and native['prior_R1_native_exit'] == 255 and native['R1_full_pass_claimed'] is False
             and native['natural82_and145_origin_verified_from_R1'] is True
             and native['initial_recovery_real_ledger_rows'] == 145 and native['retained_R1_exact88_check_count'] == 1
             and native['new_R2_dashboard88_add_calls'] == 7 and native['total_R1_R2_dashboard88_add_calls'] == 8
             and native['final_ledger_count'] == 148, 'EXPLICIT_R1_FAILED_PREFIX_R2_STAGED_RECOVERY_REQUIRED')
        for key in ('prior_R1_case', 'prior_R1_failure', 'closed_test_patch'):
            need(sha(prior.private_path(original[key])) == original[key + '_sha256'], 'STAGED_R1_BINDING_CHANGED')
        need(native['prior_R1_case_sha256'] == original['prior_R1_case_sha256']
             and native['prior_R1_failure_evidence_sha256'] == original['prior_R1_failure_sha256'],
             'STAGED_NATIVE_R1_ORIGIN_NOT_MATCHED')
    else:
        need(native['status'] == 'PASS' and native['profile'] == 'legacy'
             and native['natural82_created_by_runner'] is True and native['natural145_created_by_runner'] is True
             and native['ordinary25_new_record'] is True and native['ordinary25_create_calls'] == 0
             and native['ordinary88_add_calls'] == 8 and native['final_ledger_count'] == 148,
             'ACTUAL_C23_NATURAL82_ORDINARY25_NATURAL145_ORDINARY88_FINAL148_REQUIRED')
    info = dashboard.baseline.verify_container(original)
    need(not info['State']['Running'] and info['State']['ExitCode'] == 0, 'ACTUAL_C23_NATIVE_EXIT0_REQUIRED')
    receipts = []
    for path in canonical_folder.glob('collect-*/evidence.json'):
        value = json.loads(path.read_text())
        if value.get('status') == 'PASS' and value.get('profile') == 'legacy' \
                and value.get('private_case_sha256') == sha(canonical_folder / 'case.json') \
                and value.get('private_native_result_sha256') == sha(native_file):
            receipts.append(path)
    need(len(receipts) == 1, 'ONE_C23_LEGACY_COLLECTOR_PASS_REQUIRED')
    db = prior.connection(original['lab'], original['schema'])
    keys = dashboard.baseline.primary_keys(db)
    before = {'keys': keys, 'cells': dashboard.baseline.data_state(db, keys),
              'structure': dashboard.baseline.structure_state(db), 'checks': dashboard.baseline.check_state(db),
              'counts': prior.schema_counts(db)}
    need(len(keys) == 169 and before['counts']['checks'] == 192
         and before['cells']['sif_schema_migration']['rows'] == 148
         and sum(v['rows'] for v in before['cells'].values()) == 149,
         'EXACT_C23_FINAL169_TABLE192_CHECK149_ROW_STATE_REQUIRED')
    db.close()
    folder.mkdir(mode=0o700, exist_ok=False)
    baseline_file = save(folder / 'before-private.json', before)
    source_pins = original['pins'] | {str(Path(__file__).resolve()): sha(__file__),
                                    str(Path(cli.__file__).resolve()): sha(cli.__file__)}
    script = prior.write_text(folder / 'native-cli.php', cli.PHP)
    inputs = {'repo': str(dashboard.REPO), 'folder': str(folder), 'schema': original['schema'],
              'socket': original['lab']['socket'], 'uuid': original['lab']['uuid'], 'pins': source_pins,
              'plan': str(dashboard.PLAN), 'plan_sha256': sha(dashboard.PLAN)}
    input_file = save(folder / 'input.json', inputs)
    case = {'schema': original['schema'], 'lab': original['lab'], 'pins': source_pins,
            'baseline': str(baseline_file), 'baseline_sha256': sha(baseline_file),
            'input': str(input_file), 'input_sha256': sha(input_file), 'php': str(script), 'php_sha256': sha(script),
            'container_name': 'migration-dashboard23-public-cli-' + uuid.uuid4().hex[:12],
            'canonical_case': str(canonical_folder / 'case.json'),
            'canonical_case_sha256': sha(canonical_folder / 'case.json')}
    save(folder / 'case.json', case)
    save(folder / 'canonical-dashboard23-proof-binding.json', {'collector_private': str(receipts[0]),
         'collector_sha256': sha(receipts[0]), 'canonical_case_sha256': case['canonical_case_sha256'],
         'actual_native_exit': 0, 'source_profile': 'C23_LEGACY_INITIAL95',
         'source_case_protocol': 'STAGED_RECOVERY_V1' if staged else 'C23_FULL_NATIVE_V1',
         'R1_full_pass_claimed': False if staged else None,
         'all169_before_total_rows': 149,
         'original95_business_data_restored': False})
    return {'status': 'PREPARED_SELECT_ONLY', 'case_private': str(folder / 'case.json'), 'pin_count': len(source_pins)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('action', choices=('prepare', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--canonical-case-private')
    args = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_DASHBOARD23') == 'YES', 'EXPLICIT_ISOLATED_C23_CLI_OPT_IN_REQUIRED')
    if args.action == 'prepare':
        need(args.canonical_case_private is not None, 'EXACT_COMPLETED_C23_CANONICAL_CASE_REQUIRED')
        result = prepare(args.case_private, args.canonical_case_private)
    else:
        result = (cli.launch if args.action == 'launch' else cli.collect)(args.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
