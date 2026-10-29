"""Private source material, existing UC011 API shape and immutable review gates."""
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import stat
import tempfile
import unittest
from unittest.mock import patch

import prepare_uc011_material_handoff as material
from test_private_delta_generators import dump


def invoice(ident=7,**changes):
    row={name:'NULL' for name in material.INVOICE_COLUMNS}
    row.update(id=str(ident),factura_relacionada='91',tipus="'A'",any='2026',ordre=str(ident),
      num="'A2026/"+str(ident)+"'",data="'2026-01-02 03:04:05'",
      data_pagament="'2026-01-03 10:11:12'",entitat="'Asso'",forma_pagament="'TPV'",
      curs="'PROVA'",hores='30',E_FACT='0',cp="'00123'",concepte1="'<p>Synthetic Àrea</p>'")
    row['import']='125.50';row.update(changes)
    return row


def link(ident=11,**changes):
    row={name:'NULL' for name in material.LINK_COLUMNS}
    row.update(ID=str(ident),FACTURA_RELACIONADA='91',TIPUS="'A'",ANY='2026',ORDRE='7',
      ENTITAT="'Asso'",FORMA_PAGAMENT="'TPV'",OBS="'Synthetic source note'",ESTAT="'generada'",E_FACT='0')
    row.update(changes);return row


@contextmanager
def fixture(invoices=None,links=None):
    with tempfile.TemporaryDirectory(prefix='prisma-material-test-') as tmp:
        root=Path(tmp);src=root/'source.sql'
        invoices=[invoice()] if invoices is None else invoices
        links=[] if links is None else links
        blocks=[('factures',list(material.INVOICE_COLUMNS),[[row[c] for c in material.INVOICE_COLUMNS] for row in invoices])]
        if links:blocks.append(('facts_rels',list(material.LINK_COLUMNS),[[row[c] for c in material.LINK_COLUMNS] for row in links]))
        dump(src,blocks)
        pin=root/'pins.json';pin.write_text(json.dumps({'sources':{'legacy_gestio':{
            'filename':src.name,'sha256':material.source.sha256(src)}}}))
        with patch.object(material,'SNAPSHOTS',pin):yield root,src,root/'out'


def items(output):
    return [json.loads(line) for path in sorted((output/'items').glob('*.jsonl'))
            for line in path.read_text().splitlines()]


@contextmanager
def reviewed_owner_fixture(root):
    """Mock an explicitly reviewed source set, never execute its fake PHP bytes."""
    checkout=root/'owner';hashes={}
    for index,relative in enumerate(material.REVIEWED_OWNER_FILES):
        path=checkout/relative;path.parent.mkdir(parents=True,exist_ok=True)
        path.write_text('<?php /* synthetic reviewed source '+str(index)+' */\n')
        hashes[relative]=material.source.sha256(path)
    with patch.dict(material.REVIEWED_OWNER_FILES,hashes,clear=True):
        yield checkout


@contextmanager
def reviewed_claims_owner_fixture(root):
    """Separate synthetic profile for the explicitly selected claims owner ref."""
    checkout=root/'claims-owner';hashes={}
    profile=material.REVIEWED_OWNER_PROFILES[material.REVIEWED_CLAIMS_OWNER_REF]
    for index,relative in enumerate(profile):
        path=checkout/relative;path.parent.mkdir(parents=True,exist_ok=True)
        path.write_text('<?php /* synthetic claims-source '+str(index)+' */\n')
        hashes[relative]=material.source.sha256(path)
    with patch.dict(profile,hashes,clear=True):
        yield checkout


@contextmanager
def reviewed_pdo_r_owner_fixture(root):
    """Pin the separately reviewed silent-PDO and R-source bundle profile."""
    checkout=root/'pdo-r-owner';hashes={}
    profile=material.REVIEWED_OWNER_PROFILES[material.REVIEWED_PDO_R_OWNER_REF]
    for index,relative in enumerate(profile):
        path=checkout/relative;path.parent.mkdir(parents=True,exist_ok=True)
        path.write_text('<?php /* synthetic pdo-r-source '+str(index)+' */\n')
        hashes[relative]=material.source.sha256(path)
    with patch.dict(profile,hashes,clear=True):
        yield checkout


