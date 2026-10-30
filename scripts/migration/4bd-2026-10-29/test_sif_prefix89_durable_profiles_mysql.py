#!/usr/bin/env python3
"""Explicit isolated-lab test orchestration, never a migration application tool.

Prepare a NEW disposable fresh profile, or snapshot the accredited existing95
lab; launch unchanged PHP from the frozen fixtures in a named networkless Docker
container; collect its real exit, atomic result, preservation checks and CLI
replays. No long-lived Python supervisor, implicit retries, DROP cleanup, ledger
repair or alternate migration executor. All private state remains outside Git.
"""
from __future__ import annotations
import argparse
import ast
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import uuid

import additive_schema_runner as ddl
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batches
import private_io
import test_sif_additive_dashboard_prefix_mysql as full
import test_sif_populated_audit_increment_mysql as populated
from test_private_four_db_support import ordered_readback, typed_cell

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
BASE = Path('/workspace/work/migration-1410')
PLAN = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_current.json'
LABS = {
    'fresh': {'container': 'migration-lab-additive19-8040',
              'socket': str(BASE / 'additive19-8040-socket/mysqld.sock'),
              'uuid': 'd81e3c67-d3ea-11f1-887a-3ccf5d64db1f'},
    'historical': {'container': populated.LAB_CONTAINER,
                   'socket': str(BASE / 'sql-error-8040-socket/mysql.sock'),
                   'uuid': populated.LAB_UUID},
}

class Stop(RuntimeError):
    pass

def need(ok, reason):
    if not ok:
        raise Stop(reason)

def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()

def private_path(path):
    path = private_io.outside(Path(path))
    need(BASE in path.parents and not path.is_symlink(), 'EXACT_PRIVATE_TEST_ROOT_REQUIRED')
    return path

def save(path, value):
    """Publish one immutable0600 JSON atomically; never overwrite proof state."""
    path = private_path(path)
    need(path.parent.is_dir() and not path.exists(), 'PRIVATE_PROOF_PATH_MUST_BE_NEW')
    fd, name = tempfile.mkstemp(prefix='.proof-', dir=path.parent)
    temporary = Path(name)
    with os.fdopen(fd, 'w') as out:
        json.dump(value, out, indent=2)
        out.write('\n')
        out.flush()
        os.fsync(out.fileno())
    temporary.chmod(0o600)
    os.link(temporary, path)
    temporary.unlink()
    return path

def write_text(path, text):
    return private_io.write(private_path(path), text)

