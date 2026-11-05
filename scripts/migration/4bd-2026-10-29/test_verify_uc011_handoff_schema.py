#!/usr/bin/env python3
"""No-data unit tests for source↔target handoff DDL and PK proof."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
sys.path.insert(0,str(Path(__file__).parent))
import verify_uc011_handoff_schema as verify

class HandoffTests(unittest.TestCase):
    def test_parse_created_columns_and_following_primary_index(self):
        sql=(
            '-- demo only\n'
            'CREATE TABLE \x60cursos\x60 (\n'
            '  \x60id_Curs\x60 varchar(15) NOT NULL,\n'
            '  \x60ANY\x60 int NOT NULL,\n'
            '  \x60MES\x60 varchar(2) NOT NULL,\n'
            '  \x60CURS\x60 varchar(20) NOT NULL\n'
            ') ENGINE=InnoDB;\n'
            'ALTER TABLE \x60cursos\x60\n'
            '  ADD PRIMARY KEY (\x60id_Curs\x60,\x60ANY\x60,\x60MES\x60,\x60CURS\x60);\n')
        with TemporaryDirectory() as root:
            p=Path(root)/'schema.sql';p.write_text(sql)
            fields,keys=verify.inspect_ddl(p)
            self.assertEqual(len(fields['cursos']),4)
            self.assertEqual(keys['cursos'],['id_Curs','ANY','MES','CURS'])

    def test_matching_original_key_and_target_schema(self):
        ddl={
            'gestio':({'inscripcions':{'ID','IDPAG','FACTURA_RELACIONADA'}},
                      {'inscripcions':['ID']}),
            'web_dev':({'inscripcions':{'ID','IDPAG','FACTURA_RELACIONADA'}},
                       {'inscripcions':['ID']}),
        }
        contract={'source_to_target':[{
           'kind':'ENROLLMENT',
           'source':'gestio.inscripcions','destination':'web_dev.inscripcions',
           'source_pk':['ID'],'destination_pk':['ID'],
           'fields':['ID','IDPAG','FACTURA_RELACIONADA']}]}
        result=verify.check_contract(contract,ddl)
        self.assertEqual(result['blockers'],[])
        self.assertEqual(result['review'],[])

    def test_wrong_source_pk_or_missing_modern_field_blocks(self):
        ddl={
            'intranet_prisma':({'motiu_canvi':{'ID','ID_INSC'}},
                               {'motiu_canvi':['ID']}),
            'intra_dev':({'motiu_canvi':{'ID','ID_INSC'}},
                         {'motiu_canvi':['ID']}),
        }
        contract={'source_to_target':[{
          'source':'intranet_prisma.motiu_canvi',
          'destination':'intra_dev.motiu_canvi',
          'fields':['ID','ID_INSC'],'source_pk':['ID_INSC'],
          'destination_pk':['ID'],
          'nullable_target_fields':['SIF_UUID_EVENT']}]}
        result=verify.check_contract(contract,ddl)
        self.assertTrue(any(x.startswith('SOURCE_PK_DIFF') for x in result['blockers']))
        self.assertTrue(any(x.startswith('TARGET_MODERN_FIELD_MISSING')
                            for x in result['blockers']))

    def test_zero_row_invoice_relation_without_declared_pk_never_certified(self):
        ddl={'gestio':({'facts_rels':{'ID','E_FACT'}},{})}
        contract={'source_to_target':[{
          'source':'gestio.facts_rels',
          'destination':'gestio_dev.legacy_facts_rels_snapshot_ONLY_IF_UC011_APPROVED',
          'fields':['ID','E_FACT'],'source_pk':['ID']}]}
        result=verify.check_contract(contract,ddl)
        self.assertEqual(result['blockers'],[])
        self.assertIn('UC011_LINK_SOURCE_PK_NOT_DECLARED',result['review'])

if __name__=='__main__':
    unittest.main()