class MaterialHandoffTests(unittest.TestCase):
    def test_all_source_columns_are_exact_adapter_arguments_without_fiscal_inference(self):
        with fixture(links=[link()]) as (_,src,out):
            report=material.prepare(src,out)
            item=items(out)[0];record=item['source']['invoice']
            self.assertEqual(set(record),set(material.INVOICE_COLUMNS))
            self.assertEqual(record['id'],7)
            self.assertEqual(record['cp'],'00123')
            self.assertEqual(record['import'],'125.50')
            self.assertEqual(record['data_pagament'],'2026-01-03 10:11:12')
            self.assertEqual(record['E_FACT'],0)
            self.assertEqual(record['concepte1'],'<p>Synthetic Àrea</p>')
            self.assertEqual(item['source']['links'][0]['ID'],11)
            self.assertEqual(item['evidence'],{})
            self.assertFalse(item['ready_for_import'])
            self.assertFalse(item['eligible_for_import'])
            self.assertFalse(item['fiscal_payload_generated'])
            self.assertNotIn('payload',item)
            self.assertNotIn('lines',item['evidence'])
            self.assertEqual(report['invoice_payment_aeat_fiscal_hash_writes'],0)
            self.assertFalse(report['database_connections_made'])
            contract=json.loads((out/'evidence-required.json').read_text())
            self.assertEqual(contract['adapter']['arguments'],['invoice','links','evidence'])
            self.assertIn('independent of E_FACT',contract['requirements']['emesa_abans_cobrament'])

    def test_missing_source_relations_and_evidence_remain_explicit_review(self):
        with fixture() as (_,src,out):
            report=material.prepare(src,out)
            self.assertEqual(report['source_relation_rows'],0)
            item=items(out)[0]
            self.assertEqual(item['source']['links'],[])
            self.assertIn('ORIGINAL_RELATION_ROWS_NOT_FOUND',item['review_codes'])
            self.assertIn('MATERIAL_EVIDENCE_NOT_PROVIDED',item['review_codes'])
            self.assertEqual(set(item['evidence_requirements']),set(material.EVIDENCE_GROUPS))
            self.assertTrue(all(v=='NOT_PROVIDED_REQUIRES_REVIEW' for v in item['evidence_requirements'].values()))

    def test_repeat_verifies_exact_bytes_without_overwriting_and_permissions_are_private(self):
        with fixture(invoices=[invoice(i) for i in (7,8,9)]) as (_,src,out):
            first=material.prepare(src,out,2)
            before={str(p.relative_to(out)):(p.read_bytes(),p.stat().st_mtime_ns) for p in out.rglob('*') if p.is_file()}
            second=material.prepare(src,out,2)
            self.assertEqual(first['manifest_sha256'],second['manifest_sha256'])
            self.assertEqual(second['status'],'EXISTING_PACKAGE_VERIFIED')
            self.assertEqual(first['material_items'],3)
            self.assertEqual(first['item_batches'],2)
            for p in out.rglob('*'):
                if p.is_file():
                    self.assertEqual((p.read_bytes(),p.stat().st_mtime_ns),before[str(p.relative_to(out))])
                    self.assertEqual(stat.S_IMODE(p.stat().st_mode),0o600)
                else:self.assertEqual(stat.S_IMODE(p.stat().st_mode),0o700)
            self.assertEqual(stat.S_IMODE(out.stat().st_mode),0o700)

    def test_tampered_item_is_rejected_even_if_private_manifest_hash_is_updated(self):
        with fixture() as (_,src,out):
            material.prepare(src,out)
            path=next((out/'items').glob('*.jsonl'))
            record=json.loads(path.read_text());record['source']['invoice']['import']='999999.99'
            path.write_text(material.json_text(record))
            manifest=json.loads((out/'manifest.json').read_text())
            for entry in manifest['files']:
                if entry['file']==str(path.relative_to(out)):
                    entry['sha256']=hashlib.sha256(path.read_bytes()).hexdigest();entry['bytes']=path.stat().st_size
            (out/'manifest.json').write_text(material.json_text(manifest))
            with self.assertRaisesRegex(material.Stop,'EXISTING_MATERIAL_ARTIFACT_DIFFERS'):
                material.prepare(src,out)
            self.assertEqual(json.loads(path.read_text())['source']['invoice']['import'],'999999.99')

    def test_duplicate_source_ids_and_relations_are_preserved_for_review(self):
        duplicate=invoice(7,num="'A2026/7'")
        with fixture(invoices=[invoice(),duplicate],links=[link(),link()]) as (_,src,out):
            report=material.prepare(src,out)
            self.assertEqual(report['material_items'],2)
            for item in items(out):
                self.assertEqual(len(item['source']['links']),2)
                self.assertIn('SOURCE_INVOICE_ID_DUPLICATED',item['review_codes'])
                self.assertIn('SOURCE_DOCUMENT_COMPONENTS_DUPLICATED',item['review_codes'])
                self.assertIn('ORIGINAL_RELATION_IDS_DUPLICATED',item['review_codes'])

    def test_unmatched_original_relation_rows_are_not_lost_or_rebound(self):
        with fixture(links=[link(11,ORDRE='999')]) as (_,src,out):
            report=material.prepare(src,out)
            self.assertEqual(report['unmatched_original_relation_rows'],1)
            self.assertEqual(items(out)[0]['source']['links'],[])
            preserved=json.loads((out/'unmatched-original-relations.jsonl').read_text())
            self.assertEqual(preserved['source_link']['ORDRE'],999)
            self.assertFalse(report['ready_for_import'])

    def test_source_pin_mismatch_is_blocked_before_private_output(self):
        with fixture() as (_,src,out):
            src.write_text(src.read_text()+'\n-- modified synthetic source\n')
            with self.assertRaisesRegex(material.Stop,'SOURCE_SNAPSHOT_SHA_MISMATCH'):
                material.prepare(src,out)
            self.assertFalse(out.exists())

    def test_source_changed_during_export_never_publishes_final_manifest(self):
        with fixture() as (_,src,out):
            original=material._emit
            def changed(*args,**kwargs):
                result=original(*args,**kwargs)
                if args[1].startswith('items/'):
                    with src.open('a') as stream:stream.write('\n-- concurrent synthetic mutation\n')
                return result
            with patch.object(material,'_emit',changed):
                with self.assertRaisesRegex(material.Stop,'SOURCE_CHANGED_DURING_MATERIAL_PREPARATION'):
                    material.prepare(src,out)
            self.assertFalse((out/'manifest.json').exists())

    def test_private_output_cannot_be_in_repository_and_partial_package_is_not_overwritten(self):
        with fixture() as (root,src,out):
            with self.assertRaises(material.private_io.PrivatePathError):
                material.prepare(src,material.REPO/'work-private-material')
            out.mkdir();(out/'keep.txt').write_text('synthetic existing artifact')
            with self.assertRaisesRegex(material.Stop,'EXISTING_MATERIAL_BUNDLE_INCOMPLETE'):
                material.prepare(src,out)
            self.assertEqual((out/'keep.txt').read_text(),'synthetic existing artifact')

    def test_local_unpinned_adapter_does_not_claim_projectwide_missing_features(self):
        with fixture() as (_,src,out):
            report=material.prepare(src,out)
            contract=json.loads((out/'evidence-required.json').read_text())
            self.assertEqual(report['owner_contract_status'],'UNKNOWN_OWNER_CONTRACT')
            self.assertTrue(all(v=='UNKNOWN_REQUIRES_OWNER_CONTRACT_REVIEW'
                                for v in report['owner_capabilities'].values()))
            self.assertNotIn('remains blocked',contract['requirements']['fiscal_type'])
            self.assertNotIn('currently omits',contract['source_field_semantics']['data_pagament'])
            self.assertFalse(contract['owner_tests_executed_by_exporter'])
            self.assertFalse(report['ready_for_import'])

    def test_reviewed_owner_sources_bind_conditional_r_and_payment_contract_without_import(self):
        with fixture(invoices=[invoice(tipus="'R'",num="'R2026/7'")]) as (root,src,out):
            with reviewed_owner_fixture(root) as checkout:
                report=material.prepare(src,out,owner_checkout=checkout,
                                        owner_ref=material.REVIEWED_OWNER_REF)
                contract=json.loads((out/'evidence-required.json').read_text())
                self.assertEqual(report['owner_adapter']['owner_ref'],material.REVIEWED_OWNER_REF)
                self.assertEqual(report['owner_contract_status'],'REVIEWED_SOURCE_PROFILE_MATCH')
                self.assertEqual(set(contract['reviewed_owner_files']),set(material.REVIEWED_OWNER_FILES))
                rectification=contract['optional_conditional_evidence']['rectification']
                self.assertIn('original_legacy_id',rectification['required_fields'])
                self.assertIn('original_uuid_factura',rectification['required_fields'])
                self.assertEqual(rectification['allowed_modes'],['DIFERENCIES','SUBSTITUCIO'])
                self.assertTrue(rectification['archive_d_parent']['immutable_sif_audit_verification_required'])
                self.assertIn('IMPLEMENTED',report['owner_capabilities']['legacy_data_pagament_forwarding'])
                self.assertEqual(items(out)[0]['evidence'],{})
                self.assertFalse(items(out)[0]['eligible_for_import'])
                self.assertFalse(contract['main_or_hosting_integration_verified'])
                self.assertEqual(report['invoice_payment_aeat_fiscal_hash_writes'],0)

    def test_known_owner_ref_with_changed_dependency_blocks_before_private_output(self):
        with fixture() as (root,src,out):
            with reviewed_owner_fixture(root) as checkout:
                path=checkout/'sif/src/Service/HistoricalInvoiceMigrationService.php'
                path.write_text(path.read_text()+'/* unreviewed change */\n')
                with self.assertRaisesRegex(material.Stop,'REVIEWED_OWNER_SOURCE_SHA_MISMATCH:'):
                    material.prepare(src,out,owner_checkout=checkout,
                                     owner_ref=material.REVIEWED_OWNER_REF)
                self.assertFalse(out.exists())

    def test_claims_owner_profile_is_explicit_and_keeps_every_import_gate_closed(self):
        with fixture() as (root,src,out):
            with reviewed_claims_owner_fixture(root) as checkout:
                report=material.prepare(src,out,owner_checkout=checkout,
                    owner_ref=material.REVIEWED_CLAIMS_OWNER_REF)
                contract=json.loads((out/'evidence-required.json').read_text())
                self.assertEqual(report['owner_contract_status'],'REVIEWED_SOURCE_PROFILE_MATCH')
                self.assertEqual(report['owner_adapter']['owner_ref'],material.REVIEWED_CLAIMS_OWNER_REF)
                self.assertEqual(len(contract['reviewed_owner_files']),20)
                self.assertEqual(set(report['owner_capabilities']),set(material.CAPABILITY_NAMES))
                self.assertIn('sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                              contract['reviewed_owner_files'])
                self.assertIn('sif/scripts/process-historical-invoice-migration.php',
                              contract['reviewed_owner_files'])
                self.assertFalse(contract['owner_tests_executed_by_exporter'])
                self.assertFalse(contract['main_or_hosting_integration_verified'])
                self.assertFalse(report['ready_for_import'])
                self.assertFalse(items(out)[0]['eligible_for_import'])
                self.assertEqual(items(out)[0]['evidence'],{})
                self.assertEqual(report['invoice_payment_aeat_fiscal_hash_writes'],0)

    def test_changed_claims_inspector_cli_or_migration_bytes_cannot_reuse_known_profile(self):
        paths=('sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
               'sif/scripts/process-historical-invoice-migration.php',
               'sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql')
        for relative in paths:
            with self.subTest(relative=relative), fixture() as (root,src,out):
                with reviewed_claims_owner_fixture(root) as checkout:
                    path=checkout/relative;path.write_text(path.read_text()+'/* changed */\n')
                    with self.assertRaisesRegex(material.Stop,'REVIEWED_OWNER_SOURCE_SHA_MISMATCH:'):
                        material.prepare(src,out,owner_checkout=checkout,
                            owner_ref=material.REVIEWED_CLAIMS_OWNER_REF)
                    self.assertFalse(out.exists())

    def test_claims_profile_missing_trial_entrypoint_blocks_before_private_output(self):
        with fixture() as (root,src,out):
            with reviewed_claims_owner_fixture(root) as checkout:
                (checkout/'sif/scripts/uc011-historical-dev-trial.php').unlink()
                with self.assertRaisesRegex(material.Stop,'OWNER_REFERENCE_FILE_MISSING_OR_UNSAFE:'):
                    material.prepare(src,out,owner_checkout=checkout,
                        owner_ref=material.REVIEWED_CLAIMS_OWNER_REF)
                self.assertFalse(out.exists())

    def test_pdo_and_r_builder_profile_is_explicit_and_never_creates_approval(self):
        with fixture(invoices=[invoice(tipus="'R'",num="'R2026/7'")]) as (root,src,out):
            with reviewed_pdo_r_owner_fixture(root) as checkout:
                report=material.prepare(src,out,owner_checkout=checkout,
                    owner_ref=material.REVIEWED_PDO_R_OWNER_REF)
                contract=json.loads((out/'evidence-required.json').read_text())
                self.assertEqual(report['owner_contract_status'],'REVIEWED_SOURCE_PROFILE_MATCH')
                self.assertEqual(len(contract['reviewed_owner_files']),32)
                self.assertIn('scripts/migration/build_uc011_r_review_bundle.py',contract['reviewed_owner_files'])
                self.assertIn('sif/tests/run-uc011-pdo-false-returns-no-db.php',contract['reviewed_owner_files'])
                self.assertEqual(set(report['owner_capabilities']),set(material.CAPABILITY_NAMES))
                self.assertEqual(items(out)[0]['evidence'],{})
                self.assertFalse(items(out)[0]['ready_for_import'])
                self.assertFalse(items(out)[0]['eligible_for_import'])
                self.assertFalse(contract['owner_tests_executed_by_exporter'])
                self.assertFalse(contract['main_or_hosting_integration_verified'])
                self.assertEqual(report['invoice_payment_aeat_fiscal_hash_writes'],0)

    def test_silent_pdo_and_r_builder_source_drift_cannot_reuse_profile(self):
        paths=('sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php',
               'sif/src/Repository/HistoricalInvoiceMigrationRepository.php',
               'scripts/migration/build_uc011_r_review_bundle.py',
               'sif/src/Service/HistoricalRectificationCandidateIndex.php')
        for relative in paths:
            with self.subTest(relative=relative), fixture() as (root,src,out):
                with reviewed_pdo_r_owner_fixture(root) as checkout:
                    path=checkout/relative;path.write_text(path.read_text()+'/* changed */\n')
                    with self.assertRaisesRegex(material.Stop,'REVIEWED_OWNER_SOURCE_SHA_MISMATCH:'):
                        material.prepare(src,out,owner_checkout=checkout,
                            owner_ref=material.REVIEWED_PDO_R_OWNER_REF)
                    self.assertFalse(out.exists())

    def test_pdo_r_profile_missing_owner_diagnostic_blocks_before_output(self):
        with fixture() as (root,src,out):
            with reviewed_pdo_r_owner_fixture(root) as checkout:
                (checkout/'sif/database/diagnostics/2026_10_29_uc011_r_candidate_originals_readonly.sql').unlink()
                with self.assertRaisesRegex(material.Stop,'OWNER_REFERENCE_FILE_MISSING_OR_UNSAFE:'):
                    material.prepare(src,out,owner_checkout=checkout,
                        owner_ref=material.REVIEWED_PDO_R_OWNER_REF)
                self.assertFalse(out.exists())

    def test_unknown_ref_with_matching_class_names_stays_unknown(self):
        with fixture() as (root,src,out):
            checkout=root/'unknown-owner';adapter=checkout/material.OWNER_ADAPTER_PATH
            adapter.parent.mkdir(parents=True)
            adapter.write_text('<?php /* HistoricalRectificationEvidence payment_date SOURCE_ID UUID */\n')
            report=material.prepare(src,out,owner_checkout=checkout,owner_ref='f'*40)
            self.assertEqual(report['owner_contract_status'],'UNKNOWN_OWNER_CONTRACT')
            self.assertTrue(all('UNKNOWN' in value for value in report['owner_capabilities'].values()))
            self.assertFalse(report['ready_for_import'])

    def test_ref_without_explicit_checkout_is_not_attributed_to_local_code(self):
        with fixture() as (_,src,out):
            with self.assertRaisesRegex(material.Stop,'OWNER_REFERENCE_REQUIRES_EXPLICIT_CHECKOUT'):
                material.prepare(src,out,owner_ref=material.REVIEWED_OWNER_REF)
            self.assertFalse(out.exists())

    def test_owner_ref_change_never_relabels_existing_private_bundle(self):
        with fixture() as (root,src,out):
            material.prepare(src,out)
            old_manifest=(out/'manifest.json').read_bytes()
            with reviewed_owner_fixture(root) as checkout:
                with self.assertRaisesRegex(material.Stop,'EXISTING_MATERIAL_ARTIFACT_DIFFERS'):
                    material.prepare(src,out,owner_checkout=checkout,
                                     owner_ref=material.REVIEWED_OWNER_REF)
            self.assertEqual((out/'manifest.json').read_bytes(),old_manifest)


if __name__=='__main__':unittest.main()
