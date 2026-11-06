"""Original-cell preservation through the real offline four-target composer.

Synthetic private exports exercise real parsers, comparators and artifact
binding. No connection, grant generator, SQL executor or owner importer runs.
"""
from contextlib import ExitStack, redirect_stderr, redirect_stdout
import copy
import io
import json
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parent))
import prepare_four_db_migration as pipeline
from test_unified_current_postflight import make_fixture, _dump, digest


def add_baselines(fixture, root):
    """Extend the old real-child fixture with six independently pinned sources."""
    for name in sorted(pipeline.PRESERVATION_ORIGINALS):
        existing=set(pipeline.schema_summary(fixture['targets'][name])['tables'])
        tables={table:['ID','VALUE'] for table in pipeline.baseline_data.PRESERVATION_SCOPES[name]
                if table not in existing}
        values=({'credit_balance':[{'ID':'1','VALUE':"'PRIVATE_PROTECTED_BALANCE'"}]}
                if name=='sif_dev' else
                {'web_sif_resource_link':[{'ID':'2','VALUE':"'PRIVATE_EXISTING_RESOURCE'"}]})
        extra=root/('extra_'+name+'.sql')
        _dump(extra,tables,values,schema=name,primary={table:('ID',) for table in tables})
        target=fixture['targets'][name]
        target.write_bytes(target.read_bytes()+extra.read_bytes())
        extra.unlink()
    baselines={}
    pins=json.loads(fixture['pins'].read_text())
    for name in sorted(pipeline.POSTFLIGHT_TARGETS):
        path=root/('original_'+name+'.sql')
        path.write_bytes(fixture['targets'][name].read_bytes());path.chmod(0o600)
        pins['sources'][name]={'filename':path.name,'sha256':digest(path)}
        if name in pipeline.PRESERVATION_ORIGINALS:baselines[name]=path
    fixture['pins'].write_text(json.dumps(pins))
    manifest=json.loads(fixture['manifest'].read_text())
    for name,path in fixture['targets'].items():manifest['targets'][name]['sha256']=digest(path)
    fixture['manifest'].write_text(json.dumps(manifest))
    fixture['preservation_originals']=baselines
    return baselines


