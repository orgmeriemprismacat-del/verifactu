"""Contrasta l'índex amb els registres exportats de les tres bases. Sense DML."""
import csv,sys,hashlib,json
from pathlib import Path
from collections import Counter
if len(sys.argv)!=6:sys.exit('post.py plan.jsonl gestio.csv web.csv sif.csv resultat.csv')
path,g,w,s,out=sys.argv[1:]
dbs={}
for name,p in [('gestio_dev',g),('web_dev',w),('sif_dev',s)]:
 with open(p,encoding='utf-8-sig',newline='') as f:
  r=csv.DictReader(f)
  if not {'job_key','body_hash','plan_hash','job_type'}<=set(r.fieldnames or []):raise ValueError('Capçalera')
  dbs[name]={}
  for x in r:
   if x['job_key'] in dbs[name]:raise ValueError('Clau repetida')
   dbs[name][x['job_key']]=x
counts=Counter()
ph=hashlib.sha256(Path(path).read_bytes()).hexdigest()
with open(out,'x',newline='') as f:
 writer=csv.writer(f);writer.writerow(['line','db','job','status'])
 for n,line in enumerate(open(path,encoding='utf-8'),1):
  j=json.loads(line);ev=j.get('event');k=ev['kind'] if ev else j['kind']
  name=j.get('dest','web_dev' if k in ['BRIDGE','PRICE','CHANGE'] else 'sif_dev')
  key=hashlib.sha256((k+'|'+ev['ref']).encode()).hexdigest() if ev else j['id']
  r=dbs[name].get(key)
  result='PENDENT' if not r else 'TIPUS_DIFERENT' if r['job_type']!=k else 'ALTRE_PLA_REVISAR' if r['plan_hash']!=ph else 'REGISTRAT'
  counts[result]+=1;writer.writerow([n,name,key,result])
print(dict(counts))
if set(counts)-{'REGISTRAT'}:sys.exit(2)
