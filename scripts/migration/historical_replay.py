#!/usr/bin/env python3
"""Prepare and replay a reviewed SIF snapshot in an isolated MySQL rehearsal.

This is data restoration, not legacy transformation, payment verification or PROD cutover.
No SQL from the input dump is executed. No schema migration, DROP or UPDATE is issued.
"""
from __future__ import annotations
import argparse
import contextlib
import datetime
import decimal
import hashlib
import io
import json
import os
from pathlib import Path
import re
import tempfile
import zipfile

VERSION = 'prisma-historical-replay-v1'
# Fixed dependencies; all identities are preserved, including numeric line IDs.
TABLES = (
    'commercial_operation', 'commercial_operation_party', 'commercial_operation_line',
    'enrollment_import_run', 'enrollment_import_item', 'factura', 'factura_linia',
    'factura_documents', 'factura_rectificacio', 'payment_transaction',
    'payment_external_receipt_claim', 'payment_allocation', 'credit_balance',
    'enrollment_fund_movement', 'enrollment_fund_movement_provenance',
    'operation_line_invoice_link', 'reconciliation_run', 'reconciliation_item',
    'operational_event', 'fact_rels', 'fact_rels_context', 'billing_profile_history',
    'invoice_before_payment_coverage', 'historical_invoice_legacy_coverage', 'sif_audit_event',
)
# A historical snapshot cannot restore live fiscal activity, workers or deliveries.
FORBIDDEN = frozenset(('factura_registres', 'fiscal_queue', 'aeat_submission_attempt',
    'redsys_payment_intent', 'redsys_notifications', 'redsys_callback_queue',
    'notification_outbox', 'notification_delivery_attempt', 'document_job',
    'electronic_invoice_delivery', 'payment_link'))
TECHNICAL_OMISSIONS = frozenset(('sif_schema_migration', 'sif_seed_migration', 'fiscal_sequence', 'fiscal_chain_state', 'sif_version_state'))
TARGET = re.compile(r'^sif_test_rebuild_[a-z0-9_]{1,32}$')
IDENTIFIER = re.compile(r'^[A-Za-z_][A-Za-z0-9_]*$')
TOKEN = re.compile(r"'(?:\\[\s\S]|''|[^'\\])*'|NULL|[-+]?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?")
ESCAPES = {'0': '\0', 'n': '\n', 'r': '\r', 't': '\t', 'b': '\b', 'Z': '\x1a'}

class ReplayError(Exception):
    pass

def require(condition, code):
    if not condition:
        raise ReplayError(code)

def sha_file(path):
    h = hashlib.sha256()
    with Path(path).open('rb') as f:
        for data in iter(lambda: f.read(1024 * 1024), b''):
            h.update(data)
    return h.hexdigest()

def encoded(value):
    return json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(',', ':'), allow_nan=False).encode('utf-8')

def ident(name):
    require(isinstance(name, str) and IDENTIFIER.fullmatch(name), 'INVALID_IDENTIFIER')
    return '`' + name + '`'

def decode(token):
    if token == 'NULL':
        return None
    if not token.startswith("'"):
        return token
    return re.sub(r'\\([\s\S])', lambda m: ESCAPES.get(m[1], m[1]), token[1:-1]).replace("''", "'")

def tuple_values(text):
    require(text.startswith('('), 'UNSUPPORTED_DUMP_ROW')
    result, end = [], 1
    for match in TOKEN.finditer(text, 1):
        require(text[end:match.start()].strip() == ('' if not result else ','), 'UNSUPPORTED_DUMP_VALUE')
        result.append(decode(match[0])); end = match.end()
    require(text[end:].strip() in (')', '),', ');'), 'UNSUPPORTED_DUMP_ROW')
    return result

def normalized(value, kind):
    if value is None:
        return None
    if kind == 'json':
        if isinstance(value, (str, bytes)):
            value = json.loads(value)
        return value
    if isinstance(value, (datetime.datetime, datetime.date, datetime.time)):
        value = str(value)
    if isinstance(value, bytes):
        value = value.decode('utf-8')
    value = str(value)
    if kind in ('int', 'bigint', 'smallint', 'mediumint', 'tinyint'):
        return str(int(value))
    if kind in ('decimal', 'numeric', 'double', 'float'):
        number = decimal.Decimal(value)
        require(number.is_finite(), 'NONFINITE_NUMBER')
        return format(number.normalize(), 'f') if number else '0'
    if kind in ('datetime', 'timestamp', 'time') and '.' in value:
        value = value.rstrip('0').rstrip('.')
    return value

