"""Empaqueta justificants privats per contingut. No aprova cap decisió."""
from pathlib import Path
import sys,hashlib,os,shutil
os.umask(0o077)
dest=Path(sys.argv[1]);dest.mkdir(mode=0o700,parents=True,exist_ok=True)
for path in sys.argv[2:]:
 p=Path(path)
 if not p.is_file() or not p.stat().st_size:raise ValueError('Justificant buit')
 with p.open('rb') as f:h=hashlib.file_digest(f,'sha256').hexdigest()
 target=dest/h
 if not target.exists():
  with p.open('rb') as f,target.open('xb') as w:shutil.copyfileobj(f,w)
 with target.open('rb') as f:
  if hashlib.file_digest(f,'sha256').hexdigest()!=h:raise ValueError('Justificant modificat')
 print(h,p.name)
