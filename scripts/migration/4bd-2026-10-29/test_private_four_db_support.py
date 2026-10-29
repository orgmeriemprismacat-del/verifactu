"""Test fixtures only; never a production restore or migration entry point."""
import datetime
from decimal import Decimal
import hashlib
import json
import math
import sys
from types import SimpleNamespace
import unittest
from unittest.mock import patch

import additive_schema_runner as ddl
import dump_schema
import prepare_gestio_estat_engine as eg
import prepare_idpag_sequence_schema as idguard
import nonfiscal_batch_runner as batch


def restore_lab_schema(logical, physical, source_file):
    """Restore only dump CREATE/ALTER; return a fresh canonical-mode connection."""
    if logical not in ('web_dev', 'gestio_dev', 'intra_dev') or not physical.startswith('migration_lab_'):
        raise RuntimeError('PRIVATE_COPY_LAB_SCHEMA_REQUIRED')
    db = ddl.connection(physical)
    with db.cursor() as cur:
        cur.execute("SET SESSION time_zone='+00:00'")
        cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        for sql in dump_schema.extract(source_file):
            cur.execute(sql)
    db.close()
    return ddl.connection(physical)


def apply_lab_prerequisites(logical, db, *, estat_zero_date_policy='review', reset_session=True):
    """Use canonical planners, optionally retaining their observed session mode.

    The default reset preserves the older data-copy fixture's API. A populated
    DDL rehearsal passes reset_session=False, after reopening its DDL session.
    """
    if logical not in ('web_dev', 'gestio_dev', 'intra_dev'):
        raise RuntimeError('PRIVATE_COPY_LAB_SCHEMA_REQUIRED')
    selected = ddl.rows(db, 'SELECT DATABASE() AS name', ())[0]['name']
    if not isinstance(selected, str) or not selected.startswith('migration_lab_'):
        raise RuntimeError('PRIVATE_COPY_LAB_SCHEMA_REQUIRED')
    operations = None
    if logical in ('web_dev', 'intra_dev'):
        contract = ddl.load_contract(logical.split('_')[0])
        plan = ddl.plan(db, contract)
        if plan['review_required']:
            raise RuntimeError('STRUCTURE_REVIEW:' + logical)
        with patch.dict('os.environ', {'PRISMA_MIGRATION_DBA_APPROVED': 'YES'}):
            ddl.apply(db, contract, plan)
        operations = sum(x['state'] == 'PENDING' for x in plan['operations'])
    if logical == 'web_dev':
        idguard.apply(db, idguard.plan(db), writers_quiesced=True)
    if logical == 'gestio_dev':
        eg.apply(db, eg.plan(db, estat_zero_date_policy), writers_quiesced=True)
    if reset_session:
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'")
            cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
    return db, operations


def bootstrap_lab_schema(logical, physical, source_file):
    """Compatible fixture wrapper: initial schema then canonical prerequisites."""
    return apply_lab_prerequisites(logical, restore_lab_schema(logical, physical, source_file))


def typed_cell(value):
    """Preserve driver type and exact value, including fractional times and spaces."""
    if value is None:
        return ['null']
    if isinstance(value, bool):
        return ['bool', value]
    if isinstance(value, int):
        return ['int', str(value)]
    if isinstance(value, Decimal):
        return ['decimal', str(value)]
    if isinstance(value, float):
        if not math.isfinite(value):
            raise RuntimeError('NONFINITE_MYSQL_READBACK')
        return ['float', value.hex()]
    if isinstance(value, bytes):
        return ['bytes', value.hex()]
    if isinstance(value, str):
        return ['str', value]
    if isinstance(value, datetime.datetime):
        return ['datetime', value.isoformat(timespec='microseconds')]
    if isinstance(value, datetime.date):
        return ['date', value.isoformat()]
    if isinstance(value, datetime.time):
        return ['time', value.isoformat(timespec='microseconds')]
    if isinstance(value, datetime.timedelta):
        return ['timedelta', value.days, value.seconds, value.microseconds]
    raise RuntimeError('UNSUPPORTED_MYSQL_READBACK_TYPE')


