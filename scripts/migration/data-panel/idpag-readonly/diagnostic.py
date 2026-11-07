"""Standalone read-only adapter for the existing canonical IDPAG planners."""
import base64
from contextlib import contextmanager
import datetime as dt
import fcntl
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import zipfile

PACKAGE_SHA = '7432cae747a91e01d949ebba69d6b5b2b7948c902163221befd2fea2579d24c3'
RUN_SHA = '129457b9de8e3d2e76cf73c21d9164914003ae23f72de5a0e1d55577a459d5df'
SOURCE_COMMIT = '185cc9960b463ba25a3f02cd496289a3554c9276'
DIAGNOSTIC_KIND = '@@DIAGNOSTIC_KIND@@'
ADAPTER_SOURCE_COMMIT = '@@ADAPTER_SOURCE_COMMIT@@'
BUNDLE_BASE64 = '@@BUNDLE_BASE64@@'
BUNDLE_SHA256 = '@@BUNDLE_SHA256@@'
SOURCE_HASHES = json.loads('@@SOURCE_HASHES@@')
MIGRATION_DIR = 'scripts/migration/4bd-2026-10-29'


class DiagnosticStop(RuntimeError):
    pass


def require(condition, code):
    if not condition:
        raise DiagnosticStop(code)


class SelectOnlyCursor:
    def __init__(self, cursor):
        self.cursor = cursor

    def execute(self, query, args=()):
        require(isinstance(query, str) and query.lstrip().upper().startswith('SELECT ')
                and not any(token in query for token in (';', '/*', '--', '#'))
                and not re.search(r'\b(INTO|FOR\s+UPDATE|LOCK\s+IN\s+SHARE|'
                                  r'GET_LOCK|RELEASE_LOCK|LAST_INSERT_ID)\b', query, re.I),
                'NON_READONLY_QUERY_REFUSED')
        return self.cursor.execute(query, args)

    def executemany(self, *args, **kwargs):
        raise DiagnosticStop('NON_READONLY_QUERY_REFUSED')

    def fetchall(self):
        return self.cursor.fetchall()

    def fetchone(self):
        return self.cursor.fetchone()


class SelectOnlyConnection:
    def __init__(self, connection):
        self.connection = connection

    @contextmanager
    def cursor(self):
        with self.connection.cursor() as cursor:
            yield SelectOnlyCursor(cursor)


def unpack_sources(destination):
    raw = base64.b64decode(BUNDLE_BASE64, validate=True)
    require(hashlib.sha256(raw).hexdigest() == BUNDLE_SHA256, 'SOURCE_BUNDLE_CHANGED')
    with zipfile.ZipFile(io.BytesIO(raw)) as bundle:
        names = bundle.namelist()
        require(len(names) == len(set(names)) and set(names) == set(SOURCE_HASHES),
                'SOURCE_FILE_SET_CHANGED')
        for name in names:
            parts = Path(name).parts
            require(not Path(name).is_absolute() and '..' not in parts and '\\' not in name,
                    'SOURCE_PATH_INVALID')
            data = bundle.read(name)
            require(hashlib.sha256(data).hexdigest() == SOURCE_HASHES[name], 'SOURCE_FILE_CHANGED')
            path = destination / name
            path.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
            with path.open('xb') as stream:
                stream.write(data)
            path.chmod(0o600)


