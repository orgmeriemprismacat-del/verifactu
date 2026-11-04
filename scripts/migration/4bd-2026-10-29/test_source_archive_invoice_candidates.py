"""Opt-in original-invoice archive projection; no importer or fabricated reviewer."""
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch

import prepare_uc011_material_handoff as material
from test_uc011_material_handoff import fixture, invoice, reviewed_pdo_r_owner_fixture


def digest(path):return hashlib.sha256(path.read_bytes()).hexdigest()


def ordinary(ident=7,**changes):
    values=dict(rao="'Synthetic Receiver'",cif="'SYNTHETIC-ID'",adreca="'Synthetic Street'",
        poblacio="'Synthetic Town'",concepte1="'Course source title'",concepte2="'Source detail'",
        data_pagament="'2026-01-01 00:00:00'",observacions="'Original note'")
    values.update(changes)
    return invoice(ident,**values)


@contextmanager
def archive_fixture(rows=None,missing=None):
    records=[ordinary(),ordinary(8,tipus="'R'",num="'R2026/8'",ordre='8',**{'import':'-125.50'})] if rows is None else rows
    with fixture(invoices=records) as (root,source,default_out),reviewed_pdo_r_owner_fixture(root) as owner:
        material.prepare(source,default_out,owner_checkout=owner,owner_ref=material.REVIEWED_PDO_R_OWNER_REF)
        selected=[int(row['id']) for row in records] if missing is None else missing
        case=root/'administrative_invoice_history_review.jsonl'
        case.write_text(''.join(json.dumps({'review_kind':'ORIGINAL_ID_ABSENT_IN_TARGET','raw_pk':{'id':str(x)}})+'\n' for x in selected))
        report=root/'administrative_invoice_history.json'
        report.write_text(json.dumps({'format':'PRISMA_ADMINISTRATIVE_INVOICE_HISTORY_RECONCILIATION_V1',
            'source_sha256':{'legacy_gestio':digest(source)},'original_columns':list(material.INVOICE_COLUMNS),
            'original_pk':['id'],'totals':{'missing_rows':len(selected)},
            'private_review_jsonl':{'file':case.name,'sha256':digest(case),'bytes':case.stat().st_size,'records':len(selected)}}))
        renderer=root/'renderer.php';renderer.write_text('<?php /* synthetic source renderer, never executed */\n')
        with patch.object(material,'SOURCE_ARCHIVE_RENDERER_SHA256',digest(renderer)):
            args=(default_out,digest(default_out/'manifest.json'),report,digest(report),root/'archive')
            kwargs={'owner_checkout':owner,'owner_ref':material.REVIEWED_PDO_R_OWNER_REF,
                    'source_authority_profile':material.SOURCE_ARCHIVE_PROFILE,'renderer_path':renderer}
            yield root,args,kwargs


def read_rows(output,name):
    return [json.loads(x) for x in (output/name).read_text().splitlines()]