def docker(args, *, check=True):
    env = {k: v for k, v in os.environ.items() if k not in
           ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
    result = subprocess.run(['docker', '--host=unix:///var/run/docker.sock', *args],
                            env=env, text=True, capture_output=True)
    if check:
        need(result.returncode == 0, 'ISOLATED_DOCKER_COMMAND_FAILED')
    return result

def inspect(name):
    return json.loads(docker(['inspect', name]).stdout)[0]

def connection(lab, schema=None):
    import pymysql
    need(schema is None or re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', schema),
         'ISOLATED_SCHEMA_REQUIRED_BEFORE_CONNECTION')
    info = inspect(lab['container'])
    need(info['State']['Running'] and info['HostConfig']['NetworkMode'] == 'none'
         and not info['NetworkSettings']['Ports'], 'NETWORKLESS_MYSQL_LAB_REQUIRED')
    db = pymysql.connect(unix_socket=lab['socket'], user='root', database=schema,
                         autocommit=True, charset='utf8mb4', cursorclass=pymysql.cursors.DictCursor)
    with db.cursor() as cur:
        cur.execute('SELECT @@server_uuid AS uuid,VERSION() AS version,DATABASE() AS selected_db')
        row = cur.fetchone()
        need(row == {'uuid': lab['uuid'], 'version': '8.0.40', 'selected_db': schema}, 'PINNED_MYSQL_CONTEXT_REQUIRED')
        cur.execute("SET SESSION time_zone='+00:00'")
    return db

def frozen_inputs(freeze_path):
    freeze_path = private_path(freeze_path)
    frozen = json.loads(freeze_path.read_text())
    merged = {**frozen['runtime_and_fixture_sha256'], **frozen['canonical_sql_sha256']}
    need(len(frozen['canonical_sql_sha256']) == 147, 'EXACT147_CANONICAL_SQL_REQUIRED')
    need(all(sha(REPO / rel) == expected for rel, expected in merged.items()), 'FROZEN_SOURCE_INPUT_CHANGED')
    merged[str(Path(__file__).relative_to(REPO))] = sha(__file__)
    return freeze_path, merged

def assert_pins(case):
    need(all(sha(REPO / rel) == expected for rel, expected in case['pins'].items()), 'DURABLE_CASE_SOURCE_PIN_CHANGED')
    need(sha(case['input']) == case['input_sha256'] and sha(case['php']) == case['php_sha256'], 'PRIVATE_PHP_OR_INPUT_CHANGED')
    need(sha(case['baseline']) == case['baseline_sha256'], 'PRIVATE_BASELINE_CHANGED')

def catalog_counter(db):
    with db.cursor() as cur:
        cur.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES '
                    'WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
        return {r['TABLE_NAME']: r['AUTO_INCREMENT'] for r in cur.fetchall()}

def schema_counts(db):
    with db.cursor() as cur:
        cur.execute("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")
        tables = cur.fetchone()['n']
        cur.execute('SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')
        columns = cur.fetchone()['n']
        cur.execute('SELECT COUNT(*) AS n FROM (SELECT TABLE_NAME,INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME,INDEX_NAME) x')
        indexes = cur.fetchone()['n']
        cur.execute('SELECT COUNT(*) AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()')
        index_columns = cur.fetchone()['n']
        cur.execute('SELECT COUNT(*) AS n FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')
        foreign_keys = cur.fetchone()['n']
        cur.execute("SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK'")
        checks = cur.fetchone()['n']
    return {'tables': tables, 'columns': columns, 'indexes_distinct_per_table': indexes,
            'indexed_columns': index_columns, 'foreign_keys': foreign_keys, 'checks': checks}

def plan_names():
    plan = json.loads(PLAN.read_text())
    need(plan['source_applied_count'] == 58 and len(plan['files']) == 89, 'EXACT58_PLUS89_PLAN_REQUIRED')
    canonical = {p.name: sha(p) for p in sorted((REPO / 'sif/database/migrations').glob('*.sql'))}
    need(len(canonical) == 147, 'EXACT147_FILES_REQUIRED')
    return plan, canonical

def target_inventory(plan):
    tables, targets = set(), set()
    for record in plan['files'][37:89]:
        code = ';\n'.join(ddl.statements((REPO / record['canonical_path']).read_text()))
        targets.update(re.findall(r'\b(?:CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?|ALTER\s+TABLE\s+)`?([A-Za-z0-9_]+)', code, re.I))
        tables.update(re.findall(r'(?:^|;)\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)', code, re.I))
    need(len(tables) == 58 and 'cannot' not in tables, 'CLOSED58_BUSINESS_TABLE_INVENTORY_REQUIRED')
    return sorted(tables), sorted(targets)

def prepare(kind, folder, freeze):
    folder = private_path(folder)
    folder.mkdir(mode=0o700, exist_ok=False)
    freeze_path, pins = frozen_inputs(freeze)
    plan, canonical = plan_names()
    lab = LABS[kind]
    original = full.fixture.pinned_sources(BASE / 'private-sources')
    tables, targets = target_inventory(plan)
    if kind == 'fresh':
        schema = 'migration_lab_d89_fresh_' + uuid.uuid4().hex
        admin = connection(lab)
        with admin.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
        admin.close()
        db = connection(lab, schema)
        selected = full.fixture.selected_rows(original)
        definitions, omitted = full.restore_definitions(original, True)
        with db.cursor() as cur:
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            for statement in definitions:
                cur.execute(statement)
            for table, rows in selected.items():
                for row in rows:
                    names = list(row)
                    cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' + ','.join(ddl.ident(c) for c in names)
                                + ') VALUES (' + ','.join(['%s'] * len(names)) + ')',
                                tuple(batches.decode_sql(row[c]) for c in names))
        baseline = {'original_ledger': ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']),
                    'singleton': ordered_readback(db, 'sif_version_state', ['ID']),
                    'initial_table_count': 90, 'restored_ddl': len(definitions), 'omitted_dashboard_ddl': len(omitted)}
        need(baseline['original_ledger']['rows'] == 58 and baseline['singleton']['rows'] == 1, 'ORIGINAL58_AND_SINGLETON_REQUIRED')
        inputs = {'repo': str(REPO), 'schema': schema, 'socket': lab['socket'], 'uuid': lab['uuid'],
                  'plan': str(PLAN), 'profile': 'fresh_canonical_checks', 'private_dir': str(folder),
                  'new_business_tables': tables}
        php = full.PHP
    else:
        prior_path, prior, prior_input_path, prior_input = populated.accredited_private_input(
            BASE / 'continuation19-populated-increment-r3.json')
        schema = prior_input['schema']
        db = connection(lab, schema)
        columns = source.dump_column_types(original)
        before = {table: ordered_readback(db, table, ['ID'], columns=list(columns[table]))
                  for table in prior['private_after_fingerprints']}
        need(before == prior['private_after_fingerprints'], 'ACCREDITED_ORIGINAL_CELLS_CHANGED_BEFORE_INCREMENT')
        expected95 = set(canonical).difference(r['migration_file'] for r in plan['files']).union(
            r['migration_file'] for r in plan['files'][:37])
        with db.cursor() as cur:
            cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
            ledger = cur.fetchall()
            need({r['MIGRATION_FILE'] for r in ledger} == expected95 and
                 all(r['SHA256'] == canonical[r['MIGRATION_FILE']] for r in ledger), 'ACCREDITED95_NOT_AVAILABLE_NO_RESET_ALLOWED')
            for table in populated.NEW_TABLES:
                cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                need(cur.fetchone()['n'] == 0, 'PUBLISHED37_BUSINESS_TABLE_NOT_EMPTY')
        previous11 = [r['migration_file'] for r in plan['files'][26:37]]
        need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'], [(n,) for n in previous11])
             == prior['private_ledger84_fingerprint'], 'ACCREDITED84_LEDGER_CELLS_CHANGED')
        claims = ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID'])
        need(claims == prior['private_claims_fingerprint'] and claims['rows'] == 63977, 'ACCREDITED_CLAIMS_CHANGED')
        old_baseline = private_path(prior_input['baseline_file'])
        need(sha(old_baseline) == prior_input['baseline_sha256'], 'PREVIOUS_PRIVATE_BASELINE_PIN_CHANGED')
        counters = catalog_counter(db)
        need(all(counters.get(k) == v for k, v in json.loads(old_baseline.read_text())['counters'].items()),
             'PREVIOUS_RESTORED_COUNTERS_CHANGED')
        baseline = {'original_cells': before, 'all95_ledger_cells': ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']),
                    'claims': claims, 'counters': counters, 'schema': schema, 'source_sha256': sha(original),
                    'prior_receipt_sha256': sha(prior_path), 'prior179_pins_verified': True,
                    'private_original_columns': {table: list(columns[table]) for table in before}}
        inputs = {'repo': str(REPO), 'socket': lab['socket'], 'schema': schema, 'uuid': lab['uuid'],
                  'plan': str(PLAN), 'private_dir': str(folder), 'new_tables': tables,
                  'next_files': {r['migration_file']: canonical[r['migration_file']] for r in plan['files'][37:89]},
                  'allowed_ddl_targets': targets,
                  'runtime_file_pins': {str(REPO / rel): expected for rel, expected in pins.items()}}
        php = populated.PHP
    baseline['initial_schema_counts_select_only'] = schema_counts(db)
    db.close()
    baseline_file = save(folder / 'before-private.json', baseline)
    inputs['baseline_file'] = str(baseline_file)
    inputs['baseline_sha256'] = sha(baseline_file)
    input_file = save(folder / 'input.json', inputs)
    script = write_text(folder / 'exercise.php', php)
    case = {'format': 'PRISMA_SIF_DURABLE_NATIVE_TEST_CASE_V1', 'kind': kind, 'schema': schema, 'lab': lab,
            'source_sha256': sha(original), 'freeze_path': str(freeze_path), 'freeze_sha256': sha(freeze_path),
            'pins': pins, 'input': str(input_file), 'input_sha256': sha(input_file), 'php': str(script),
            'php_sha256': sha(script), 'baseline': str(baseline_file), 'baseline_sha256': sha(baseline_file),
            'container_name': 'migration-prefix89-' + kind + '-' + uuid.uuid4().hex[:12],
            'canonical_names_sha256': canonical, 'business_tables': tables,
            'prepared_utc': datetime.datetime.now(datetime.timezone.utc).isoformat(),
            'known95_baseline_restored_or_repaired': False}
    save(folder / 'case.json', case)
    return {'status': 'PREPARED_ONLY', 'kind': kind, 'case_private': str(folder / 'case.json'), 'schema_written_only_if_new_fresh': kind == 'fresh'}

