#!/usr/bin/env python3
"""Synthetic lineage tests; no private dumps and no MySQL."""
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).parent))
import reconcile_nonfiscal_source_lineage as lineage

def source():
    return {
      'inscripcions':[
       {'ID':'1','IDPAG':'10','ANY':'2026','MES':"'10'",
        'CURS':"'I'",'DATA_BAIXA':'NULL','MOTIU_BAIXA':'NULL',
        'FACTURA_RELACIONADA':'0','DNI':"'sensitive-test-id'"},
       {'ID':'2','IDPAG':'10','ANY':'2026','MES':"'10'",
        'CURS':"'I'",'DATA_BAIXA':"'2026-10-20'",'MOTIU_BAIXA':"'Baixa'",
        'FACTURA_RELACIONADA':'44'}],
      'curs':[{'ID_CURS':'7','NOM_CURS':"'PII demo'"}],
      'cursos':[{'id_Curs':'7','ANY':'2026','MES':"'10'",'CURS':"'I'"}],
      'packs':[{'ID':'3','ID_CURS':'7'}],
      'respGrups':[{'ID':'4','IDPAG':'10'}],
      'motiu_canvi':[{'ID':'8','ID_INSC':'1','DETAILS':"'Do not expose'"}],
    }

def fake_parser(data):
    def iterator(path,eligible):
        for table in sorted(eligible):
            for record in data.get(table,[]):
                yield table,record
    return iterator

class LineageTests(unittest.TestCase):
    def build(self,fixture):
        with patch.object(lineage,'dump_rows',side_effect=fake_parser(fixture)), \
             patch.object(lineage,'sha256',return_value='e'*64):
            return lineage.build(Path('/private/gestio.sql'),Path('/private/intranet.sql'))

    def test_original_identity_and_legitimate_group_shared_idpag(self):
        result=self.build(source())
        counts=result['counts']
        self.assertEqual(counts['enrollments'],2)
        self.assertEqual(counts['shared_idpag_values'],1)
        self.assertEqual(counts['shared_idpag_enrollment_rows'],2)
        self.assertEqual(counts['pack_membership_rows'],1)
        self.assertEqual(counts['group_contact_rows'],1)
        self.assertEqual(counts['historical_course_change_rows'],1)
        self.assertEqual(counts.get('edition_candidate_not_found',0),0)
        self.assertTrue(result['idpag_is_not_unique_by_design'])

    def test_flags_missing_link_candidates_without_fiscal_activity(self):
        fixture=source()
        fixture['packs'][0]['ID_CURS']='900'
        fixture['respGrups'][0]['IDPAG']='222'
        fixture['motiu_canvi'][0]['ID_INSC']='333'
        fixture['inscripcions'][0]['ANY']='2035'
        result=self.build(fixture)
        counts=result['counts']
        self.assertEqual(counts['pack_course_catalog_candidate_not_found'],1)
        self.assertEqual(counts['group_idpag_enrollment_candidate_not_found'],1)
        self.assertEqual(counts['course_change_source_enrollment_absent'],1)
        self.assertEqual(counts['edition_candidate_not_found'],1)
        self.assertTrue(result['not_a_fiscal_or_money_reconciliation'])

    def test_rejects_duplicated_inscription_or_course_edition_id(self):
        fixture=source()
        fixture['inscripcions'].append(dict(fixture['inscripcions'][0]))
        with self.assertRaisesRegex(lineage.Stop,'DUPLICATED_SOURCE_PRIMARY'):
            self.build(fixture)
        fixture=source()
        fixture['cursos'].append(dict(fixture['cursos'][0]))
        with self.assertRaisesRegex(lineage.Stop,'DUPLICATED_EDITION_COMPOSITE'):
            self.build(fixture)

    def test_report_keeps_no_personal_details(self):
        fixture=source()
        row=lineage.only_technical('inscripcions',fixture['inscripcions'][0])
        self.assertNotIn('DNI',row)
        self.assertNotIn('DETAILS',lineage.only_technical(
            'motiu_canvi',fixture['motiu_canvi'][0]))
        result=self.build(fixture)
        self.assertNotIn('sensitive-test-id',str(result))
        self.assertNotIn('PII demo',str(result))
        self.assertNotIn('Do not expose',str(result))
        self.assertFalse(result['contains_personal_data'])

    def test_refuses_non_numeric_source_pk(self):
        fixture=source()
        fixture['inscripcions'][0]['ID']='nope'
        with self.assertRaisesRegex(lineage.Stop,'INVALID_TECHNICAL_ID'):
            self.build(fixture)

if __name__=='__main__':
    unittest.main()
