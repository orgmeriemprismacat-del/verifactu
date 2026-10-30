#!/usr/bin/env python3
"""C22 case adapter for the existing durable positive public CLI90 test.

Requires the completed real58->146->ordinary147->148 case and its collector
receipt. Reuses the existing PHP/CLI executor and preservation collector.
No original business data, restore, migration-ledger repair or seed.
"""
from __future__ import annotations
import argparse
import json
import os
from pathlib import Path
import uuid

import test_sif_capacity_ordinary_mysql as capacity
import test_sif_baseline_checks_cli_mysql as cli

prior = capacity.prior
need, sha, save = capacity.need, capacity.sha, capacity.save


def prepare(folder, canonical_folder):
    folder = prior.private_path(folder)
    canonical_folder, original = capacity.load_case(canonical_folder)
    native_file = canonical_folder / 'native-final-result.json'
    need(native_file.is_file(), 'COMPLETED_C22_CANONICAL_NATIVE_REQUIRED')
    native = json.loads(native_file.read_text())
    need(native['status'] == 'PASS' and native['naturally_created_prefix88_count'] == 146
         and native['ordinary_capacity_after'] == 147 and native['final_canonical_count'] == 148,
         'ACTUAL_C22_CANONICAL146_ORDINARY147_FINAL148_REQUIRED')
    info = capacity.baseline.verify_container(original)
    need(not info['State']['Running'] and info['State']['ExitCode'] == 0, 'ACTUAL_C22_NATIVE_EXIT0_REQUIRED')
    receipts = []
    for path in canonical_folder.glob('collect-*/evidence.json'):
        value = json.loads(path.read_text())
        if value.get('status') == 'PASS' and value.get('private_case_sha256') == sha(canonical_folder / 'case.json') \
                and value.get('private_native_result_sha256') == sha(native_file):
            receipts.append(path)
    need(len(receipts) == 1, 'ONE_SUCCESSFUL_C22_CANONICAL_COLLECTOR_RECEIPT_REQUIRED')
    db = prior.connection(original['lab'], original['schema'])
    keys = capacity.baseline.primary_keys(db)
    before = {'keys': keys, 'cells': capacity.baseline.data_state(db, keys),
              'structure': capacity.baseline.structure_state(db), 'checks': capacity.baseline.check_state(db),
              'counts': prior.schema_counts(db)}
    need(len(keys) == 169 and before['counts']['checks'] == 192
         and before['cells']['sif_schema_migration']['rows'] == 148
         and sum(v['rows'] for v in before['cells'].values()) == 149,
         'EXACT_C22_169_TABLE192_CHECK149_ROW_STATE_REQUIRED')
    db.close()
    folder.mkdir(mode=0o700, exist_ok=False)
    baseline_file = save(folder / 'before-private.json', before)
    source_pins = original['pins'] | {str(Path(__file__).resolve()): sha(__file__),
                                    str(Path(cli.__file__).resolve()): sha(cli.__file__)}
    script = prior.write_text(folder / 'native-cli.php', cli.PHP)
    inputs = {'repo': str(capacity.REPO), 'folder': str(folder), 'schema': original['schema'],
              'socket': original['lab']['socket'], 'uuid': original['lab']['uuid'], 'pins': source_pins,
              'plan': str(capacity.PLAN), 'plan_sha256': sha(capacity.PLAN)}
    input_file = save(folder / 'input.json', inputs)
    case = {'schema': original['schema'], 'lab': original['lab'], 'pins': source_pins,
            'baseline': str(baseline_file), 'baseline_sha256': sha(baseline_file),
            'input': str(input_file), 'input_sha256': sha(input_file), 'php': str(script), 'php_sha256': sha(script),
            'container_name': 'migration-capacity22-public-cli-' + uuid.uuid4().hex[:12],
            'canonical_case': str(canonical_folder / 'case.json'),
            'canonical_case_sha256': sha(canonical_folder / 'case.json')}
    save(folder / 'case.json', case)
    save(folder / 'canonical-c22-proof-binding.json', {'collector_private': str(receipts[0]),
         'collector_sha256': sha(receipts[0]), 'canonical_case_sha256': case['canonical_case_sha256'],
         'actual_canonical_native_exit': 0, 'all169_before_total_rows': 149,
         'canonical_fixture_source95_business_data_restored': False})
    return {'status': 'PREPARED_SELECT_ONLY', 'case_private': str(folder / 'case.json'), 'pin_count': len(source_pins)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('action', choices=('prepare', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--canonical-case-private')
    args = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_CAPACITY22') == 'YES', 'EXPLICIT_C22_ISOLATED_CLI_TEST_OPT_IN_REQUIRED')
    if args.action == 'prepare':
        need(args.canonical_case_private is not None, 'EXACT_COMPLETED_C22_CANONICAL_CASE_REQUIRED')
        result = prepare(args.case_private, args.canonical_case_private)
    else:
        # These existing functions validate frozen pins, local closed lab,
        # actual named-container exit and every table/ledger cell unchanged.
        result = (cli.launch if args.action == 'launch' else cli.collect)(args.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
