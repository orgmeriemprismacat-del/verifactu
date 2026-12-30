"""Planificació sense xarxa. Python 3.11+. Tots els fitxers de treball són privats."""
from llegir import *
from collections import defaultdict, Counter
from decimal import Decimal
import hashlib, datetime


def check(ok,reason):
 if not ok: raise ValueError(reason)
def encode(v):return json.dumps(v,ensure_ascii=False,sort_keys=True,separators=(',',':'),allow_nan=False)
def digest(v):return hashlib.sha256(encode(v).encode()).hexdigest()
def money(x):
 check(isinstance(x,str) and re.fullmatch(r'-?[0-9]{1,10}(?:\.[0-9]{1,2})?',x),'IMPORT')
 return int(Decimal(x)*100)
def positive(x):
 check(str(x).isdigit() and 0<int(x)<=2147483647,'IDENTITAT')
 return int(x)
def proof(x):
 check(re.fullmatch('[a-f0-9]{64}',x.get('proof','')) and x.get('approved') is True,'EVIDENCIA')
def same(k,a,b):
 if a==b:return True
 return k.lower()=='import' and a is not None and b is not None and money(a)==money(b)
def key(t,v):return json.dumps([str(v[c]) for c in routes[t]['pk']])
def fields(t,r):
 if r is None:return None
 return {c:r[c] for c in routes[t]['cols']}
def merge(t,old,prior,src,dst):
 # Respecta transformacions prèvies, canvis independents i supressions.
 if src is None:return ('SUPRESSIO' if old else 'NOMES_DEV'),{}
 if dst is None:return ('RESTAURACIO_MANUAL' if prior or old else 'ALTA'),src
 patch={}; conflicts=[]
 for k,v in src.items():
  if same(k,v,dst[k]):continue
  if old and same(k,v,old[k]):
   if prior and same(k,dst[k],prior[k]):continue
   conflicts.append(k);continue
  if not (old and prior and same(k,old[k],prior[k]) and same(k,dst[k],prior[k])):
   conflicts.append(k);continue
  patch[k]=v
 if conflicts:return 'CONFLICTE',conflicts
 return ('CANVI' if patch else 'CONSERVAR'),patch
def ordered(t):
 if t in ('curs','preu','perfils','provincies','personal'):return 1
 if t in ('cursos','packs','descomptes','promocions'):return 2
 if t in ('info_pack','descomptes_grup','respGrups'):return 3
 return 6 if t=='factures' else 5 if t=='inscripcions' else 4
def dbopen(p):
 return sqlite3.connect(Path(p).resolve().as_uri()+'?mode=ro',uri=True)
def get(db,base,t,k):
 row=db.execute('SELECT dades FROM files WHERE base=? AND taula=? AND clau=?',(base,t,k)).fetchone()
 return json.loads(row[0]) if row else None

def invoice(r,e,students):
 proof(e)
 i=positive(r['id']);fam=int(r['factura_relacionada'] or 0)
 check(e['source']==digest(r) and e['entity']==r['entitat'],'ENTITAT_O_FONT')
 check(not (str(r['any'])=='2015' and r['entitat'].upper()=='SL'),'SL_2015')
 check(r['generada'] and r['tipus'] in ('A','R') and r['num']==f"{r['tipus']}{r['any']}/{positive(r['ordre'])}",'NUMERACIO')
 check(str(r['data'])[:4]==r['any'] and r['E_FACT'] in ('0','1') and e['before'] in (0,1),'DATA_O_EFACT')
 check(e['issuer']['nif'] and e['issuer']['name'] and e['country'] and r['cif'] and r['rao'],'IDENTITAT_FISCAL')
 check((r['tipus']=='R' and e['type'] in ['R1','R2','R3','R4','R5'] and e.get('rectifies')) or
       (r['tipus']=='A' and e['type']=='F1' and not e.get('rectifies')),'TIPUS')
 ids=[positive(x) for x in e['students']]
 check(len(set(ids))==len(ids) and (not e['before'] or ids),'ORIGENS')
 rel=[dict(source_type='HISTORIC_WEB_FACTURES',source_id=i,relation_type='HISTORIC_LINK',factura_relacionada=fam or None,visible_alumne=0)]
 for sid in ids:
  s=students[sid]
  check(fam>0 and int(s['FACTURA_RELACIONADA'] or 0)==fam,'FAMILIA')
  rel.append(dict(source_type='INSCRIPCIO',source_id=sid,relation_type='ORIGIN',idpag=int(s['IDPAG'] or 0) or None,factura_relacionada=fam,visible_alumne=0))
 lines=e['lines'];tot=e['totals']
 check(lines and sum(money(l['total']) for l in lines)==money(tot['total'])==money(r['import']),'TOTAL')
 for l in lines:
  check(l.get('concept') and l.get('iva_regim') and (l['iva_regim']!='EXEMPT' or l.get('exemption_reason')),'FISCALITAT')
  l.update(source_type='HISTORIC_WEB_FACTURES',source_id=i)
 check(tot.get('iva_regim') and (tot['iva_regim']!='EXEMPT' or tot.get('exemption_reason')),'IVA')
 p=dict(legacy_id=i,num_visible=r['num'],type=e['type'],issue_date=r['data'],legacy_e_fact=int(r['E_FACT']),
  emesa_abans_cobrament=int(e['before']),issuer=e['issuer'],billing=dict(nif=r['cif'],name=r['rao'],address=r['adreca'],city=r['poblacio'],cp=r['cp'],country=e['country']),
  totals=tot,lines=lines,relations=rel,payment_status='UNKNOWN',idempotency_key=f'HISTORIC_WEB_FACTURES:{i}')
 if e.get('document'):
  check(e['document']['type'] in ('PDF','XML') and e['document'].get('status','ARCHIVED')=='ARCHIVED','ARXIU')
  p['document']=e['document']
 return p