def row_hash(row, spec):
    require(len(row) == len(spec['columns']), 'ROW_SHAPE_MISMATCH')
    return hashlib.sha256(encoded([normalized(v, k) for v, k in zip(row, spec['types'])])).digest()

def fingerprint(hashes):
    h = hashlib.sha256()
    for digest in sorted(hashes):
        h.update(digest)
    return h.hexdigest()

@contextlib.contextmanager
def dump_stream(path):
    if zipfile.is_zipfile(path):
        with zipfile.ZipFile(path) as archive:
            names = [n for n in archive.namelist() if not n.endswith('/')]
            require(len(names) == 1 and names[0].lower().endswith('.sql'), 'EXPECTED_ONE_SQL_DUMP')
            with archive.open(names[0]) as raw, io.TextIOWrapper(raw, encoding='utf-8') as text:
                yield text
    else:
        with Path(path).open(encoding='utf-8') as text:
            yield text

def historical_row(table, columns, values):
    row = dict(zip(columns, values))
    if table == 'factura':
        require(row.get('ESTAT_FACTURA') == 'HISTORICAL' and row.get('ESTAT_AEAT') == 'NO_VERIFACTU'
                and row.get('SOURCE_CHANNEL') == 'MIGRACIO', 'NONHISTORICAL_INVOICE')
    if table == 'payment_transaction':
        require(row.get('SOURCE_CHANNEL') == 'MIGRACIO', 'NONHISTORICAL_PAYMENT')
    if table == 'commercial_operation':
        require(row.get('CLASSIFICATION') == 'HISTORICAL_ARCHIVE' and row.get('STATUS') == 'HISTORICAL',
                'NONHISTORICAL_OPERATION')
    # ENTITAT is neither read nor required on an enrollment snapshot.

