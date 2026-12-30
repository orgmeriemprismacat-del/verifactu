"""Pressupost de temps local a partir de durades mesurades, sense connexions."""
import argparse
import csv
import json
import math
from collections import Counter
from decimal import Decimal
from pathlib import Path

def minutes(value):
    v=Decimal(str(value))
    if not v.is_finite() or v<0:raise ValueError('Temps invàlid')
    return v

def estimate(counts,config):
    fixed=sum(minutes(config[k]) for k in ('backup','exports','preparacio','validacio','canvi','retorn'))
    if minutes(config['retorn'])<=0:raise ValueError('Falta reserva de retorn')
    rows={}
    for kind,n in counts.items():
        p=config['mostres'].get(kind)
        if not p or type(p['lot'])!=int or p['lot']<=0:raise ValueError('Falta mostra de '+kind)
        seconds=minutes(p['comprova_s'])+minutes(p['aplica_s'])+minutes(p['espera_s'])
        if min(minutes(p['aplica_s']),minutes(p['comprova_s']))<=0:raise ValueError('Mostra incompleta')
        rows[kind]=math.ceil(n/p['lot'])*seconds/60
    total=math.ceil(fixed+sum(rows.values())*(1+minutes(config['marge_pct'])/100))
    return dict(minuts_amb_reserva=total,lliures=1439-total,
                per_tipus_min={k:round(float(v),2) for k,v in rows.items()},
                limit_inici_retorn_min=1439-math.ceil(minutes(config['retorn'])))
if __name__=='__main__':
    ap=argparse.ArgumentParser(description=__doc__)
    ap.add_argument('index',type=Path)
    ap.add_argument('config',type=Path)
    args=ap.parse_args()
    with args.index.open(encoding='utf-8') as f:
        counts=Counter(r['kind']+('/'+r['target'] if r['target'] else '') for r in csv.DictReader(f))
    print(json.dumps(estimate(counts,json.loads(args.config.read_text())),indent=2))
