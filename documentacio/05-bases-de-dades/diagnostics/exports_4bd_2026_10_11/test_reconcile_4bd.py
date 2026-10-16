import csv
import tempfile
import unittest
from pathlib import Path
from reconcile_4bd import reconcile

SOURCES = {
'sif_incidents': [{'SIF_INCIDENT_ID': '7','UUID_INCIDENT': 'aaaaaaaa-0000-4000-8000-000000000007','SIF_INCIDENT_ESTAT':'OPEN','SIF_INCIDENT_SEVERITAT':'HIGH'}],
'intra_notificacions': [{'NOTIFICACIO_ID': '1','ORIGEN_SISTEMA':'SIF','ID_EVENT_ORIGEN':'INCIDENT:7','UUID_INCIDENCIA_SIF':'aaaaaaaa-0000-4000-8000-000000000007','ESTAT_ORIGEN':'OPEN','SEVERITAT':'HIGH'}],
'intra_notificacions_usuaris': [{'NOTIFICACIO_ID':'1','USUARI_ID':'99'}],
'sif_factura': [{'UUID_FACTURA':'aaaaaaaa-0000-4000-8000-000000000101','TIPUS_FACTURA':'F1','ESTAT_FACTURA':'ISSUED','ESTAT_AEAT':'PENDING'}],
'sif_fact_rels': [{'UUID_FACTURA':'aaaaaaaa-0000-4000-8000-000000000101','FACTURA_RELACIONADA':'501','SOURCE_TYPE':'INSCRIPCIO','SOURCE_ID':'100'}, {'UUID_FACTURA':'aaaaaaaa-0000-4000-8000-000000000101','FACTURA_RELACIONADA':'501','SOURCE_TYPE':'INSCRIPCIO','SOURCE_ID':'101'}],
'web_fact_rels': [{'FACTURA_RELACIONADA':'501','SIF_UUID_FACTURA':'aaaaaaaa-0000-4000-8000-000000000101','TIPUS_DOCUMENT':'INVOICE'}],
'web_inscripcions': [{'ID_INSC':'100','FACTURA_RELACIONADA':'501'}, {'ID_INSC':'101','FACTURA_RELACIONADA':'501'}],
'gestio_factures': [{'LEGACY_ID':'25','FACTURA_RELACIONADA':'501'}]
}

def export(path,rows):
    with path.open('w', newline='', encoding='utf-8-sig') as f:
        writer=csv.DictWriter(f,fieldnames=list(rows[0]));writer.writeheader();writer.writerows(rows)

class Reconciliation(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.directory=Path(self.tmp.name)
        self.data={k:[dict(x) for x in values] for k,values in SOURCES.items()}
    def tearDown(self):
        self.tmp.cleanup()
    def run_reconcile(self):
        for key, rows in self.data.items():export(self.directory/f'{key}.csv',rows)
        return reconcile(self.directory)
    def test_valid_multiple_inscriptions_single_invoice(self):
        r=self.run_reconcile()
        self.assertTrue(r['ok_for_structural_reconciliation'])
        self.assertEqual(r['counts']['invoice.groups_with_multiple_inscriptions'],1)
        for k in ['invoice.web_uuid_missing_sif','invoice.web_pair_not_in_sif_rels','invoice.sif_group_pair_not_in_web','invoice.duplicate_web_group_uuid','notif.source_incidents_without_projection']:
            self.assertEqual(r['counts'][k],0,k)
    def test_rectificativa_matches_current_web_writer(self):
        # SIF R1 is RECTIFICATIVA in the canonical WEB writer/contract.
        self.data['sif_factura'][0]['TIPUS_FACTURA']='R1'
        self.data['web_fact_rels'][0]['TIPUS_DOCUMENT']='RECTIFICATIVA'
        r=self.run_reconcile()
        self.assertTrue(r['ok_for_structural_reconciliation'])
        self.assertEqual(r['counts']['invoice.web_type_conflict'],0)
    def test_legacy_rectification_label_is_not_current_contract(self):
        self.data['sif_factura'][0]['TIPUS_FACTURA']='R1'
        self.data['web_fact_rels'][0]['TIPUS_DOCUMENT']='RECTIFICATION'
        r=self.run_reconcile()
        self.assertTrue(r['ok_for_structural_reconciliation'])
        self.assertEqual(r['counts']['invoice.web_type_conflict'],1)
    def test_stale_incident_and_missing_invoice(self):
        self.data['intra_notificacions'][0]['ESTAT_ORIGEN']='RESOLVED'
        self.data['web_fact_rels'][0]['SIF_UUID_FACTURA']='aaaaaaaa-0000-4000-8000-000000000999'
        r=self.run_reconcile()
        self.assertEqual(r['counts']['notif.stale_status'],1)
        self.assertEqual(r['counts']['invoice.web_uuid_missing_sif'],1)
        self.assertEqual(r['counts']['invoice.web_pair_not_in_sif_rels'],1)
    def test_missing_csv_fails_closed(self):
        export(self.directory/'sif_incidents.csv',self.data['sif_incidents'])
        r=reconcile(self.directory)
        self.assertFalse(r['ok_for_structural_reconciliation'])
        self.assertEqual(len(r['missing_or_invalid']),7)
    def test_group_conflict_and_duplicate(self):
        self.data['web_inscripcions'][1]['FACTURA_RELACIONADA']='999'
        self.data['web_fact_rels'].append(dict(self.data['web_fact_rels'][0]))
        r=self.run_reconcile()
        self.assertEqual(r['counts']['invoice.sif_inscription_group_conflict'],1)
        self.assertEqual(r['counts']['invoice.duplicate_web_group_uuid'],1)

if __name__=='__main__':unittest.main(verbosity=2)