def prepare(source, output, expected_source_sha256, baseline_sha):
    require(re.fullmatch(r'[0-9a-f]{64}', expected_source_sha256 or ''), 'SOURCE_HASH_REQUIRED')
    require(re.fullmatch(r'[0-9a-f]{40}', baseline_sha or ''), 'BASELINE_SHA_REQUIRED')
    require(sha_file(source) == expected_source_sha256, 'SOURCE_HASH_MISMATCH')
    output = Path(output)
    require(not output.exists(), 'OUTPUT_ALREADY_EXISTS')
    output.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='sif-replay-') as private:
        private = Path(private); specs = {}; handles = {}; hashes = {}; counts = {}; ddl = None
        current = None; cols = None; skip = False; omitted = {}
        try:
            with dump_stream(source) as stream:
                for line in stream:
                    match = re.match(r'CREATE TABLE `([^`]+)` \(', line)
                    if match:
                        ddl = match[1]; current = None; cols = None
                        if ddl in TABLES:
                            require(ddl not in specs, 'DUPLICATE_TABLE_DDL')
                            specs[ddl] = {'columns': [], 'types': []}
                            counts[ddl] = 0; hashes[ddl] = []
                        continue
                    if ddl:
                        if line.startswith(')'):
                            ddl = None
                        elif ddl in TABLES:
                            field = re.match(r'\s*`([^`]+)`\s+([A-Za-z]+)', line)
                            if field:
                                ident(field[1]); specs[ddl]['columns'].append(field[1]); specs[ddl]['types'].append(field[2].lower())
                        continue
                    match = re.match(r'INSERT INTO `([^`]+)` \((.*?)\) VALUES\s*$', line)
                    if match:
                        current = match[1]; cols = re.findall(r'`([^`]+)`', match[2]); skip = current not in TABLES
                        if not skip:
                            require(current in specs and cols == specs[current]['columns'], 'DUMP_INSERT_SHAPE_MISMATCH')
                            if current not in handles:
                                handles[current] = (private / (current + '.jsonl')).open('wb')
                        continue
                    if current and line.startswith('('):
                        require(current not in FORBIDDEN, 'LIVE_ACTIVITY_PRESENT')
                        if skip:
                            require(current in TECHNICAL_OMISSIONS, 'UNSUPPORTED_NONEMPTY_TABLE')
                            omitted[current] = omitted.get(current, 0) + 1
                        if not skip:
                            values = tuple_values(line.rstrip('\n'))
                            require(len(values) == len(cols), 'DUMP_INSERT_SHAPE_MISMATCH')
                            historical_row(current, cols, values)
                            hashes[current].append(row_hash(values, specs[current]))
                            handles[current].write(encoded(values) + b'\n'); counts[current] += 1
                    elif current and not skip and line.strip() and not line.startswith('--'):
                        raise ReplayError('UNSUPPORTED_MULTILINE_INSERT')
                    if line.rstrip().endswith(');'):
                        current = None
            require(current is None, 'UNTERMINATED_INSERT')
            require(counts.get('factura', 0) > 0, 'HISTORICAL_INVOICES_REQUIRED')
            require(sha_file(source) == expected_source_sha256, 'SOURCE_CHANGED_DURING_PREPARATION')
        finally:
            for handle in handles.values():
                handle.close()
        manifest = {'format': VERSION, 'purpose': 'ISOLATED_REHEARSAL_FROM_REVIEWED_SIF_SNAPSHOT',
            'baseline_sha': baseline_sha, 'source_sha256': expected_source_sha256,
            'external_evidence': 'RECORDED_REFERENCES_NOT_EXTERNALLY_REVERIFIED',
            'not_legacy_transformation': True, 'not_production_cutover': True,
            'preserve_source_identities': True, 'technical_tables_not_restored': omitted, 'tables': {}}
        for table in TABLES:
            if table not in specs:
                continue
            file = private / (table + '.jsonl')
            if not file.exists():
                file.touch()
            manifest['tables'][table] = {**specs[table], 'rows': counts[table], 'sha256': sha_file(file),
                                         'fingerprint': fingerprint(hashes[table])}
        # Build privately and publish atomically; no incomplete package on parse/CRC failure.
        descriptor, temporary = tempfile.mkstemp(prefix='.sif-replay-', dir=output.parent)
        os.close(descriptor)
        try:
            with zipfile.ZipFile(temporary, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as archive:
                archive.writestr('manifest.json', encoded(manifest))
                for table in manifest['tables']:
                    archive.write(private / (table + '.jsonl'), table + '.jsonl')
            os.link(temporary, output)  # Refuse an output created concurrently.
        finally:
            Path(temporary).unlink(missing_ok=True)
    return {'ok': True, 'mode': 'PACKAGE_PREPARED', 'package_sha256': sha_file(output),
            'tables': {t: s['rows'] for t, s in manifest['tables'].items()},
            'production_ready': False}

@contextlib.contextmanager
def package(path, expected_hash):
    require(re.fullmatch(r'[0-9a-f]{64}', expected_hash or ''), 'PACKAGE_HASH_REQUIRED')
    require(sha_file(path) == expected_hash, 'PACKAGE_HASH_MISMATCH')
    with zipfile.ZipFile(path) as archive:
        require(len(archive.namelist()) == len(set(archive.namelist())), 'DUPLICATE_ZIP_MEMBER')
        require(archive.getinfo('manifest.json').file_size < 1024 * 1024, 'MANIFEST_TOO_LARGE')
        manifest = json.loads(archive.read('manifest.json'))
        require(manifest.get('format') == VERSION and manifest.get('not_production_cutover') is True
                and manifest.get('not_legacy_transformation') is True, 'INVALID_MANIFEST')
        tables = manifest.get('tables')
        require(isinstance(tables, dict) and 'factura' in tables and set(tables) <= set(TABLES), 'INVALID_TABLE_SET')
        require(set(archive.namelist()) == {'manifest.json'} | {t + '.jsonl' for t in tables}, 'UNEXPECTED_ZIP_MEMBER')
        for table, spec in tables.items():
            require(spec['columns'] and len(spec['columns']) == len(set(spec['columns'])) == len(spec['types']), 'INVALID_COLUMN_SET')
            for column in spec['columns']:
                ident(column)
            count = 0; hashes = []; h = hashlib.sha256()
            with archive.open(table + '.jsonl') as f:
                for line in f:
                    h.update(line); row = json.loads(line)
                    require(isinstance(row, list) and all(v is None or isinstance(v, str) for v in row), 'INVALID_ROW')
                    historical_row(table, spec['columns'], row)
                    hashes.append(row_hash(row, spec)); count += 1
            require(count == spec['rows'] and h.hexdigest() == spec['sha256']
                    and fingerprint(hashes) == spec['fingerprint'], 'PACKAGE_CONTENT_MISMATCH')
        yield archive, manifest

def check_target(environment, schema):
    require(environment in ('test', 'local') and TARGET.fullmatch(schema or ''), 'ISOLATED_REHEARSAL_ONLY')

def replay(connection, archive, manifest, execute=False, dialect='mysql'):
    """One transaction; existing tables must be empty or exactly equal to the package.

    SQLite is used solely by tests. The CLI can connect only to MySQL rehearsal schemas.
    """
    placeholder = '?' if dialect == 'sqlite' else '%s'
    def query(sql, params=()):
        cursor = connection.cursor(); cursor.execute(sql, params); return cursor
    def actual_spec(table):
        if dialect == 'sqlite':
            return {r[1]: {'type': r[2].split('(')[0].lower(), 'required': bool(r[3]) and r[4] is None} for r in query('PRAGMA table_info(' + ident(table) + ')')}
        data = query('SHOW COLUMNS FROM ' + ident(table)).fetchall()
        return {r[0]: {'type': r[1].split('(')[0].lower(), 'required': r[2] == 'NO' and r[4] is None and 'auto_increment' not in r[5]} for r in data}
    def digest_table(table, spec):
        cursor = query('SELECT ' + ','.join(ident(x) for x in spec['columns']) + ' FROM ' + ident(table))
        digests = []
        while True:
            batch = cursor.fetchmany(500)
            if not batch:
                break
            digests.extend(row_hash(row, spec) for row in batch)
        return len(digests), fingerprint(digests)
    # No locks or writes in default preflight. Every condition is rechecked under lock on apply.
    lock = False
    try:
        if dialect == 'mysql':
            schema, server_uuid = query('SELECT DATABASE(), @@server_uuid').fetchone()
            if execute:
                lock_name = 'sif:rebuild:' + hashlib.sha256(schema.encode()).hexdigest()[:32]
                require(query('SELECT GET_LOCK(%s, 0)', (lock_name,)).fetchone()[0] == 1, 'REPLAY_ALREADY_RUNNING')
                lock = True
            require(query('SELECT @@FOREIGN_KEY_CHECKS').fetchone()[0] == 1, 'FOREIGN_KEYS_REQUIRED')
            for table in manifest['tables']:
                engine = query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', (table,)).fetchone()
                require(engine and engine[0].upper() == 'INNODB', 'INNODB_REQUIRED')
            target_tables = [row[0] for row in query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'").fetchall()]
            for table in target_tables:
                if table not in manifest['tables'] and table not in TECHNICAL_OMISSIONS:
                    require(query('SELECT COUNT(*) FROM ' + ident(table)).fetchone()[0] == 0, 'TARGET_HAS_UNRELATED_DATA')
            for table in FORBIDDEN:
                exists = query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', (table,)).fetchone()[0]
                require(not exists or query('SELECT COUNT(*) FROM ' + ident(table)).fetchone()[0] == 0, 'TARGET_HAS_LIVE_ACTIVITY')
        if execute:
            if dialect == 'sqlite':
                connection.execute('BEGIN')
            else:
                connection.begin()
        states = {}
        for table, spec in manifest['tables'].items():
            actual = actual_spec(table)
            require(set(spec['columns']) <= set(actual), 'TARGET_SCHEMA_COLUMNS_MISSING')
            require(not any(v['required'] for k, v in actual.items() if k not in spec['columns']), 'TARGET_NEW_REQUIRED_COLUMN')
            # Prevent JSON/numeric equivalence normalization from hiding a target text-type change.
            for column, kind in zip(spec['columns'], spec['types']):
                require(actual[column]['type'] == kind, 'TARGET_COLUMN_TYPE_CHANGED')
            count, digest = digest_table(table, spec)
            if count:
                require(count == spec['rows'] and digest == spec['fingerprint'], 'TARGET_CONTENT_CONFLICT')
                states[table] = 'REUSED_IDENTICAL'
            else:
                states[table] = 'EMPTY'
        if execute:
            for table in TABLES:
                if table not in manifest['tables'] or states[table] == 'REUSED_IDENTICAL':
                    continue
                spec = manifest['tables'][table]
                sql = 'INSERT INTO ' + ident(table) + ' (' + ','.join(ident(x) for x in spec['columns']) + ') VALUES (' + ','.join([placeholder] * len(spec['columns'])) + ')'
                with archive.open(table + '.jsonl') as f:
                    batch = []
                    for line in f:
                        batch.append(json.loads(line))
                        if len(batch) >= 250:
                            connection.cursor().executemany(sql, batch); batch.clear()
                    if batch:
                        connection.cursor().executemany(sql, batch)
                count, digest = digest_table(table, spec)
                require(count == spec['rows'] and digest == spec['fingerprint'], 'POSTFLIGHT_MISMATCH')
                states[table] = 'INSERTED_AND_VERIFIED'
            connection.commit()
        return {'ok': True, 'mode': 'REPLAYED' if execute else 'READ_ONLY_PREFLIGHT', 'tables': states,
                'post_steps_required': ['RECONCILE_CURRENT_SCHEMA_AND_LEDGER', 'AUDIT_WEB_UUID_LINKS', 'PLAN_CUTOVER_SEQUENCES_SEPARATELY'] +
                    ([] if 'historical_invoice_legacy_coverage' in manifest['tables'] else ['BACKFILL_UC011_LEGACY_IDENTITY_AFTER_REPLAY']),
                'production_ready': False}
    except BaseException:
        if execute:
            connection.rollback()
        raise
    finally:
        if lock:
            query('SELECT RELEASE_LOCK(%s)', (lock_name,))

def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='command', required=True)
    p = sub.add_parser('prepare'); p.add_argument('--source', required=True); p.add_argument('--output', required=True)
    p.add_argument('--expected-source-sha256', required=True); p.add_argument('--baseline-sha', required=True)
    for action in ('verify', 'replay'):
        p = sub.add_parser(action); p.add_argument('--package', required=True); p.add_argument('--expected-package-sha256', required=True)
        if action == 'replay':
            p.add_argument('--schema', required=True); p.add_argument('--expected-server-uuid', required=True)
            p.add_argument('--execute', action='store_true'); p.add_argument('--confirm')
    args = parser.parse_args(argv)
    try:
        if args.command == 'prepare':
            result = prepare(args.source, args.output, args.expected_source_sha256, args.baseline_sha)
        else:
            with package(args.package, args.expected_package_sha256) as (archive, manifest):
                if args.command == 'verify':
                    result = {'ok': True, 'mode': 'PACKAGE_VERIFIED', 'tables': {t:s['rows'] for t,s in manifest['tables'].items()}, 'production_ready': False}
                else:
                    check_target(os.environ.get('SIF_ENV'), args.schema)
                    require(not args.execute or args.confirm == 'REPLAY_REVIEWED_SNAPSHOT_IN_ISOLATED_TEST', 'EXECUTE_CONFIRMATION_REQUIRED')
                    require(args.execute or args.confirm is None, 'CONFIRMATION_REQUIRES_EXECUTE')
                    import pymysql  # Optional only for MySQL replay; never needed to prepare/verify.
                    config = {k: os.environ.get('SIF_REBUILD_DB_' + k.upper()) for k in ('host', 'user', 'password')}
                    require(all(config.values()), 'REBUILD_CONNECTION_REQUIRED')
                    config.update(database=args.schema, charset='utf8mb4', autocommit=True,
                                  port=int(os.environ.get('SIF_REBUILD_DB_PORT', '3306')),
                                  sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', connect_timeout=10)
                    connection = pymysql.connect(**config)
                    try:
                        with connection.cursor() as cursor:
                            cursor.execute('SELECT DATABASE(), @@server_uuid'); actual = cursor.fetchone()
                        require(actual == (args.schema, args.expected_server_uuid), 'TARGET_IDENTITY_MISMATCH')
                        result = replay(connection, archive, manifest, args.execute)
                    finally:
                        connection.close()
        print(json.dumps(result, ensure_ascii=False, indent=2)); return 0
    except (ReplayError, OSError, ValueError, KeyError, zipfile.BadZipFile, ImportError, decimal.InvalidOperation) as error:
        code = str(error) if isinstance(error, ReplayError) else 'PACKAGE_OR_CONFIGURATION_FAILURE'
        print(json.dumps({'ok': False, 'error_code': code, 'production_ready': False})); return 2
    except Exception:
        # Database errors can include PII or SQL; expose only a generic code.
        print(json.dumps({'ok': False, 'error_code': 'DATABASE_FAILURE_ROLLED_BACK_IF_APPLY', 'production_ready': False})); return 2

if __name__ == '__main__':
    raise SystemExit(main())
