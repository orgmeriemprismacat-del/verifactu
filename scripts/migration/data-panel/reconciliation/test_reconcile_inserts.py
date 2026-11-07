import copy
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import tempfile
import types
import unittest
import reconcile_inserts as m


class Matcher:
    @staticmethod
    def decode_sql(raw):
        return int(raw) if raw.isdigit() else raw[1:-1]
    @staticmethod
    def verify_row_match(row, cols, values, metadata):
        return all(row.get(c) == v for c, v in zip(cols, values))


class Tests(unittest.TestCase):
    def fixture(self, root):
        batches = []
        preserve = {}
        groups = [('intra_dev','usuaris',32), ('intra_dev','funcionalitats',4),
                  ('web_dev','mailing',2), ('web_dev','contingut',3037)]
        for n,(schema,table,count) in enumerate(groups,1):
            records = [{'columns':['id','name'],'pk':['id'],'values':[str(i),"'example'"]}
                       for i in range(1,count+1)]
            path = root / (table + '.jsonl')
            path.write_bytes(b''.join(m.canonical(r)+b'\n' for r in records))
            batches.append({'id':n,'schema':schema,'table':table,'file':path.name,
                            'rows':count,'sha256':m.digest(path)})
            if table=='usuaris':
                preserve.update({schema+'.'+table+':'+str(i):{} for i in range(1,33)})
            if table=='funcionalitats':
                preserve.update({schema+'.'+table+':'+str(i):{} for i in (1,2)})
        m.save(root/'manifest.json',{'total_rows':3075,'batches':batches})
        return {'preserve':preserve,'reintroduce':['web_dev.mailing:1','web_dev.mailing:2']}

    def test_derivation_is_exact_subset_and_original_is_unchanged(self):
        with tempfile.TemporaryDirectory() as t:
            root=Path(t);policy=self.fixture(root);old=m.digest(root/'manifest.json')
            manifest,payloads,targets=m.derive(root,policy)
            self.assertEqual(manifest['total_rows'],3041)
            self.assertEqual(sum(x['rows'] for x in manifest['batches']),3041)
            self.assertEqual(len(targets),36)
            self.assertNotIn('usuaris.jsonl',payloads)
            self.assertEqual(payloads['mailing.jsonl'],(root/'mailing.jsonl').read_bytes())
            self.assertEqual(len(payloads['funcionalitats.jsonl'].splitlines()),2)
            self.assertEqual(m.digest(root/'manifest.json'),old)

    def test_unapproved_omission_is_rejected(self):
        with tempfile.TemporaryDirectory() as t:
            root=Path(t);policy=self.fixture(root)
            del policy['preserve']['intra_dev.usuaris:1']
            policy['preserve']['web_dev.contingut:1']={}
            with self.assertRaisesRegex(m.Stop,'POLICY_ROW_NOT_FOUND'):m.derive(root,policy)

    def test_batch_tampering_is_rejected(self):
        with tempfile.TemporaryDirectory() as t:
            root=Path(t);policy=self.fixture(root)
            (root/'mailing.jsonl').write_text('changed')
            with self.assertRaisesRegex(m.Stop,'ORIGINAL_BATCH_CHANGED'):m.derive(root,policy)

    def test_new_changed_field_is_not_accepted(self):
        record={'columns':['name','role'],'values':["'original'","'1'"]}
        observation={'fields':[{'field':'name','actual_state':'NONEMPTY'}]}
        m.check_observation(Matcher,record,{'name':'dev','role':'1'},{},observation)
        with self.assertRaisesRegex(m.Stop,'LIVE_DIFFERENCES_CHANGED'):
            m.check_observation(Matcher,record,{'name':'dev','role':'2'},{},observation)

    def test_timestamp_change_is_not_accepted(self):
        record={'columns':['ANTIBUG'],'values':["'2025-01-01 00:00:00'"]}
        observation={'fields':[{'field':'ANTIBUG','actual_state':'NONEMPTY','actual_timestamp':'2026-01-01 00:00:00'}]}
        with self.assertRaisesRegex(m.Stop,'LIVE_TIMESTAMP_CHANGED'):
            m.check_observation(Matcher,record,{'ANTIBUG':'2026-01-02 00:00:00'},{},observation)

    def test_fingerprint_detects_credential_changes_without_serializing_them(self):
        row={'id':1,'password':'private-value','role':'2'}
        before=m.fingerprint(row,'ab'*32)
        self.assertEqual(len(before),64)
        self.assertNotIn('private-value',before)
        self.assertNotEqual(before,m.fingerprint({**row,'password':'changed'},'ab'*32))

    def test_two_mailing_ids_absent_original_or_blocked(self):
        obj=m.Reconciliation.__new__(m.Reconciliation)
        obj.runner=Matcher
        obj.policy={'reintroduce':['web_dev.mailing:1','web_dev.mailing:2']}
        obj.targets={k:{'columns':['id','name'],'values':[str(i),"'original'"],'pk':['id']}
                     for i,k in enumerate(obj.policy['reintroduce'],1)}
        rows={2:{'id':2,'name':'original'}}
        class Cursor:
            def execute(self,q,p):
                assert q=='SELECT * FROM `mailing` WHERE `id`=%s'
                self.key=p[0]
            def fetchone(self):return rows.get(self.key)
        @contextmanager
        def session(schema,table):
            assert (schema,table)==('web_dev','mailing')
            yield Cursor(),{}
        obj.session=session
        self.assertEqual(obj.verify_mailing(),{'absent':1,'already_original':1})
        rows[1]={'id':1,'name':'other data'}
        with self.assertRaisesRegex(m.Stop,'MAILING_ID_STILL_OCCUPIED'):obj.verify_mailing()

    def test_apply_is_rejected_before_loading_sources_when_writes_disabled(self):
        obj=m.Reconciliation.__new__(m.Reconciliation)
        obj.config={'action':'apply-inserts','allow_writes':False}
        with self.assertRaisesRegex(m.Stop,'WRITES_NOT_ENABLED'):obj.execute()

    def test_snapshot_is_private_and_cannot_be_overwritten(self):
        with tempfile.TemporaryDirectory() as t:
            p=Path(t)/'snapshot.json';m.save(p,{'value':'first'})
            self.assertEqual(p.stat().st_mode&0o777,0o600)
            with self.assertRaises(FileExistsError):m.save(p,{'value':'second'})
            self.assertEqual(json.loads(p.read_text()),{'value':'first'})

    def test_sql_in_reconciliation_layer_is_readonly(self):
        import ast
        tree=ast.parse(Path(m.__file__).read_text())
        for node in ast.walk(tree):
            if isinstance(node,ast.Constant) and isinstance(node.value,str):
                self.assertFalse(node.value.startswith(('UPDATE ','INSERT INTO ','DELETE ','REPLACE INTO ','DROP ','TRUNCATE ')))


if __name__=='__main__':unittest.main()
