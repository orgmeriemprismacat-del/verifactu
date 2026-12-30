"""Informe privat de totes les claus dels dos talls. Cap feina d'escriptura remota."""
from collections import Counter
import csv, json, sys
from pathlib import Path
from pla import dbopen, routes, same, check

def changes(a,b):
    if a==b:return 'igual',()
    if a is None:return 'alta',()
    if b is None:return 'baixa',()
    x,y=json.loads(a),json.loads(b)
    cols=tuple(sorted(k for k in x.keys()|y.keys() if k not in x or k not in y or not same(k,x[k],y[k])))
    return ('modificada' if cols else 'igual'),cols

def audit(prev,current,dest):
    old,new=dbopen(prev),dbopen(current)
    report=Path(dest)
    report.mkdir(mode=0o700)
    def read(c,b,t):
        count=c.execute('SELECT n FROM inventari WHERE base=? AND taula=?',(b,t)).fetchone()
        data=dict(c.execute('SELECT clau,dades FROM files WHERE base=? AND taula=?',(b,t)))
        check(count and len(data)==count[0],f'FALTA_TALL {b} {t}')
        return data
    with (report/'resum.csv').open('x',newline='') as f,(report/'claus.jsonl').open('x') as detail:
        w=csv.writer(f)
        w.writerow(['taula','desti','altes_origen','modificades_origen','baixes_origen','altes_dev','modificades_dev','baixes_dev','exclusives_dev','coincidencies_noves_pk','camps_origen','camps_dev'])
        for t,m in routes.items():
            b=m['dest']
            if b=='revisio' or t in ('params','intranet'):continue
            a,z=read(old,'gestio',t),read(new,'gestio',t)
            d,e=read(old,b,t),read(new,b,t)
            src,dev,cs,cd=Counter(),Counter(),Counter(),Counter()
            collisions=0
            for key in sorted(a.keys()|z.keys()|d.keys()|e.keys()):
                s,x=changes(a.get(key),z.get(key))
                v,y=changes(d.get(key),e.get(key))
                src[s]+=1;dev[v]+=1;cs.update(x);cd.update(y)
                collision=s=='alta' and key in e
                collisions+=collision
                if s!=v or s!='igual' or (key in e and key not in z):
                    detail.write(json.dumps(dict(table=t,key=key,source=s,dev=v,fields=x,dev_fields=y,dev_only=key in e and key not in z,collision=collision))+'\n')
            w.writerow([t,b,*[c[k] for c in (src,dev) for k in ('alta','modificada','baixa')],len(e.keys()-z.keys()),collisions,json.dumps(cs),json.dumps(cd)])
            del a,z,d,e
    with (report/'estructura.csv').open('x',newline='') as f:
        w=csv.writer(f);w.writerow(['base','taula','abans','ara'])
        before,after=({(b,t):n for b,t,n in c.execute('SELECT * FROM inventari')} for c in (old,new))
        for b,t in sorted(before.keys()|after.keys()):w.writerow([b,t,before.get((b,t)),after.get((b,t))])
    oc,nc=(dict(c.execute('SELECT id,uuid FROM cobertura')) for c in (old,new))
    with (report/'cobertura.csv').open('x',newline='') as f:
        w=csv.writer(f);w.writerow(['id','canvi'])
        for i in sorted(oc.keys()|nc.keys()):
            if oc.get(i)!=nc.get(i):w.writerow([i,'NOVA' if i not in oc else 'PERDUDA' if i not in nc else 'UUID_DIFERENT'])
    old.close();new.close()
if __name__=='__main__':audit(*sys.argv[1:])
