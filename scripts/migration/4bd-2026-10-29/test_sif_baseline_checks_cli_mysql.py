#!/usr/bin/env python3
"""Durable positive public CLI90 replay of an already accredited lab148.

Requires the completed canonical increment case. No restore, alternate SQL
executor, seed or ledger repair; all169 tables and148 ledger rows are compared.
"""
from __future__ import annotations
import argparse
import json
import os
from pathlib import Path
import shutil
import tempfile
import uuid

import test_sif_baseline_checks_increment_mysql as increment

prior = increment.prior
need, sha, save, docker = increment.need, increment.sha, increment.save, increment.docker
REPO, BASE = increment.REPO, increment.BASE

PHP = r'''<?php
declare(strict_types=1);
umask(0077);
$in=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $in['repo'].'/sif/src/autoload.php';
function need(bool $yes,string $reason):void {if(!$yes)throw new RuntimeException($reason);}
function pins():void {global $in;foreach($in['pins']as$p=>$s)need(hash_file('sha256',$p)===$s,'CLI_FROZEN_INPUT_CHANGED');}
function store(string $name,array $value):void {
 global $in;$path=$in['folder'].'/'.$name;need(!file_exists($path),'NEW_CLI_PROOF_REQUIRED');
 $tmp=tempnam($in['folder'],'.proof-');chmod($tmp,0600);$f=fopen($tmp,'wb');$raw=json_encode($value,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 need(fwrite($f,$raw)===strlen($raw)&&fflush($f),'CLI_PROOF_WRITE_FAILED');if(function_exists('fsync'))fsync($f);fclose($f);need(link($tmp,$path),'CLI_PROOF_PUBLISH_FAILED');unlink($tmp);
}
function run(array $arguments,string $label,int $expected):array {
 global $in;pins();$env=getenv();$env['SIF_ENV']='test';$env['SIF_DB_DSN']='mysql:unix_socket='.$in['socket'].';dbname='.$in['schema'].';charset=utf8mb4';$env['SIF_DB_USER']='root';$env['SIF_DB_PASSWORD']='';
 $cmd=[PHP_BINARY,$in['repo'].'/sif/scripts/apply-structure-migration-prefix.php',...$arguments];
 $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);need(is_resource($p),'PUBLIC_CLI_START_FAILED');fclose($pipes[0]);
 $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
 store($label.'-process-private.json',['exit'=>$exit,'stdout'=>$stdout,'stderr'=>$stderr,'command'=>$cmd]);
 need($exit===$expected&&$stderr==='','PUBLIC_CLI_EXIT_DIFFERS');pins();return ['exit'=>$exit,'stdout'=>json_decode($stdout,true,512,JSON_THROW_ON_ERROR)];
}
pins();need(preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$in['schema'])===1,'EXACT_ISOLATED_CLI_TARGET_REQUIRED');
$db=new PDO('mysql:unix_socket='.$in['socket'].';dbname='.$in['schema'].';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
need($db->query('SELECT @@server_uuid')->fetchColumn()===$in['uuid']&&$db->query('SELECT VERSION()')->fetchColumn()==='8.0.40'&&$db->query('SELECT DATABASE()')->fetchColumn()===$in['schema'],'EXACT_CLI_NATIVE_CONTEXT_REQUIRED');
$guard=new \Prisma\Sif\Database\SifBaselineCheckReconciliationGuard();$before=$guard->inspect($db);need($before['present_count']===53&&$before['missing_count']===0,'ALL53_BEFORE_CLI_REQUIRED');
$review=$in['folder'].'/public-review90.json';$result=$in['folder'].'/public-replay90.json';
$common=['--reviewed-plan='.$in['plan'],'--expected-plan-sha256='.$in['plan_sha256'],'--expected-schema='.$in['schema'],'--expected-server-uuid='.$in['uuid'],'--limit=90'];
$planning=run(['--plan',...$common,'--out-private='.$review],'public-plan90',1);
$value=json_decode(file_get_contents($review),true,512,JSON_THROW_ON_ERROR);need($value['selected_count']===90&&$value['remaining_selected_count']===0&&$value['baseline90_progress']['check_count']===53,'PUBLIC_CLI90_REVIEW_DIFFERS');
$replay=run(['--execute',...$common,'--reviewed-prefix='.$review,'--expected-prefix-sha256='.hash_file('sha256',$review),'--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX','--writers-quiesced','--out-private='.$result],'public-replay90',0);
$value=json_decode(file_get_contents($result),true,512,JSON_THROW_ON_ERROR);need($value['newly_registered']===0&&$value['remaining_selected_count']===0&&$value['seeds_executed']===false&&$value['canonical_ledger_only']===true,'PUBLIC_CLI90_REPLAY_CHANGED_LEDGER_OR_SEEDS');
$after=$guard->inspect($db);need($after===$before,'PUBLIC_CLI_CHANGED53_CHECK_CONTRACTS');pins();
$proof=['status'=>'PASS','public_plan90_actual_exit'=>1,'public_replay90_actual_exit'=>0,'newly_registered'=>0,'selected_count'=>90,'all53_guard_before_after_identical'=>true,'seeds_executed'=>false,'review_sha256'=>hash_file('sha256',$review),'replay_sha256'=>hash_file('sha256',$result),'pins_stable'=>true];
store('native-cli-final.json',$proof);echo json_encode($proof,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def prepare(folder, increment_case):
    folder = prior.private_path(folder)
    case_folder, old = increment.load_case(increment_case)
    need((case_folder / 'native-final-result.json').is_file(), 'COMPLETED_CANONICAL_INCREMENT_REQUIRED')
    native = json.loads((case_folder / 'native-final-result.json').read_text())
    need(native['status'] == 'PASS' and native['canonical_ledger_after'] == 148,
         'SUCCESSFUL_CANONICAL148_NATIVE_PROOF_REQUIRED')
    info = increment.verify_container(old)
    need(not info['State']['Running'] and info['State']['ExitCode'] == 0, 'ACTUAL_CANONICAL_NATIVE_EXIT0_REQUIRED')
    db = prior.connection(old['lab'], old['schema'])
    keys = increment.primary_keys(db)
    counts = prior.schema_counts(db)
    need(counts['checks'] == 192 and len(keys) == 169, 'COMPLETED192_CHECK169_TABLE_SCHEMA_REQUIRED')
    baseline = {'keys': keys, 'cells': increment.data_state(db, keys),
                'structure': increment.structure_state(db), 'checks': increment.check_state(db), 'counts': counts}
    need(baseline['cells']['sif_schema_migration']['rows'] == 148, 'ALL148_LEDGER_CELLS_REQUIRED')
    db.close()
    folder.mkdir(mode=0o700, exist_ok=False)
    before = save(folder / 'before-private.json', baseline)
    source_pins = old['pins'] | {str(Path(__file__).resolve()): sha(__file__)}
    script = prior.write_text(folder / 'native-cli.php', PHP)
    inputs = {'repo': str(REPO), 'folder': str(folder), 'schema': old['schema'], 'socket': old['lab']['socket'],
              'uuid': old['lab']['uuid'], 'pins': source_pins, 'plan': str(increment.PLAN), 'plan_sha256': increment.PLAN_SHA}
    input_file = save(folder / 'input.json', inputs)
    case = {'schema': old['schema'], 'lab': old['lab'], 'pins': source_pins, 'baseline': str(before),
            'baseline_sha256': sha(before), 'input': str(input_file), 'input_sha256': sha(input_file),
            'php': str(script), 'php_sha256': sha(script), 'container_name': 'migration-baseline90-public-cli-' + uuid.uuid4().hex[:12],
            'canonical_case': str(case_folder / 'case.json'), 'canonical_case_sha256': sha(case_folder / 'case.json')}
    save(folder / 'case.json', case)
    return {'status': 'PREPARED_SELECT_ONLY', 'case_private': str(folder / 'case.json')}


def load_case(folder):
    folder = prior.private_path(folder)
    case = json.loads((folder / 'case.json').read_text())
    need(case['lab'] in prior.LABS.values(), 'CLOSED_CLI_LAB_REQUIRED')
    need(all(sha(p) == h for p, h in case['pins'].items()), 'CLI_PIN_CHANGED')
    for key in ('baseline', 'input', 'php', 'canonical_case'):
        need(sha(prior.private_path(case[key])) == case[key + '_sha256'], 'CLI_PRIVATE_INPUT_CHANGED')
    return folder, case


def launch(folder):
    folder, case = load_case(folder)
    need(not (folder / 'launch.json').exists(), 'CLI_ALREADY_LAUNCHED_NO_REEXECUTION')
    need(shutil.disk_usage(BASE).free > 1_500_000_000, 'CLI_REQUIRES1_5GB_FREE')
    need(len(docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()) < 2, 'TWO_PHP_SLOTS_BUSY')
    db = prior.connection(case['lab'], case['schema']); before = json.loads(Path(case['baseline']).read_text())
    need(increment.data_state(db, before['keys']) == before['cells'] and increment.check_state(db) == before['checks'], 'CLI148_PRESTATE_CHANGED')
    db.close()
    docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
            '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
            '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE), 'verifactu-php:8.4', 'php', case['php'], case['input']])
    info = increment.verify_container(case)
    save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'], 'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_DURABLE_PUBLIC_CLI90', 'container_name': case['container_name']}


def collect(folder):
    folder, case = load_case(folder); info = increment.verify_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder)); attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False); prior.write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'ACTUAL_PUBLIC_CLI_NATIVE_EXIT_NONZERO')
    native = json.loads(logs.stdout); need(native == json.loads((folder / 'native-cli-final.json').read_text()), 'CLI_ATOMIC_RESULT_STDOUT_DIFFERS')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(case['lab'], case['schema'])
    need(increment.data_state(db, before['keys']) == before['cells'], 'PUBLIC_CLI_CHANGED_ANY169_TABLE_OR148_LEDGER_CELL')
    need(increment.structure_state(db) == before['structure'] and increment.check_state(db) == before['checks'] and prior.schema_counts(db) == before['counts'], 'PUBLIC_CLI_CHANGED_METADATA_OR_COUNTERS')
    db.close(); load_case(folder)
    evidence = {'format': 'PRISMA_SIF_PUBLIC_CLI90_REAL_POSITIVE_EVIDENCE_V1', 'status': 'PASS', 'actual_docker_exit': 0,
        'public_plan90_actual_exit': 1, 'public_replay90_actual_exit': 0, 'newly_registered': 0,
        'all169_table_cells_and148_ledger_timestamps_preserved': True, 'all192_checks_and_metadata_counters_preserved': True,
        'all53_latest_baseline_contracts_qualified_before_and_after': True, 'runtime_and_sql_pins_stable': True,
        'pin_count': len(case['pins']), 'seeds_executed': False, 'protected_or_real_database_sql_executed': False,
        'private_case_sha256': sha(folder / 'case.json'), 'private_native_result_sha256': sha(folder / 'native-cli-final.json'),
        'canonical_increment_case_sha256': case['canonical_case_sha256'], 'native': native}
    path = save(attempt / 'evidence.json', evidence)
    return {'status': 'PASS', 'evidence_private': str(path), 'evidence_sha256': sha(path)}


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('action', choices=('prepare', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--increment-case-private'); a = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_BASELINE90_INCREMENT') == 'YES', 'EXPLICIT_ISOLATED_CLI_TEST_OPT_IN_REQUIRED')
    if a.action == 'prepare':
        need(a.increment_case_private is not None, 'EXACT_COMPLETED_INCREMENT_CASE_REQUIRED')
        result = prepare(a.case_private, a.increment_case_private)
    else:
        result = (launch if a.action == 'launch' else collect)(a.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
