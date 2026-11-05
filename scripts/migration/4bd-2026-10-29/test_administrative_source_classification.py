"""Distinguish tutor administration from invoice/payment events by full shape."""
import json
from pathlib import Path
import tempfile
import unittest
import generate_private_commercial_delta as commercial
import nonfiscal_batch_runner as batch
from test_private_delta_generators import dump


class AdministrativeClassification(unittest.TestCase):
    def test_missing_administrative_rows_preserve_values_and_divergences(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'src.sql';target=root/'target.sql';web=root/'web.sql'
            tables=[];existing=[]
            for name,columns in batch.ADMINISTRATIVE_LEGACY_COLUMNS.items():
                first=['1']+['0']*(len(columns)-1)
                missing=['2']+['0']*(len(columns)-1)
                changed=['1']+['9']+['0']*(len(columns)-2)
                tables.append((name,list(columns),[first,missing]))
                existing.append((name,list(columns),[changed]))
            dump(source,tables);dump(target,existing);web.write_text('-- empty\n')
            report=commercial.build(source,web,target,root/'private',Path(__file__).with_name('verified_pk_map.json'))
            self.assertEqual(report['rows_missing']['gestio_dev'],3)
            self.assertEqual(report['rows_changed_existing_not_overwritten'],3)
            self.assertEqual(set(report['uc011_review_only_tables']),{'factures','facts_rels'})
            for name in batch.ADMINISTRATIVE_LEGACY_COLUMNS:
                text=(root/'private/gestio_dev'/('delta_missing_'+name+'.sql')).read_text()
                self.assertIn('SELECT 2,',text)
                self.assertNotIn('SELECT 1,',text)
                self.assertNotIn('payment_transaction',text)
                self.assertIn(('gestio_dev',name),batch.SENSITIVE)

    def test_payment_shaped_same_name_is_refused(self):
        with self.assertRaisesRegex(batch.Stop,'ADMINISTRATIVE_TABLE_SHAPE'):
            batch.administrative_shape('gestio_dev','cobraments',['ID','UUID_FACTURA','AMOUNT'])
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'bad.sql'
            path.write_text('USE `gestio_dev`;\n'+commercial.sql_insert('cobraments',{'ID':'1','AMOUNT':'12.00'},['ID']))
            with self.assertRaisesRegex(batch.Stop,'ADMINISTRATIVE_TABLE_SHAPE'):
                list(batch.source_records(path,{'gestio_dev':{'cobraments':['ID']}}))

    def test_fiscal_and_runtime_targets_remain_excluded(self):
        for entry in [('gestio_dev','factures'),('web_dev','fact_rels'),('web_dev','web_sif_integration_outbox')]:
            self.assertIn(entry,batch.EXCLUDED)
        self.assertNotIn('cobraments',commercial.UC011_REVIEW_ONLY)
        self.assertIn('factures',commercial.UC011_REVIEW_ONLY)


if __name__=='__main__':unittest.main()