def financial(e):
 proof(e)
 check(e['kind'] in ('CHARGE','REFUND','TRANSFER','EXIT','CREDIT','CHANGE'),'TIPUS')
 check(re.fullmatch('[a-zA-Z0-9._/-]{1,64}',e['ref']),'REFERENCIA')
 k=e['kind']
 if k=='CHANGE':check(positive(e['origin'])!=positive(e['target']),'MATEIX_ORIGEN');return
 n=money(e['amount']);check(n>0,'IMPORT')
 if k in ('CHARGE','REFUND'):
  check(e['method'] in ('REDSYS','TRANSFERENCIA') and e['settled'] is True,'LIQUIDACIO')
  datetime.datetime.strptime(e['date'],'%Y-%m-%d %H:%M:%S')
  check(positive(e['idpag']) not in (19680,23968,101224,183833),'C51_DIVERGENCIA')
  check(sum(money(a['amount']) for a in e['parts'])==n,'ASSIGNACIONS')
  for a in e['parts']:
   positive(a['invoice']);positive(a['student']);positive(a['line']);check(money(a['amount'])>0,'ASSIGNACIO')
  if k=='CHARGE':return
  check(len(e['parts'])==1 and e.get('beneficiary') and e['parts'][0]['student']==e['origin'],'BENEFICIARI')
 positive(e['origin'])
 if k=='TRANSFER':check(positive(e['target'])!=positive(e['origin']),'TRASPAS')
 if k in ('CREDIT','REFUND'):
  positive(e['original']);positive(e['rectifier'])
  if k=='CREDIT':check(e['holder'].get('holder_type') and e['holder']['holder_name'] and e['holder']['holder_nif_cif'],'TITULAR')
 check(all(re.fullmatch('[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}',u) and type(v)==int and v>0 for u,v in e['funds'].items()) and sum(e['funds'].values())==n,'PROCEDENCIA')

def confirmed_member(src,dst):
 if not src or not dst:return False
 return all(same(k,src[k],dst[k]) for k in ('ID','DNI','ANY','MES','CURS','IDPAG','FACTURA_RELACIONADA'))

