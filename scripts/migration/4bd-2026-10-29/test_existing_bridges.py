import json
from pathlib import Path
import tempfile
import unittest
import zipfile
import audit_existing_bridges as bridges
from test_private_delta_generators import dump

class Bridges(unittest.TestCase):
    def test_exact_existing_links_and_explicit_orphans_without_new_links(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID','IDPAG'],[['1','99'],['2','99']]),
                      ('fact_rels',['FACTURA_RELACIONADA','SIF_UUID_FACTURA'],[['7',"'uuid-existing'"]])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','FACTURA_RELACIONADA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-existing'",'7',"'INSCRIPCIO'",'1'],
                        ["'uuid-existing'",'7',"'INSCRIPCIO'",'3']]),
                      ('factura_linia',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-missing'","'INSCRIPCIO'",'2']])])
            archive=root/'sif.zip'
            with zipfile.ZipFile(archive,'w') as z:z.write(sif,arcname='sif.sql')
            result=bridges.audit(web,archive);counts=result['counts']
            plain_result=bridges.audit(web,sif)
            self.assertEqual(plain_result['counts'],counts)
            self.assertEqual(plain_result['source_sha256']['sif_dev'],bridges.source.sha256(sif))
            self.assertEqual(counts['matched_group_uuid_pairs'],1)
            self.assertEqual(counts['web_group_uuid_pairs_absent_in_sif_relations'],0)
            self.assertEqual(counts['fact_rels_explicit_inscription_orphans'],1)
            self.assertEqual(counts['factura_linia_invoice_orphans'],1)
            self.assertNotIn('uuid-existing',json.dumps(result))
            self.assertTrue(result['no_projection_rows_written'])

if __name__=='__main__':unittest.main()