def load_case(folder):
    folder = private_path(folder)
    case = json.loads((folder / 'case.json').read_text())
    need(case['kind'] in LABS and case['lab'] == LABS[case['kind']], 'CLOSED_LAB_PROFILE_REQUIRED')
    need(re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', case['schema']), 'ISOLATED_CASE_SCHEMA_REQUIRED')
    assert_pins(case)
    return folder, case

def expected_command(case):
    return ['php', case['php'], case['input']]

def verify_php_container(case):
    info = inspect(case['container_name'])
    need(info['HostConfig']['NetworkMode'] == 'none' and not info['NetworkSettings']['Ports'], 'PHP_CONTAINER_MUST_BE_NETWORKLESS')
    need(info['Config']['Cmd'] == expected_command(case), 'NAMED_PHP_CONTAINER_COMMAND_DIFFERS')
    mounts = {(m['Source'], m['Destination'], m['RW']) for m in info['Mounts']}
    need((str(REPO), str(REPO), False) in mounts and (str(BASE), str(BASE), True) in mounts, 'PHP_CONTAINER_MOUNTS_DIFFER')
    return info

def launch(folder):
    folder, case = load_case(folder)
    if (folder / 'launch.json').exists():
        info = verify_php_container(case)
        return {'status': 'ALREADY_LAUNCHED_NO_REEXECUTION', 'running': info['State']['Running']}
    names = docker(['ps', '-a', '--filter', 'name=^/' + case['container_name'] + '$', '--format', '{{.ID}}']).stdout.strip()
    if names:
        info = verify_php_container(case)
    else:
        active = docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()
        need(len(active) < 2, 'TWO_PHP_TEST_SLOTS_BUSY')
        db = connection(case['lab'], case['schema'])
        baseline = json.loads(Path(case['baseline']).read_text())
        if case['kind'] == 'fresh':
            need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']) == baseline['original_ledger'], 'FRESH58_BASELINE_CONSUMED')
        else:
            need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']) == baseline['all95_ledger_cells'], 'HISTORICAL95_BASELINE_CONSUMED')
        if case['kind'] == 'historical':
            current = {table: ordered_readback(db, table, ['ID'], columns=columns)
                       for table, columns in baseline['private_original_columns'].items()}
            need(current == baseline['original_cells'] and
                 ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']) == baseline['claims'],
                 'HISTORICAL_SOURCE_CELLS_DIVERGED_BEFORE_EFFECT')
        db.close()
        if case['kind'] == 'historical':
            preflight = Path(tempfile.mkdtemp(prefix='before-identity-', dir=folder))
            preflight.chmod(0o700)
            groups = run_identity(case, preflight, 'before-identity-select-only')
            save(preflight / 'identity-counts.json', groups)
        docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE),
                'verifactu-php:8.4', *expected_command(case)])
        info = verify_php_container(case)
    save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'], 'container_name': case['container_name'],
                                 'command_sha256': hashlib.sha256(json.dumps(info['Config']['Cmd']).encode()).hexdigest(),
                                 'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_NAMED_CONTAINER', 'kind': case['kind'], 'container_name': case['container_name']}