def plan(current,baseline,review,out):
 db,prev=dbopen(current),dbopen(baseline)
 out=Path(out);out.mkdir(mode=0o700)
 e=json.loads(Path(review).read_text());check(not set(e)-{'rows','pricing','invoices','bridges','events'},'FORMAT_DECISIONS');dec=e.get('rows',{});billing=e.get('invoices',{});events=e.get('events',[])
 issues=open(out/'revisar.jsonl','x');stats=Counter(); jobs=[]; seen=set(); accepted={}
 def problem(reason,**ctx):
  stats[reason]+=1;issues.write(encode(dict(reason=reason,**ctx))+'\n')
 def job(k,**kw):
  item=dict(kind=k,**kw);item['id']=digest(item);check(item['id'] not in seen,'DUPLICAT');seen.add(item['id']);jobs.append(item)
 def student(sid):
  k=json.dumps([str(positive(sid))])
  row=accepted.get(('inscripcions',k)) or get(db,'web_dev','inscripcions',k)
  check(confirmed_member(get(db,'gestio','inscripcions',k),row),'MEMBRE_NO_ACREDITAT')
  return row
 for c in (db,prev):
  inv={(b,t):n for b,t,n in c.execute('SELECT * FROM inventari')}
  check({t for b,t in inv if b=='gestio'}==set(routes),'ESQUEMA_ORIGEN')
  for t,r in routes.items():
   if r['dest']=='revisio' or t in ('intranet','params'):continue
   for b in ('gestio',r['dest']):
    check(inv.get((b,t))==c.execute('SELECT count(*) FROM files WHERE base=? AND taula=?',(b,t)).fetchone()[0],f'INVENTARI {b} {t}')
 for t in sorted(routes,key=ordered):
  m=routes[t];dest=m['dest']
  if dest=='revisio' or t in ('params','intranet'):
   problem('SEPARADA',table=t,rows=inv['gestio',t]);continue
  def rows(c,b):
   return dict(c.execute('SELECT clau,dades FROM files WHERE base=? AND taula=?',(b,t)))
  s,d,a,b=rows(db,'gestio'),rows(db,dest),rows(prev,'gestio'),rows(prev,dest)
  pending=defaultdict(list);blocked=set()
  for k in sorted(s.keys()|d.keys()|a.keys()):
   if s.get(k)==d.get(k) and k in s:continue
   old,prior,src,dst=[fields(t,json.loads(x[k])) if k in x else None for x in (a,b,s,d)]
   check(not src or key(t,src)==k,'CLAU')
   status,delta=merge(t,old,prior,src,dst)
   if status=='CONSERVAR':
    if src and dst and any(not same(field,v,dst[field]) for field,v in src.items()):
     problem('TRANSFORMACIO_CONSERVADA',table=t,key=k,fields=[field for field,v in src.items() if not same(field,v,dst[field])])
    continue
   token=digest([t,k,old,prior,src,dst]);action=dec.get(token,{})
   group=(src or dst or {}).get('IDPAG') if t=='inscripcions' else None
   group=group if group not in ('0',None,'') else k
   if action.get('keep') is True:proof(action);problem('CONSERVAR_DEV',table=t,key=k,proof=action['proof']);continue
   if not old and src and dst and status=='CONFLICTE':
    problem('COLLISIO_DEV',table=t,key=k,fields=list(delta));blocked.add(group);continue
   if status=='CONFLICTE' and action.get('fields') and t!='factures':
    proof(action)
    check(set(action['fields'])<=set(src)-set(m['pk']),'CAMPS')
    delta={x:src[x] for x in action['fields']};status='CANVI'
   if status=='ALTA' and t=='factures' and src['any']=='2015' and src['entitat'].upper()=='SL':
    problem('SL_ADMIN_REVISIO',table=t,key=k);continue
   if status=='ALTA' and t=='respGrups' and src.get('IDPAG') in (None,'0',''):
    problem('PAGADOR_SENSE_GRUP',table=t,key=k);continue
   if status not in ('ALTA','CANVI') or (t=='factures' and (dst or not action.get('approved'))) or (t=='inscripcions' and not action.get('approved')):
    problem(status,table=t,key=k,token=token,fields=list(delta));blocked.add(group);continue
   if t in ('factures','inscripcions'):proof(action)
   if dst and t=='inscripcions' and set(delta)&{'DNI','IDPAG','FACTURA_RELACIONADA','ANY','MES','CURS'}:
    problem('IDENTITAT_PROTEGIDA',table=t,key=k,fields=list(delta));blocked.add(group);continue
   if dst:
    for field in src:
     if field.lower()=='antibug' and field not in delta:delta[field]=dst[field]
   extra=action.get('extra',{})
   allowed={'inscripcions':{'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','USOC_PAYMENT_MODEL'},'respGrups':{'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'}}
   if extra:proof(action)
   check(not extra or (not dst and set(extra)<=allowed.get(t,set())),'EXTENSIONS')
   pending[group].append(dict(table=t,key=k,before=dst,values=delta|extra,proof=action.get('proof')))
  for g,items in pending.items():
   if g in blocked:problem('GRUP_BLOQUEJAT',table=t,group=g);continue
   for i in items:
    if t in ('inscripcions','factures'):accepted[t,i['key']]=(i['before'] or {})|i['values']
   job('ROWS',dest=dest,items=items)
  del s,d,a,b
 for p in e.get('pricing',[]):
  proof(p);pid=positive(p['idpag'])
  members=[student(m['student']) for m in p['members']]
  check(members and all(m and int(m['IDPAG'])==pid for m in members),'MEMBRES')
  check(len(set(m['ID'] for m in members))==len(members),'DUPLICAT_MEMBRE')
  check(sum(money(m['A_PAGAR']) for m in members)==money(p['total']),'TOTAL_GRUP')
  for m,r in zip(p['members'],members):
   check(money(m['base'])-money(m['discount'])==money(r['A_PAGAR']),'PREU')
  job('PRICE',pricing=p,students=members)
 cover=dict(db.execute('SELECT id,uuid FROM cobertura'))
 prior_cover=dict(prev.execute('SELECT id,uuid FROM cobertura'))
 for i,u in prior_cover.items():
  check(cover.get(i)==u,'COBERTURA_CANVIADA_O_PERDUDA '+i)
 check(db.execute("SELECT n FROM inventari WHERE base='web_dev' AND taula='fact_rels'").fetchone()==db.execute("SELECT COUNT(*) FROM files WHERE base='web_dev' AND taula='fact_rels'").fetchone(),'FALTA_FACT_RELS')
 bridges=defaultdict(list)
 for raw, in db.execute("SELECT dades FROM files WHERE base='web_dev' AND taula='fact_rels'"):
  row=json.loads(raw);bridges[row['SIF_UUID_FACTURA']].append(row)
 pins={};bridge_jobs=[]; known=set()
 for k,raw in db.execute("SELECT clau,dades FROM files WHERE base='gestio' AND taula='factures'"):
  r=json.loads(raw);i=r['id'];u=cover.get(i);known.add(i)
  dest=get(db,'gestio_dev','factures',k) if ('factures',k) not in accepted else r
  if not dest:problem('FALTA_GESTIO',invoice=i,source=digest(r));continue
  if not all(same(k,r[k],dest[k]) for k in ('import','cif','entitat','any','tipus','E_FACT')):
   problem('FACTURA_DIVERGENT',invoice=i);continue
  if not get(prev,'gestio','factures',k) and get(db,'gestio_dev','factures',k) and fields('factures',r)!=fields('factures',dest):
   problem('COLLISIO_FACTURA_DEV',invoice=i);continue
  pins[i]=dest
  if not u:
   if r['any']=='2015' and r['entitat'].upper()=='SL':
    problem('EXCLOSA_SL',invoice=i);continue
   if i not in billing:
    problem('FALTA_EVIDENCIA_FACTURA',invoice=i,source=digest(r));continue
   check(fields('factures',r)==fields('factures',dest),'FACTURA_DIVERGENT')
   ev=billing[i];members={positive(x):student(x) for x in ev['students']}
   check(all(members.values()),'MATRICULA_ABSENT')
   job('INVOICE',payload=invoice(r,ev,members),source=r,students=list(members.values()),proof=ev['proof'],rectifies=ev.get('rectifies',[]))
  links=bridges.get(u,[])
  if links:
   if len(links)!=1 or links[0]['FACTURA_RELACIONADA']!=dest['factura_relacionada']:problem('PONT_DIVERGENT',invoice=i)
  elif int(dest['factura_relacionada'] or 0)>0:
   ev=e.get('bridges',{}).get(i)
   if not ev:problem('PONT_PENDENT',invoice=i,family=dest['factura_relacionada']);continue
   proof(ev)
   check(ev['family']==int(dest['factura_relacionada']) and ev['uuid']==u,'PONT_CANVIAT')
   bridge_jobs.append(dict(source=dest,uuid=u,proof=ev['proof'],document=ev['document'],method=ev['method']))
 for i in cover.keys()-known:problem('COBERTURA_ORFENA',invoice=i)
 for u in bridges.keys()-set(cover.values()):problem('PONT_FORA_COHORT',uuid=u)
 jobs.sort(key=lambda j: 2 if j['kind']=='INVOICE' and j['rectifies'] else 1 if j['kind']=='INVOICE' else 0)
 for x in bridge_jobs:job('BRIDGE',**x)
 refs=set()
 for event in events:
  financial(event)
  name=(event['kind'],event['ref']);check(name not in refs,'REFERENCIA_REPETIDA');refs.add(name)
  ids={positive(event[x]) for x in ('origin','target') if x in event}|{positive(p['student']) for p in event.get('parts',[])}
  members=[student(i) for i in sorted(ids)];check(all(members),'MATRICULA')
  docs={str(positive(x['invoice'])) for x in event.get('parts',[])}|{str(positive(event[x])) for x in ('original','rectifier') if x in event}
  check(docs<=pins.keys(),'DOCUMENT_NO_ACREDITAT')
  check(all(i in cover or i in billing for i in docs),'DOCUMENT_SENSE_COBERTURA')
  job('EVENT',event=event,students=members,sources=[pins[i] for i in sorted(docs)])
 issues.close()
 with open(out/'index.csv','x',newline='') as idx:
  writer=csv.writer(idx);writer.writerow(['line','kind','target','key'])
  for n,j in enumerate(jobs,1):
   writer.writerow([n,j.get('event',{}).get('kind',j['kind']),j.get('items',[{}])[0].get('table',''),j['id']])
 with open(out/'plan.jsonl','x') as f:
  for j in jobs:f.write(encode(j)+'\n')
 summary=dict(jobs=dict(Counter(j['kind'] for j in jobs)),review=dict(stats),sha256=hashlib.sha256((out/'plan.jsonl').read_bytes()).hexdigest())
 (out/'resum.json').write_text(encode(summary));print(encode(summary))
if __name__=='__main__':plan(*sys.argv[1:])
