import re,sqlite3,json,csv,sys,os,uuid
from pathlib import Path
os.umask(0o077)
root=Path(__file__).parent
routes=json.loads((root/'mapa.json').read_text())
esc={'0':'\0','n':'\n','r':'\r','t':'\t','b':'\b','Z':'\x1a',"'" :"'","\\":"\\",'"':'"'}
def decode(v):
 if v=='NULL':return None
 if v.startswith("'"):
  return re.sub(r"\\(.)|''",lambda m:esc[m[1]] if m[1] else "'",v[1:-1])
 return v
pattern=re.compile(r"""(?:'(?:[^'\\]++|\\.|'')*+'|NULL|[-+0-9.eE]+)(?:, |$)""")
def parse(line):
 s=line[1:-2]
 fields=pattern.findall(s)
 if ''.join(fields)!=s:raise ValueError('Literal SQL incompatible')
 return [decode(f.removesuffix(', ')) for f in fields]
def load(db,tag,path):
 t=None
 for no,line in enumerate(open(path,encoding='utf-8-sig'),1):
  line=line.rstrip('\r\n')
  if line.startswith('CREATE TABLE '):
   name=re.match(r'CREATE TABLE `(\w+)`',line)[1]
   db.execute('INSERT INTO inventari VALUES (?,?,0)',(tag,name))
  if re.match(r'^\s*(INSERT|REPLACE|LOAD DATA)\b',line,re.I) and not line.startswith('INSERT INTO '):raise ValueError((tag,no,'FORMAT'))
  if line.startswith('INSERT INTO '):
   m=re.fullmatch(r'INSERT INTO `(\w+)` \((.*)\) VALUES',line)
   if not m or t:raise ValueError((tag,no))
   t=m[1];cols=re.findall(r'`([^`]+)`',m[2])
   route=routes.get(t,{})
   keys=route.get('pk') or ['ID']
   keep=(t in routes or t=='fact_rels') and t not in ('intranet','params')
   if keep and tag=='gestio' and set(cols)!=set(route['cols']):raise ValueError((tag,t,'COLUMNES_ORIGEN'))
   if keep and tag!='gestio' and route and route['dest']==tag and set(route['cols'])-set(cols):raise ValueError((tag,t,'COLUMNES_DESTI'))
   if len(set(cols))!=len(cols):raise ValueError('COLUMNES_DUPLICADES')
   count=0
  elif t:
   if not line.startswith('(') or not line.endswith(('),',');')):raise ValueError((tag,t,no))
   count+=1
   if keep:
    try:
     data=dict(zip(cols,parse(line),strict=True))
     key=json.dumps([data[k] for k in keys])
     db.execute('INSERT INTO files VALUES (?,?,?,?)',(tag,t,key,json.dumps(data,ensure_ascii=False)))
    except Exception as e:raise ValueError((tag,t,no,type(e).__name__)) from None
   if line.endswith(';'):
    db.execute('UPDATE inventari SET n=n+? WHERE base=? AND taula=?',(count,tag,t));t=None
 if t:raise ValueError('Export truncat')
 db.commit()
 print(tag,db.execute('SELECT count(*),sum(n) FROM inventari WHERE base=?',(tag,)).fetchone(),flush=True)
if __name__=='__main__':
 path,src,gest,web,cov=sys.argv[1:]
 if Path(path).exists():raise SystemExit('Cal un fitxer de sortida nou')
 db=sqlite3.connect(path)
 db.executescript('''CREATE TABLE inventari(base,taula,n,PRIMARY KEY(base,taula));
 CREATE TABLE files(base,taula,clau,dades,PRIMARY KEY(base,taula,clau)) WITHOUT ROWID;
 CREATE TABLE cobertura(id TEXT PRIMARY KEY,uuid TEXT UNIQUE NOT NULL);''')
 for tag,p in zip(['gestio','gestio_dev','web_dev'],[src,gest,web],strict=True):
  load(db,tag,p)
 for r in csv.DictReader(open(cov,encoding='utf-8-sig')):
  if r.get('SOURCE_TYPE','HISTORIC_WEB_FACTURES')=='HISTORIC_WEB_FACTURES':
   sid=r.get('SOURCE_ID') or r['id_gestio']
   if not sid.isdigit() or int(sid)<=0 or str(uuid.UUID(r['UUID_FACTURA']))!=r['UUID_FACTURA']:raise ValueError('COBERTURA')
   db.execute('INSERT INTO cobertura VALUES (?,?)',(sid,r['UUID_FACTURA']))
 if not db.execute('SELECT count(*) FROM cobertura').fetchone()[0]:raise ValueError('COBERTURA_BUIDA')
 db.commit()
