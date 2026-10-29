#!/usr/bin/env python3
"""Unit gates can run without a private snapshot; full package test needs V3."""
from __future__ import annotations
import importlib.util, os, pathlib, tempfile, unittest
ROOT=pathlib.Path(__file__).resolve().parents[3]
MODULE=ROOT/'scripts/migration/build_nonfiscal_v4_20261029.py'
assert MODULE.is_file(), MODULE
spec=importlib.util.spec_from_file_location('prisma_nonfiscal',MODULE)
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
V3=pathlib.Path(os.environ.get('PRISMA_PRIVATE_V3_ZIP','/private/migracions_web_gestio_intra_sif_v3_20261029.zip'))
BASE_APPROVAL=module.APPROVAL
SAMPLE='''-- source immutable
SELECT DATABASE();
START TRANSACTION;
INSERT INTO `web_dev`.`curs` (`ID`)
SELECT s.`ID` FROM `gestio_snapshot_20261028`.`curs` s WHERE 1=1
 AND '''+BASE_APPROVAL+'''
 AND NOT EXISTS (SELECT 1);
SELECT ROW_COUNT();
COMMIT;
'''

class NonfiscalPolicies(unittest.TestCase):
 def test_exact_four_uc011_exclusions(self):
  self.assertEqual(len(module.FISCAL_TABLES),4)
  self.assertEqual(module.partition('gestio_dev.factures'),'excluded_uc011')
  self.assertEqual(module.partition('gestio_dev.cobraments'),'excluded_uc011')
 def test_access_review_boundaries(self):
  self.assertEqual(module.partition('intra_dev.usuaris'),'access_review')
  self.assertEqual(module.partition('gestio_dev.intranet'),'access_review')
 def test_business_review_boundaries(self):
  self.assertEqual(module.partition('web_dev.inscripcions'),'business_review')
  self.assertEqual(module.partition('web_dev.descomptes'),'business_review')
 def test_engine_review_is_not_ordinary(self):
  self.assertEqual(module.partition('gestio_dev.estat'),'engine_review')
  self.assertEqual(module.partition('web_dev.curs'),'nonfiscal_core')
 def test_exact_one_nonfiscal_scope_gate(self):
  sql=module.guarded_sql(SAMPLE,'nonfiscal_core')
  self.assertEqual(sql.count(module.V4_APPROVAL),1)
  self.assertEqual(sql.count(module.APPROVAL),1)
 def test_extra_business_review_gate(self):
  sql=module.guarded_sql(SAMPLE,'business_review')
  self.assertEqual(sql.count(module.REVIEWS['business_review']),1)
 def test_refuse_dml_to_sif(self):
  s=SAMPLE.replace('`web_dev`.`curs`','`sif_dev`.`factura`')
  with self.assertRaisesRegex(ValueError,'FISCAL_DATABASE_WRITE_FORBIDDEN'):
   module.guarded_sql(s,'nonfiscal_core')
 def test_refuse_unsafe_update(self):
  with self.assertRaisesRegex(ValueError,'UNSAFE_DDL_OR_MUTATION_IN_DELTA'):
   module.guarded_sql(SAMPLE+'\nUPDATE curs SET ID=2;\n','nonfiscal_core')
 def test_refuse_duplicate_approvals(self):
  with self.assertRaisesRegex(ValueError,'MISSING_OR_DUPLICATED_V3_APPROVAL'):
   module.guarded_sql(SAMPLE+BASE_APPROVAL,'nonfiscal_core')
 def test_never_restore_three_excluded_legacy_tables(self):
  self.assertEqual(module.EXCLUDED_ORIGINAL,['calendari_moduls','model_calendaris','xerrades'])

class PrivateReproduction(unittest.TestCase):
 @unittest.skipUnless(V3.is_file(),'private reviewed V3 package not supplied')
 def test_source_hash_and_84_sql_reconstruction(self):
  self.assertEqual(module.file_sha(V3),module.V3_SHA)
  with tempfile.TemporaryDirectory() as tmp:
   dest=pathlib.Path(tmp)/'v4'
   result=module.build(V3,dest)
   self.assertEqual(result['nonfiscal_prepared'],84)
   self.assertEqual(result['counts_by_category']['excluded_uc011'],4)
   self.assertEqual(len(list((dest/'nonfiscal_sql').rglob('*.sql'))),84)

if __name__=='__main__':
 unittest.main()
