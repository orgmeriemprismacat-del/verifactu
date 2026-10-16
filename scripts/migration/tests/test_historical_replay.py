import base64
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import sqlite3
import tempfile
import unittest
import zipfile

MODULE = Path(__file__).resolve().parents[1] / 'historical_replay.py'
spec = importlib.util.spec_from_file_location('historical_replay', MODULE)
r = importlib.util.module_from_spec(spec); spec.loader.exec_module(r)

DUMP = r'''-- synthetic phpMyAdmin fixture; no real persons or bank evidence
CREATE TABLE `enrollment_import_run` (
 `UUID_IMPORT_RUN` char(36) NOT NULL
) ENGINE=InnoDB;
INSERT INTO `enrollment_import_run` (`UUID_IMPORT_RUN`) VALUES
('run-1');
CREATE TABLE `enrollment_import_item` (
 `ID` int NOT NULL,
 `UUID_IMPORT_RUN` char(36) NOT NULL,
 `INPUT_SNAPSHOT_JSON` json NOT NULL
) ENGINE=InnoDB;
INSERT INTO `enrollment_import_item` (`ID`, `UUID_IMPORT_RUN`, `INPUT_SNAPSHOT_JSON`) VALUES
(1, 'run-1', '{"ID":"7","ENTITAT":null,"PAGAMENT":"0.00"}'),
(2, 'run-1', '{"ID":"8","ENTITAT":"","PAGAMENT":"10.00"}');
CREATE TABLE `factura` (
 `ID` int NOT NULL,
 `UUID_FACTURA` char(36) NOT NULL,
 `ESTAT_FACTURA` varchar(20) NOT NULL,
 `ESTAT_AEAT` varchar(20) NOT NULL,
 `SOURCE_CHANNEL` varchar(20) NOT NULL,
 `TOTAL` decimal(12,2) NOT NULL,
 `DATA_EMISSIO` datetime(6) NOT NULL,
 `BILLING_NOM_RAO` varchar(180) NOT NULL
) ENGINE=InnoDB;
INSERT INTO `factura` (`ID`, `UUID_FACTURA`, `ESTAT_FACTURA`, `ESTAT_AEAT`, `SOURCE_CHANNEL`, `TOTAL`, `DATA_EMISSIO`, `BILLING_NOM_RAO`) VALUES
(0, 'invoice-1', 'HISTORICAL', 'NO_VERIFACTU', 'MIGRACIO', 10.00, '2020-01-01 00:00:00.000000', 'Fictici d\'assaig; text, literal');
CREATE TABLE `payment_transaction` (
 `UUID_PAYMENT` char(36) NOT NULL,
 `SOURCE_CHANNEL` varchar(20) NOT NULL,
 `IMPORT` decimal(12,2) NOT NULL
) ENGINE=InnoDB;
INSERT INTO `payment_transaction` (`UUID_PAYMENT`, `SOURCE_CHANNEL`, `IMPORT`) VALUES
('payment-1', 'MIGRACIO', 10.00);
CREATE TABLE `payment_allocation` (
 `ID` int NOT NULL,
 `UUID_PAYMENT` char(36) NOT NULL,
 `UUID_FACTURA` char(36) NOT NULL,
 `IMPORT_ASSIGNAT` decimal(12,2) NOT NULL
) ENGINE=InnoDB;
INSERT INTO `payment_allocation` (`ID`, `UUID_PAYMENT`, `UUID_FACTURA`, `IMPORT_ASSIGNAT`) VALUES
(1, 'payment-1', 'invoice-1', 10.00);
'''

class HistoricalReplayTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(); self.root = Path(self.tmp.name)
        self.source = self.root / 'source.sql'; self.source.write_text(DUMP)
        self.output = self.root / 'package.zip'
    def tearDown(self):
        self.tmp.cleanup()
    def prepare(self, text=None):
        if text is not None: self.source.write_text(text)
        return r.prepare(self.source, self.output, r.sha_file(self.source), 'a' * 40)
    def db(self):
        c = sqlite3.connect(':memory:'); c.execute('PRAGMA foreign_keys=ON')
        c.executescript('''
CREATE TABLE enrollment_import_run(UUID_IMPORT_RUN char PRIMARY KEY);
CREATE TABLE enrollment_import_item(ID int PRIMARY KEY,UUID_IMPORT_RUN char NOT NULL REFERENCES enrollment_import_run(UUID_IMPORT_RUN),INPUT_SNAPSHOT_JSON json NOT NULL);
CREATE TABLE factura(ID int PRIMARY KEY,UUID_FACTURA char NOT NULL UNIQUE,ESTAT_FACTURA varchar NOT NULL,ESTAT_AEAT varchar NOT NULL,SOURCE_CHANNEL varchar NOT NULL,TOTAL decimal NOT NULL,DATA_EMISSIO datetime NOT NULL,BILLING_NOM_RAO varchar NOT NULL);
CREATE TABLE payment_transaction(UUID_PAYMENT char PRIMARY KEY,SOURCE_CHANNEL varchar NOT NULL,IMPORT decimal NOT NULL);
CREATE TABLE payment_allocation(ID int PRIMARY KEY,UUID_PAYMENT char NOT NULL REFERENCES payment_transaction(UUID_PAYMENT),UUID_FACTURA char NOT NULL REFERENCES factura(UUID_FACTURA),IMPORT_ASSIGNAT decimal NOT NULL);
''')
        return c
    def run_replay(self, db, execute=True):
        with r.package(self.output, r.sha_file(self.output)) as (a,m):
            return r.replay(db,a,m,execute,dialect='sqlite')
    def test_empty_target_replay_and_second_run_reuses_without_duplicates(self):
        self.prepare(); c=self.db()
        self.run_replay(c); second=self.run_replay(c)
        self.assertEqual(c.execute('SELECT COUNT(*) FROM factura').fetchone()[0],1)
        self.assertEqual(c.execute('SELECT ID FROM factura').fetchone()[0],0)
        self.assertTrue(all(x=='REUSED_IDENTICAL' for x in second['tables'].values()))
        self.assertEqual(c.execute('SELECT UUID_FACTURA FROM payment_allocation').fetchone()[0],'invoice-1')
    def test_blank_and_null_enrollment_entity_are_preserved(self):
        self.prepare();c=self.db();self.run_replay(c)
        values=[json.loads(row[0])['ENTITAT'] for row in c.execute('SELECT INPUT_SNAPSHOT_JSON FROM enrollment_import_item ORDER BY ID')]
        self.assertEqual(values,[None,''])
    def test_default_preflight_writes_nothing(self):
        self.prepare();c=self.db();res=self.run_replay(c,False)
        self.assertEqual(res['mode'],'READ_ONLY_PREFLIGHT')
        self.assertEqual(c.execute('SELECT COUNT(*) FROM factura').fetchone()[0],0)
    def test_late_failure_rolls_back_all_earlier_tables(self):
        self.prepare();c=self.db()
        c.execute("CREATE TRIGGER reject_allocation BEFORE INSERT ON payment_allocation BEGIN SELECT RAISE(ABORT,'synthetic failure'); END")
        with self.assertRaises(sqlite3.IntegrityError):self.run_replay(c)
        for table in ['enrollment_import_run','enrollment_import_item','factura','payment_transaction','payment_allocation']:
            self.assertEqual(c.execute('SELECT COUNT(*) FROM '+table).fetchone()[0],0)
    def test_changed_target_is_rejected_without_appending_or_overwriting(self):
        self.prepare();c=self.db();self.run_replay(c)
        c.execute("UPDATE factura SET TOTAL=20");c.commit()
        with self.assertRaisesRegex(r.ReplayError,'TARGET_CONTENT_CONFLICT'):self.run_replay(c)
        self.assertEqual(c.execute('SELECT TOTAL FROM factura').fetchone()[0],20)
    def test_missing_schema_is_rejected_before_any_insert(self):
        self.prepare();c=self.db();c.execute('DROP TABLE payment_allocation')
        with self.assertRaisesRegex(r.ReplayError,'TARGET_SCHEMA_COLUMNS_MISSING'):self.run_replay(c)
        self.assertEqual(c.execute('SELECT COUNT(*) FROM factura').fetchone()[0],0)
    def test_changed_type_rejected(self):
        self.prepare();c=self.db();c.execute('DROP TABLE payment_allocation')
        c.execute('CREATE TABLE payment_allocation(ID int,UUID_PAYMENT char,UUID_FACTURA char,IMPORT_ASSIGNAT varchar)')
        with self.assertRaisesRegex(r.ReplayError,'TARGET_COLUMN_TYPE_CHANGED'):self.run_replay(c)
        self.assertEqual(c.execute('SELECT COUNT(*) FROM factura').fetchone()[0],0)
    def test_live_invoice_is_rejected(self):
        with self.assertRaisesRegex(r.ReplayError,'NONHISTORICAL_INVOICE'):
            self.prepare(DUMP.replace("'HISTORICAL', 'NO_VERIFACTU'", "'ISSUED', 'PENDING'"))
        self.assertFalse(self.output.exists())
    def test_live_payment_is_rejected(self):
        with self.assertRaisesRegex(r.ReplayError,'NONHISTORICAL_PAYMENT'):
            self.prepare(DUMP.replace("'payment-1', 'MIGRACIO'", "'payment-1', 'WEB'"))
    def test_nonempty_fiscal_queue_is_rejected(self):
        with self.assertRaisesRegex(r.ReplayError,'LIVE_ACTIVITY_PRESENT'):
            self.prepare(DUMP+"INSERT INTO `fiscal_queue` (`ID`) VALUES\n(1);\n")
    def test_unknown_nonempty_table_is_not_silently_lost(self):
        with self.assertRaisesRegex(r.ReplayError,'UNSUPPORTED_NONEMPTY_TABLE'):
            self.prepare(DUMP+"INSERT INTO `unknown_business` (`ID`) VALUES\n(1);\n")
    def test_technical_state_is_reported_but_not_replayed(self):
        self.prepare(DUMP+"INSERT INTO `fiscal_sequence` (`ID`) VALUES\n(1);\n")
        with r.package(self.output,r.sha_file(self.output)) as (a,m):
            self.assertEqual(m['technical_tables_not_restored'],{'fiscal_sequence':1})
            self.assertNotIn('fiscal_sequence',m['tables'])
    def test_wrong_source_hash_cannot_publish_package(self):
        with self.assertRaisesRegex(r.ReplayError,'SOURCE_HASH_MISMATCH'):
            r.prepare(self.source,self.output,'0'*64,'a'*40)
        self.assertFalse(self.output.exists())
    def test_wrong_package_hash_is_rejected(self):
        self.prepare()
        with self.assertRaisesRegex(r.ReplayError,'PACKAGE_HASH_MISMATCH'):
            with r.package(self.output,'0'*64):pass
    def test_truncated_or_malformed_sql_is_rejected(self):
        with self.assertRaisesRegex(r.ReplayError,'UNSUPPORTED_DUMP_ROW'):
            self.prepare(DUMP.replace("10.00);", "10.00,"))
    def test_preparation_refuses_existing_output(self):
        self.prepare()
        with self.assertRaisesRegex(r.ReplayError,'OUTPUT_ALREADY_EXISTS'):self.prepare()
    def test_environment_boundary(self):
        for env,schema in [('production','sif_test_rebuild_demo'),('test','factures'),('local','sif_dev'),('test','sif_test'),('development','sif_test_rebuild_demo')]:
            with self.assertRaisesRegex(r.ReplayError,'ISOLATED_REHEARSAL_ONLY'):r.check_target(env,schema)
        r.check_target('test','sif_test_rebuild_demo')
    def test_package_tamper_with_updated_outer_hash_still_fails_member_check(self):
        self.prepare();dest=self.root/'tampered.zip'
        with zipfile.ZipFile(self.output) as a,zipfile.ZipFile(dest,'w') as b:
            for name in a.namelist():
                data=a.read(name)
                if name=='factura.jsonl':data=data.replace(b'10.00',b'99.00')
                b.writestr(name,data)
        with self.assertRaisesRegex(r.ReplayError,'PACKAGE_CONTENT_MISMATCH'):
            with r.package(dest,r.sha_file(dest)):pass
    def test_materially_equivalent_json_datetime_decimal_fingerprint(self):
        spec={'columns':['j','d','n'],'types':['json','datetime','decimal']}
        self.assertEqual(r.row_hash(['{"b":2,"a":1}','2020-01-01 00:00:00.000000','10.00'],spec),r.row_hash(['{ "a": 1, "b": 2 }','2020-01-01 00:00:00','10'],spec))
    def test_string_identifiers_keep_leading_zeroes(self):
        spec={'columns':['n'],'types':['varchar']}
        self.assertNotEqual(r.row_hash(['001'],spec),r.row_hash(['1'],spec))

if __name__=='__main__': unittest.main()