class SourceArchiveCandidates(unittest.TestCase):
    def test_default_handoff_still_has_no_projected_lines_or_review_flags(self):
        with archive_fixture() as (_,args,kwargs):
            default=[json.loads(x) for p in (args[0]/'items').glob('*.jsonl') for x in p.read_text().splitlines()]
            self.assertEqual(len(default),2)
            for item in default:
                self.assertEqual(item['evidence'],{})
                self.assertNotIn('candidate_input',item)
                self.assertFalse(item['fiscal_payload_generated'])
                self.assertFalse(item['ready_for_import'])

    def test_original_authority_maps_one_amount_and_preserves_both_descriptions(self):
        with archive_fixture() as (_,args,kwargs):
            result=material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertEqual((result['selected_missing_rows'],result['ordinary_candidate_rows'],result['rectification_review_rows']),(2,1,1))
            item=read_rows(args[4],'source-archive-candidates.jsonl')[0]
            row=item['source']['invoice'];candidate=item['candidate_input'];line=candidate['lines'][0]
            self.assertEqual(len(candidate['lines']),1)
            self.assertEqual((line['concept'],line['detail']),(row['concepte1'],row['concepte2']))
            self.assertEqual(line['quantity'],'1.00')
            for key in ('unit_price','import_base','taxable_base','total'):self.assertEqual(line[key],row['import'])
            self.assertEqual(candidate['operation_description'],row['observacions'])
            self.assertEqual(candidate['legacy_id'],row['id'])
            self.assertEqual(candidate['relations'][0]['source_id'],row['id'])
            self.assertEqual(candidate['relations'][0]['factura_relacionada'],row['factura_relacionada'])
            self.assertEqual(candidate['payment_status'],'UNKNOWN')
            self.assertEqual(candidate['payment_date'],row['data_pagament'])
            self.assertEqual(candidate['actor_type'],'PROCESS')
            for key in ('reviewer_id','evidence','created_by','type','document'):self.assertNotIn(key,candidate)
            for key in ('country','province','email'):self.assertNotIn(key,candidate['billing'])
            self.assertNotIn('exemption_reason',line)
            self.assertFalse(item['new_fiscal_eligibility_asserted'])
            self.assertFalse(item['reviewer_or_human_approval_invented'])
            self.assertFalse(result['application_allowed'])
            payload_file=args[4]/item['candidate_input_file']
            self.assertEqual(json.loads(payload_file.read_text()),candidate)
            flat=[x for x in result['files'] if x['kind']=='SOURCE_DERIVED_CANONICAL_BUILDER_INPUT_FILE']
            self.assertEqual(len(flat),1)
            self.assertEqual((flat[0]['file'],flat[0]['records'],flat[0]['sha256']),
                (item['candidate_input_file'],1,digest(payload_file)))

    def test_long_second_concept_is_detail_not_truncated_or_split_into_prices(self):
        long='Àrea 日本 ' * 50
        with archive_fixture([ordinary(concepte2="'"+long+"'")]) as (_,args,kwargs):
            material.prepare_source_archive_candidates(*args,**kwargs)
            candidate=read_rows(args[4],'source-archive-candidates.jsonl')[0]['candidate_input']
            self.assertEqual(candidate['lines'][0]['detail'],long)
            self.assertEqual(len(candidate['lines']),1)

    def test_R_remains_raw_without_fiscal_type_parent_mode_or_reason_invented(self):
        with archive_fixture() as (_,args,kwargs):
            material.prepare_source_archive_candidates(*args,**kwargs)
            item=read_rows(args[4],'source-archive-review.jsonl')[0]
            self.assertEqual(item['source']['invoice']['tipus'],'R')
            self.assertEqual(item['review_codes'],['RECTIFICATION_TYPE_MODE_REASON_REQUIRED'])
            for key in ('candidate_input','rectification','type','mode','reason'):self.assertNotIn(key,item)

    def test_only_bound_missing_IDs_selected_and_preexisting_difference_not_copied(self):
        with archive_fixture([ordinary(),ordinary(8,num="'A2026/8'",ordre='8')],missing=[8]) as (_,args,kwargs):
            material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertEqual([x['source']['legacy_id'] for x in read_rows(args[4],'source-archive-candidates.jsonl')],[8])

    def test_hashes_profile_and_reviewed_owner_are_required_before_output(self):
        with archive_fixture() as (_,args,kwargs):
            variants=[(args,{**kwargs,'source_authority_profile':None}),
                (args,{**kwargs,'owner_ref':None}),
                ((args[0],None,*args[2:]),kwargs),
                ((args[0],'0'*64,*args[2:]),kwargs),
                ((*args[:3],'0'*64,args[4]),kwargs)]
            for positional,named in variants:
                with self.subTest(profile=named.get('source_authority_profile')):
                    with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*positional,**named)
                    self.assertFalse(args[4].exists())

    def test_changed_renderer_is_not_trusted_by_path_or_name(self):
        with archive_fixture() as (_,args,kwargs):
            kwargs['renderer_path'].write_text('<?php altered */')
            with self.assertRaisesRegex(material.Stop,'ARCHIVE_RENDERER_SOURCE_SHA_DIFFERS'):
                material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertFalse(args[4].exists())

    def test_tampered_material_or_missing_casefile_cannot_publish(self):
        with archive_fixture() as (_,args,kwargs):
            path=next((args[0]/'items').glob('*.jsonl'));path.write_text(path.read_text()+'\n')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertFalse(args[4].exists())
        with archive_fixture() as (root,args,kwargs):
            path=root/'administrative_invoice_history_review.jsonl';path.write_text(path.read_text()+'\n')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertFalse(args[4].exists())

    def test_duplicate_selected_ID_elsewhere_in_full_material_is_rejected(self):
        with archive_fixture([ordinary(),ordinary()],missing=[7]) as (_,args,kwargs):
            with self.assertRaisesRegex(material.Stop,'ARCHIVE_SELECTED_SOURCE_ID_DUPLICATED'):
                material.prepare_source_archive_candidates(*args,**kwargs)

    def test_unknown_source_fields_remain_concrete_review_without_fabrication(self):
        for changes in [{'entitat':"'SL'"},{'E_FACT':'1'},{'data_pagament':'NULL'},
                {'import':'1.001'},{'cif':'NULL'},{'concepte1':"'"+'x'*181+"'"}]:
            with self.subTest(changes=tuple(changes)),archive_fixture([ordinary(**changes)]) as (_,args,kwargs):
                result=material.prepare_source_archive_candidates(*args,**kwargs)
                self.assertEqual(result['ordinary_candidate_rows'],0)
                self.assertEqual(result['ordinary_review_rows'],1)
                self.assertNotIn('candidate_input',read_rows(args[4],'source-archive-review.jsonl')[0])

    def test_idempotent_replay_exact_outputs_and_no_overwrite_of_divergent_output(self):
        with archive_fixture() as (_,args,kwargs):
            first=material.prepare_source_archive_candidates(*args,**kwargs)
            before={str(p.relative_to(args[4])):p.read_bytes() for p in args[4].rglob('*') if p.is_file()}
            self.assertEqual(first,material.prepare_source_archive_candidates(*args,**kwargs))
            self.assertEqual(before,{str(p.relative_to(args[4])):p.read_bytes() for p in args[4].rglob('*') if p.is_file()})
            path=args[4]/'source-archive-candidates.jsonl';path.write_text('changed\n')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertEqual(path.read_text(),'changed\n')

    def test_symlinked_source_or_output_is_rejected(self):
        with archive_fixture() as (root,args,kwargs):
            linked=root/'material-link';linked.symlink_to(args[0],target_is_directory=True)
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(linked,*args[1:],**kwargs)
            real=root/'real-output';real.mkdir(mode=0o700);args[4].symlink_to(real,target_is_directory=True)
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kwargs)
            self.assertFalse(list(real.iterdir()))

    def test_default_CLI_requires_opt_in_before_archive_options(self):
        done=subprocess.run([sys.executable,str(Path(material.__file__)),'--out-private','/nonexistent',
            '--source-dump','/nonexistent','--source-authority-profile',material.SOURCE_ARCHIVE_PROFILE],
            capture_output=True,text=True)
        self.assertEqual(done.returncode,2)
        self.assertEqual(json.loads(done.stderr)['code'],'ARCHIVE_OPTIONS_REQUIRE_EXPLICIT_SOURCE_ARCHIVE_MODE')


if __name__=='__main__':unittest.main()
