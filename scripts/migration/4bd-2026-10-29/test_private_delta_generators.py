#!/usr/bin/env python3
"""Synthetic, no database, no personal data. Run: python3 -m unittest -v test_private_delta_generators.py"""
import importlib.util
import json
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))
import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra


def dump(path, rows):
    lines = []
    for table, fields, data in rows:
        cols = ", ".join("`" + x + "`" for x in fields)
        lines.append("INSERT INTO `" + table + "` (" + cols + ") VALUES")
        for idx, values in enumerate(data):
            lines.append("(" + ", ".join(values) + (");" if idx == len(data)-1 else "),"))
    path.write_text("\n".join(lines)+"\n", encoding="utf-8")


class ParserTests(unittest.TestCase):
    def test_sql_literal_rejects_injected_scalar(self):
        self.assertEqual(commercial.parse_tuple("(5,'a,b','O\\'Brien',NULL)"),
                         ["5","'a,b'","'O\\'Brien'","NULL"])
        with self.assertRaises(commercial.Stop):
            commercial.parse_tuple("(1, NOW())")
        with self.assertRaises(commercial.Stop):
            commercial.parse_tuple("(1,'unclosed)")

    def test_generated_insert_is_idempotent_by_pk(self):
        sql = commercial.sql_insert("inscripcions", {"ID": "3","NOM": "'Example'"},
                                    ["ID"])
        self.assertIn("WHERE NOT EXISTS", sql)
        self.assertIn("t.`ID` = 3", sql)
        self.assertNotIn("REPLACE INTO", sql)
        self.assertNotIn("ON DUPLICATE KEY UPDATE", sql)

    def test_web_gestio_missing_pk_only(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            src, web, gestio = (root / x for x in ("src.sql","web.sql","gestio.sql"))
            dump(src, [("inscripcions", ["ID","NOM"],
                        [["1","'Existing'"],["2","'New'"]])])
            dump(web, [("inscripcions", ["ID","NOM"], [["1","'Sanitized'"]])])
            gestio.write_text("-- no data\n")
            mapping = root/"map.json"
            mapping.write_text(json.dumps({"target_primary_keys": {
                "web_dev": {"inscripcions": ["ID"]}, "gestio_dev": {}
            }}))
            out = root/"private"
            summary = commercial.build(src, web, gestio, out, mapping)
            self.assertEqual(summary["rows_missing"]["web_dev"], 1)
            self.assertEqual(summary["rows_changed_existing_not_overwritten"], 1)
            sql = (out/"web_dev/delta_missing_inscripcions.sql").read_text()
            self.assertIn("SELECT 2, 'New'",sql)
            self.assertNotIn("Sanitized",sql)
            self.assertNotIn("UPDATE",sql)
            self.assertIn("COMMIT;",sql)

    def test_zero_date_review_non_destructive(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            src,web,gestio=(root/x for x in ("src.sql","web.sql","g.sql"))
            dump(src,[("inscripcions",["ID","ANTIBUG"],[["1","'0000-00-00 00:00:00'"]])])
            web.write_text("-- empty\n");gestio.write_text("-- empty\n")
            mapping=root/"map.json"
            mapping.write_text(json.dumps({"target_primary_keys": {
                "web_dev":{"inscripcions":["ID"]},"gestio_dev":{}
            }}))
            summary=commercial.build(src,web,gestio,root/"private",mapping)
            self.assertEqual(summary["zero_date_review_count"],1)
            self.assertEqual(summary["rows_missing"]["web_dev"],0)
            preserved=commercial.build(src,web,gestio,root/"preserved",mapping,allow_zero_dates=True)
            self.assertEqual(preserved['rows_missing']['web_dev'],1)
            self.assertIn("'0000-00-00 00:00:00'",(root/'preserved/web_dev/delta_missing_inscripcions.sql').read_text())

    def test_declared_integer_to_varchar_matches_same_value_only(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            src,web,gestio=(root/x for x in ('src.sql','web.sql','g.sql'))
            dump(src,[('inscripcions',['ID','TELEFON','NOM'],[
                ['1','123',"'same'"],['2','123',"'same'"],
                ['3','0',"'same'"],['4','0',"'same'"],
                ['5','NULL',"'same'"],['6','123',"'old'"],
                ['7','123',"'new'"]])])
            dump(web,[('inscripcions',['ID','TELEFON','NOM'],[
                ['1',"'123'","'same'"],['2',"'00123'","'same'"],
                ['3',"''","'same'"],['4','NULL',"'same'"],
                ['5',"'0'","'same'"],['6',"'123'","'edited'"]])])
            src.write_text('CREATE TABLE `inscripcions` (\n  `ID` int NOT NULL,\n  `TELEFON` int,\n  `NOM` varchar(20)\n) ENGINE=MyISAM;\n'+src.read_text())
            web.write_text('CREATE TABLE `inscripcions` (\n  `ID` int NOT NULL,\n  `TELEFON` varchar(20),\n  `NOM` varchar(20)\n) ENGINE=InnoDB;\n'+web.read_text())
            gestio.write_text('-- no data\n')
            mapping=root/'map.json'
            mapping.write_text(json.dumps({'target_primary_keys':{
                'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
            report=commercial.build(src,web,gestio,root/'private',mapping)
            self.assertEqual(report['by_table']['web_dev.inscripcions'],
                {'matching':1,'changed_existing':5,'missing':1})
            self.assertEqual(report['rows_same_after_integer_to_text_projection_by_table'],
                {'web_dev.inscripcions':1})
            sql=(root/'private/web_dev/delta_missing_inscripcions.sql').read_text()
            self.assertIn("SELECT 7, 123, 'new'",sql)
            self.assertNotIn('UPDATE',sql)

    def test_no_projection_without_physical_type_evidence(self):
        original={'TELEFON':'123'};current={'TELEFON':"'123'"}
        self.assertEqual(commercial.records_match(original,current,['TELEFON'],{},{}),
                         (False,False))
        self.assertEqual(commercial.records_match({'TELEFON':"'00123'"},current,
            ['TELEFON'],{'TELEFON':'varchar'},{'TELEFON':'varchar'}),(False,False))

    def test_old_gestio_intranet_is_excluded_even_with_a_stale_pk_map(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            src,web,gestio=(root/x for x in ('src.sql','web.sql','g.sql'))
            fields=['id','contrasenya','rol']
            dump(src,[('inscripcions',['ID','NOM'],[['7',"'Current circuit'"]]),('intranet',fields,[
                ['1',"'production-secret-one'","'legacy-role'"],
                ['2',"'production-secret-two'","'legacy-role'"],
                ['3',"'production-secret-three'","'legacy-role'"]])])
            dump(gestio,[('intranet',fields,[
                ['1',"''","'legacy-role'"],
                ['2',"'existing-target-secret'","'legacy-role'"]])])
            web.write_text('-- no data\n')
            mapping=root/'map.json'
            mapping.write_text(json.dumps({'target_primary_keys':{
                'web_dev':{'inscripcions':['ID']},'gestio_dev':{'intranet':['id']}}}))
            report=commercial.build(src,web,gestio,root/'private',mapping)
            self.assertNotIn('gestio_dev.intranet',report['by_table'])
            self.assertNotIn('intranet',report['source_rows_by_table'])
            self.assertNotIn('gestio_dev.intranet',report['destination_rows_by_table'])
            self.assertEqual(report['rows_changed_existing_not_overwritten'],0)
            self.assertEqual(report['rows_missing'],{'web_dev':1,'gestio_dev':0})
            self.assertIn('intranet',report['excluded'])
            self.assertFalse((root/'private/gestio_dev/delta_missing_intranet.sql').exists())
            generated='\n'.join(path.read_text() for path in (root/'private').rglob('*.sql'))
            self.assertNotIn('legacy-role',generated)
            self.assertNotIn('production-secret',generated)
            # The actual current intranet source is independent and still
            # migrates users with its existing inert-password policy.
            current_src,current_target=root/'intranet_prisma.sql',root/'intra_dev.sql'
            dump(current_src,[('rols',['ID','ROL'],[['1',"'Current role'"]]),
                              ('usuaris',['ID','PASSWORD','ROLS'],[['7',"'current-intra-secret'","'1'"]])])
            current_target.write_text('-- no current target rows\n')
            current=intra.build(current_src,current_target,root/'current-intra')
            self.assertEqual(current['counts']['usuaris:inert'],1)
            self.assertIn("SELECT 7, '', '1'",(root/'current-intra/02_users_inert.sql').read_text())
            self.assertNotIn('production-secret',(root/'current-intra/02_users_inert.sql').read_text())

    def test_intra_passwords_and_params_never_exported(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            src,target=root/"intra.sql",root/"intra-dev.sql"
            dump(src,[
              ("rols",["ID","ROL"],[["1","'Tester'"]]),
              ("usuaris",["ID","PASSWORD","ROLS"],[["7","'secret-encrypted'","'1|72'"]]),
              ("apartats",["ID","ROLS_VISUALITZAR","ROLS_EDITAR","ROLS_ENVIAR_MSG"],
                [["4","'1'","'1'","'72'"]]),
              ("funcionalitats",["ID","ROLS"],[["5","'1'"]]),
              ("params",["ID","VALOR"],[["2","'dev-secret'"]])
            ])
            target.write_text("-- no records\n")
            summary=intra.build(src,target,root/"PRIVATE")
            self.assertEqual(summary["counts"]["usuaris:inert"],1)
            self.assertEqual(summary["counts"]["params:disabled"],1)
            self.assertFalse(any(key.endswith(':candidate') for key in summary['counts']))
            self.assertEqual(summary['rbac_handoff']['status'],
                             'DELEGATED_TO_CURRENT_TARGET_REVIEW')
            self.assertFalse(summary['rbac_handoff']['grant_sql_emitted'])
            generated = "\n".join(p.read_text() for p in (root/"PRIVATE").glob("*.sql"))
            self.assertNotIn("secret-encrypted",generated)
            self.assertNotIn("dev-secret",generated)
            self.assertNotIn("`72`",generated)
            self.assertIn("ROLLBACK;",generated)
            self.assertIsNone(summary["review_anomalous_role_fields"])
            self.assertFalse(list((root/'PRIVATE').glob('04_*.sql')))

if __name__=="__main__":
    unittest.main()
