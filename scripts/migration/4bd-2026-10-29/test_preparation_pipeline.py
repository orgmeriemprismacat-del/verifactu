#!/usr/bin/env python3
"""Synthetic ETL tests: fiscal boundary, private output, no-op and split contract."""
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
import zipfile
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import nonfiscal_batch_runner as batch
import prepare_four_db_migration as pipeline
import private_io
from test_private_delta_generators import dump

class PreparationTests(unittest.TestCase):
    def test_private_conflict_dossier_is_composed_without_configuration_or_authority(self):
        from test_snapshot_conflict_integration import fixture
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            inputs,bundle=fixture(root)
            original=(bundle/'manifest.json').read_bytes()
            with patch.object(pipeline.divergence_dossier.conflicts,'PINS',
                              root/'source_snapshots_2026_10_29.json'):
                report=pipeline.prepare_divergence_review(inputs,root)
            self.assertEqual(report['status'],'GENERATED_PRIVATE_OWNER_REVIEW_NOT_RESOLUTION')
            self.assertEqual((report['dossier_rows'],report['global_initial_conflict_rows'],
                              report['outside_scope_initial_conflict_rows']),(4,5,1))
            private=(root/'initial_divergence_review/divergences.jsonl').read_text()
            self.assertNotIn('withheld-production-config',private)
            self.assertNotIn('withheld-password',private)
            self.assertNotIn('web_dev.params',report['scope_tables'])
            self.assertFalse(report['application_allowed'])
            self.assertFalse(report['manual_acceptance_of_divergent_values_allowed'])
            self.assertEqual((bundle/'manifest.json').read_bytes(),original)

    def test_no_copy_conflicts_is_explicit_and_does_not_approve_remaining_configuration(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'batches').mkdir()
            path=root/'batches/manifest.json'
            path.write_text(json.dumps({'unresolved_source_vs_dest_conflicts':{'web_dev.params':3}}))
            original=path.read_bytes()
            with patch.object(pipeline.divergence_dossier,'build') as builder:
                report=pipeline.prepare_divergence_review({},root)
            builder.assert_not_called()
            self.assertEqual(report['status'],'NOT_GENERATED_NO_COPY_CONFLICTS')
            self.assertEqual(report['global_initial_conflict_rows'],3)
            self.assertFalse(report['full_package_certified_complete'])
            self.assertFalse(report['application_allowed'])
            self.assertEqual(path.read_bytes(),original)

    def test_unclassified_field_blocks_before_delta_or_output_creation(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);output=root/'private-package'
            with patch.object(pipeline,'validate_inputs',return_value={}), \
                 patch.object(pipeline.table_plan,'build_from_inputs',return_value={'blocker_codes':['UNMAPPED_SOURCE_COLUMN:x']}), \
                 patch.object(commercial,'build') as copy:
                with self.assertRaisesRegex(commercial.Stop,'TABLE_CLASSIFICATION_OR_FIELD_MAPPING_BLOCKED'):
                    pipeline.prepare({},output,'intra')
                copy.assert_not_called()
            self.assertFalse(output.exists())
    def test_invoice_rows_are_counted_but_never_emitted_to_nonfiscal_executor(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,web,gestio=[root/x for x in ('source.sql','web.sql','gestio.sql')]
            dump(src,[('inscripcions',['ID','NOM'],[['1',"'Synthetic'"]]),
                      ('factures',['id','num'],[['4',"'A-2026-4'"]])])
            web.write_text('-- empty\n');gestio.write_text('-- empty\n')
            mapping=root/'map.json';mapping.write_text(json.dumps({'target_primary_keys':{
                'web_dev':{'inscripcions':['ID']},'gestio_dev':{'factures':['id']}}}))
            report=commercial.build(src,web,gestio,root/'out',mapping)
            self.assertEqual(report['by_table']['gestio_dev.factures']['uc011_review_only'],1)
            self.assertFalse(list((root/'out/gestio_dev').glob('*.sql')))
            self.assertEqual(report['rows_missing']['web_dev'],1)
    def test_outputs_inside_any_repository_folder_are_refused(self):
        for folder in ('web','documentacio','scripts'):
            with self.assertRaises(private_io.PrivatePathError):private_io.outside(private_io.REPO/folder/'private.sql')
    def test_inert_projection_is_idempotent_and_extended_target_columns_preserved(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,target=root/'src.sql',root/'target.sql'
            dump(src,[('usuaris',['ID','PASSWORD','ROLS'],[['1',"'production-secret'","'0'"]]),
                      ('params',['ID','VALOR'],[['2',"'production-config'"]]),
                      ('motiu_canvi',['ID','ID_INSC'],[['3','77']])])
            dump(target,[('usuaris',['ID','PASSWORD','ROLS'],[['1',"''","'0'"]]),
                         ('params',['ID','VALOR'],[['2',"''"]]),
                         ('motiu_canvi',['ID','ID_INSC','SIF_UUID_EVENT'],[['3','77','NULL']])])
            report=intra.build(src,target,root/'out')
            self.assertEqual(sum(v for k,v in report['counts'].items() if k.endswith(':already_present')),3)
            self.assertFalse(any(k.endswith('conflict_review') for k in report['counts']))
    def test_snapshot_with_source_columns_missing_is_not_reported_as_matching(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,web,gestio=[root/x for x in ('source.sql','web.sql','g.sql')]
            dump(src,[('inscripcions',['ID','NOM'],[['1',"'Synthetic'"]])])
            dump(web,[('inscripcions',['ID'],[['1']])]);gestio.write_text('-- empty\n')
            mapping=root/'map.json';mapping.write_text(json.dumps({'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
            report=commercial.build(src,web,gestio,root/'out',mapping)
            self.assertEqual(report['by_table']['web_dev.inscripcions']['source_columns_absent_in_target_review'],1)
    def test_noop_bundle_needs_no_database(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'src';source.mkdir()
            origins={k:{'filename':k+'.sql','sha256':'a'*64} for k in ('legacy_gestio','web_dev','gestio_dev')}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':origins}))
            (root/'verified_pk_map.json').write_text(json.dumps({'target_primary_keys':{'web_dev':{},'gestio_dev':{}}}))
            (source/'delta_report.json').write_text(json.dumps({'input_sha256':{v['filename']:v['sha256'] for v in origins.values()},'sql_files_sha256':{}}))
            self.assertEqual(batch.prepare(source,root/'out',root,100)['rows'],0)
            self.assertTrue(batch.process(root/'out','dry-run',None,0)['no_rows_in_package'])
            manifest=json.loads((root/'out/manifest.json').read_text())
            manifest['unresolved_source_vs_dest_conflicts']={'web_dev.inscripcions':2}
            (root/'out/manifest.json').write_text(json.dumps(manifest))
            self.assertTrue(batch.process(root/'out','dry-run',None,0)['review_required'])
    def test_uc011_handoff_exports_only_the_owner_columns(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);legacy=root/'gestio.sql';sif=root/'sif.sql'
            dump(legacy,[('factures',['id','num','tipus','any','ordre','cif'],[['9',"'A2026/9'","'A'",'2026','9',"'DO_NOT_EXPORT_PERSONAL_FIELD'"]])])
            columns=list(pipeline.UC011_COLUMNS['sif'])
            vals=["'uuid-synthetic'","'key-synthetic'","'A2026/9'","'A'",'2026','9',"'HISTORICAL'","'NO_VERIFACTU'","'MIGRACIO'"]
            dump(sif,[('factura',columns,[vals])])
            archive=root/'sif.zip'
            with zipfile.ZipFile(archive,'w') as z:z.write(sif,arcname='sif.sql')
            report=pipeline.export_uc011(legacy,archive,root/'out')
            self.assertEqual(report['row_counts'],{'legacy':1,'sif':1,'claims':0,'relations':0})
            self.assertFalse(report['ready_for_import'])
            self.assertNotIn('DO_NOT_EXPORT_PERSONAL_FIELD',(root/'out/legacy.csv').read_text())
            plain_report=pipeline.export_uc011(legacy,sif,root/'out-sql')
            self.assertEqual(plain_report['row_counts'],report['row_counts'])
            self.assertEqual(plain_report['files_sha256'],report['files_sha256'])
    def test_separately_pinned_delivery_records_actual_hash_and_rejects_other_bytes(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);a=root/'original.sql';b=root/'alternate.sql'
            a.write_text('-- original\n');b.write_text('-- redelivery\n')
            primary={'filename':a.name,'sha256':commercial.sha256(a),
                     'accepted_alternatives':[{'filename':b.name,'sha256':commercial.sha256(b)}]}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':{
                'intranet_original':primary,'intra_dev':primary}}))
            with patch.object(pipeline,'HERE',root):
                hashes=pipeline.validate_inputs({'intranet_original':a,'intra_dev':b},'intra')
                self.assertEqual(hashes['intra_dev'],commercial.sha256(b))
                b.write_text('-- other bytes\n')
                with self.assertRaisesRegex(commercial.Stop,'SOURCE_SNAPSHOT_SHA_MISMATCH'):
                    pipeline.validate_inputs({'intranet_original':a,'intra_dev':b},'intra')
    def test_stream_parser_refuses_truncated_final_tuple(self):
        with self.assertRaises(commercial.Stop):
            list(commercial.stream_dump_rows(io.StringIO("INSERT INTO `x` (`ID`) VALUES\n(1),\n"),{'x'}))

if __name__=='__main__':unittest.main()
