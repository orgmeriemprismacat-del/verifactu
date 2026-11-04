#!/usr/bin/env python3
"""Offline composition checks for source-authoritative nonfiscal updates."""
from __future__ import annotations

import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

import generate_private_commercial_delta as commercial
import prepare_four_db_migration as pipeline
import private_io


class SourceUpdatePipeline(unittest.TestCase):
    def summary(self):
        return {'status':'PREPARED_NOT_APPLIED','decision_id':'C37',
                'source_authority':'ORIGINALS_NONFISCAL_FIELDS',
                'scoped_update_rows_by_table':{'gestio_dev.cobraments':2,'web_dev.inscripcions':1},
                'scoped_update_rows':3,'approved_changed_fields':3,
                'global_initial_conflict_rows':37,'outside_scope_initial_conflict_rows':34,
                'application_performed':False,'live_verification_performed':False,
                'historical_reconciliation_complete':False,'no_connections_made':True,
                'external_reviewed_plan_sha256_required':True,'source_reconstruction_required_at_load':True,
                'files_sha256':{'source_authoritative_updates.json':'a'*64}}

    def fixture(self, conflicts):
        temporary=tempfile.TemporaryDirectory(prefix='prisma-authority-pipeline-')
        self.addCleanup(temporary.cleanup)
        root=Path(temporary.name)
        bundle=private_io.directory(root/'batches')
        path=bundle/'manifest.json'
        private_io.write(path,json.dumps({'unresolved_source_vs_dest_conflicts':conflicts})+'\n')
        return root,path,path.read_bytes()

    def test_empty_or_only_protected_domains_do_not_prepare_updates(self):
        for index in ({},{'web_dev.params':3,'gestio_dev.factures':31,
                           'intra_dev.usuaris':2}):
            with self.subTest(index=index):
                root,path,before=self.fixture(index)
                with patch.object(pipeline.authoritative_updates,'build') as build:
                    report=pipeline.prepare_authoritative_updates({},root)
                build.assert_not_called()
                self.assertEqual(report['status'],'NOT_GENERATED_NO_APPROVED_COPY_CONFLICTS')
                self.assertEqual(report['global_initial_conflict_rows'],sum(index.values()))
                self.assertEqual(report['prepared_update_rows'],0)
                self.assertTrue(report['unapproved_domains_still_require_review'])
                self.assertFalse(report['application_performed'])
                self.assertFalse(report['application_allowed'])
                self.assertTrue(report['no_connections_made'])
                self.assertFalse((root/'authoritative_nonfiscal_updates').exists())
                self.assertEqual(path.read_bytes(),before)

    def test_uses_exact_existing_sources_and_approved_conflicts_without_editing_insert_manifest(self):
        root,path,before=self.fixture({'web_dev.inscripcions':1,'gestio_dev.cobraments':2,
                                       'web_dev.params':3,'gestio_dev.factures':31})
        required=pipeline.divergence_dossier.conflicts.INPUT_KEYS
        inputs={name:root/(name+'.sql') for name in required}
        inputs['sif_dev']=root/'sif_dev.zip'
        expected=self.summary()
        with patch.object(pipeline.authoritative_updates,'build',return_value=expected) as build:
            report=pipeline.prepare_authoritative_updates(inputs,root)
        self.assertIs(report,expected)
        build.assert_called_once_with(root/'batches',
            {name:inputs[name] for name in required},root/'authoritative_nonfiscal_updates',
            only_tables=['gestio_dev.cobraments','web_dev.inscripcions'])
        self.assertEqual(path.read_bytes(),before)

    def test_composition_rejects_false_scope_authority_or_execution_claims(self):
        changes={'status':'APPLIED','decision_id':'OTHER','source_authority':'LATEST_TIMESTAMP',
                 'scoped_update_rows':2,'scoped_update_rows_by_table':{},
                 'outside_scope_initial_conflict_rows':0,'approved_changed_fields':0,
                 'application_performed':True,'live_verification_performed':True,
                 'source_reconstruction_required_at_load':False,
                 'files_sha256':{'unreviewed.json':'a'*64}}
        for key,value in changes.items():
            with self.subTest(key=key):
                root,path,before=self.fixture({'web_dev.inscripcions':1,'gestio_dev.cobraments':2,
                                               'web_dev.params':3,'gestio_dev.factures':31})
                inputs={name:root/(name+'.sql') for name in pipeline.divergence_dossier.conflicts.INPUT_KEYS}
                report={**self.summary(),key:value}
                with patch.object(pipeline.authoritative_updates,'build',return_value=report):
                    with self.assertRaisesRegex(commercial.Stop,'AUTHORITATIVE_UPDATE_COMPOSITION_CHANGED'):
                        pipeline.prepare_authoritative_updates(inputs,root)
                self.assertEqual(path.read_bytes(),before)

    def test_private_update_plan_and_report_share_existing_generated_output_guard(self):
        root,path,before=self.fixture({'web_dev.inscripcions':1})
        binding=pipeline.GeneratedOutputBinding(root)
        binding.file('batches/manifest.json',commercial.sha256(path))
        output=private_io.directory(root/'authoritative_nonfiscal_updates')
        raw=json.dumps({'format':'SYNTHETIC_PLAN','never_actual_customer_data':True})+'\n'
        plan=output/'source_authoritative_updates.json'
        private_io.write(plan,raw)
        report={'status':'PREPARED_NOT_APPLIED','decision_id':'C37',
                'files_sha256':{plan.name:commercial.sha256(plan)},
                'files_bytes':{plan.name:len(raw.encode())},
                'application_performed':False,'no_connections_made':True}
        private_io.write(output/'summary.json',json.dumps(report,indent=2,ensure_ascii=False)+'\n')
        pipeline.capture_hash_outputs(binding,'authoritative_nonfiscal_updates',report,'summary.json')
        self.assertEqual(set(binding.report()['files']),{
            'batches/manifest.json','authoritative_nonfiscal_updates/source_authoritative_updates.json',
            'authoritative_nonfiscal_updates/summary.json'})
        plan.write_text(raw+' ')
        with self.assertRaises(commercial.Stop):binding.verify()
        self.assertEqual(path.read_bytes(),before)

    def test_offline_sequence_resolves_updates_before_original_inserts_and_highwater(self):
        contract=pipeline.web_data_execution_sequence()
        phases={phase['id']:phase for phase in contract['phases']}
        self.assertFalse(contract['application_allowed'])
        self.assertTrue(contract['no_connections_made'])
        self.assertEqual(phases['web_data_dry_run']['after'],['web_source_updates_verify'])
        self.assertEqual(phases['web_source_updates_verify']['after'],['web_source_updates_apply'])
        self.assertEqual(phases['web_source_updates_apply']['after'],['web_source_updates_dry_run'])
        update=phases['web_source_updates_apply']
        self.assertEqual(update['source_authority_decision'],'C37')
        self.assertTrue(update['preserve_original_idpag'])
        self.assertTrue(update['optional_when_no_approved_conflicts'])
        self.assertIn('exact_expected_before_or_already_after',update['requires'])
        self.assertEqual(phases['fresh_idpag_highwater']['after'],['web_data_verify'])
        self.assertFalse(phases['fresh_idpag_highwater']['enables_allocator'])

    def test_new_producer_runtime_and_authority_are_in_package_pin_closure(self):
        runtime,contracts=pipeline.preparation_source_pins()
        self.assertIn('prepare_private_authoritative_updates.py',runtime)
        self.assertIn('source_authoritative_updates.py',runtime)
        self.assertIn('../../../00-control/01-governanca/'
            'EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md',contracts)


if __name__=='__main__':unittest.main()
