from pathlib import Path
import csv,hashlib
root=Path(__file__).resolve().parents[2]; roots=[root/'intranet',root/'codi-drive/intranet-actual',root/'original/intranet']
paths=sorted({p.relative_to(r).as_posix() for r in roots for p in r.rglob('*') if p.is_file()})
def blob(p):
 if not p.is_file():return ''
 data=p.read_bytes();return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()
import sys
out=Path(sys.argv[1]) if len(sys.argv)==2 else None
if out is None: raise SystemExit('Usage: python3 intranet/scripts/uc130-provenance.py /path/to/temporary-output.csv')
out.parent.mkdir(parents=True,exist_ok=True)
with out.open('w') as f:
 w=csv.writer(f);w.writerow(['relative_path','intranet_blob','drive_blob','original_blob','classification','scope'])
 for rel in paths:
  a,b,c=[blob(r/rel) for r in roots]
  classification='ja consolidat (bytes)' if a and a==b else 'pendent de determinar (delta)' if a and b else 'pendent de determinar (sense equivalent)' if a else 'pendent de promocio / revisio'
  w.writerow([rel,a,b,c,classification,'static checkout only; no deployed version evidence'])
print(len(paths),'same-path comparisons')