def run_plans(db, ddl, schema_module, highwater_module):
    # No apply()/main() call. The proxy exposes SELECT only and the MySQL
    # transaction is independently READ ONLY.
    first = {'structure': schema_module.plan(db), 'highwater': highwater_module.plan(db)}
    second = {'structure': schema_module.plan(db), 'highwater': highwater_module.plan(db)}
    require(first == second, 'IDPAG_OBSERVATION_CHANGED')
    structure, highwater = first['structure'], first['highwater']
    require(structure['target_identity'] == highwater['target_identity'], 'PLAN_IDENTITIES_DIFFER')
    reasons = set(structure['review_codes']) | set(highwater['review_codes'])
    source_columns = {}
    for table in ('inscripcions', 'respGrups'):
        catalog = ddl.catalog(db, table)
        source_columns[table] = [col for col in (catalog or {}).get('columns', [])
                                 if col['COLUMN_NAME'] == 'IDPAG']
        if catalog and catalog['table']['ENGINE'] != 'InnoDB':
            reasons.add('IDPAG_SOURCE_NOT_INNODB:' + table)
    if structure['state'] == 'REVIEW' or highwater['state'] == 'REVIEW' or reasons:
        state = 'REVIEW_REQUIRED'
    elif structure['state'] == 'PENDING':
        state = 'STRUCTURE_REVIEW_REQUIRED'
    elif highwater['state'] == 'PENDING':
        state = 'HIGHWATER_RECONCILIATION_PENDING'
    else:
        state = 'HIGHWATER_VERIFIED'
    return {'diagnosis_state': state, 'review_codes': sorted(reasons),
            'canonical_plans': first, 'sequence_catalog': ddl.catalog(db, 'idpag_sequence'),
            'source_idpag_columns': source_columns,
            'source_rows_modified': False, 'counter_modified': False,
            'apply_authorized_by_this_diagnosis': False,
            'business_idpag_groupings_validated': False}


def inspect_connection(connection, route, ddl, schema_module, highwater_module):
    lock = highwater_module.ALLOCATOR_LOCK
    acquired = False
    try:
        with connection.cursor() as cur:
            cur.execute('SELECT DATABASE() AS db, @@server_uuid AS uuid')
            identity = cur.fetchone()
            require(identity['db'] == 'web_dev' and
                    identity['uuid'].lower() == route['expected_server_uuid'], 'TARGET_IDENTITY_DIFFERS')
            cur.execute('SELECT GET_LOCK(%s,0) AS locked', (lock,))
            require(cur.fetchone()['locked'] == 1, 'IDPAG_ALLOCATOR_BUSY')
            acquired = True
            cur.execute('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')
            # Acquire metadata locks on every currently existing table, without
            # querying a missing counter. No process/legacy writer is stopped.
            for table in ('idpag_sequence', 'inscripcions', 'respGrups'):
                cur.execute('SELECT TABLE_NAME FROM information_schema.TABLES '
                            'WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s', ('web_dev', table))
                if cur.fetchone():
                    cur.execute('SELECT 1 FROM ' + ddl.ident(table) + ' LIMIT 0')
                    cur.fetchall()
        result = run_plans(SelectOnlyConnection(connection), ddl, schema_module, highwater_module)
        require(result['canonical_plans']['highwater']['target_identity'] ==
                {'schema': 'web_dev', 'server_uuid': route['expected_server_uuid']},
                'TARGET_IDENTITY_DIFFERS')
        return result
    finally:
        try:
            connection.rollback()
        finally:
            try:
                if acquired:
                    with connection.cursor() as cur:
                        cur.execute('SELECT RELEASE_LOCK(%s) AS released', (lock,))
                        cur.fetchone()
            finally:
                connection.close()


