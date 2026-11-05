"""Offline receipt-anchored verification after private package transfer."""
import contextlib
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import socket
import tempfile
import unittest
from unittest.mock import patch

import prepare_four_db_migration as pipeline


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def private_text(path,text):
    path.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
    path.write_text(text);path.chmod(0o600)


class PreparedPackageVerification(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.base=Path(self.tmp.name);self.root=self.base/'prepared'
        self.root.mkdir(mode=0o700)
        for name in ('batches','review','empty'):(self.root/name).mkdir(mode=0o700)
        for target in ((socket,'create_connection'),(socket.socket,'connect'),(socket.socket,'connect_ex')):
            guard=patch.object(*target,side_effect=AssertionError('NETWORK_MUST_NOT_BE_USED'))
            guard.start();self.addCleanup(guard.stop)
        self.db=patch.object(pipeline.batches,'process',side_effect=AssertionError('BATCH_EXECUTOR_MUST_NOT_BE_USED'))
        self.db_mock=self.db.start();self.addCleanup(self.db.stop)
        self.owner=patch.object(pipeline.invoice_material,'owner_contract',side_effect=AssertionError('OWNER_MUST_NOT_BE_INVOKED'))
        self.owner_mock=self.owner.start();self.addCleanup(self.owner.stop)
        self.report_path=self.root/'preparation_report.json'
        self.manifest_path=self.root/'batches/manifest.json'
        self.data_path=self.root/'batches/data.jsonl'
        private_text(self.data_path,json.dumps({'columns':['ID','TITOL'],'pk':['ID'],
            'values':['1',"'PRIVATE_PAYLOAD_NEVER_STDOUT'"]})+'\n')
        private_text(self.root/'review/owner_review.json','{"review_required":true}\n')
        self.manifest={'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
            'status':'PREPARED_NOT_EXECUTED','batches':[{
                'id':1,'schema':'web_dev','table':'articles','rows':1,'file':'data.jsonl',
                'sha256':digest(self.data_path),'kind':'CORE','unresolved_snapshot_conflicts':0}],
            'total_rows':1,'source_file_sha256':{},'batch_size':100,
            'excluded_review_candidate_files':[],'unresolved_source_vs_dest_conflicts':{},
            'uc011_data_migrated':False,'no_implicit_permissions':True}
        runtime,contracts=pipeline.preparation_source_pins()
        pins=json.loads((pipeline.HERE/'source_snapshots_2026_10_29.json').read_text())['sources']
        self.report={'format':'PRISMA_FOUR_DB_PREPARATION_V1','scope':'all',
            'implementation_sha256':runtime,'contract_sha256':contracts,
            'source_sha256':{key:record['sha256'] for key,record in pins.items()},
            'application_allowed':False,'no_connections_made':True,
            'full_package_certified_complete':False}
        self.reseal()

    def save_report(self):
        private_text(self.report_path,json.dumps(self.report,indent=2)+'\n')
        self.anchor=digest(self.report_path)

    def reseal(self):
        private_text(self.manifest_path,json.dumps(self.manifest,indent=2)+'\n')
        self.report['batch_manifest_sha256']=digest(self.manifest_path)
        items=self.manifest['batches']
        self.report['nonfiscal_batches']={'batches':len(items),'rows':sum(item['rows']for item in items),
            'targets':len({(item['schema'],item['table'])for item in items})}
        files={p.relative_to(self.root).as_posix():{'sha256':digest(p),'bytes':p.stat().st_size}
            for p in self.root.rglob('*')if p.is_file()and p!=self.report_path}
        self.report['generated_artifacts']={'files':dict(sorted(files.items())),
            'directories':sorted(p.relative_to(self.root).as_posix()for p in self.root.rglob('*')if p.is_dir()),
            'scope':'ALL_GENERATED_OUTPUTS_EXCLUDING_THIS_FINAL_REPORT','application_allowed':False}
        self.save_report()

    def verify(self,root=None,anchor=None):
        return pipeline.verify_prepared_package(root or self.root,anchor or self.anchor)

    def blocked(self,root=None,anchor=None):
        with self.assertRaisesRegex(pipeline.commercial.Stop,'PREPARED_PACKAGE_VERIFICATION_BLOCKED'):
            self.verify(root,anchor)
        self.db_mock.assert_not_called();self.owner_mock.assert_not_called()

    def test_relocated_package_is_verified_without_mutation_or_execution_authority(self):
        relocated=self.base/'different-machine-path';shutil.copytree(self.root,relocated)
        before={p.relative_to(relocated).as_posix():digest(p)for p in relocated.rglob('*')if p.is_file()}
        result=self.verify(relocated)
        self.assertEqual(result['status'],'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED')
        self.assertEqual((result['verified_files'],result['batches'],result['rows'],result['targets']),(3,1,1,1))
        self.assertTrue(result['external_report_anchor_verified'])
        self.assertTrue(result['web_package_binding_checked'])
        self.assertTrue(result['no_files_written']);self.assertTrue(result['no_connections_made'])
        for field in ('application_allowed','all_data_migrated','runtime_readiness_certified',
                      'full_package_certified_complete','owner_code_invoked'):
            self.assertFalse(result[field])
        self.assertEqual(before,{p.relative_to(relocated).as_posix():digest(p)for p in relocated.rglob('*')if p.is_file()})
        self.db_mock.assert_not_called();self.owner_mock.assert_not_called()

    def test_intra_scope_uses_same_verifier_without_a_web_highwater_binding(self):
        self.report['scope']='intra'
        self.report['source_sha256']={k:v for k,v in self.report['source_sha256'].items()
            if k in ('intranet_original','intra_dev')}
        self.manifest['batches'][0].update(schema='intra_dev',table='rols',kind='REVIEW')
        self.reseal();result=self.verify()
        self.assertEqual(result['scope'],'intra');self.assertFalse(result['web_package_binding_checked'])

    def test_empty_batch_package_does_not_claim_web_or_data_completion(self):
        self.manifest['batches']=[];self.manifest['total_rows']=0;self.data_path.unlink();self.reseal()
        result=self.verify();self.assertEqual(result['rows'],0)
        self.assertFalse(result['web_package_binding_checked']);self.assertFalse(result['all_data_migrated'])

    def test_external_anchor_is_required_even_if_report_and_payload_are_rehashed(self):
        old=self.anchor;private_text(self.data_path,'modified private data\n')
        self.manifest['batches'][0]['sha256']=digest(self.data_path);self.reseal()
        self.blocked(anchor=old)
        self.blocked(anchor='bad-hash')

    def test_changed_nonbatch_owner_artifact_is_detected(self):
        private_text(self.root/'review/owner_review.json','{"review_required":false}\n');self.blocked()

    def test_missing_payload_is_detected(self):
        self.data_path.unlink();self.blocked()

    def test_extra_file_is_detected_including_later_execution_journal(self):
        private_text(self.root/'batches/batch_execution_log.jsonl','{"status":"DRY_RUN"}\n');self.blocked()

    def test_extra_empty_directory_is_detected(self):
        (self.root/'unlisted-empty').mkdir(mode=0o700);self.blocked()

    def test_missing_declared_empty_directory_is_detected(self):
        (self.root/'empty').rmdir();self.blocked()

    def test_omitted_parent_directory_is_not_silently_added_as_declared(self):
        self.report['generated_artifacts']['directories'].remove('review');self.save_report();self.blocked()

    def test_duplicate_directory_declaration_is_rejected(self):
        self.report['generated_artifacts']['directories'].append('review');self.save_report();self.blocked()

    def test_symlinked_payload_or_root_is_rejected(self):
        linked=self.base/'linked-root';linked.symlink_to(self.root,target_is_directory=True);self.blocked(root=linked)
        original=self.base/'original-payload';self.data_path.rename(original);self.data_path.symlink_to(original);self.blocked()

    def test_hardlinked_payload_is_rejected(self):
        os.link(self.data_path,self.base/'external-payload-alias');self.blocked()

    def test_hardlinked_report_is_rejected(self):
        os.link(self.report_path,self.base/'external-report-alias');self.blocked()

    def test_pending_marker_including_dangling_symlink_is_rejected(self):
        pending=self.root/'.preparation-report.pending';pending.symlink_to(self.base/'absent')
        self.blocked();pending.unlink();private_text(pending,'pending\n');self.blocked()

    def test_world_readable_report_is_rejected(self):
        self.report_path.chmod(0o644);self.blocked()

    def test_world_readable_artifact_is_rejected(self):
        self.data_path.chmod(0o644);self.blocked()

    def test_nonprivate_root_or_nested_directory_is_rejected(self):
        self.root.chmod(0o755);self.blocked();self.root.chmod(0o700)
        (self.root/'review').chmod(0o755);self.blocked()

    def test_inventory_escape_is_rejected_without_touching_external_file(self):
        outside=self.base/'outside';private_text(outside,'external unchanged\n')
        self.report['generated_artifacts']['files']['../outside']={'sha256':digest(outside),'bytes':outside.stat().st_size}
        self.save_report();self.blocked();self.assertEqual(outside.read_text(),'external unchanged\n')

    def test_noncanonical_or_backslash_inventory_paths_are_rejected(self):
        item=self.report['generated_artifacts']['files'].pop('review/owner_review.json')
        self.report['generated_artifacts']['files']['review//owner_review.json']=item
        self.save_report();self.blocked()
        del self.report['generated_artifacts']['files']['review//owner_review.json']
        self.report['generated_artifacts']['files']['review\\owner_review.json']=item
        self.save_report();self.blocked()

    def test_prepared_root_inside_checkout_is_rejected(self):
        with patch.object(pipeline.private_io,'REPO',self.base):self.blocked()

    def test_duplicate_report_json_key_is_rejected_with_matching_external_digest(self):
        raw=self.report_path.read_text();private_text(self.report_path,'{"scope":"all",'+raw[1:])
        self.anchor=digest(self.report_path);self.blocked()

    def test_duplicate_batch_manifest_json_key_is_rejected(self):
        raw=self.manifest_path.read_text();private_text(self.manifest_path,'{"format":"duplicate",'+raw[1:])
        self.report['batch_manifest_sha256']=digest(self.manifest_path)
        self.report['generated_artifacts']['files']['batches/manifest.json']={
            'sha256':digest(self.manifest_path),'bytes':self.manifest_path.stat().st_size}
        self.save_report();self.blocked()

    def test_postflight_report_cannot_be_accepted_as_prepared_package(self):
        self.report['format']='PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1';self.save_report();self.blocked()

    def test_current_code_or_contract_pins_must_match_the_report(self):
        for group in ('implementation_sha256','contract_sha256'):
            previous=dict(self.report[group]);self.report[group][next(iter(previous))]='0'*64
            self.save_report();self.blocked();self.report[group]=previous

    def test_unreviewed_original_source_hash_is_rejected(self):
        self.report['source_sha256']['legacy_gestio']='0'*64;self.save_report();self.blocked()

    def test_intra_scope_cannot_smuggle_a_web_batch(self):
        self.report['scope']='intra';self.report['source_sha256']={k:v for k,v in self.report['source_sha256'].items()
            if k in ('intranet_original','intra_dev')};self.save_report();self.blocked()

    def test_excluded_invoice_target_is_not_a_nonfiscal_package(self):
        self.manifest['batches'][0].update(schema='gestio_dev',table='factures');self.reseal();self.blocked()

    def test_batch_count_or_boolean_count_is_rejected(self):
        self.report['nonfiscal_batches']['rows']=2;self.save_report();self.blocked()
        self.report['nonfiscal_batches']['rows']=True;self.save_report();self.blocked()

    def test_batch_record_layout_and_boolean_batch_id_are_rejected(self):
        self.manifest['batches'][0]['id']=True;self.reseal();self.blocked()
        self.manifest['batches'][0]['id']=1
        private_text(self.data_path,json.dumps({'columns':['ID'],'pk':['OTHER'],'values':['1']})+'\n')
        self.manifest['batches'][0]['sha256']=digest(self.data_path);self.reseal();self.blocked()

    def test_midrun_file_change_is_detected(self):
        original=pipeline.GeneratedOutputBinding.verify;calls=[]
        def changed(binding,**kwargs):
            original(binding,**kwargs)
            if not calls:
                calls.append(True);private_text(self.root/'review/owner_review.json','changed after first check\n')
        with patch.object(pipeline.GeneratedOutputBinding,'verify',changed):self.blocked()

    def test_midrun_report_change_is_detected_even_when_other_artifacts_stay_identical(self):
        original=pipeline.GeneratedOutputBinding.verify;calls=[]
        def changed(binding,**kwargs):
            original(binding,**kwargs)
            if not calls:
                calls.append(True);self.report['unexpected_new_field']='not externally anchored';self.save_report()
        with patch.object(pipeline.GeneratedOutputBinding,'verify',changed):self.blocked()

    def test_midrun_code_change_is_detected(self):
        pins=pipeline.preparation_source_pins();changed=({**pins[0],'changed':'0'*64},pins[1])
        with patch.object(pipeline,'preparation_source_pins',side_effect=[pins,changed]):self.blocked()

    def test_cli_verification_is_read_only_and_emits_only_safe_metadata(self):
        stdout=io.StringIO();stderr=io.StringIO()
        with contextlib.redirect_stdout(stdout),contextlib.redirect_stderr(stderr):
            code=pipeline.main(['--mode','verify-package','--prepared-dir',str(self.root),
                '--expected-report-sha256',self.anchor])
        self.assertEqual(code,0);result=json.loads(stdout.getvalue())
        self.assertEqual(result['verified_files'],3);self.assertEqual(stderr.getvalue(),'')
        self.assertNotIn(str(self.base),stdout.getvalue());self.assertNotIn('PRIVATE_PAYLOAD',stdout.getvalue())
        self.assertEqual(set(self.root.iterdir()),{self.root/'batches',self.root/'review',self.root/'empty',self.report_path})

    def test_cli_failure_is_generic_and_does_not_leak_private_inputs(self):
        stdout=io.StringIO();stderr=io.StringIO();self.data_path.unlink()
        with contextlib.redirect_stdout(stdout),contextlib.redirect_stderr(stderr):
            code=pipeline.main(['--mode','verify-package','--prepared-dir',str(self.root),
                '--expected-report-sha256',self.anchor])
        self.assertEqual(code,2);self.assertEqual(stdout.getvalue(),'')
        self.assertEqual(json.loads(stderr.getvalue()),{'ok':False,'code':'PREPARED_PACKAGE_VERIFICATION_BLOCKED'})
        self.assertNotIn(str(self.base),stderr.getvalue())

    def test_cli_rejects_source_output_or_other_mode_arguments_before_any_write(self):
        for extra in (['--source-dir',str(self.base)],['--out-private',str(self.base/'must-not-exist')],
                      ['--scope','all'],['--batch-size','100'],['--zero-date-policy','review']):
            with self.subTest(extra=extra),contextlib.redirect_stdout(io.StringIO()),contextlib.redirect_stderr(io.StringIO()):
                self.assertEqual(pipeline.main(['--mode','verify-package','--prepared-dir',str(self.root),
                    '--expected-report-sha256',self.anchor,*extra]),2)
            self.assertFalse((self.base/'must-not-exist').exists())


if __name__=='__main__':unittest.main()
