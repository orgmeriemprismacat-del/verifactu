#!/usr/bin/env python3
"""Explicit C23 staged continuation of a retained real145/one-CHECK R1.

R1 remains a failed instrumentation attempt. Verify its exact natural ledger,
unchanged source/runtime, original cells and closed test-only corrections; use
the existing canonical runner for the remaining seven ADDs and sources89/90.
No fake ledger, restore, repair SQL or alternate migration executor.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import tempfile
import uuid

import test_sif_dashboard_ordinary_mysql as dashboard
from test_private_four_db_support import ordered_readback

prior, baseline = dashboard.prior, dashboard.baseline
REPO, BASE, PLAN, LAB = dashboard.REPO, dashboard.BASE, dashboard.PLAN, dashboard.LAB
need, sha, save, docker = dashboard.need, dashboard.sha, dashboard.save, dashboard.docker
FAILED_ASSERT = 'SIMULATED_CHECK_PREFIX_REGRESSION_MUST_STOP_BEFORE_NEXT_ADD'
FIRST_CHECK = 'chk_sif_panel_notification_severity'
_marker = "prove(preg_match('/^migration_lab_c23_"
need(dashboard.PHP.count(_marker) == 1, 'EXACT_DASHBOARD_OBSERVER_ANCHOR_REQUIRED')
PHP = dashboard.PHP.split(_marker)[0] + r'''
prove(preg_match('/^migration_lab_c23_legacy_[a-f0-9]{32}$/D',$input['schema'])===1,'EXACT_RETAINED_C23_LEGACY_REQUIRED');
$db=new DashboardPdo($input);$db->pin();
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid']&&$db->query('SELECT VERSION()')->fetchColumn()==='8.0.40'
 &&$db->query('SELECT DATABASE()')->fetchColumn()===$input['schema'],'EXACT_C23_RECOVERY_CONTEXT_REQUIRED');
$actual=$db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_KEY_PAIR);
prove(count($actual)===145&&$actual==$input['canonical145'],'ACTUAL_NATURAL145_LEDGER_MUST_MATCH_R1_CLOSED_SOURCES');
$count=fn()=>(int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn();
$ledger=fn()=>$db->query('SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
$ledger145=$ledger();$runner=new MigrationRunner($input['repo'].'/sif/database');
$file88=$input['repo'].'/sif/database/migrations/'.Dashboard::RECONCILIATION_MIGRATION;
$guard=new Dashboard();$remaining=$guard->ordinaryExecutionStatements($db,$file88);
prove(count($remaining)===7,'CANONICAL_GUARD_MUST_QUALIFY_EXACT_FIRST_CHECK_AND7_REMAINING_ADDS');
foreach($remaining as$sql)prove(!str_contains($sql,'`chk_sif_panel_notification_severity`'),'FIRST_COMMITTED88_ADD_MUST_NOT_REPEAT');
// This observer map records an independently qualified committed R1 effect;
// it is not a database ledger and causes no SQL or extra migration record.
$db->dashboardAdds=array_fill_keys($input['retained_first88_names'],true);
prove(array_keys($db->dashboardAdds)===['chk_sif_panel_notification_severity'],'ONE_RETAINED_R1_CHECK_REQUIRED');
$db->stage='ORDINARY88_RESUME';$stop88=blocked(fn()=>$runner->migrate($db));
prove($stop88==='STOP_AFTER_CANONICAL88_BEFORE89'&&count($db->dashboardAdds)===8&&count($db->newRecords)===1&&$count()===146,'REMAINING7_ADDS_MUST_RECORD146_THROUGH_CANONICAL_RUNNER');
$ledger146=$ledger();prove(array_values(array_filter($ledger146,fn($r)=>$r['MIGRATION_FILE']!==Dashboard::RECONCILIATION_MIGRATION))===$ledger145,'ALL_REAL145_CELLS_TIMESTAMPS_MUST_SURVIVE_SOURCE88');
durable('recovery-natural146-after-source88-private.json',$ledger146);
$db->stage='REGISTERED88_REPLAY';$registered=blocked(fn()=>$runner->migrate($db));
prove($registered==='STOP_BEFORE_PENDING89_DDL'&&isset($db->dashboardPost['REGISTERED88_REPLAY'][Dashboard::MIGRATION],$db->dashboardPost['REGISTERED88_REPLAY'][Dashboard::RECONCILIATION_MIGRATION])
 &&$ledger()===$ledger146,'REGISTERED25_AND88_MUST_PHYSICALLY_REQUALIFY_ACTUAL_RECORDS');
$db->stage='ORDINARY89_RESUME';$stop89=blocked(fn()=>$runner->migrate($db));
prove($stop89==='STOP_AFTER_CANONICAL89_RECORD_BEFORE90'&&$db->capacityAlters===1&&$count()===147,'SOURCE89_MUST_QUALIFY_AND_RECORD147');
$args=[$db,$input['plan'],$input['plan_sha256'],$input['schema'],$input['uuid'],90];
$db->stage='PREFIX90';$r=$runner->planStructurePrefix(...$args);durable('recovery-prefix90-review.json',$r);
$complete=$runner->migrateStructurePrefix(...[...$args,$r,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($complete['newly_registered']===1&&$db->baselineGroups===19&&count($db->baselineNames)===52&&$count()===148,'SOURCE90_MUST_COMPLETE148_WITH52_CHECKS');
$db->stage='PREFIX90_REPLAY';$old=[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)];$db->fullPlans=0;
$replay=$runner->migrateStructurePrefix(...[...$args,$r,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($replay['newly_registered']===0&&$old===[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)]&&$db->fullPlans===2
 &&array_keys($db->postflights)===array_keys($r['review_binding']['selected_files']),'RECOVERY_REPLAY_MUST_BE_ZERO_EXEC_INSERT_PREPARE_WITH90_PHYSICAL_POSTFLIGHTS');
$db->stage='ORDINARY148_REPLAY';$stop148=blocked(fn()=>$runner->migrate($db));
prove($stop148==='STOP_BEFORE_ANY_SEED_SQL'&&$db->seedTripwires===1&&isset($db->dashboardPost['ORDINARY148_REPLAY'][Dashboard::MIGRATION],$db->dashboardPost['ORDINARY148_REPLAY'][Dashboard::RECONCILIATION_MIGRATION]),'FINAL_REGISTERED_DASHBOARD_EFFECTS_MUST_QUALIFY_BEFORE_SEED_SQL');
$final=(new Baseline())->inspect($db);prove($final['present_count']===53&&$final['missing_count']===0&&count($db->newRecords)===3,'RECOVERY_FINAL53_AND_ONLY3_NEW_CANONICAL_RECORDS_REQUIRED');$db->pin();
$result=['format'=>'STAGED_RECOVERY_V1','status'=>'PASS','profile'=>'legacy','assertions'=>$assertions,
 'prior_R1_status'=>'FAIL_INSTRUMENTATION_ASSERTION','prior_R1_native_exit'=>255,'R1_full_pass_claimed'=>false,
 'natural82_and145_origin_verified_from_R1'=>true,'initial_recovery_real_ledger_rows'=>145,'retained_R1_exact88_check_count'=>1,
 'new_R2_dashboard88_add_calls'=>7,'total_R1_R2_dashboard88_add_calls'=>8,'new_R2_canonical_records'=>array_keys($db->newRecords),
 'registered25_88_exact_replay_stop'=>$registered,'source88_stop'=>$stop88,'source89_stop'=>$stop89,'final_registered_stop_before_seed_sql'=>$stop148,
 'final_ledger_count'=>148,'bounded90_replay_new_records'=>0,'bounded90_replay_exec_or_insert_prepare'=>0,'bounded90_replay_full_plans'=>$db->fullPlans,
 'bounded90_replay_physical_postflights'=>count($db->postflights),'ordinary_success_return_claimed'=>false,'seed_sql_executed'=>false,
 'production_php_or148_sql_changed'=>false,'closed_test_patch_sha256'=>$input['closed_test_patch_sha256'],
 'prior_R1_case_sha256'=>$input['prior_R1_case_sha256'],'prior_R1_failure_evidence_sha256'=>$input['prior_R1_failure_evidence_sha256']];
durable('native-final-result.json',$result);echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def verify_patch(path, old_case):
    path = prior.private_path(path); patch = json.loads(path.read_text())
    current_path = Path(dashboard.__file__).resolve()
    current = current_path.read_text(); reconstructed = current
    need(len(patch['changes']) == 2 and sha(current_path) == patch['new_sha256'], 'EXACT_TWO_TEST_ONLY_PATCHES_REQUIRED')
    for item in reversed(patch['changes']):
        need(reconstructed.count(item['new']) == 1, 'CLOSED_PATCH_NEW_ANCHOR_NOT_UNIQUE')
        reconstructed = reconstructed.replace(item['new'], item['old'], 1)
    need(hashlib.sha256(reconstructed.encode()).hexdigest() == patch['old_sha256']
         == old_case['pins'][str(current_path)], 'CLOSED_REVERSE_PATCH_DOES_NOT_RECONSTRUCT_EXACT_R1_BYTES')
    need(sha(patch['old_private_source']) == patch['old_sha256'], 'EXACT_PRIVATE_R1_HARNESS_ARCHIVE_REQUIRED')
    return path, patch


def prepare(folder, prior_folder, patch_path):
    folder, prior_folder = prior.private_path(folder), prior.private_path(prior_folder)
    old = json.loads((prior_folder / 'case.json').read_text())
    need(old['profile'] == 'legacy' and old['lab'] == LAB and re.fullmatch(r'migration_lab_c23_legacy_[a-f0-9]{32}', old['schema']), 'EXACT_RETAINED_R1_LEGACY_CONTEXT_REQUIRED')
    patch_path, patch = verify_patch(patch_path, old)
    changed = {str(Path(dashboard.__file__).resolve())}
    need(all(sha(p) == h for p, h in old['pins'].items() if p not in changed), 'R1_RUNTIME_OR_SOURCE_CLOSURE_CHANGED')
    for key in ('php', 'input', 'baseline', 'fixture'):
        need(sha(prior.private_path(old[key])) == old[key + '_sha256'], 'IMMUTABLE_R1_PRIVATE_INPUT_CHANGED')
    failure_path = prior_folder / 'failure-evidence.json'; failure = json.loads(failure_path.read_text())
    need(failure['status'] == 'FAIL' and failure['actual_native_exit'] == 255
         and failure['failed_assertion'] == FAILED_ASSERT and failure['real_ledger_rows'] == 145,
         'ACTUAL_SEALED_KNOWN_R1_INSTRUMENTATION_FAILURE_REQUIRED')
    native_origin = json.loads((prior_folder / 'natural145-ledger-private.json').read_text())
    need(len(native_origin) == 145 and (prior_folder / 'natural82-ledger-private.json').is_file()
         and (prior_folder / 'natural83-after-ordinary25-private.json').is_file(), 'NATURAL_R1_82_83_145_ORIGIN_FILES_REQUIRED')
    original_before = json.loads(Path(old['baseline']).read_text())
    canonical = json.loads(Path(old['input']).read_text())['canonical']; pending = json.loads(PLAN.read_text())['files']
    expected145 = {k: v for k, v in canonical.items() if k not in {r['migration_file'] for r in pending[87:]}}
    db = prior.connection(LAB, old['schema'])
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        need({r['MIGRATION_FILE']: r['SHA256'] for r in cur.fetchall()} == expected145, 'ACTUAL_CANONICAL145_LEDGER_IDENTITY_REQUIRED')
    need(dashboard.infrastructure.projected_cells(db, original_before, exclude_pending=True) == original_before['cells'], 'R1_ORIGINAL58_CELLS_TIMESTAMPS_OR_ORIGINAL95_TABLE_DATA_CHANGED')
    counters = prior.catalog_counter(db)
    need(all(counters.get(k) == v for k, v in original_before['counters'].items()), 'R1_ORIGINAL_COUNTER_CHANGED')
    checks = baseline.check_state(db)
    family_checks = [r for r in checks if r['TABLE_NAME'] in dashboard.full.FAMILY]
    need(len(family_checks) == 1 and family_checks[0]['CONSTRAINT_NAME'] == FIRST_CHECK and family_checks[0]['ENFORCED'] == 'YES', 'EXACT_RETAINED_FIRST88_CHECK_REQUIRED')
    keys = baseline.primary_keys(db); columns = dashboard.infrastructure.original_columns(db)
    before = {'keys': keys, 'columns': columns, 'cells': baseline.data_state(db, keys), 'counters': counters,
              'checks': checks, 'counts': prior.schema_counts(db), 'original_R1_baseline': old['baseline'],
              'original_R1_baseline_sha256': old['baseline_sha256']}
    need(len(keys) == 169 and before['cells']['sif_schema_migration']['rows'] == 145
         and sum(v['rows'] for v in before['cells'].values()) == 146, 'ONLY_REAL145_AND_SINGLETON_STATE_MAY_BE_RESUMED')
    db.close(); folder.mkdir(mode=0o700, exist_ok=False)
    before_path = save(folder / 'before-private.json', before)
    pins = {p: sha(p) for p in old['pins']} | {str(Path(__file__).resolve()): sha(__file__)}
    script = prior.write_text(folder / 'native.php', PHP)
    inputs = {'repo': str(REPO), 'profile': 'legacy', 'schema': old['schema'], 'socket': LAB['socket'], 'uuid': LAB['uuid'],
        'private_dir': str(folder), 'plan': str(PLAN), 'plan_sha256': sha(PLAN), 'pins': pins,
        'baseline': str(before_path), 'baseline_sha256': sha(before_path), 'canonical': canonical, 'canonical145': expected145,
        'retained_first88_names': [FIRST_CHECK], 'capacity_file': str(REPO / 'sif/database/migrations' / dashboard.infrastructure.CAPACITY),
        'closed_test_patch_sha256': sha(patch_path), 'prior_R1_case_sha256': sha(prior_folder / 'case.json'),
        'prior_R1_failure_evidence_sha256': sha(failure_path)}
    input_path = save(folder / 'input.json', inputs)
    case = {'case_kind': 'C23_STAGED_RECOVERY_V1', 'profile': 'legacy', 'schema': old['schema'], 'lab': LAB,
        'pins': pins, 'php': str(script), 'php_sha256': sha(script), 'input': str(input_path), 'input_sha256': sha(input_path),
        'baseline': str(before_path), 'baseline_sha256': sha(before_path), 'fixture': old['fixture'], 'fixture_sha256': old['fixture_sha256'],
        'prior_R1_case': str(prior_folder / 'case.json'), 'prior_R1_case_sha256': sha(prior_folder / 'case.json'),
        'prior_R1_failure': str(failure_path), 'prior_R1_failure_sha256': sha(failure_path),
        'closed_test_patch': str(patch_path), 'closed_test_patch_sha256': sha(patch_path),
        'container_name': 'migration-dashboard23-recovery-' + uuid.uuid4().hex[:12]}
    save(folder / 'case.json', case)
    return {'status': 'STAGED_RECOVERY_PREPARED_SELECT_ONLY', 'case_private': str(folder / 'case.json'), 'pin_count': len(pins)}


def load_case(folder):
    folder, case = dashboard.load_case(folder)
    need(case['case_kind'] == 'C23_STAGED_RECOVERY_V1', 'EXPLICIT_STAGED_RECOVERY_CASE_REQUIRED')
    for key in ('prior_R1_case', 'prior_R1_failure', 'closed_test_patch'):
        need(sha(prior.private_path(case[key])) == case[key + '_sha256'], 'CLOSED_R1_RECOVERY_BINDING_CHANGED')
    return folder, case


def launch(folder):
    folder, case = load_case(folder)
    need(not (folder / 'launch.json').exists(), 'ALREADY_LAUNCHED_NO_AUTOMATIC_RETRY')
    need(shutil.disk_usage(BASE).free > 2_500_000_000, 'REQUIRES2_5GB_FREE_BEFORE_PHP')
    need(len(docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()) < 2, 'TWO_PHP_SLOTS_BUSY')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(LAB, case['schema'])
    need(baseline.data_state(db, before['keys']) == before['cells'] and baseline.check_state(db) == before['checks'], 'RETAINED145_PARTIAL_CHECK_PRESTATE_CHANGED')
    db.close()
    docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
        '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly', '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE),
        'verifactu-php:8.4', 'php', case['php'], case['input']])
    info = baseline.verify_container(case); save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'], 'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_DURABLE_STAGED_RECOVERY', 'container_name': case['container_name']}


def collect(folder):
    folder, case = load_case(folder); info = baseline.verify_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder)); attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False); prior.write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'ACTUAL_RECOVERY_NATIVE_EXIT_NONZERO')
    native_file = folder / 'native-final-result.json'; native = json.loads(logs.stdout)
    need(native == json.loads(native_file.read_text()) and native['format'] == 'STAGED_RECOVERY_V1', 'ATOMIC_STAGED_NATIVE_RESULT_DIFFERS')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(LAB, case['schema'])
    skip = [(r['migration_file'],) for r in json.loads(PLAN.read_text())['files'][87:]]
    after = {table: ordered_readback(db, table, key, skip if table == 'sif_schema_migration' else ()) for table, key in before['keys'].items()}
    need(after == before['cells'], 'ALL_REAL145_CELLS_TIMESTAMPS_OR169_TABLE_ROWS_CHANGED')
    original = json.loads(Path(before['original_R1_baseline']).read_text())
    need(sha(before['original_R1_baseline']) == before['original_R1_baseline_sha256']
         and dashboard.infrastructure.projected_cells(db, original, exclude_pending=True) == original['cells'], 'ORIGINAL_R1_SOURCE58_AND95_TABLE_CELLS_CHANGED')
    counters = prior.catalog_counter(db); need(all(counters.get(k) == v for k, v in before['counters'].items()), 'RETAINED_TABLE_COUNTER_CHANGED')
    counts = prior.schema_counts(db); need(counts == {'tables': 169, 'columns': 2220, 'indexes_distinct_per_table': 669, 'indexed_columns': 966, 'foreign_keys': 215, 'checks': 192}, 'FINAL_FULL_STRUCTURE_COUNTS_DIFFER')
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        need({r['MIGRATION_FILE']: r['SHA256'] for r in cur.fetchall()} == json.loads(Path(case['input']).read_text())['canonical'], 'FINAL_CANONICAL148_IDENTITY_DIFFERS')
    db.close(); load_case(folder)
    patch = json.loads(Path(case['closed_test_patch']).read_text())
    result = {'format': 'STAGED_RECOVERY_V1', 'status': 'PASS', 'profile': 'legacy', 'actual_docker_exit': 0, 'actual_collector_completed': True,
        'R1_status': 'FAIL_INSTRUMENTATION_ASSERTION', 'R1_actual_native_exit': 255, 'R1_full_pass_claimed': False,
        'natural82_83_145_verified_from_R1': True, 'initial_R2_actual_ledger_rows': 145, 'retained_R1_exact_check_count': 1,
        'R2_new_dashboard88_adds': 7, 'total_R1_R2_dashboard88_adds': 8, 'final_ledger_rows': 148, 'final_total_rows': 149,
        'all_real145_and_original58_cells_timestamps_and_original_table_rows_counters_preserved': True,
        'all_runtime_and148_sql_unchanged_between_R1_R2': True, 'closed_test_only_changes': patch,
        'runtime_pins_stable_before_after_R2': True, 'pin_count': len(case['pins']), 'final_schema_counts': counts,
        'prior_R1_case_sha256': case['prior_R1_case_sha256'], 'prior_R1_failure_evidence_sha256': case['prior_R1_failure_sha256'],
        'private_case_sha256': sha(folder / 'case.json'), 'private_native_result_sha256': sha(native_file),
        'seeds_fiscal_activation_or_protected_database_sql_executed': False, 'full_original95_data_loaded_or_certified': False, 'native': native}
    proof = save(attempt / 'evidence.json', result)
    return {'status': 'PASS', 'format': 'STAGED_RECOVERY_V1', 'evidence_private': str(proof), 'evidence_sha256': sha(proof)}


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('action', choices=('prepare', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--prior-case-private'); p.add_argument('--closed-test-patch-private'); a = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_DASHBOARD23') == 'YES', 'EXPLICIT_C23_STAGED_RECOVERY_OPT_IN_REQUIRED')
    if a.action == 'prepare':
        need(a.prior_case_private is not None and a.closed_test_patch_private is not None, 'EXACT_R1_AND_CLOSED_PATCH_REQUIRED')
        result = prepare(a.case_private, a.prior_case_private, a.closed_test_patch_private)
    else:
        result = (launch if a.action == 'launch' else collect)(a.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