def execute(root, config):
    require(DIAGNOSTIC_KIND in ('idpag', 'relations'), 'UNKNOWN_DIAGNOSTIC_KIND')
    require(hashlib.sha256((root / 'run.py').read_bytes()).hexdigest() == RUN_SHA,
            'PINNED_PANEL_CHANGED')
    spec = importlib.util.spec_from_file_location('idpag_existing_panel', root / 'run.py')
    panel = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(panel)
    panel.verify_package(PACKAGE_SHA)
    public = panel.private_path(config['document_root'])
    work = panel.private_path(config['work_dir'])
    require(public.is_dir() and work.is_dir() and work.stat().st_mode & 0o777 == 0o700,
            'PRIVATE_WORK_0700_REQUIRED')
    for path in (root, work):
        require(path != public and public not in path.parents, 'PRIVATE_PATH_INSIDE_WEB')
    lock_path = panel.private_path(work / 'panel.lock')
    require(lock_path.is_file(), 'EXISTING_PANEL_LOCK_REQUIRED')
    with lock_path.open('rb') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_SH | fcntl.LOCK_NB)
        except BlockingIOError:
            raise DiagnosticStop('DATA_MIGRATION_STILL_RUNNING') from None
        with tempfile.TemporaryDirectory(prefix=DIAGNOSTIC_KIND + '-readonly-', dir=work) as folder:
            source = Path(folder) / 'code'
            unpack_sources(source)
            sys.path.insert(0, str(root / 'vendor'))
            sys.path.insert(0, str(source / MIGRATION_DIR))
            import nonfiscal_batch_runner as runner
            import additive_schema_runner as ddl
            import prepare_idpag_sequence_schema as schema_module
            import reconcile_idpag_highwater as highwater_module
            import pymysql
            entry = config['databases']['WEB']
            require(set(entry) == {'HOST','PORT','USER','PASSWORD','SERVER_UUID'}, 'WEB_ROUTE_FIELDS_INVALID')
            env = {}
            for key, value in entry.items():
                require(isinstance(value, (str, int)) and str(value) and '\x00' not in str(value),
                        'WEB_ROUTE_VALUE_INVALID')
                env['PRISMA_MIGRATION_WEB_DB_' + key] = str(value)
            route = runner.database_routes({'web_dev'}, environment=env)['web_dev']
            connection = pymysql.connect(host=route['host'], port=route['port'],
                user=route['user'], password=route['password'], database='web_dev',
                charset='utf8mb4', autocommit=False, connect_timeout=8, read_timeout=60,
                write_timeout=30, cursorclass=pymysql.cursors.DictCursor,
                init_command="SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', "
                             "time_zone='+00:00', transaction_isolation='REPEATABLE-READ'")
            if DIAGNOSTIC_KIND == 'relations':
                try:
                    module_path = source / 'scripts/migration/data-panel/idpag-readonly/web_relationships_readonly.py'
                    spec = importlib.util.spec_from_file_location('web_relationships_readonly', module_path)
                    relations = importlib.util.module_from_spec(spec)
                    spec.loader.exec_module(relations)
                except BaseException:
                    connection.close()
                    raise
                result = relations.inspect_connection(connection, route, ddl, SelectOnlyConnection, require)
            else:
                result = inspect_connection(connection, route, ddl, schema_module, highwater_module)
    return {'status':'DIAGNOSIS_COMPLETE', 'action':'check-' + DIAGNOSTIC_KIND + '-readonly',
            'database_writes':False, 'migration_executed':False, 'no_id_reserved':True,
            'global_migration_complete':False, 'schema':'web_dev',
            'source_commit':SOURCE_COMMIT, 'source_bundle_sha256':BUNDLE_SHA256,
            'adapter_source_commit':ADAPTER_SOURCE_COMMIT,
            'source_sha256':SOURCE_HASHES,
            'finished_at_utc':dt.datetime.now(dt.timezone.utc).isoformat(), **result}


def main():
    os.umask(0o077)
    try:
        result = execute(Path(sys.argv[1]).resolve(), json.load(sys.stdin))
        print(json.dumps(result, ensure_ascii=False), flush=True)
        return 0
    except Exception as error:
        result = {'status':'BLOCKED', 'code':'READONLY_DIAGNOSIS_FAILED',
                  'database_writes':False, 'migration_executed':False,
                  'global_migration_complete':False, 'error_type':type(error).__name__}
        if isinstance(error, DiagnosticStop):
            result['code'] = error.args[0]
        if type(error).__module__.startswith('pymysql.') and error.args and type(error.args[0]) is int:
            result['mysql_error_number'] = error.args[0]
        query_id = getattr(error, 'diagnostic_query', None)
        if isinstance(query_id, str) and re.fullmatch(r'Q[0-9]{2}', query_id):
            result['diagnostic_query'] = query_id
        print(json.dumps(result), flush=True)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
