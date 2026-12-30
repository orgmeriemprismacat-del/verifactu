import unittest,sys,tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'motor'))
from pla import *
class Tests(unittest.TestCase):
 def test_parse(self):
  self.assertEqual(parse(r"(12, 'L\'a', NULL, 'x, z', 'a''b');"),['12',"L'a",None,'x, z',"a'b"])
  with self.assertRaises(ValueError):parse("(1, NOW());")
 def test_nou(self):self.assertEqual(merge('t',None,None,dict(a=3),None)[0],'ALTA')
 def test_deleted(self):self.assertEqual(merge('t',{},dict(a=1),dict(a=1),None)[0],'RESTAURACIO_MANUAL')
 def test_origin(self):
  self.assertEqual(merge('t',{'a':1,'b':1},{'a':1,'b':2},{'a':3,'b':1},{'a':1,'b':2}),('CANVI',{'a':3}))
 def test_legacy(self):
  self.assertEqual(merge('t',{'num':'A'},{'num':'D'},{'num':'A'},{'num':'D'})[0],'CONSERVAR')
 def test_divergence(self):
  self.assertEqual(merge('t',{'a':1},{'a':1},{'a':2},{'a':3})[0],'CONFLICTE')
 def test_decimal(self):
  self.assertTrue(same('IMPORT','80','80.00'))
  with self.assertRaises(ValueError):money('80.001')
 def test_charge(self):
  e=dict(kind='CHARGE',proof='a'*64,approved=True,settled=True,method='REDSYS',ref='000000001111',date='2026-01-01 10:00:00',idpag=1,amount='57.25',
   parts=[dict(invoice=1,line=1,student=1,amount='30.00'),dict(invoice=1,line=2,student=2,amount='27.25')])
  financial(e)
  for change in [dict(idpag=19680),dict(settled=False),dict(amount='58'),dict(proof=''),dict(approved=False)]:
   with self.assertRaises(ValueError):financial(e|change)
 def test_credits(self):
  e=dict(kind='CREDIT',proof='a'*64,approved=True,ref='abc',origin=1,original=2,rectifier=3,amount='50.00',
         holder=dict(holder_type='STUDENT',holder_name='Test',holder_nif_cif='X'),funds={'12345678-1234-1234-1234-123456789012':5000})
  financial(e)
  with self.assertRaises(ValueError):financial(e|{'funds':{}})
 def test_transfer(self):
  e=dict(kind='TRANSFER',proof='a'*64,approved=True,ref='abc',origin=1,target=2,amount='50.00',funds={'12345678-1234-1234-1234-123456789012':5000})
  financial(e)
  with self.assertRaises(ValueError):financial(e|dict(target=1))
 def test_invoice(self):
  s=dict(id='1',entitat='Asso',factura_relacionada='3',generada='2025-01-01',num='A2025/1',ordre='1',tipus='A',any='2025',data='2025-01-01 10:00:00',E_FACT='1',cif='TEST',rao='Test',adreca='test',poblacio='X',cp='08000',**{'import':'40.00'})
  v=dict(iva_regim='EXEMPT',exemption_reason='E1',total='40.00',import_base='40.00',taxable_base='40.00')
  e=dict(approved=True,source=digest(s),entity='Asso',proof='a'*64,before=1,country='ES',issuer={'nif':'TEST','name':'Test'},type='F1',students=[9],totals=v,lines=[v|dict(concept='Test',quantity='1',unit_price='40.00')])
  p=invoice(s,e,{9:{'IDPAG':'7','FACTURA_RELACIONADA':'3'}})
  self.assertEqual(p['legacy_id'],1);self.assertEqual(p['relations'][1]['source_id'],9)
  with self.assertRaises(ValueError):invoice(s,e|dict(students=[]),{})
  with self.assertRaises(ValueError):invoice(s|dict(num='A2025/2'),e,{})
 def test_plan(self):
  with tempfile.TemporaryDirectory() as h:
   path=Path(h);(path/'review.json').write_text('{}')
   for name in ['src','base']:
    db=sqlite3.connect(path/name)
    db.executescript('CREATE TABLE files(base,taula,clau,dades,PRIMARY KEY(base,taula,clau));CREATE TABLE inventari(base,taula,n);CREATE TABLE cobertura(id,uuid);')
    for t,m in routes.items():
     for b in ['gestio',m['dest']]:
      n=int(name=='src' and b=='gestio' and t=='preu')
      db.execute('INSERT INTO inventari VALUES (?,?,?)',(b,t,n))
      if n:
       v={k:'1' for k in m['cols']}
       db.execute('INSERT INTO files VALUES (?,?,?,?)',(b,t,key(t,v),encode(v)))
    db.commit();db.close()
   for label in ('src','base'):
    with sqlite3.connect(path/label) as con:con.execute("INSERT INTO inventari VALUES ('web_dev','fact_rels',0)")
   plan(path/'src',path/'base',path/'review.json',path/'out')
   j=json.loads((path/'out/plan.jsonl').read_text())
   self.assertEqual(j['items'][0]['table'],'preu')
if __name__=='__main__':unittest.main()
