"""Exports petits inventats. Ni connexió de xarxa ni execució del panell."""
import tempfile,subprocess,csv,json,sys,sqlite3
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'motor'))
from pla import routes,root,encode,digest,plan
from reconciliar import report
from periode import audit
def write(p,b,rows):
 with p.open('w') as f:
  for t,r in routes.items():
   if b!='gestio' and r['dest']!=b:continue
   f.write(f'CREATE TABLE `{t}` (\n);\n')
   for row in rows.get(t,[]):
    data={c:row.get(c) for c in r['cols']}
    f.write(f'INSERT INTO `{t}` ('+', '.join('`'+k+'`' for k in data)+') VALUES\n')
    f.write('('+', '.join('NULL' if v is None else "'"+v+"'" for v in data.values())+');\n')
  if b=='web_dev':f.write('CREATE TABLE `fact_rels` (\n);\n')
with tempfile.TemporaryDirectory() as h:
 d=Path(h);uid='00000000-0000-4000-8000-000000000022'
 (d/'sif.csv').write_text('SOURCE_ID,UUID_FACTURA,SOURCE_TYPE\n22,'+uid+',HISTORIC_WEB_FACTURES\n')
 student={'ID':'12','IDPAG':'24','FACTURA_RELACIONADA':'88','A_PAGAR':'39.00','DNI':'TEST'}
 bill={'id':'22','any':'2024','factura_relacionada':'88','import':'39.00'}
 bill2=dict(bill,id='23',tipus='A',ordre='3',num='A2024/3',entitat='Asso',data='2024-01-03 10:00:00',generada='2024-01-03',E_FACT='0',rao='Test',cif='TEST')
 for label in ('current','previous'):
  for b in ('gestio','gestio_dev','web_dev'):
   data={'preu':[{'ID':'101','IMPORT':'35.00' if b=='gestio' and label=='current' else '30.00'}],
         'inscripcions':[student],'factures':[bill,bill2]}
   write(d/b,b,data)
  subprocess.run([sys.executable,root/'llegir.py',d/label,d/'gestio',d/'gestio_dev',d/'web_dev',d/'sif.csv'],check=True)
 audit(d/'previous',d/'current',d/'period')
 with (d/'period/resum.csv').open() as f:
  price=next(r for r in csv.DictReader(f) if r['taula']=='preu')
  assert price['modificades_origen']=='1' and price['modificades_dev']=='0'
 report(d/'current',d/'local.db')
 with sqlite3.connect(d/'local.db') as c:
  assert c.execute('SELECT documents FROM families').fetchone()==(2,)
 pr={'approved':True,'proof':'a'*64}
 values={'import_base':'39.00','taxable_base':'39.00','total':'39.00','iva_regim':'EXEMPT','exemption_reason':'E1'}
 inv=dict(pr,source=digest({k:bill2.get(k) for k in routes['factures']['cols']}),entity='Asso',before=0,type='F1',issuer={'nif':'TEST','name':'Test'},country='ES',students=[12],lines=[dict(values,concept='Test',quantity='1',unit_price='39.00')],totals=values)
 pricing=dict(pr,idpag=24,type='CURS',total='39.00',members=[dict(student=12,base='45.00',discount='6.00',kind='TEST',code='TEST',mode='TEST')])
 event=dict(pr,kind='CHARGE',method='TRANSFERENCIA',ref='TEST1',settled=True,amount='39.00',idpag=24,date='2024-01-05 13:15:00',parts=[dict(student=12,invoice=22,line=1,amount='39.00')])
 review={'pricing':[pricing],'invoices':{'23':inv},'bridges':{'22':dict(pr,family=88,uuid=uid,document='F1',method='TRANSFERENCIA')},'events':[event]}
 (d/'review').write_text(encode(review))
 for name in ('one','two'):plan(d/'current',d/'previous',d/'review',d/name)
 assert (d/'one/plan.jsonl').read_bytes()==(d/'two/plan.jsonl').read_bytes()
 j=[json.loads(l) for l in (d/'one/plan.jsonl').read_text().splitlines()]
 assert [r['kind'] for r in j]==['ROWS','PRICE','INVOICE','BRIDGE','EVENT']
 assert j[0]['items'][0]['values']=={'IMPORT':'35.00'}
 assert j[2]['payload']['relations'][1]['source_id']==12
 assert j[3]['uuid']==uid
 print('Pipeline: 5 tipus de feina, resultat reproduïble')

 with sqlite3.connect(d/'current') as db:
  db.execute('DELETE FROM cobertura')
 try:plan(d/'current',d/'previous',d/'review',d/'lost')
 except ValueError as ex:assert 'COBERTURA_CANVIADA_O_PERDUDA' in str(ex)
 else:raise AssertionError('No ha detectat la pèrdua de cobertura')
 assert not (d/'lost/plan.jsonl').exists()