class PreservationPipelineIntegration(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name);self.fixture=make_fixture(self.root)
        self.baselines=add_baselines(self.fixture,self.root)
        self.out=self.root/'postflight'
        # Synthetic exports still consume the real checkout's PHP evidence.
        # Qualify that named source context, without mocking its hash guards.
        self.source_options={};self.source_binding=None
        for source_profile in (pipeline.table_plan.CURRENT_C51_PROFILE_FILE,pipeline.table_plan.CURRENT_C50_PROFILE_FILE,
                               pipeline.table_plan.CURRENT_C46_PROFILE_FILE,
                               pipeline.table_plan.CURRENT_C45_PROFILE_FILE):
            if source_profile.is_file():
                profile=json.loads(source_profile.read_text())['profile']
                profile_sha256=digest(source_profile)
                self.source_options={'source_profile':profile,'source_profile_sha256':profile_sha256}
                self.source_binding=pipeline.table_plan.current_source_profile(profile,profile_sha256)
                break
        self.stack=self.enterContext(ExitStack())
        for module,attr in ((pipeline,'POSTFLIGHT_PINS'),(pipeline.copy_diagnostics,'PINS'),
                            (pipeline.reference_diagnostics,'PINS'),(pipeline.administrative_history,'PINS')):
            self.stack.enter_context(patch.object(module,attr,self.fixture['pins']))
        for owner,name in ((pipeline.batches,'process'),(pipeline.declared_fk,'collect'),
                           (pipeline.current_rbac.rbac,'generate_sql')):
            self.stack.enter_context(patch.object(owner,name,
                side_effect=AssertionError('Execution forbidden in offline preservation postflight')))
        self.stack.enter_context(patch.object(socket.socket,'connect',
            side_effect=AssertionError('No sockets in offline preservation postflight')))
        self.stack.enter_context(patch.object(socket,'create_connection',
            side_effect=AssertionError('No sockets in offline preservation postflight')))

    def run_postflight(self,**kwargs):
        kwargs.setdefault('preservation_originals',self.baselines)
        for key,value in self.source_options.items():kwargs.setdefault(key,value)
        return pipeline.postflight(self.fixture['originals'],self.fixture['targets'],
            {name:digest(path) for name,path in self.fixture['targets'].items()},self.out,
            current_manifest=self.fixture['manifest'],
            expected_manifest_sha256=digest(self.fixture['manifest']),**kwargs)

    def repin_manifest(self):
        data=json.loads(self.fixture['manifest'].read_text())
        for name,path in self.fixture['targets'].items():data['targets'][name]['sha256']=digest(path)
        self.fixture['manifest'].write_text(json.dumps(data))

    def test_complete_real_composition_preserves_cells_and_does_not_accept_uc010(self):
        for name in pipeline.PRESERVATION_ORIGINALS:
            target=self.fixture['targets'][name]
            target.write_bytes(target.read_bytes()+b'-- separately delivered current snapshot\n')
        self.repin_manifest()
        report=self.run_postflight()
        self.assertEqual(report.get('current_source_profile'),self.source_binding)
        preservation=report['existing_data_preservation']
        self.assertTrue(report['all_original_preservation_scopes_assessed'])
        for name,count in (('sif_dev',79),('web_dev',2)):
            with self.subTest(name=name):
                current=preservation[name]
                self.assertEqual(current['table_count'],count)
                self.assertEqual(current['strict_preservation_status'],'PASS')
                self.assertEqual(current['matching_rows'],1)
                self.assertFalse(current['same_input_snapshot'])
                self.assertFalse(current['same_input_path'])
                self.assertTrue(current['comparison_counts_complete'])
                self.assertEqual(current['uncompared_table_count'],0)
                self.assertEqual(current['source_sha256'],digest(self.baselines[name]))
                self.assertEqual(current['current_sha256'],digest(self.fixture['targets'][name]))
                self.assertFalse(current['application_allowed'])
                self.assertFalse(current['all_data_migrated'])
        self.assertEqual(preservation['sif_dev']['status'],'REVIEW')
        self.assertEqual(preservation['sif_dev']['canonical_normalization_table_count'],2)
        self.assertEqual(preservation['sif_dev']['strict_table_count'],77)
        self.assertEqual(preservation['web_dev']['status'],'PASS')
        self.assertTrue(report['review_required'])
        self.assertFalse(report['ready_for_cutover'])
        alias=report['administrative_history']['archive_alias_explanations']
        self.assertEqual(alias['SIF_snapshot_sha256'],digest(self.fixture['targets']['sif_dev']))
        for prefix in ('sif','web'):
            name=prefix+'_existing_data_preservation.json'
            self.assertEqual(digest(self.out/name),report['generated_artifacts']['files'][name]['sha256'])

    def test_old_api_without_original_baselines_reports_unknown_not_zero_or_pass(self):
        report=self.run_postflight(preservation_originals=None)
        self.assertFalse(report['all_original_preservation_scopes_assessed'])
        self.assertEqual(report['preservation_original_sha256'],{})
        for row in report['existing_data_preservation'].values():
            self.assertTrue(row['status'].startswith('NOT_ASSESSED'))
            self.assertFalse(row['current_original_column_values_checked'])
            self.assertIsNone(row['source_sha256'])
            self.assertIsNone(row['same_input_snapshot'])
            self.assertIsNone(row['same_input_path'])
            self.assertFalse(row['comparison_counts_complete'])
            self.assertNotIn('missing_rows',row)
            self.assertTrue(row['review_required'])

    def test_same_schema_original_file_is_explicit_historical_self_assay(self):
        # This control intentionally uses the same paths as well as same bytes.
        self.baselines=dict(self.fixture['targets'])
        self.baselines={name:self.baselines[name] for name in pipeline.PRESERVATION_ORIGINALS}
        report=self.run_postflight()
        for row in report['existing_data_preservation'].values():
            self.assertTrue(row['same_input_snapshot'])
            self.assertTrue(row['same_input_path'])
            self.assertFalse(row['current_export_freshness_or_hosting_verified'])
        self.assertFalse(report['freshness_or_target_server_identity_verified'])

    def test_identical_copied_exports_remain_self_assay_despite_distinct_paths(self):
        report=self.run_postflight()
        for name,row in report['existing_data_preservation'].items():
            self.assertNotEqual(self.baselines[name],self.fixture['targets'][name])
            self.assertTrue(row['same_input_snapshot'])
            self.assertFalse(row['same_input_path'])
            self.assertFalse(row['current_export_freshness_or_hosting_verified'])
        self.assertFalse(report['freshness_or_target_server_identity_verified'])

    def test_incompatible_existing_field_type_keeps_comparison_counts_unknown(self):
        target=self.fixture['targets']['sif_dev']
        text=target.read_text()
        old='CREATE TABLE `credit_balance` (\n  `ID` varchar(200) NULL,\n  `VALUE` varchar(200) NULL'
        new=old.replace('`VALUE` varchar(200)','`VALUE` varchar(201)')
        self.assertIn(old,text);target.write_text(text.replace(old,new,1))
        self.repin_manifest();report=self.run_postflight()
        sif=report['existing_data_preservation']['sif_dev']
        self.assertEqual(sif['strict_preservation_status'],'REVIEW')
        self.assertFalse(sif['comparison_counts_complete'])
        self.assertEqual(sif['uncompared_table_count'],1)
        self.assertFalse(report['all_original_preservation_scopes_assessed'])
        self.assertEqual(sif['source_rows'],1);self.assertEqual(sif['destination_rows'],1)
        row=next(row for row in sif['tables'] if row['table']=='credit_balance')
        self.assertFalse(row['comparison_performed'])
        self.assertEqual(row['schema_review'],['ORIGINAL_COLUMN_TYPE_CHANGED:VALUE'])
        for name in ('matching_rows','missing_rows','divergent_rows','target_only_rows',
                     'source_duplicate_primary_keys','target_duplicate_primary_keys'):
            self.assertIsNone(row[name])
        for name in ('matching_rows','missing_rows','divergent_rows_with_declared_pk','target_only_rows'):
            self.assertIsNone(sif[name])

    def test_baseline_changed_source_bytes_block_before_output(self):
        path=self.baselines['sif_dev'];path.write_bytes(path.read_bytes()+b'-- changed baseline\n')
        with self.assertRaisesRegex(Exception,'PRESERVATION_ORIGINAL_SHA_OR_IDENTITY_DIFFERS'):
            self.run_postflight()
        self.assertFalse(self.out.exists())

    def test_cross_schema_original_alias_is_forbidden_even_if_both_hashes_accepted(self):
        pins=json.loads(self.fixture['pins'].read_text())
        pins['sources']['sif_dev']['accepted_alternatives']=[{'sha256':digest(self.fixture['targets']['web_dev'])}]
        self.fixture['pins'].write_text(json.dumps(pins))
        wrong=dict(self.baselines,sif_dev=self.fixture['targets']['web_dev'])
        with self.assertRaisesRegex(Exception,'PRESERVATION_CROSS_SCOPE_ALIAS_REFUSED'):
            self.run_postflight(preservation_originals=wrong)
        self.assertFalse(self.out.exists())

    def test_current_sif_must_match_the_same_external_four_target_manifest(self):
        current=dict(self.fixture['targets']);current['sif_dev']=self.baselines['sif_dev']
        with self.assertRaisesRegex(Exception,'MANIFEST_AND_CURRENT_INPUTS_DIFFER'):
            pipeline.postflight(self.fixture['originals'],current,
                {name:digest(path) for name,path in current.items()},self.out,
                current_manifest=self.fixture['manifest'],expected_manifest_sha256=digest(self.fixture['manifest']),
                preservation_originals=self.baselines,**self.source_options)
        self.assertFalse(self.out.exists())

    def test_existing_protected_balance_difference_is_reported_without_overwrite(self):
        target=self.fixture['targets']['sif_dev']
        target.write_text(target.read_text().replace('PRIVATE_PROTECTED_BALANCE','PRIVATE_CHANGED_BALANCE'))
        self.repin_manifest();before=target.read_bytes()
        report=self.run_postflight()
        sif=report['existing_data_preservation']['sif_dev']
        self.assertEqual(sif['strict_preservation_status'],'REVIEW')
        self.assertEqual(sif['divergent_rows_with_declared_pk'],1)
        self.assertEqual(target.read_bytes(),before)
        self.assertEqual(report['administrative_history']['archive_alias_explanations']['SIF_snapshot_sha256'],digest(target))

    def test_comparator_rejects_wrong_current_pin_or_incomplete_scope_metadata(self):
        reader=pipeline.baseline_data.audit_preservation
        for changed in ('current_sha256','tables','comparison_counts_complete','uncompared_table_count'):
            with self.subTest(changed=changed):
                def wrong(*args,**kwargs):
                    report=reader(*args,**kwargs)
                    if changed=='current_sha256':report[changed]='0'*64
                    elif changed=='tables':report[changed]=report[changed][:-1]
                    elif changed=='comparison_counts_complete':report[changed]=False
                    else:report[changed]=1
                    return report
                with patch.object(pipeline.baseline_data,'audit_preservation',side_effect=wrong),self.assertRaisesRegex(
                        Exception,'PRESERVATION_COMPOSITION_CHANGED'):
                    self.run_postflight()
                self.assertFalse((self.out/'postflight_report.json').exists())
                if self.out.exists():self.out.rmdir()

    def test_bound_preservation_output_tamper_prevents_final_marker(self):
        original=pipeline.administrative_history.reconcile
        def tamper(*args,**kwargs):
            result=original(*args,**kwargs)
            path=self.out/'sif_existing_data_preservation.json'
            path.write_bytes(path.read_bytes()+b' ')
            return result
        with patch.object(pipeline.administrative_history,'reconcile',side_effect=tamper),self.assertRaises(Exception):
            self.run_postflight()
        self.assertTrue((self.out/'sif_existing_data_preservation.json').exists())
        self.assertFalse((self.out/'postflight_report.json').exists())

    def test_baseline_identity_swap_between_comparators_prevents_publication(self):
        original=pipeline.audit_existing_bridges.audit_preservation
        def replace(*args,**kwargs):
            result=original(*args,**kwargs)
            path=self.baselines['sif_dev'];copy_path=self.root/'same-bytes-replacement.sql'
            copy_path.write_bytes(path.read_bytes());copy_path.chmod(0o600);copy_path.replace(path)
            return result
        with patch.object(pipeline.audit_existing_bridges,'audit_preservation',side_effect=replace), \
                self.assertRaisesRegex(Exception,'POSTFLIGHT_INPUT_CHANGED'):
            self.run_postflight()
        self.assertFalse((self.out/'postflight_report.json').exists())

    def test_preparation_requirements_are_explicitly_unassessed_and_pin_originals(self):
        hashes={name:digest(path) for name,path in self.baselines.items()}
        report=pipeline.preservation_postflight_requirements(hashes)
        self.assertTrue(report['status'].startswith('NOT_ASSESSED'))
        self.assertFalse(report['current_original_column_values_checked'])
        self.assertEqual(report['profiles']['sif_dev']['strict_table_count'],77)
        self.assertEqual(report['profiles']['sif_dev']['table_count'],79)
        self.assertEqual(report['profiles']['web_dev']['tables'],['estat','web_sif_resource_link'])
        self.assertEqual(report['source_pin_contract_sha256'],digest(self.fixture['pins']))
        for name,profile in report['profiles'].items():
            self.assertEqual(profile['original_source_sha256'],hashes[name])
            self.assertFalse(profile['current_original_column_values_checked'])

    def test_preparation_admin_composes_pinned_sif_while_postflight_uses_current_sif(self):
        # Preparation uses the original source SIF; postflight uses current.
        current=self.fixture['targets']['sif_dev']
        current.write_bytes(current.read_bytes()+b'-- distinct current SIF export\n')
        self.repin_manifest()
        report=self.run_postflight()
        out=self.root/'prepared-admin';out.mkdir(mode=0o700)
        inputs={**self.fixture['originals'],**self.fixture['targets'],'sif_dev':self.baselines['sif_dev']}
        hashes={name:digest(path) for name,path in inputs.items()}
        prepared=pipeline.prepare_administrative_history_review(inputs,hashes,out)
        self.assertEqual(prepared['archive_alias_explanations']['SIF_snapshot_sha256'],digest(self.baselines['sif_dev']))
        self.assertEqual(report['administrative_history']['archive_alias_explanations']['SIF_snapshot_sha256'],
                         digest(self.fixture['targets']['sif_dev']))
        self.assertNotEqual(prepared['archive_alias_explanations']['SIF_snapshot_sha256'],
                            report['administrative_history']['archive_alias_explanations']['SIF_snapshot_sha256'])

    def test_cli_requires_six_original_sources_and_supplies_both_preservation_baselines(self):
        args=['prepare_four_db_migration.py','--mode','postflight','--source-dir',str(self.root),
              '--out-private',str(self.out),'--current-targets-manifest',str(self.fixture['manifest']),
              '--current-targets-manifest-sha256',digest(self.fixture['manifest'])]
        for key,value in self.source_options.items():args+=['--'+key.replace('_','-'),value]
        stdout,stderr=io.StringIO(),io.StringIO()
        with patch.object(sys,'argv',args),redirect_stdout(stdout),redirect_stderr(stderr):code=pipeline.main()
        self.assertEqual(code,2);self.assertEqual(stderr.getvalue(),'')
        report=json.loads((self.out/'postflight_report.json').read_text())
        self.assertEqual(report.get('current_source_profile'),self.source_binding)
        self.assertTrue(report['all_original_preservation_scopes_assessed'])
        self.assertEqual(set(report['preservation_original_sha256']),pipeline.PRESERVATION_ORIGINALS)
        self.assertNotIn('PRIVATE_',stdout.getvalue())

    def test_safe_rbac_normalization_aggregates_exclude_tokens_and_grants(self):
        report=self.run_postflight()
        summary=report['rbac']['summary']
        self.assertEqual(summary['normalized_empty_acl_field_count'],0)
        self.assertIs(summary['nonempty_string_actor_roles_verified'],True)
        self.assertFalse(report['rbac']['grant_sql_emitted'])
        self.assertNotIn('PRIVATE_',json.dumps(report['rbac']))


if __name__=='__main__':unittest.main()
