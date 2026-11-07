#!/usr/bin/env python3
"""Reviewed live-state reconciliation beside, never inside, the frozen C51 package.

Reuse the canonical batch runner unchanged. Preserve approved existing
INTRA rows outside the derived INSERT cohort; never count them as source matches.
"""
from contextlib import contextmanager
import datetime as dt
from decimal import Decimal
import fcntl
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import secrets
import shutil
import sys
import tempfile

PACKAGE_SHA = '7432cae747a91e01d949ebba69d6b5b2b7948c902163221befd2fea2579d24c3'
RUN_SHA = '129457b9de8e3d2e76cf73c21d9164914003ae23f72de5a0e1d55577a459d5df'
DECISION = 'EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02'
ACTIONS = {'check-inserts', 'apply-inserts',
           'check-admin', 'apply-admin', 'verify'}


class Stop(RuntimeError):
    pass


def require(ok, code):
    if not ok:
        raise Stop(code)


def digest(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def canonical(value):
    def convert(x):
        if isinstance(x, Decimal): return {'decimal': str(x)}
        if isinstance(x, (dt.datetime, dt.date, dt.time, dt.timedelta)):
            return {type(x).__name__: str(x)}
        if isinstance(x, bytes): return {'bytes': x.hex()}
        raise TypeError('Unsupported value type')
    return json.dumps(value, sort_keys=True, ensure_ascii=False,
                      separators=(',', ':'), default=convert).encode('utf8')


def fingerprint(value, salt):
    return hashlib.sha256(bytes.fromhex(salt) + canonical(value)).hexdigest()


def save(path, value):
    # Exclusive, fsynced private evidence; no overwrite of an earlier snapshot.
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'wb') as stream:
        stream.write(canonical(value) + b'\n')
        stream.flush()
        os.fsync(stream.fileno())


def row_key(schema, table, record):
    require(len(record['pk']) == 1, 'SINGLE_PK_REQUIRED')
    raw = record['values'][record['columns'].index(record['pk'][0])]
    require(raw.isdigit(), 'INTEGER_PK_REQUIRED')
    return schema + '.' + table + ':' + raw


def derive(original, policy):
    """An exact subset: remove only the privately reviewed preserved rows."""
    manifest = json.loads((original / 'manifest.json').read_text())
    wanted = set(policy['preserve'])
    require(len(wanted) == 34 and len(policy['reintroduce']) == 2, 'POLICY_COUNTS_DIFFER')
    removed = set()
    targets = {}
    payloads = {}
    batches = []
    for item in manifest['batches']:
        raw = (original / item['file']).read_bytes()
        require(hashlib.sha256(raw).hexdigest() == item['sha256'], 'ORIGINAL_BATCH_CHANGED')
        if (item['schema'], item['table']) not in {('intra_dev','usuaris'),
                ('intra_dev','funcionalitats'),('web_dev','mailing')}:
            payloads[item['file']] = raw
            batches.append(item)
            continue
        retained = []
        for line in raw.decode('utf8').splitlines():
            record = json.loads(line)
            key = row_key(item['schema'], item['table'], record)
            if key in wanted:
                require(key.startswith(('intra_dev.usuaris:', 'intra_dev.funcionalitats:')),
                        'PRESERVATION_SCOPE_INVALID')
                require(key not in removed, 'DUPLICATE_PRESERVED_KEY')
                removed.add(key)
                targets[key] = record
            else:
                retained.append(record)
            if key in policy['reintroduce']:
                require(key.startswith('web_dev.mailing:'), 'REINTRODUCTION_SCOPE_INVALID')
                require(key not in targets, 'DUPLICATE_REINTRODUCTION_KEY')
                targets[key] = record
        if retained:
            data = b''.join(canonical(r) + b'\n' for r in retained)
            # Preserve unchanged byte payloads and batch IDs for traceability.
            if len(retained) == item['rows']: data = raw
            payloads[item['file']] = data
            batches.append({**item, 'rows': len(retained),
                            'sha256': hashlib.sha256(data).hexdigest()})
    require(removed == wanted and set(policy['reintroduce']).issubset(targets), 'POLICY_ROW_NOT_FOUND')
    require(manifest['total_rows'] == 3075 and sum(x['rows'] for x in batches) == 3041,
            'DERIVED_COHORT_COUNT_DIFFERS')
    derived = {**manifest, 'batches': batches, 'total_rows': 3041,
               'derivation': {'decision_id': DECISION,
                   'original_manifest_sha256': digest(original / 'manifest.json'),
                   'preserved_existing_rows': 34,
                   'preserved_rows_are_not_source_matches': True}}
    return derived, payloads, targets


