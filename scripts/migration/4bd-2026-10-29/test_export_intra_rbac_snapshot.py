"""Current INTRA dump projection: provenance, private output and owner compatibility."""
from pathlib import Path
import json
import tempfile
import unittest
from unittest.mock import patch
import export_intra_rbac_snapshot as exporter
import private_io


def literal(value):
    if value is None:return 'NULL'
    if isinstance(value, int):return str(value)
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def make_dump(path, *, schema='intra_dev', missing=None, missing_column=None,
              primary_diff=None, type_diff=None, rows=None):
    text=['-- Database: `'+schema+'`\n']
    if rows is None:
        rows={'rols': [{'ID': 0}, {'ID': 2}],
              'usuaris': [{'ID': 7, 'ROLS': '0|2'}],
              'apartats': [{'ID': 11, 'ROLS_VISUALITZAR': '0', 'ROLS_EDITAR': '2', 'ROLS_ENVIAR_MSG': None}],
              'funcionalitats': [{'ID': 12, 'ROLS': '2'}]}
    for table, required in exporter.TABLES.items():
        if table==missing:continue
        fields=[field for field in required if (table,field)!=missing_column]
        if table=='usuaris':fields+=['NOM','PASSWORD']
        text.append('CREATE TABLE `'+table+'` (\n')
        defs=[]
        for field in fields:
            dtype='varchar(100)' if field in exporter.TEXT_FIELDS or field in ('NOM','PASSWORD') else 'int'
            if (table,field)==type_diff:dtype='varchar(100)' if dtype=='int' else 'int'
            defs.append('  `'+field+'` '+dtype+' NULL')
        text.append(',\n'.join(defs)+'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n')
        primary=exporter.PRIMARY[table]
        if table==primary_diff:primary=tuple(reversed(primary)) if len(primary)>1 else ('UNEXPECTED',)
        text.append('ALTER TABLE `'+table+'`\n  ADD PRIMARY KEY ('+','.join('`'+x+'`' for x in primary)+');\n')
        for record in rows.get(table, []):
            values=[]
            for field in fields:
                value=record.get(field)
                if field=='ROL' and field not in record:
                    value='ROLE_'+str(record.get('ID'))
                if field=='NOM':value='DO_NOT_EXPORT_NAME'
                if field=='PASSWORD':value='DO_NOT_EXPORT_PASSWORD'
                values.append(literal(value))
            text.append('INSERT INTO `'+table+'` ('+', '.join('`'+x+'`' for x in fields)+') VALUES\n')
            text.append('('+', '.join(values)+');\n')
    # Unrelated source fields are never selected/decoded by the exporter.
    text.append("CREATE TABLE `params` (\n  `ID` int,\n  `VALOR` text\n) ENGINE=InnoDB;\n")
    text.append("INSERT INTO `params` (`ID`, `VALOR`) VALUES\n(1, 'DO_NOT_EXPORT_CONFIG');\n")
    path.write_text(''.join(text),encoding='utf8')