def ordered_readback(db, table, primary_key, exclude_keys=(), *, columns=None):
    """Fingerprint every returned cell, ordered by MySQL's real PK comparison.

    Digests remain private. This is a test preservation proof, not a fiscal hash
    or comparison of a dump literal with MySQL's typed representation.
    """
    if columns is not None:
        if not isinstance(columns, (list, tuple)) or not columns or \
                len(set(columns)) != len(columns) or not set(primary_key).issubset(columns):
            raise RuntimeError('READBACK_ORIGINAL_COLUMN_PROJECTION_REQUIRED')
        projection = ','.join(batch.safe_identifier(name) for name in columns)
    else:
        projection = '*'
    import pymysql
    skip = set(exclude_keys)
    digest = hashlib.sha256()
    count = 0
    with db.cursor(pymysql.cursors.SSDictCursor) as cur:
        cur.execute('SELECT ' + projection + ' FROM ' + ddl.ident(table) + ' ORDER BY ' +
                    ','.join(ddl.ident(c) for c in primary_key))
        columns = tuple(col[0] for col in cur.description)
        digest.update(json.dumps(columns, ensure_ascii=False).encode('utf8') + b'\n')
        for row in cur:
            if tuple(row[c] for c in primary_key) in skip:
                continue
            raw = json.dumps([typed_cell(row[c]) for c in columns], ensure_ascii=False,
                             separators=(',', ':')).encode('utf8')
            digest.update(len(raw).to_bytes(8, 'big'))
            digest.update(raw)
            count += 1
    return {'rows': count, 'sha256': digest.hexdigest()}


class ReadbackEncodingTests(unittest.TestCase):
    def test_original_projection_handles_legacy_column_spaces_and_ignores_new_columns(self):
        columns = ['ID', 'OBS CERT', 'DATA PAG', 'INSC CURS']
        class Cursor:
            def __init__(self, row):
                self.row = row
                self.description = [(name,) for name in columns]
            def __enter__(self): return self
            def __exit__(self, *args): return False
            def execute(self, sql):
                if sql != 'SELECT `ID`,`OBS CERT`,`DATA PAG`,`INSC CURS` FROM `inscripcions` ORDER BY `ID`':
                    raise AssertionError('ORIGINAL_PROJECTION_SQL_CHANGED')
            def __iter__(self): return iter([{name: self.row[name] for name in columns}])
        class Database:
            def __init__(self, row): self.row = row
            def cursor(self, *args): return Cursor(self.row)
        before = {'ID': 1, 'OBS CERT': 'SYNTHETIC', 'DATA PAG': None, 'INSC CURS': 'A'}
        pymysql = SimpleNamespace(cursors=SimpleNamespace(SSDictCursor=object()))
        with patch.dict(sys.modules, {'pymysql': pymysql}):
            proof = ordered_readback(Database(before), 'inscripcions', ['ID'], columns=columns)
            self.assertEqual(proof, ordered_readback(Database(before | {'NEW': None}), 'inscripcions', ['ID'], columns=columns))
            self.assertNotEqual(proof, ordered_readback(Database(before | {'OBS CERT': 'changed'}), 'inscripcions', ['ID'], columns=columns))

    def test_scalar_types_padding_and_binary_float_are_not_collapsed(self):
        values = [None, False, 0, Decimal('0.00'), 0.0, -0.0, '0', '0 ', b'0']
        encoded = [json.dumps(typed_cell(v), ensure_ascii=False) for v in values]
        self.assertEqual(len(set(encoded)), len(values))
        self.assertNotEqual(typed_cell(Decimal('1.0')), typed_cell(Decimal('1.00')))

    def test_temporal_microseconds_zero_date_text_and_bytes_remain_distinct(self):
        before = datetime.datetime(2026, 10, 29, 1, 2, 3, 123456)
        after = before.replace(microsecond=123457)
        self.assertNotEqual(typed_cell(before), typed_cell(after))
        self.assertNotEqual(typed_cell(before.date()), typed_cell(before))
        self.assertNotEqual(typed_cell('0000-00-00'), typed_cell(None))
        self.assertNotEqual(typed_cell(b'\x00\xff'), typed_cell('00ff'))

    def test_unqualified_types_and_nonfinite_numbers_fail_closed(self):
        for value in (object(), float('nan'), float('inf'), float('-inf')):
            with self.subTest(kind=type(value).__name__), self.assertRaises(RuntimeError):
                typed_cell(value)
