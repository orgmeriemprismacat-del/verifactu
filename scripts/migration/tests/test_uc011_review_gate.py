import importlib.util
import json
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[3]
CODE=ROOT/'scripts/migration/uc011_review_gate.py'
SNAPSHOT=ROOT/'documentacio/05-proves-i-evidencies/UC-011/2026-10-29-snapshot-summary.json'
SPEC=importlib.util.spec_from_file_location('uc011_review_gate',CODE)
gate=importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(gate)

class GateTest(unittest.TestCase):
    def setUp(self):
        self.r=json.loads(SNAPSHOT.read_text(encoding='utf-8'))

    def test_snapshot_valid_but_never_import_ready(self):
        result=gate.inspect(self.r)
        self.assertTrue(result['ok'])
        self.assertFalse(result['ready_for_import'])
        self.assertEqual(result['review_queue_rows'],548)
        self.assertEqual(result['technically_linked_needing_material_review'],63942)
        self.assertIn('SIF_HISTORICAL_CLAIM_SCHEMA_NOT_READY',result['blockers'])

    def test_rejects_fabricated_ready_flag(self):
        self.r['ready_for_import']=True
        with self.assertRaises(gate.ReviewManifestError):gate.inspect(self.r)

    def test_rejects_count_mismatch(self):
        self.r['counts']['gestio_factures']+=1
        with self.assertRaises(gate.ReviewManifestError):gate.inspect(self.r)

    def test_rejects_misreported_review_rows(self):
        self.r['case_rows_review_only']-=1
        with self.assertRaises(gate.ReviewManifestError):gate.inspect(self.r)

    def test_rejects_fabricated_payments(self):
        self.r['decisions']['payments_created']=1
        with self.assertRaises(gate.ReviewManifestError):gate.inspect(self.r)

    def test_rejects_bad_source_hash(self):
        self.r['source_snapshot_sha256']='unknown'
        with self.assertRaises(gate.ReviewManifestError):gate.inspect(self.r)

    def test_missing_claim_table_stays_blocked(self):
        self.r['counts']['gestio_facts_rels']=5
        self.assertIn('SIF_HISTORICAL_CLAIM_SCHEMA_NOT_READY',gate.inspect(self.r)['blockers'])

    def test_if_schema_ready_material_review_remains(self):
        self.r['schema']['sif_historical_claim_table_present']=True
        self.r['counts']['gestio_facts_rels']=5
        self.r['counts']['sif_factura_documents']=1
        result=gate.inspect(self.r)
        self.assertFalse(result['ready_for_import'])
        self.assertIn('MATERIAL_REVIEW_NOT_VERIFIED',result['blockers'])

if __name__=='__main__':unittest.main()
