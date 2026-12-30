"""Entrada única local. No crida PHP ni té connexió a MySQL."""
from pathlib import Path
import subprocess,sys,os
os.umask(0o077)
motor=Path(__file__).resolve().parent/'motor'
def run(script,*args):subprocess.run([sys.executable,motor/(script+'.py'),*args],check=True)
if len(sys.argv)!=5:sys.exit('Ús: python preparar.py anterior actual decisions.json sortida_nova')
prev,current,evidence,out=map(Path,sys.argv[1:])
out.mkdir(mode=0o700)
for directory,name in ((prev,'anterior.db'),(current,'actual.db')):
 if directory.is_file():
  if name!='anterior.db':raise ValueError('Falta el tall actual')
  base=directory
  continue
 files=[directory/file for file in ('gestio.sql','gestio_dev.sql','web_dev.sql','cobertura.csv')]
 if not all(p.is_file() for p in files):raise ValueError('Falten fitxers al tall '+str(directory))
 run('llegir',out/name,*files)
 if name=='anterior.db':base=out/name
run('periode',base,out/'actual.db',out/'periode')
run('reconciliar',out/'actual.db',out/'revisio.db')
run('pla',out/'actual.db',base,evidence,out/'proposta')
