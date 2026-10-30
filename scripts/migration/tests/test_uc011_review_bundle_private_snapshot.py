#!/usr/bin/env python3
"""UC-011: real private review-bundle builders; synthetic CSV, no database."""
from __future__ import annotations

import hashlib
import json
import os
import subprocess
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
import build_uc011_target_review_bundle as target
import build_uc011_r_review_bundle as rectification

LEGACY = 'id,num,tipus,any,ordre,NIF\n9123,A2024/123,A,2024,123,SENSITIVE_NIF\n'
SIF = ('UUID_FACTURA,IDEMPOTENCY_KEY,NUM_VISIBLE,TIPUS_SERIE,ANY_FACT,NUM_SEQ,'
       'ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL\n'
       'invoice-1,key-1,A2024/123,A,2024,123,HISTORICAL,NO_VERIFACTU,MIGRACIO\n')
CLAIMS = ('SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY\n'
          'HISTORIC_WEB_FACTURES,9123,invoice-1,key-1\n')
RELATIONS = ('SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA\n'
             'HISTORIC_WEB_FACTURES,9123,HISTORIC_LINK,invoice-1\n')
R_LEGACY = ('id,tipus,entitat,factura_relacionada,num,NIF\n'
            '9124,R,PrisMa,9123,R2024/4,SENSITIVE_NIF\n')
R_SIF = ('SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA,NUM_VISIBLE,'
         'TIPUS_SERIE,ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL\n'
         'HISTORIC_WEB_FACTURES,9123,HISTORIC_LINK,invoice-1,'
         'A2024/123,A,HISTORICAL,NO_VERIFACTU,MIGRACIO\n')
R_LINK = ('UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MODE_RECTIFICACIO,MOTIU\n'
          'invoice-R,invoice-1,DIFERENCIES,SYNTHETIC\n'
          'invoice-R,invoice-2,DIFERENCIES,SYNTHETIC\n')

class PrivateReviewSnapshotTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory(prefix='uc011-review-private-')
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.private = self.root / 'private'
        self.private.mkdir(mode=0o700)
        self.sources = {}
        for name, contents in {
            'legacy':LEGACY,'sif':SIF,'claims':CLAIMS,'relations':RELATIONS,
            'r_legacy':R_LEGACY,'r_sif':R_SIF,'r_link':R_LINK,
        }.items():
            path = self.private / (name + '.csv')
            path.write_text(contents, encoding='utf-8')
            path.chmod(0o600)
            self.sources[name] = path
        self.output = self.private / 'review.json'

    def target(self, *, output=None, **changes):
        inputs={key:self.sources[key] for key in target.COLUMNS}
        inputs.update(changes)
        return target.build(inputs,output or self.output,',')

    def r(self, *, output=None, legacy=None, sif=None, links=False):
        return rectification.build(legacy or self.sources['r_legacy'],
                                   sif or self.sources['r_sif'],output or self.output,
                                   rectification_csv=self.sources['r_link'] if links else None)

    def test_target_reads_complete_source_with_matching_hashes(self):
        info=self.target()
        self.assertFalse(info['ready_for_import'])
        self.assertEqual(info['row_counts'],dict.fromkeys(target.COLUMNS,1))
        self.assertEqual(info['bundle_sha256'],hashlib.sha256(self.output.read_bytes()).hexdigest())
        self.assertEqual(self.output.stat().st_mode & 0o777, 0o600)
        for key in target.COLUMNS:
            self.assertEqual(info['source_sha256'][key],hashlib.sha256(self.sources[key].read_bytes()).hexdigest())
        self.assertNotIn('SENSITIVE_NIF',self.output.read_text())

    def test_r_preserves_original_digest_symbol(self):
        self.assertEqual(rectification.digest(self.sources['r_legacy']),
                         hashlib.sha256(self.sources['r_legacy'].read_bytes()).hexdigest())

    def test_r_preserves_original_read_csv_symbol(self):
        rows=rectification.read_csv(self.sources['r_legacy'],rectification.LEGACY_FIELDS,',')
        self.assertEqual(rows[0]['id'],'9124')

    def test_r_preserves_existing_repo_root_symbol_for_consumers(self):
        self.assertEqual(rectification.REPO_ROOT,target.REPO_ROOT)

    def test_r_preserves_two_existing_lineages_without_fiscal_inference(self):
        info=self.r(links=True)
        self.assertEqual(info['row_counts'],{'invoices':1,'sif_origins':1,'sif_rectifications':2})
        self.assertFalse(info['ready_for_import'])
        self.assertFalse(info['fiscal_mode_inferred'])
        self.assertFalse(info['payment_written'])
        self.assertEqual(info['source_sha256']['sif_rectifications'],hashlib.sha256(self.sources['r_link'].read_bytes()).hexdigest())
        self.assertEqual(len(json.loads(self.output.read_text())['sif_rectifications']),2)
        self.assertNotIn('SENSITIVE_NIF',self.output.read_text())

    def test_output_never_overwrites_existing_file(self):
        self.target()
        old=self.output.read_bytes()
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.target()
        self.assertEqual(self.output.read_bytes(),old)

    def test_r_output_never_overwrites_existing_file(self):
        self.r()
        old=self.output.read_bytes()
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.r()
        self.assertEqual(self.output.read_bytes(),old)

    def test_target_direct_source_symlink_rejected(self):
        alias=self.private/'legacy-alias.csv'
        alias.symlink_to(self.sources['legacy'])
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_IN_REPOSITORY'):
            self.target(legacy=alias)
        self.assertFalse(self.output.exists())

    def test_target_parent_source_symlink_rejected(self):
        alias=self.root/'source-alias'
        alias.symlink_to(self.private,target_is_directory=True)
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_IN_REPOSITORY'):
            self.target(legacy=alias/'legacy.csv')
        self.assertFalse(self.output.exists())

    def test_r_direct_source_symlink_rejected(self):
        alias=self.private/'r-alias.csv'
        alias.symlink_to(self.sources['r_legacy'])
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_NOT_ALLOWED'):
            self.r(legacy=alias)
        self.assertFalse(self.output.exists())

    def test_r_parent_source_symlink_rejected(self):
        alias=self.root/'r-source-alias'
        alias.symlink_to(self.private,target_is_directory=True)
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_NOT_ALLOWED'):
            self.r(legacy=alias/'r_legacy.csv')
        self.assertFalse(self.output.exists())

    def test_r_optional_lineage_parent_symlink_rejected(self):
        alias=self.root/'r-lines-alias'
        alias.symlink_to(self.private,target_is_directory=True)
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_NOT_ALLOWED'):
            rectification.build(self.sources['r_legacy'],self.sources['r_sif'],self.output,
                                rectification_csv=alias/'r_link.csv')
        self.assertFalse(self.output.exists())

    def test_target_parent_output_symlink_rejected(self):
        alias=self.root/'output-alias'
        alias.symlink_to(self.private,target_is_directory=True)
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.target(output=alias/'bundle.json')
        self.assertFalse((self.private/'bundle.json').exists())

    def test_r_parent_output_symlink_rejected(self):
        alias=self.root/'r-output-alias'
        alias.symlink_to(self.private,target_is_directory=True)
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.r(output=alias/'bundle.json')
        self.assertFalse((self.private/'bundle.json').exists())

    def test_target_refuses_publicly_traversable_output_directory(self):
        self.private.chmod(0o755)
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.target()
        self.assertFalse(self.output.exists())

    def test_r_refuses_publicly_traversable_output_directory(self):
        self.private.chmod(0o755)
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.r()
        self.assertFalse(self.output.exists())

    def test_target_refuses_output_parent_traversal(self):
        with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
            self.target(output=self.private/'sub'/'..'/'review.json')
        self.assertFalse(self.output.exists())

    def test_r_refuses_input_parent_traversal(self):
        with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_NOT_ALLOWED'):
            self.r(legacy=self.private/'sub'/'..'/'r_legacy.csv')
        self.assertFalse(self.output.exists())

    def test_target_rejects_bad_csv_header_without_creating_output(self):
        self.sources['sif'].write_text('WRONG\nabc\n')
        with self.assertRaisesRegex(ValueError,'INVALID_CSV_HEADER'):
            self.target()
        self.assertFalse(self.output.exists())

    def test_r_empty_sif_requires_explicit_review(self):
        self.sources['r_sif'].write_text(R_SIF.split('\n',1)[0]+'\n')
        with self.assertRaisesRegex(ValueError,'EMPTY_SIF_ORIGIN_EXPORT_REQUIRES_REVIEW'):
            self.r()
        info=rectification.build(self.sources['r_legacy'],self.sources['r_sif'],self.output,
                                 allow_empty_sif=True)
        self.assertFalse(info['ready_for_import'])
        self.assertEqual(info['row_counts']['sif_origins'],0)

    def test_source_mutation_during_target_read_rejected_before_output(self):
        orig = target._HashingReader.readinto
        modified = False
        def mutate(stream,buffer):
            nonlocal modified
            n=orig(stream,buffer)
            if not modified:
                modified=True
                with self.sources['legacy'].open('ab') as output:
                    output.write(b'\n')
            return n
        with patch.object(target._HashingReader,'readinto',mutate):
            with self.assertRaisesRegex(ValueError,'CSV_SOURCE_CHANGED_DURING_READ'):
                self.target()
        self.assertFalse(self.output.exists())

    def test_source_mutation_during_r_read_rejected_before_output(self):
        orig = target._HashingReader.readinto
        modified = False
        def mutate(stream,buffer):
            nonlocal modified
            n=orig(stream,buffer)
            if not modified:
                modified=True
                with self.sources['r_legacy'].open('ab') as output:
                    output.write(b'\n')
            return n
        with patch.object(target._HashingReader,'readinto',mutate):
            with self.assertRaisesRegex(ValueError,'CSV_SOURCE_CHANGED_DURING_READ'):
                self.r()
        self.assertFalse(self.output.exists())

    def test_bom_and_quoted_csv_preserve_hash_of_original_bytes(self):
        path=self.sources['legacy']
        original='\ufeffid,num,tipus,any,ordre,NIF\n9123,"A2024/123",A,2024,123,SENSITIVE_NIF\n'
        path.write_text(original,encoding='utf-8')
        info=self.target()
        self.assertEqual(info['source_sha256']['legacy'],hashlib.sha256(path.read_bytes()).hexdigest())

    def test_target_never_fabricates_document_status(self):
        info=self.target()
        obj=json.loads(self.output.read_text())
        self.assertNotIn('ready_for_import',obj)
        self.assertFalse(info['ready_for_import'])

    def test_r_refuses_missing_required_lineage_column(self):
        self.sources['r_link'].write_text('UUID_FACTURA_RECTIFICATIVA,MOTIU\nuuid-R,test\n')
        with self.assertRaisesRegex(ValueError,'INVALID_CSV_HEADER'):
            self.r(links=True)
        self.assertFalse(self.output.exists())

    def test_target_cli_rejects_missing_private_output_ack(self):
        command=[sys.executable,str(ROOT/'build_uc011_target_review_bundle.py')]
        for name in target.COLUMNS:
            command += [f'--{name}-csv', str(self.sources[name])]
        command += ['--out-private',str(self.output)]
        result=subprocess.run(command,capture_output=True,text=True,timeout=10)
        self.assertNotEqual(result.returncode,0)
        self.assertFalse(self.output.exists())

    def test_target_cli_outputs_only_nonpersonal_summary(self):
        command=[sys.executable,str(ROOT/'build_uc011_target_review_bundle.py')]
        for name in target.COLUMNS:
            command += [f'--{name}-csv',str(self.sources[name])]
        command += ['--out-private',str(self.output),'--confirm-private-output']
        result=subprocess.run(command,capture_output=True,text=True,timeout=10)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertNotIn('SENSITIVE_NIF',result.stdout)
        self.assertFalse(json.loads(result.stdout)['ready_for_import'])

    def test_r_cli_outputs_only_nonpersonal_summary(self):
        command=[sys.executable,str(ROOT/'build_uc011_r_review_bundle.py'),
                 '--legacy-csv',str(self.sources['r_legacy']),
                 '--sif-origins-csv',str(self.sources['r_sif']),
                 '--sif-rectifications-csv',str(self.sources['r_link']),
                 '--out-private',str(self.output),'--confirm-private-output']
        result=subprocess.run(command,capture_output=True,text=True,timeout=10)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertNotIn('SENSITIVE_NIF',result.stdout)
        obj=json.loads(result.stdout)
        self.assertEqual(obj['row_counts']['sif_rectifications'],2)
        self.assertFalse(obj['ready_for_import'])

    def test_r_cli_rejects_unverified_empty_sif(self):
        self.sources['r_sif'].write_text(R_SIF.split('\n',1)[0]+'\n')
        command=[sys.executable,str(ROOT/'build_uc011_r_review_bundle.py'),
                 '--legacy-csv',str(self.sources['r_legacy']),
                 '--sif-origins-csv',str(self.sources['r_sif']),
                 '--out-private',str(self.output),'--confirm-private-output']
        result=subprocess.run(command,capture_output=True,text=True,timeout=10)
        self.assertEqual(result.returncode,2)
        self.assertFalse(self.output.exists())
        self.assertEqual(json.loads(result.stderr)['error_code'],
                         'EMPTY_SIF_ORIGIN_EXPORT_REQUIRES_REVIEW')

    def test_target_source_within_checkout_is_rejected(self):
        fake_repo=self.root/'checkout'
        fake_repo.mkdir(mode=0o700)
        internal=fake_repo/'secret.csv'
        internal.write_text(LEGACY)
        with patch.object(target,'REPO_ROOT',fake_repo):
            with self.assertRaisesRegex(ValueError,'PRIVATE_SOURCE_IN_REPOSITORY'):
                self.target(legacy=internal)
        self.assertFalse(self.output.exists())

    def test_target_output_inside_checkout_is_rejected(self):
        fake_repo=self.root/'checkout'
        fake_repo.mkdir(mode=0o700)
        with patch.object(target,'REPO_ROOT',fake_repo):
            with self.assertRaisesRegex(ValueError,'PRIVATE_OUTPUT_NOT_ALLOWED'):
                self.target(output=fake_repo/'out.json')
        self.assertFalse((fake_repo/'out.json').exists())

    def test_target_rejects_duplicate_csv_columns(self):
        self.sources['legacy'].write_text('id,id,num,tipus,any,ordre\n1,2,A2024/1,A,2024,1\n')
        with self.assertRaisesRegex(ValueError,'INVALID_CSV_HEADER'):
            self.target()
        self.assertFalse(self.output.exists())

    def test_r_quoted_csv_semicolon_preserves_fields(self):
        self.sources['r_legacy'].write_text(
            'id;tipus;entitat;factura_relacionada;num\n'
            '9124;R;"Pris;Ma";9123;R2024/4\n')
        self.sources['r_sif'].write_text(R_SIF.replace(',', ';'))
        result=rectification.build(self.sources['r_legacy'],self.sources['r_sif'],
                                   self.output,delimiter=';')
        self.assertFalse(result['ready_for_import'])
        self.assertEqual(json.loads(self.output.read_text())['invoices'][0]['entitat'],'Pris;Ma')

    def test_r_duplicate_rows_stay_visible_to_php_classifier(self):
        with self.sources['r_legacy'].open('a') as f:
            f.write('9124,R,PrisMa,9123,R2024/4,SENSITIVE_NIF\n')
        info=self.r()
        self.assertEqual(info['row_counts']['invoices'],2)
        self.assertFalse(info['fiscal_mode_inferred'])

    def test_r_rejects_empty_legacy_file(self):
        self.sources['r_legacy'].write_text(R_LEGACY.split('\n',1)[0]+'\n')
        with self.assertRaisesRegex(ValueError,'EMPTY_LEGACY_INVOICE_EXPORT'):
            self.r()
        self.assertFalse(self.output.exists())

    def test_read_csv_wrapper_preserves_external_consumer_contract(self):
        records=target.read_csv(self.sources['legacy'],target.COLUMNS['legacy'],',')
        self.assertIsInstance(records,list)
        self.assertEqual(records[0]['id'],'9123')
        self.assertNotIn('NIF',records[0])

    def test_target_byte_limit_rejected_without_output(self):
        with patch.object(target,'MAX_BYTES',5):
            with self.assertRaisesRegex(ValueError,'INVALID_PRIVATE_CSV'):
                self.target()
        self.assertFalse(self.output.exists())

if __name__ == '__main__':
    unittest.main()
