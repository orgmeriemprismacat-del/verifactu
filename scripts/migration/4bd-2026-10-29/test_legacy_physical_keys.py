#!/usr/bin/env python3
"""Regression: verified legacy keys preserve absent IDs, without extra PK DDL."""
import json
from pathlib import Path
import sys
import tempfile
import unittest
sys.path.insert(0,str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
from test_private_delta_generators import dump

class LegacyPhysicalKeys(unittest.TestCase):
    def test_previously_withheld_rows_are_prepared_and_conflicts_retained(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);source,web,gestio=(root/n for n in ('source.sql','web.sql','gestio.sql'))
            dump(source,[('info_pack',['ID','CODI'],[['1',"'SYNTHETIC-PACK'"]]),
                ('reptes_enquestes',['ID','TEXT'],[['7',"'Synthetic questionnaire'"]]),
                ('informe_tutor',['id','codic'],[['11',"'SYNTHETIC'"] ,['12',"'ORIGINAL'"]])])
            dump(web,[('info_pack',['ID','CODI'],[['1',"'SYNTHETIC-PACK'"]])])
            dump(gestio,[('informe_tutor',['id','codic'],[['12',"'EXISTING-DIVERGENT'"]])])
            report=commercial.build(source,web,gestio,root/'out',Path(__file__).with_name('verified_pk_map.json'))
            self.assertEqual(report['by_table']['web_dev.info_pack']['matching'],1)
            self.assertEqual(report['by_table']['web_dev.reptes_enquestes']['missing'],1)
            self.assertEqual(report['by_table']['gestio_dev.informe_tutor']['missing'],1)
            self.assertEqual(report['by_table']['gestio_dev.informe_tutor']['changed_existing'],1)
            self.assertIn('SELECT 11,',(root/'out/gestio_dev/delta_missing_informe_tutor.sql').read_text())
            self.assertNotIn('EXISTING-DIVERGENT',(root/'out/gestio_dev/delta_missing_informe_tutor.sql').read_text())
            self.assertFalse(any('ADD PRIMARY' in p.read_text() for p in (root/'out').rglob('*.sql')))

if __name__=='__main__':unittest.main()
