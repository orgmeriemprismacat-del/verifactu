"""Closed named source qualification; only public source copies, no dumps or DB."""
from pathlib import Path
import copy
import hashlib
import json
import shutil
import tempfile
import unittest

import build_table_migration_plan as plan
from test_table_migration_plan import fixtures


class CurrentSourceProfile(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.folder=tempfile.TemporaryDirectory()
        cls.root=Path(cls.folder.name)
        cls.selected_file=plan.CURRENT_C46_PROFILE_FILE if plan.CURRENT_C46_PROFILE_FILE.is_file() else plan.CURRENT_C45_PROFILE_FILE
        cls.original=json.loads(cls.selected_file.read_text())
        cls.profile_name=cls.original['profile'];cls.tag=cls.profile_name.rsplit('-',1)[1].upper()
        cls.profile_path=cls.root/'scripts/migration/4bd-2026-10-29'/cls.selected_file.name
        cls.authority=cls.original['authority']['path']
        cls.rebindings=plan.C46_REBINDINGS if cls.tag=='C46' else plan.C45_REBINDINGS
        names=set(cls.original['baseline_code_inputs'])|{cls.authority}|set(cls.original['reference_php_rebindings'])|set(cls.original.get('additional_authorities',{}))
        here=Path('scripts/migration/4bd-2026-10-29')
        names.update(str((here/name)) for group in ('runtime_pins','contract_pins') for name in cls.original[group])
        for name in names:
            source=(plan.REPO/name).resolve();relative=source.relative_to(plan.REPO)
            target=cls.root/relative;target.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(source,target)
        (cls.root/'decision.md').write_text('reviewed synthetic decision\n')
        cls.profile_path.write_text(json.dumps(cls.original))

    @classmethod
    def tearDownClass(cls):cls.folder.cleanup()

    def setUp(self):
        self.profile=copy.deepcopy(self.original)
        self.write_profile()

    def tearDown(self):self.profile_path.write_text(json.dumps(self.original))

    def write_profile(self):
        self.profile_path.write_text(json.dumps(self.profile))
        self.digest=plan.sha(self.profile_path)

    def qualify(self):return plan.current_source_profile(self.profile_name,self.digest,repo=self.root)

    def mutate(self,name,content=b'unreviewed future source\n'):
        target=(self.root/'scripts/migration/4bd-2026-10-29'/name).resolve()
        saved=target.read_bytes();target.write_bytes(content)
        self.addCleanup(target.write_bytes,saved)

    def test_exact_public_profile_qualifies_350_90_58(self):
        result=self.qualify()
        self.assertEqual((result['code_input_count'],result['runtime_pin_count'],result['contract_pin_count']),(350,90,58))
        self.assertEqual(set(result['code_rebindings']),set(self.rebindings))
        self.assertFalse(result['new_business_authority'])

    def test_old_default_remains_unmodified(self):
        self.assertIsNone(plan.current_source_profile())
        components=[('synthetic',{'consumer_code_sha256':{'unchanged':'original'}})]
        self.assertIs(plan.rebound_components(components,None),components)

    def test_c45_requires_explicit_external_hash(self):
        with self.assertRaisesRegex(plan.Stop,'EXPLICIT_'+self.tag+'_SOURCE_PROFILE_SHA256_REQUIRED'):
            plan.current_source_profile(self.profile_name,repo=self.root)

    def test_external_hash_must_match_bytes(self):
        with self.assertRaisesRegex(plan.Stop,self.tag+'_SOURCE_PROFILE_HASH_CHANGED'):
            plan.current_source_profile(self.profile_name,'0'*64,repo=self.root)

    def test_unknown_future_profile_is_rejected(self):
        with self.assertRaises(plan.Stop):plan.current_source_profile('current92','a'*64,repo=self.root)

    def test_historical_c45_profile_bytes_are_preserved(self):
        self.assertEqual(plan.sha(plan.CURRENT_C45_PROFILE_FILE),
            'fb679d7074807b38a7ff620066c805c971c22bef5e37f3e28dd654a8da58f60b')

    def test_historical_c45_profile_does_not_adopt_current_c46(self):
        if self.tag!='C46':self.skipTest('C46 continuation only')
        with self.assertRaisesRegex(plan.Stop,'C45_CURRENT_SOURCE_CHANGED'):
            plan.current_source_profile('current91-c45',plan.sha(plan.CURRENT_C45_PROFILE_FILE))

    def test_profile_authority_is_named_not_interchangeable(self):
        if self.tag!='C46':self.skipTest('C46 continuation only')
        self.profile['authority']={'path':plan.C45_AUTHORITY[0],'sha256':plan.C45_AUTHORITY[1]};self.write_profile()
        with self.assertRaisesRegex(plan.Stop,'C46_SOURCE_PROFILE_AUTHORITY_CHANGED'):self.qualify()

    def test_historical_reader_hash_cannot_replace_c46(self):
        if self.tag!='C46':self.skipTest('C46 continuation only')
        self.profile['reference_php_rebindings']=copy.deepcopy(plan.C45_REFERENCE_REBINDINGS);self.write_profile()
        with self.assertRaisesRegex(plan.Stop,'C46_UNREVIEWED_REFERENCE_REBINDING'):self.qualify()

    def test_additional_scope_authority_cannot_be_omitted(self):
        if self.tag!='C46':self.skipTest('C46 continuation only')
        self.profile.pop('additional_authorities',None);self.write_profile()
        with self.assertRaisesRegex(plan.Stop,'C46_SOURCE_PROFILE_ADDITIONAL_AUTHORITIES_CHANGED'):self.qualify()

    def test_additional_scope_authority_cannot_change(self):
        if self.tag!='C46':self.skipTest('C46 continuation only')
        authority=next(iter(self.profile['additional_authorities']))
        self.mutate('../../../'+authority)
        with self.assertRaisesRegex(plan.Stop,'C46_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_frozen_baseline_cannot_be_edited(self):
        key=next(iter(self.profile['baseline_code_inputs']))
        self.profile['baseline_code_inputs'][key]='a'*64;self.write_profile()
        with self.assertRaisesRegex(plan.Stop,self.tag+'_FROZEN_C43_BASELINE_CHANGED'):self.qualify()

    def test_unlisted_rebinding_even_with_new_external_hash_is_rejected(self):
        self.profile['code_rebindings']['new-unreviewed.py']={'before':'a'*64,'after':'b'*64};self.write_profile()
        with self.assertRaisesRegex(plan.Stop,self.tag+'_UNREVIEWED_CODE_REBINDING'):self.qualify()

    def test_reference_rebinding_cannot_be_extended(self):
        self.profile['reference_php_rebindings']['new-unreviewed.php']={'before':'a'*64,'after':'b'*64};self.write_profile()
        with self.assertRaisesRegex(plan.Stop,self.tag+'_UNREVIEWED_REFERENCE_REBINDING'):self.qualify()

    def test_approved_consumer_cannot_advance_again_silently(self):
        self.mutate('../../../web/app/inc/PublicGenericContentPage.php')
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_unlisted_runtime_change_is_rejected(self):
        self.mutate('nonfiscal_batch_runner.py')
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_runtime_delta_cannot_be_extended(self):
        self.profile['runtime_pins']['nonfiscal_batch_runner.py']='a'*64;self.write_profile()
        with self.assertRaisesRegex(plan.Stop,self.tag+'_UNREVIEWED_RUNTIME_DELTA'):self.qualify()

    def test_contract_change_is_rejected(self):
        self.mutate('data_transformations.json')
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_added_canonical_sql_requires_new_review(self):
        target=self.root/'sif/database/migrations/2099_01_01_000001_unreviewed.sql'
        target.write_text('SELECT 1;\n');self.addCleanup(target.unlink)
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CANONICAL_SQL_INVENTORY_CHANGED'):self.qualify()

    def test_governance_authority_cannot_change(self):
        self.mutate('../../../'+self.authority)
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_reference_reader_cannot_advance_again(self):
        self.mutate('../../../sif/src/Service/WebSifInvoiceBridgeReadService.php')
        with self.assertRaisesRegex(plan.Stop,self.tag+'_CURRENT_SOURCE_CHANGED'):self.qualify()

    def test_profile_cannot_label_custom_component_rules(self):
        dummy=self.root/'synthetic.sql';dummy.write_text('-- synthetic, not parsed\n')
        with self.assertRaisesRegex(plan.Stop,'C45_CANONICAL_COMPONENT_DIRECTORY_REQUIRED'):
            plan.build_from_inputs({name:dummy for name in plan.SCHEMAS},components_dir=self.root/'unreviewed',
                repo=self.root,source_profile=self.profile_name,source_profile_sha256=self.digest)

    def test_component_rules_unchanged_and_old_consumer_gate_preserved(self):
        sources,targets,component=fixtures()
        consumer='web/app/inc/PublicGenericContentPage.php'
        component['consumer_code_sha256']={consumer:self.rebindings[consumer][0]}
        old=copy.deepcopy(component)
        before=plan.compile_plan(sources,targets,[('test',component)],repo=self.root)
        self.assertIn('DECLARED_CONSUMER_EVIDENCE_SHA_CHANGED:'+consumer,before['blocker_codes'])
        rebound=plan.rebound_components([('test',component)],self.qualify())
        after=plan.compile_plan(sources,targets,rebound,repo=self.root)
        self.assertEqual(after['blocker_codes'],[])
        self.assertEqual(component,old)
        self.assertEqual(before['table_rules'],after['table_rules'])


if __name__=='__main__':unittest.main()