def cli_replays(folder, schema, lab):
    folder.mkdir(mode=0o700, exist_ok=False)
    settings = ['SIF_ENV=test', 'SIF_DB_DSN=mysql:unix_socket=' + lab['socket'] + ';dbname=' + schema + ';charset=utf8mb4',
                'SIF_DB_USER=root', 'SIF_DB_PASSWORD=']
    review = folder / 'review.json'
    result = folder / 'replay-result.json'
    common = ['--reviewed-plan=' + str(PLAN), '--expected-plan-sha256=' + sha(PLAN), '--expected-schema=' + schema,
              '--expected-server-uuid=' + lab['uuid'], '--limit=89']
    def run(arguments, label, expected):
        args = ['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE)]
        args += [word for setting in settings for word in ('-e', setting)]
        proc = docker(args + ['verifactu-php:8.4', 'php', str(REPO / 'sif/scripts/apply-structure-migration-prefix.php'), *arguments], check=False)
        write_text(folder / (label + '.log'), proc.stdout + proc.stderr)
        need(proc.returncode == expected, 'CLI_' + label + '_EXIT_DIFFERS')
        return proc
    run(['--plan', *common, '--out-private=' + str(review)], 'plan89', 1)
    run(['--execute', *common, '--reviewed-prefix=' + str(review), '--expected-prefix-sha256=' + sha(review),
         '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX', '--writers-quiesced', '--out-private=' + str(result)], 'replay89', 0)
    need(json.loads(result.read_text())['newly_registered'] == 0, 'CLI_REPLAY_REGISTERED_RECORDS')
    unsupported = run(['--plan', *[x for x in common if not x.startswith('--limit=')], '--limit=90'], 'unsupported90', 2)
    need(json.loads(unsupported.stderr)['error_code'] == 'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED', 'CLI90_BOUNDARY_DIFFERS')
    settings[1] = 'SIF_DB_DSN=mysql:unix_socket=' + str(folder / 'must-not-connect.sock') + ';dbname=sif_dev'
    protected = run(['--plan', *[x for x in common if not x.startswith('--expected-schema=')], '--expected-schema=sif_dev'], 'protected89', 2)
    need(json.loads(protected.stderr)['error_code'] == 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB', 'CLI_PROTECTED_BOUNDARY_DIFFERS')
    return {'plan_exit': 1, 'replay_exit': 0, 'replay_new_records': 0, 'unsupported90_exit': 2,
            'protected89_before_connection_exit': 2, 'private_result_sha256': sha(result)}

def postflight(case, baseline, native):
    db = connection(case['lab'], case['schema'])
    plan, canonical = plan_names()
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        rows = cur.fetchall()
        need(len(rows) == 147 and {r['MIGRATION_FILE'] for r in rows} == set(canonical)
             and all(r['SHA256'] == canonical[r['MIGRATION_FILE']] for r in rows), 'FINAL147_LEDGER_IDENTITY_DIFFERS')
        cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
        need(cur.fetchone() == {'fk': 1, 'uq': 1}, 'CONSTRAINT_CHECKS_NOT_ON')
        for table in ('sif_seed_migration', *populated.NEW_TABLES, *case['business_tables']):
            cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
            need(cur.fetchone()['n'] == 0, 'UNEXPECTED_BUSINESS_BACKFILL_OR_SEED')
    if case['kind'] == 'fresh':
        selected = [(r['migration_file'],) for r in plan['files']]
        need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'], selected) == baseline['original_ledger'], 'ORIGINAL58_LEDGER_CELLS_CHANGED')
        need(ordered_readback(db, 'sif_version_state', ['ID']) == baseline['singleton'], 'INITIAL_SINGLETON_CHANGED')
        with db.cursor() as cur:
            for table in full.fixture.GOVERNANCE:
                cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                need(cur.fetchone()['n'] == (1 if table == 'sif_version_state' else 0), 'GOVERNANCE_ACTIVATION_OBSERVED')
            for table in ('factura', 'payment_transaction'):
                cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                need(cur.fetchone()['n'] == 0, 'FISCAL_ROWS_CREATED')
        result = {'original58_ledger_and_singleton_all_cells_preserved': True,
                  'historical_original_data_restored': False, 'canonical_new_records': 89}
    else:
        cells = {table: ordered_readback(db, table, ['ID'], columns=columns)
                 for table, columns in baseline['private_original_columns'].items()}
        need(cells == baseline['original_cells'], 'ORIGINAL294413_CELLS_OR_SINGLETON_CHANGED')
        next52 = [(r['migration_file'],) for r in plan['files'][37:89]]
        need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE'], next52) == baseline['all95_ledger_cells'], 'PREEXISTING95_LEDGER_CELLS_CHANGED')
        need(ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']) == baseline['claims'], 'TECHNICAL63977_CLAIMS_CHANGED')
        counters = catalog_counter(db)
        need(all(counters.get(k) == v for k, v in baseline['counters'].items()), 'PREEXISTING_LAB_COUNTER_CHANGED')
        need(native['canonical_ledger_records'] == 52 and native['replay_full_plans'] == 2
             and native['replay_physical_postflights'] == 89, 'HISTORICAL_NATIVE_COUNTS_DIFFER')
        result = {'original294413_cells_and_singleton_preserved': True, 'technical63977_claims_preserved': True,
                  'all95_preexisting_ledger_cells_and_timestamps_preserved': True,
                  'preexisting_restored_lab_counters_preserved': True, 'canonical_new_records': 52,
                  'full95_table_data_restored': False, 'raw_dump_to_typed_cells_independently_certified': False}
    result['final_schema_counts_select_only'] = schema_counts(db)
    result['initial_schema_counts_select_only'] = baseline.get('initial_schema_counts_select_only')
    db.close()
    return result

def run_identity(case, folder, label):
    script = write_text(folder / (label + '.php'), populated.historical.PHP)
    proc = docker(['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
        '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
        '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE),
        'verifactu-php:8.4', 'php', str(script), case['input']], check=False)
    write_text(folder / (label + '.log'), proc.stdout + proc.stderr)
    need(proc.returncode == 0, 'IDENTITY_SELECT_ONLY_PREFLIGHT_FAILED')
    result = json.loads(proc.stdout)
    need(result['sql_write_attempts'] == 0 and result['preflight']['blocking_count'] == 0
         and result['preflight']['schema_state'] == 'APPLIED' and result['guard_returned_noop']
         and len(result['preflight']['blocking_group_counts']) == 12
         and all(v == 0 for v in result['preflight']['blocking_group_counts'].values()), 'IDENTITY_PREFLIGHT_DIVERGENCE')
    return result['preflight']['blocking_group_counts']

def collect(folder):
    folder, case = load_case(folder)
    info = verify_php_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'kind': case['kind'], 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder))
    attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False)
    write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'NATIVE_CONTAINER_EXIT_NONZERO')
    native = json.loads(logs.stdout)
    result_file = folder / ('native-final-result.json' if case['kind'] == 'fresh' else 'canonical-native-final-result.json')
    need(json.loads(result_file.read_text()) == native and result_file.stat().st_mode & 0o777 == 0o600, 'ATOMIC_NATIVE_RESULT_DIFFERS_FROM_DOCKER_STDOUT')
    baseline = json.loads(Path(case['baseline']).read_text())
    verification = postflight(case, baseline, native)
    identity = run_identity(case, attempt, 'after-identity-select-only') if case['kind'] == 'historical' else None
    cli = cli_replays(attempt / 'cli', case['schema'], case['lab'])
    assert_pins(case)
    result = {'format': 'PRISMA_SIF_PREFIX89_DURABLE_DOCKER_TEST_V1', 'status': 'PASS', 'kind': case['kind'],
        'proof_kind': 'REAL_DOCKER_EXIT_ATOMIC_RESULT_POSTFLIGHT_AND_CLI', 'outer_original_unittest_pass_claimed': False,
        'actual_native_exit_code': info['State']['ExitCode'], 'actual_collector_completed': True,
        'native_assertions': native.get('assertions'), 'canonical_ledger_after': 147, 'canonical_ledger_before': 58 if case['kind'] == 'fresh' else 95,
        'same_runner': True, 'replay_new_records': 0, 'runtime_and_sql_pins_stable': True,
        'approved_check_replacements': native['approved_check_replacements'],
        'same_binding_atomic38_and_partial88_resume': True,
        'source89_action_capacity64': True, 'canonical_dashboard_checks': 8,
        'business_tables_created_empty': len(case['business_tables']), 'cli': cli, **verification,
        'identity_blocking_group_counts_after': identity,
        'drop_table_truncate_grants_or_fiscal_services_executed': False,
        'protected_dev_or_production_sql_executed': False, 'restored_or_repaired_known95_baseline': False,
        'private_case_sha256': sha(folder / 'case.json'), 'private_native_result_sha256': sha(result_file),
        'private_freeze_sha256': case['freeze_sha256'], 'private_native_result': native,
        'private_input_pins': case['pins'], 'finished_utc': datetime.datetime.now(datetime.timezone.utc).isoformat()}
    save(attempt / 'evidence.json', result)
    return {'status': 'PASS', 'kind': case['kind'], 'evidence_private': str(attempt / 'evidence.json'),
            'evidence_sha256': sha(attempt / 'evidence.json'), 'canonical_ledger_after': 147}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['prepare', 'launch', 'collect'])
    parser.add_argument('--kind', choices=sorted(LABS))
    parser.add_argument('--case-private', required=True)
    parser.add_argument('--freeze-private')
    args = parser.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_PREFIX89_DURABLE') == 'YES', 'EXPLICIT_ISOLATED_DURABLE_TEST_OPT_IN_REQUIRED')
    if args.action == 'prepare':
        need(args.kind is not None and args.freeze_private is not None, 'PREPARE_KIND_AND_FREEZE_REQUIRED')
        result = prepare(args.kind, args.case_private, args.freeze_private)
    elif args.action == 'launch':
        result = launch(args.case_private)
    else:
        result = collect(args.case_private)
    print(json.dumps(result))
    return 3 if result['status'] == 'STILL_RUNNING' else 0

if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)}))
        raise SystemExit(2)
