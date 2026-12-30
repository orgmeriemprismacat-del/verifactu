"""Construeix relacions de treball i cues locals. Llegeix la fotografia en mode ro."""
from pla import *
def report(src,path):
 dest=Path(path)
 if dest.exists():raise FileExistsError(path)
 db=sqlite3.connect(dest,uri=True)
 db.execute('ATTACH ? as tall',(Path(src).resolve().as_uri()+'?mode=ro',))
 db.executescript("""
 BEGIN;
 CREATE TABLE mat AS SELECT json_extract(dades,'$.ID') id, NULLIF(json_extract(dades,'$.IDPAG'),'0') idpag,
 NULLIF(json_extract(dades,'$.FACTURA_RELACIONADA'),'0') familia,json_extract(dades,'$.TIPUS_INSC') tipus,
 json_extract(dades,'$.TIPUS_DESC') descompte,json_extract(dades,'$.FRACCIONAT') fraccionat,
 json_extract(dades,'$.A_PAGAR') net,json_extract(dades,'$.PAGAMENT') pagat,
 json_extract(dades,'$.DATA_BAIXA') baixa, json_extract(dades,'$.CURS') curs,json_extract(dades,'$.ANY') any_curs,json_extract(dades,'$.MES') mes
 FROM tall.files WHERE base='gestio' AND taula='inscripcions';
 CREATE UNIQUE INDEX m ON mat(id);
 CREATE INDEX mf ON mat(familia);
 CREATE TABLE responsables AS SELECT json_extract(dades,'$.IDPAG') idpag, json_extract(dades,'$.ID') id FROM tall.files WHERE base='gestio' AND taula='respGrups';
 CREATE INDEX rp ON responsables(idpag);
 CREATE TABLE grups AS SELECT idpag,count(*) membres,count(distinct familia) families,
 (SELECT count(*) FROM responsables r WHERE r.idpag=m.idpag) pagadors
 FROM mat m WHERE idpag IS NOT NULL GROUP BY idpag;
 CREATE TABLE documents AS SELECT json_extract(s.dades,'$.id') id, json_extract(s.dades,'$.factura_relacionada') familia,
 json_extract(g.dades,'$.factura_relacionada') familia_dev, json_extract(s.dades,'$.tipus') serie,
 json_extract(s.dades,'$.num_comanda') comanda, json_extract(s.dades,'$.data_pagament') data_pagament,
 json_extract(s.dades,'$.import') import_font, json_extract(g.dades,'$.import') import_dev,
 c.uuid FROM tall.files s LEFT JOIN tall.files g ON g.base='gestio_dev' AND g.taula='factures' AND s.clau=g.clau
 LEFT JOIN tall.cobertura c ON c.id=json_extract(s.dades,'$.id') WHERE s.base='gestio' AND s.taula='factures';
 CREATE UNIQUE INDEX df ON documents(id);
 CREATE INDEX dff ON documents(familia);
 CREATE TABLE ponts AS SELECT json_extract(dades,'$.SIF_UUID_FACTURA') uuid,json_extract(dades,'$.FACTURA_RELACIONADA') familia,json_extract(dades,'$.SYNC_STATE') estat FROM tall.files WHERE base='web_dev' AND taula='fact_rels';
 CREATE INDEX pu ON ponts(uuid);
 CREATE TABLE conciliacio AS SELECT d.id,d.uuid,d.familia_dev,
 CASE WHEN d.uuid IS NULL THEN 'SENSE_COBERTURA'
 WHEN count(p.uuid)=0 THEN 'SENSE_PONT'
 WHEN count(p.uuid)>1 THEN 'MULTIPLE'
 WHEN d.familia_dev IS NOT p.familia THEN 'CONFLICTE'
 WHEN d.familia IS NOT p.familia THEN 'SEPARADA_DEV'
 ELSE 'COINCIDENT' END resultat
 FROM documents d LEFT JOIN ponts p ON p.uuid=d.uuid GROUP BY d.id;
 CREATE TABLE families AS SELECT m.familia,m.n matricules,m.g idpags,coalesce(d.n,0) documents
 FROM (SELECT familia,count(*) n,count(distinct idpag) g FROM mat WHERE familia IS NOT NULL GROUP BY familia) m
 LEFT JOIN (SELECT familia,count(*) n FROM documents GROUP BY familia) d ON d.familia=m.familia;
 CREATE TABLE candidats_c51 AS SELECT d.id,d.comanda,d.uuid,d.familia,m.id matricula,m.idpag,d.import_font,m.pagat,d.data_pagament
 FROM documents d JOIN mat m ON m.familia=d.familia WHERE d.data_pagament IS NOT NULL AND d.familia<>'0';
 CREATE TABLE baixes AS SELECT id,idpag,familia,baixa FROM mat WHERE baixa IS NOT NULL AND baixa NOT LIKE '0000%';
 CREATE TABLE negatius AS SELECT id,uuid,familia,serie,import_font FROM documents WHERE serie='R' OR CAST(import_font AS NUMERIC)<0;
 COMMIT;
 """)
 print(dict((t,db.execute('SELECT count(*) FROM '+t).fetchone()[0]) for t in ['mat','grups','documents','ponts','conciliacio','families','candidats_c51','baixes','negatius']))
 db.close()
if __name__=='__main__':report(*sys.argv[1:])