def observed_fields(runner, record, current, metadata):
    values = [runner.decode_sql(v) for v in record['values']]
    return {c for c, value in zip(record['columns'], values)
            if not runner.verify_row_match(current, [c], [value], metadata)}


def check_observation(runner, record, current, metadata, observation):
    expected = {x['field']: x for x in observation['fields']}
    require(observed_fields(runner, record, current, metadata) == set(expected),
            'LIVE_DIFFERENCES_CHANGED_SINCE_DIAGNOSIS')
    for c, evidence in expected.items():
        value = current[c]
        state = 'NULL' if value is None else ('EMPTY' if value == '' else 'NONEMPTY')
        require(state == evidence['actual_state'], 'LIVE_VALUE_STATE_CHANGED')
        if 'actual_timestamp' in evidence:
            require(str(value) == evidence['actual_timestamp'], 'LIVE_TIMESTAMP_CHANGED')
        if 'actual_definition' in evidence:
            require(str(value) == evidence['actual_definition'], 'LIVE_PERMISSION_DEFINITION_CHANGED')


class Reconciliation:
    def __init__(self, root, config, release_sha):
        self.root, self.config = root, config
        require(digest(root / 'reconcile-release.json') == release_sha, 'RELEASE_CHANGED')
        release = json.loads((root / 'reconcile-release.json').read_text())
        require(set(release['files']) == {'reconcile_inserts.py', 'reconcile-policy.json'},
                'RELEASE_FILE_SET_INVALID')
        for name, sha in release['files'].items():
            require(not (root / name).is_symlink() and digest(root / name) == sha, 'RELEASE_FILE_CHANGED')
        require(digest(root / 'run.py') == RUN_SHA, 'PINNED_PANEL_CHANGED')
        spec = importlib.util.spec_from_file_location('original_data_panel', root / 'run.py')
        self.panel = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(self.panel)
        self.manifest = self.panel.verify_package(PACKAGE_SHA)
        self.policy = json.loads((root / 'reconcile-policy.json').read_text())
        require(self.policy['decision_id'] == DECISION, 'WRONG_POLICY_DECISION')
        self.work = self.panel.private_path(config['work_dir'])
        self.originals = self.panel.private_path(config['originals_dir'])
        public = self.panel.private_path(config['document_root'])
        require(public.is_dir() and self.work.is_dir() and self.originals.is_dir(), 'DIRECTORIES_REQUIRED')
        for private in (root, self.work, self.originals):
            require(private != public and public not in private.parents, 'PRIVATE_PATH_INSIDE_WEB')
        require(self.work.stat().st_mode & 0o777 == 0o700, 'WORK_MODE_0700_REQUIRED')
        self.original = self.work / 'batches'
        self.area = self.work / 'reconciled-inserts'
        self.reports = []

    def load_modules(self):
        sys.path.insert(0, str(self.root / 'vendor'))
        sys.path.insert(0, str(self.root / 'code/scripts/migration/4bd-2026-10-29'))
        import nonfiscal_batch_runner as runner
        import snapshot_conflict_resolution as conflicts
        import prepare_private_authoritative_updates as updates
        import verify_nonfiscal_batch_bundle as verifier
        import pymysql
        self.runner, self.conflicts, self.updates, self.driver = runner, conflicts, updates, pymysql
        binding = json.loads((self.work / 'prepared.json').read_text())
        require(binding['package_manifest_sha256'] == PACKAGE_SHA and
                binding['work_dir'] == str(self.work) and binding['originals_dir'] == str(self.originals),
                'PREPARED_CONTEXT_CHANGED')
        for name, sha in binding['files'].items():
            path = self.panel.private_path(self.work / name)
            require(self.work in path.parents and digest(path) == sha, 'PREPARED_FILE_CHANGED')
        verifier.verify(self.original, expected_manifest_sha256=self.manifest['batch_manifest_sha256'])
        self.binding = binding
        pins = json.loads(conflicts.PINS.read_text())['sources']
        self.inputs = {k: self.panel.private_path(self.originals / pins[k]['filename'])
                       for k in conflicts.INPUT_KEYS}
        require(all(digest(p) == pins[k]['sha256'] for k, p in self.inputs.items()), 'ORIGINAL_DUMP_CHANGED')
        for key in list(os.environ):
            if key.startswith('PRISMA_MIGRATION_'): del os.environ[key]
        require(set(self.config['databases']) == {'WEB', 'GESTIO', 'INTRA'}, 'DATABASE_ROUTES_INVALID')
        for channel, route in self.config['databases'].items():
            require(set(route) == {'HOST','PORT','USER','PASSWORD','SERVER_UUID'}, 'ROUTE_FIELDS_INVALID')
            for key, value in route.items():
                require(isinstance(value, (str,int)) and str(value) and '\x00' not in str(value),
                        'ROUTE_VALUE_INVALID')
                os.environ['PRISMA_MIGRATION_' + channel + '_DB_' + key] = str(value)
        self.routes = runner.database_routes({'web_dev', 'gestio_dev', 'intra_dev'})
        self.derived, self.payloads, self.targets = derive(self.original, self.policy)

    @contextmanager
    def session(self, schema, table):
        route = self.routes[schema]
        db = self.driver.connect(host=route['host'], port=route['port'], user=route['user'],
            password=route['password'], database=schema, charset='utf8mb4', autocommit=False,
            cursorclass=self.driver.cursors.DictCursor, connect_timeout=8, read_timeout=30,
            write_timeout=30, init_command="SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', time_zone='+00:00', transaction_isolation='REPEATABLE-READ'")
        lock = 'prisma:nf:' + hashlib.sha256((schema + '.' + table).encode()).hexdigest()[:30]
        acquired = False
        try:
            with db.cursor() as cur:
                cur.execute('SELECT DATABASE() AS db, @@server_uuid AS uuid, '
                            '@@SESSION.foreign_key_checks AS fk, @@SESSION.unique_checks AS uq, '
                            '@@SESSION.sql_mode AS mode, @@SESSION.time_zone AS tz')
                identity = cur.fetchone()
                require(identity['db'] == schema and identity['uuid'].lower() == route['expected_server_uuid']
                        and identity['fk'] == 1 and identity['uq'] == 1 and identity['tz'] == '+00:00'
                        and {'STRICT_ALL_TABLES','NO_AUTO_VALUE_ON_ZERO'}.issubset(set(identity['mode'].split(','))),
                        'DATABASE_IDENTITY_OR_GUARDS_CHANGED')
                cur.execute('SELECT GET_LOCK(%s,0) AS locked', (lock,))
                require(cur.fetchone()['locked'] == 1, 'CONCURRENT_MIGRATION_LOCKED')
                acquired = True
                cur.execute('START TRANSACTION READ ONLY')
                cur.execute('SELECT * FROM ' + self.runner.safe_identifier(table) + ' LIMIT 0')
                cur.fetchall()
                cur.execute('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s',
                            (schema, table))
                row = cur.fetchone()
                require(row and row['ENGINE'] == 'InnoDB', 'TARGET_NOT_INNODB')
                proof = self.runner.runtime_trigger_absence(cur, schema, table)
                cur.execute('SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION, EXTRA, GENERATION_EXPRESSION '
                            'FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s', (schema, table))
                metadata = {r['COLUMN_NAME']: r for r in cur.fetchall()}
                cur.execute("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=%s "
                            "AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX", (schema, table))
                pk = [r['COLUMN_NAME'] for r in cur.fetchall()]
                require(len(pk) == 1 and pk[0].lower() == 'id', 'TARGET_PRIMARY_KEY_CHANGED')
                yield cur, metadata
                require(self.runner.runtime_trigger_absence(cur, schema, table) == proof, 'TRIGGER_PROOF_CHANGED')
                db.rollback()
        except Exception:
            db.rollback()
            raise
        finally:
            try:
                if acquired:
                    with db.cursor() as cur:
                        cur.execute('SELECT RELEASE_LOCK(%s)', (lock,))
            finally: db.close()

    def read_row(self, cur, table, record):
        cols, pk = record['columns'], record['pk'][0]
        value = self.runner.decode_sql(record['values'][cols.index(pk)])
        cur.execute('SELECT * FROM ' + self.runner.safe_identifier(table) + ' WHERE '
                    + self.runner.safe_identifier(pk) + '=%s', (value,))
        row = cur.fetchone()
        require(row is not None and set(cols).issubset(row), 'REVIEWED_ROW_MISSING')
        return row

    def preservation(self, snapshot=None):
        salt = snapshot['salt'] if snapshot else secrets.token_hex(32)
        captured = {}
        for table in ('usuaris', 'funcionalitats'):
            with self.session('intra_dev', table) as (cur, metadata):
                for key in sorted(k for k in self.policy['preserve'] if k.startswith('intra_dev.' + table + ':')):
                    record = self.targets[key]
                    current = self.read_row(cur, table, record)
                    if snapshot is None:
                        check_observation(self.runner, record, current, metadata, self.policy['preserve'][key])
                    captured[key] = fingerprint(current, salt)
        require(len(captured) == 34, 'PRESERVATION_COUNT_DIFFERS')
        result = {'salt': salt, 'fingerprints': captured,
                  'server_uuid': self.routes['intra_dev']['expected_server_uuid']}
        require(snapshot is None or result == snapshot, 'PRESERVED_INTRA_STATE_CHANGED')
        return result

    def verify_mailing(self):
        """The user deleted the two test rows; accept absent or original only."""
        counts = {'absent': 0, 'already_original': 0}
        with self.session('web_dev', 'mailing') as (cur, metadata):
            for key in sorted(self.policy['reintroduce']):
                record = self.targets[key]
                values = [self.runner.decode_sql(v) for v in record['values']]
                identifier = values[record['columns'].index('id')]
                cur.execute('SELECT * FROM `mailing` WHERE `id`=%s', (identifier,))
                current = cur.fetchone()
                if current is None:
                    counts['absent'] += 1
                else:
                    require(self.runner.verify_row_match(current, record['columns'], values, metadata),
                            'MAILING_ID_STILL_OCCUPIED_BY_DIFFERENT_DATA')
                    counts['already_original'] += 1
        return counts

    def prepare_area(self):
        require(not self.area.is_symlink(), 'RECONCILIATION_SYMLINK')
        if self.area.exists(): return
        snapshot = self.preservation()
        self.verify_mailing()
        with tempfile.TemporaryDirectory(prefix='reconcile-build-', dir=self.work) as temp:
            stage = Path(temp)
            bundle = stage / 'batches'
            bundle.mkdir(mode=0o700)
            for name, data in self.payloads.items():
                target = bundle / name
                target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
                with target.open('xb') as stream: stream.write(data)
                target.chmod(0o600)
            save(bundle / 'manifest.json', self.derived)
            save(stage / 'preserved.json', snapshot)
            self.conflicts.prepare_review(bundle, self.inputs, sorted(self.updates.ALLOWED_TABLES), stage / 'conflicts.json')
            files = {name: digest(stage / name) for name in
                     ('batches/manifest.json','preserved.json','conflicts.json')}
            save(stage / 'binding.json', {'decision_id': DECISION,
                 'policy_sha256': digest(self.root / 'reconcile-policy.json'),
                 'original_manifest_sha256': digest(self.original / 'manifest.json'),
                 'files': files})
            self.preservation(snapshot)
            os.rename(stage, self.area)

    def validate_area(self):
        binding = json.loads(self.panel.private_path(self.area / 'binding.json').read_text())
        require(binding['decision_id'] == DECISION and
                binding['policy_sha256'] == digest(self.root / 'reconcile-policy.json') and
                binding['original_manifest_sha256'] == digest(self.original / 'manifest.json'), 'RECONCILIATION_BINDING_CHANGED')
        require(set(binding['files']) == {'batches/manifest.json','preserved.json','conflicts.json'},
                'RECONCILIATION_BINDING_FILES_CHANGED')
        for name, sha in binding['files'].items():
            path = self.panel.private_path(self.area / name)
            require(self.area in path.parents and digest(path) == sha, 'RECONCILIATION_EVIDENCE_CHANGED')
        require(json.loads((self.area / 'batches/manifest.json').read_text()) == self.derived, 'DERIVATION_CHANGED')
        for name, data in self.payloads.items():
            path = self.panel.private_path(self.area / 'batches' / name)
            require(path.read_bytes() == data, 'DERIVED_BATCH_CHANGED')
        self.preservation(json.loads((self.area / 'preserved.json').read_text()))
        return binding

    def run_updates(self):
        result = self.runner.process(self.original, 'verify', None, 0,
            update_plan=self.work / 'updates/source_authoritative_updates.json',
            expected_update_plan_sha256=self.binding['files']['updates/source_authoritative_updates.json'])
        self.panel.validate_result(result, 'updates', 'verify')
        self.reports.append({'operation':'updates', 'mode':'verify', 'result':result})

    def run_inserts(self, mode, binding):
        self.validate_area()
        result = self.runner.process(self.area / 'batches', mode,
            'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES' if mode == 'apply' else None, 0,
            conflict_review=self.area / 'conflicts.json',
            expected_conflict_review_sha256=binding['files']['conflicts.json'])
        save(self.area / ('report-' + str(__import__('time').time_ns()) + '-inserts-' + mode + '.json'), result)
        require(result['all_batches_visited'] and result['all_selected_batches_visited'] and result['divergent'] == 0
                and result['initial_snapshot_conflict_rows'] == 979
                and result['verified_matching_snapshot_conflict_rows'] == 964
                and result['unresolved_snapshot_conflict_rows'] == 15
                and result['selected_review_required'] is False
                and result['inserted'] + result['already_present'] + result['missing'] == 3041,
                'DERIVED_INSERTS_INCOMPLETE_OR_DIVERGENT')
        require(mode == 'dry-run' or result['missing'] == 0, 'INSERTS_STILL_MISSING')
        self.validate_area()
        self.reports.append({'operation':'inserts', 'mode':mode, 'result':result,
                             'preserved_existing_intra_rows':34, 'original_cohort_rows':3075})

    def run_admin(self, mode):
        result = self.runner.process(self.work / 'administrative-copy', mode,
            'APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY' if mode == 'apply' else None, 0,
            administrative_copy=True,
            expected_administrative_manifest_sha256=self.binding['files']['administrative-copy/manifest.json'])
        self.panel.validate_result(result, 'admin', mode)
        self.reports.append({'operation':'admin', 'mode':mode, 'result':result})

    def execute(self):
        action = self.config.get('action')
        require(action in ACTIONS, 'UNKNOWN_RECONCILIATION_ACTION')
        writing = action.startswith('apply-')
        require(not action.startswith('apply-') or self.config.get('allow_writes') is True, 'WRITES_NOT_ENABLED')
        lock_path = self.panel.private_path(self.work / 'panel.lock')
        require(lock_path.is_file(), 'EXISTING_PANEL_LOCK_REQUIRED')
        with lock_path.open('rb') as lock:
            try: fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError: raise Stop('MIGRATION_STILL_RUNNING') from None
            self.load_modules()
            if writing:
                os.environ['PRISMA_MIGRATION_DEV_APPROVED'] = 'YES'
                os.environ['PRISMA_MIGRATION_REVIEWED_DATA_APPROVED'] = 'YES'
            if action == 'apply-admin':
                require(self.config.get('factures_writers_quiesced') is True, 'ADMIN_WRITERS_MUST_BE_STOPPED')
                os.environ['PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED'] = 'YES'
                os.environ['PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED'] = 'YES'
            self.run_updates()
            if action == 'check-inserts': self.prepare_area()
            require(self.area.is_dir(), 'CHECK_INSERTS_FIRST')
            binding = self.validate_area()
            mailing = self.verify_mailing()
            if action in {'check-inserts','apply-inserts'}:
                self.run_inserts('dry-run', binding)
                if writing:
                    self.run_inserts('apply', binding)
                    self.run_inserts('verify', binding)
            else:
                self.run_inserts('verify', binding)
                if action == 'verify': self.run_admin('verify')
                else:
                    self.run_admin('dry-run')
                    if writing:
                        self.run_admin('apply')
                        self.run_admin('verify')
            self.validate_area()
            return {'status':'SELECTED_PHASE_VERIFIED_WITH_PRESERVATION','action':action,
                    'decision_id':DECISION,'mailing_before_phase':mailing,'preserved_existing_intra_rows':34,'replaced_existing_rows':0,
                    'global_migration_complete':False,'sif_data_modified':False,'reports':self.reports}


def main():
    os.umask(0o077)
    try:
        result = Reconciliation(Path(sys.argv[1]).resolve(), json.load(sys.stdin), sys.argv[2]).execute()
        print(json.dumps(result, ensure_ascii=False), flush=True)
        return 0
    except Exception as error:
        # Fixed codes only; never emit SQL, data values or connection secrets.
        code = error.args[0] if isinstance(error, Stop) else 'RECONCILIATION_REQUIRES_REVIEW'
        out = {'status':'BLOCKED','code':code,'error_type':type(error).__name__,
               'global_migration_complete':False}
        if type(error).__module__.startswith('pymysql.') and error.args and type(error.args[0]) is int:
            out['mysql_error_number'] = error.args[0]
        print(json.dumps(out), flush=True)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
