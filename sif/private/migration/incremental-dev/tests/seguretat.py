import unittest,sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'motor'))
from periode import changes
from pla import confirmed_member
from temps import estimate
class Cases(unittest.TestCase):
 def test_equal_counts(self):
  self.assertEqual(changes('{"x":"1"}','{"x":"2"}'),('modificada',('x',)))
  self.assertEqual(changes('{"x":null}','{}')[0],'modificada')
  self.assertEqual(changes('{"IMPORT":"1.00"}','{"IMPORT":"1"}')[0],'igual')
 def test_separate(self):
  self.assertEqual(changes(None,'{}')[0],'alta')
  self.assertEqual(changes('{}',None)[0],'baixa')
 def test_contamination(self):
  d=dict(ID='4',DNI='A',ANY='2026',CURS='X',MES='1',IDPAG='5',FACTURA_RELACIONADA='8')
  self.assertTrue(confirmed_member(d,d))
  self.assertFalse(confirmed_member(None,d))
  for k in d:self.assertFalse(confirmed_member(d,d|{k:'canvi'}))
 def test_time(self):
  p=dict(backup=30,exports=15,preparacio=15,validacio=60,canvi=30,retorn=180,marge_pct=25,
         mostres={'BRIDGE':dict(lot=100,comprova_s=10,aplica_s=30,espera_s=20)})
  self.assertEqual(estimate({'BRIDGE':301},p)['minuts_amb_reserva'],335)
  self.assertLess(estimate({'BRIDGE':100000},p)['lliures'],0)
  with self.assertRaises(ValueError):estimate({'CREDIT':5},p)
  with self.assertRaises(ValueError):estimate({},p|{'retorn':0})
if __name__=='__main__':unittest.main()