class CurrentIntraRbacExport(unittest.TestCase):
    def run_export(self,root,source,**kwargs):
        return exporter.export_snapshot(source,root/'snapshot.json',exporter.dump.sha256(source),**kwargs)

    def test_exact_owner_input_and_role_zero_without_secrets_or_grants(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source)
            report=self.run_export(root,source)
            snapshot=exporter.rbac.load_snapshot(root/'snapshot.json')
            self.assertEqual(set(snapshot),{'schema',*exporter.TABLES})
            self.assertEqual(snapshot['rols'][0],{'ID':0,'ROL':'ROLE_0'})
            summary,missing,_=exporter.rbac.analyze(snapshot)
            self.assertIn((7,0),missing['intra_user_role'])
            self.assertEqual(summary['missing_rows'],{'intra_user_role':2,'intra_apartat_permission':2,'intra_role_permission':1})
            self.assertTrue(report['base_tables_populated'])
            self.assertTrue(report['role_catalog_names_pinned'])
            self.assertFalse(report['role_catalog_name_semantics_approved'])
            self.assertFalse(report['grant_sql_emitted'])
            self.assertFalse(report['authorization_applied'])
            for p in (root/'snapshot.json',root/'snapshot.provenance.json'):
                self.assertNotIn('DO_NOT_EXPORT',p.read_text())
                self.assertEqual(p.stat().st_mode&0o777,0o600)
            self.assertEqual(report['snapshot_sha256'],exporter.dump.sha256(root/'snapshot.json'))
            self.assertEqual(report['current_target_dump_sha256'],exporter.dump.sha256(source))

    def test_existing_normalized_grants_are_exported_without_reinterpretation(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql'
            rows={'rols':[{'ID':0}], 'usuaris':[{'ID':7,'ROLS':'0'}],
                  'apartats':[{'ID':11,'ROLS_VISUALITZAR':'0','ROLS_EDITAR':'','ROLS_ENVIAR_MSG':None}],
                  'funcionalitats':[{'ID':12,'ROLS':'0'}],
                  'intra_user_role':[{'USUARI_ID':7,'ROL_ID':0}],
                  'intra_apartat_permission':[{'ROL_ID':0,'APARTAT_ID':11,'PERMISSION':'READ'}],
                  'intra_role_permission':[{'ROL_ID':0,'FUNCIONALITAT_ID':12,'PERMISSION':'READ'}]}
            make_dump(source,rows=rows);self.run_export(root,source)
            summary,_,_=exporter.rbac.analyze(exporter.rbac.load_snapshot(root/'snapshot.json'))
            self.assertEqual(sum(summary['missing_rows'].values()),0)

    def test_empty_current_target_is_exported_but_not_declared_ready(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source,rows={})
            report=self.run_export(root,source)
            self.assertFalse(report['base_tables_populated'])
            self.assertFalse(report['role_catalog_names_pinned'])
            self.assertFalse(report['ready_for_cutover'])
            self.assertEqual(sum(report['rows_exported'].values()),0)

    def test_unknown_role_tokens_remain_for_canonical_review(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql'
            make_dump(source,rows={'rols':[{'ID':0}], 'usuaris':[{'ID':7,'ROLS':'0||99'}]})
            self.run_export(root,source)
            snapshot=exporter.rbac.load_snapshot(root/'snapshot.json')
            self.assertEqual(snapshot['usuaris'][0]['ROLS'],'0||99')
            with self.assertRaises(exporter.rbac.ReviewRequired):exporter.rbac.analyze(snapshot)

    def test_sha_mismatch_and_source_change_leave_no_output(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source)
            with self.assertRaisesRegex(exporter.Stop,'SHA_MISMATCH'):
                exporter.export_snapshot(source,root/'snapshot.json','a'*64)
            self.assertFalse((root/'snapshot.json').exists())
            original=exporter.dump.dump_rows
            def changed(*args):
                yield from original(*args)
                source.write_text(source.read_text()+'-- changed\n')
            with patch.object(exporter.dump,'dump_rows',changed):
                with self.assertRaisesRegex(exporter.Stop,'CHANGED_DURING_EXPORT'):self.run_export(root,source)
            self.assertFalse((root/'snapshot.json').exists())

    def test_invalid_snapshot_contract_leaves_no_private_files(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            source = root / 'current.sql'
            make_dump(source)
            with patch.object(exporter.rbac, 'validate_snapshot_contract',
                              side_effect=exporter.rbac.ReviewRequired(
                                  'INVALID_RBAC_SNAPSHOT_CONTRACT')):
                with self.assertRaises(exporter.rbac.ReviewRequired):
                    self.run_export(root, source)
            self.assertFalse((root / 'snapshot.json').exists())
            self.assertFalse((root / 'snapshot.provenance.json').exists())

    def test_no_overwrite_and_no_repository_paths(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source)
            for existing in ('snapshot.json','snapshot.provenance.json'):
                path=root/existing;path.write_text('prior')
                with self.assertRaisesRegex(exporter.Stop,'OUTPUT_ALREADY_EXISTS'):self.run_export(root,source)
                self.assertEqual(path.read_text(),'prior');path.unlink()
            with self.assertRaises(private_io.PrivatePathError):
                exporter.export_snapshot(source,private_io.REPO/'private-rbac.json',exporter.dump.sha256(source))
            with self.assertRaises(private_io.PrivatePathError):
                exporter.export_snapshot(private_io.REPO/'source.sql',root/'snapshot.json','a'*64)

    def test_physical_schema_table_columns_primary_and_types_are_required(self):
        variants=({'missing':'intra_user_role'},
                  {'missing_column':('usuaris','ROLS')},
                   {'missing_column':('rols','ROL')},
                  {'primary_diff':'intra_apartat_permission'},
                  {'type_diff':('rols','ID')})
        for variant in variants:
            with self.subTest(variant=variant),tempfile.TemporaryDirectory() as tmp:
                root=Path(tmp);source=root/'current.sql';make_dump(source,**variant)
                with self.assertRaises(exporter.Stop):self.run_export(root,source)
                self.assertFalse((root/'snapshot.json').exists())

    def test_explicit_lab_schema_and_wrong_or_missing_schema_blocked(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source,schema='migration_lab_export')
            with self.assertRaisesRegex(exporter.Stop,'SCHEMA_DECLARATION'):self.run_export(root,source)
            report=self.run_export(root,source,physical_schema='migration_lab_export')
            self.assertEqual(report['physical_source_schema'],'migration_lab_export')
            self.assertEqual(exporter.rbac.load_snapshot(root/'snapshot.json')['schema'],'intra_dev')
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'current.sql';make_dump(source,schema='gestio_dev')
            with self.assertRaisesRegex(exporter.Stop,'UNAPPROVED_PHYSICAL'):self.run_export(root,source,physical_schema='gestio_dev')
            source.write_text(source.read_text().replace('-- Database: `gestio_dev`\n',''))
            with self.assertRaisesRegex(exporter.Stop,'SCHEMA_DECLARATION'):self.run_export(root,source)

    def test_duplicate_ids_invalid_scalars_and_missing_insert_fields_blocked(self):
        for rows in ({'rols':[{'ID':0},{'ID':0}]},
                     {'rols':[{'ID':'0'}]},
                     {'rols':[{'ID':-1}]},
                     {'usuaris':[{'ID':7,'ROLS':12}]}):
            with self.subTest(rows=rows),tempfile.TemporaryDirectory() as tmp:
                root=Path(tmp);source=root/'current.sql';make_dump(source,rows=rows)
                with self.assertRaises(exporter.Stop):self.run_export(root,source)
                self.assertFalse((root/'snapshot.json').exists())


    def test_export_rejects_missing_or_invalid_catalog_names(self):
        for invalid in (None,'','x'*21):
            with self.subTest(kind=str(type(invalid))):
                with tempfile.TemporaryDirectory() as tmp:
                    root=Path(tmp);source=root/'current.sql'
                    make_dump(source,rows={'rols':[{'ID':0,'ROL':invalid}]})
                    with self.assertRaises(exporter.Stop):
                        self.run_export(root,source)
                    self.assertFalse((root/'snapshot.json').exists())

    def test_role_rename_changes_owner_digest_without_changing_numeric_grants(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            originals={'rols':[{'ID':0,'ROL':'SECRETARIA'}],
                'usuaris':[{'ID':7,'ROLS':'0'}],
                'apartats':[{'ID':11,'ROLS_VISUALITZAR':'0','ROLS_EDITAR':'','ROLS_ENVIAR_MSG':None}],
                'funcionalitats':[{'ID':12,'ROLS':'0'}]}
            first=root/'first.sql'
            make_dump(first,rows=originals)
            exporter.export_snapshot(first,root/'first.json',exporter.dump.sha256(first))
            preview1=exporter.rbac.load_snapshot(root/'first.json')
            digest1=exporter.rbac.analyze(preview1)[0]['snapshot_sha256']
            originals['rols'][0]['ROL']='FACTURACIO'
            second=root/'second.sql'
            make_dump(second,rows=originals)
            exporter.export_snapshot(second,root/'second.json',exporter.dump.sha256(second))
            preview2=exporter.rbac.load_snapshot(root/'second.json')
            digest2=exporter.rbac.analyze(preview2)[0]['snapshot_sha256']
            self.assertNotEqual(digest1,digest2)
            self.assertEqual(preview1['usuaris'],preview2['usuaris'])
            self.assertEqual(preview1['rols'][0]['ID'],preview2['rols'][0]['ID'])
            with self.assertRaises(exporter.rbac.ReviewRequired):
                exporter.rbac.require_fresh_snapshot(preview1,preview2)


if __name__=='__main__':unittest.main()
