# Postflight de referències: originals, exports actuals i FK declarades

Complement de la candidata #1410. No substitueix els comparadors de còpia,
`MigrationRunner`, la reconciliació UC011 ni els autoritzadors INTRA. Les proves
són locals; no s'ha executat SQL a DEV/producció o activat cap circuit fiscal.

## Instruments reutilitzats i cobertura

| Instrument | Responsabilitat | Límit |
| --- | --- | --- |
| `reconcile_nonfiscal_source_lineage.build()` | Comptadors acadèmics, CURS/cursos, PACK/GRUP, preus, IDPAG i motiu de canvi | Relacions candidates o joins de PHP; no inventaria FK físiques ni prova autoritat econòmica. |
| `audit_existing_bridges.audit()` | Parelles de grup/UUID i referències `INSCRIPCIO` explícites WEB/SIF; política3 afegeix candidats `ENROLLMENT` del lector econòmic, separadament | No infereix dret per grup, equivalència global de discriminadors o totes les equivalències de tipus/col·lació MySQL. |
| `dump_column_types()` | Cobertura física de taules/columnes als CREATE dels exports phpMyAdmin | No és un parser de FK ni una prova de l'estat actual del servidor. |
| `reconcile_current_references.py` | Composició dels instruments anteriors amb originals pinats i exports actuals amb SHA externs | No nou detector/parser ni connexió. Report agregat de revisió; no GO. |
| `02_declared_fk_orphan_queries_readonly.sql` | Enumeració de FK reals de la BD seleccionada i preparació de SELECT de recompte | No executa els SELECT generats. Fora d'esquema, MATCH desconegut o truncació requereixen revisió. |
| `collect_declared_fk_orphans.py` (continuació11) | Reutilitza el SQL anterior i el tokenizer existent per recollir els COUNT amb esquema/UUID i catàlegs abans/després | Només FK visibles; visibilitat de tot l'esquema no certificada i quiescència declarada. No s'executa des del preparador offline. |

[Contracte del collector, ús en laboratori i límits del rebut](MIGRACIO-POSTFLIGHT-FK-RECOLLIDA-2026-10-29.md).
La continuació11 resol la manca d'un recollidor de resultats, no la manca d'un
postflight actual a les BD reals: aquells recomptes continuen pendents.

Les referències PHP acreditades tenen fitxer, línies, anchor i SHA al
[`reference_relationship_evidence.json`](../../scripts/migration/4bd-2026-10-29/reference_relationship_evidence.json).
El compositor rebutja deriva d'aquelles fonts. Es distingeixen:

- `PHP_REFERENCE_DIAGNOSTIC`: join `inscripcions → curs` per ANY/MES/CURS,
  inclosa l'ambigüitat, i `recent_titulat.ID_INSC → inscripcions.ID`.
- `EXPLICIT_REFERENCE_NOT_PHYSICAL_FK_INVENTORY`: UUID i matrícules explicitades
  als models de relació SIF revisats, sense convertir el grup en propietari.
- `CANDIDATE_RELATION_DIAGNOSTIC`: altres vincles del diagnòstic acadèmic
  existent, inclòs el model independent `cursos`. No es promocionen a FK.
- `DECLARED_PHYSICAL_FOREIGN_KEY`: exclusivament els objectes retornats pel
  catàleg `information_schema` a la BD efectivament seleccionada.

La [continuació12 del lector ENROLLMENT](MIGRACIO-ENROLLMENT-REFERENCIES-LECTOR-2026-10-29.md)
afegeix `READER_CANDIDATE_REFERENCE_ONLY` amb proves del repositori i servei
PHP existents. Conserva els comptadors INSCRIPCIO; emet per separat candidats,
IDs vàlids, coincidències, absents i revisions. Els tags amb espais queden en
revisió sense coincidència d'ID inferida. La política2 anterior continuava
sense avaluar ENROLLMENT; la política3 supera només aquella manca de cobertura.
No canvia cap writer, criteri UC011 o autorització de consulta de factures.

Els comptadors acadèmics conserven les claus literals del diagnòstic existent;
no simulen totes les conversions de tipus o equivalències de col·lació de
MySQL. Un candidat absent o ambigu és una revisió, no una FK trencada demostrada.

L'auditor de ponts existent té ara política de comparació2: només els IDs de
matrícula explícits s'interpreten com a enters positius canònics de64bits,
igual que el lector PHP acreditat. `SOURCE_ID='123'` i l'ID numèric123 poden
coincidir; `'00123'`, zero, negatius, fraccions, booleans o textos no numèrics
generen `INVALID_SOURCE_ID_REVIEW`, separat d'una matrícula vàlida però absent.
No es normalitzen UUID, IDPAG, grups o IDs VARCHAR de curs. Això supera les
falses absències de l'auditor antic per diferència literal enter/text; no és
una resolució fiscal, i els informes antics conserven la política del seu tall.

## Composició offline executable

Els originals són els dumps pinats `legacy_gestio` i `intranet_original`.
WEB i INTRA actuals necessiten SHA explícits; SIF és opcional i també necessita
un SHA extern. No es reutilitza el pin del destí inicial per presentar un export
nou com si fos el mateix snapshot. Les entrades són exports SQL phpMyAdmin amb
CREATE i dades, fora del checkout i del DocumentRoot.
SIF també pot ser un ZIP amb un únic membre SQL: el lector de ZIP i el parser
de columnes existents es componen sense extracció o segon parser. El SHA esperat
és el del ZIP aportat; no s'infereix identitat binària amb el SQL descomprimit.

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_current_references.py \
  --legacy-gestio /privat/originals/gestio.sql \
  --intranet-original /privat/originals/intranet.sql \
  --web-dev /privat/exports/web-actual.sql --web-dev-sha256 SHA_WEB_REVISAT \
  --intra-dev /privat/exports/intra-actual.sql --intra-dev-sha256 SHA_INTRA_REVISAT \
  --sif-dev /privat/exports/sif-actual.sql --sif-dev-sha256 SHA_SIF_REVISAT \
  --out-private /privat/revisio-referencies-nova.json
```

La sortida nova és0600 i no se sobreescriu. El report publica només agregats,
fonts tècniques i SHA: no noms, DNI, UUID de documents, PK o camins privats.
Els inputs i el codi es tornen a comprovar al final per detectar deriva.

Cal cobertura CREATE de totes les taules/columnes que els builders necessiten.
El mateix pass de metadades valida els headers INSERT amb la gramàtica
existent: una columna requerida omesa no es pot interpretar silenciosament
com NULL/default. Les proves PHP es comproven de nou després de les lectures.
Una taula buida amb DDL complet és diferent d'una taula absent de l'export:
l'absència bloqueja, mentre que el buit conserva comptadors zero i revisió
obligatòria. Menys anomalies després d'una còpia podria ser conseqüència de
files perdudes: cal la conciliació separada de totes les projeccions copiables.

`reused_aggregate_reports` conserva els tres resultats interns sense reexecutar
builders. Les seves keys/status històriques no són autoritat sobre el paper
d'un snapshot; els papers i SHA actuals figuren als camps superiors del report.
Això permet al preparador conservar els fitxers agregats anteriors sense tornar
a llegir les dades per cada consumidor.

Exit0 només significa diagnòstic produït; sempre es mantenen
`review_required=true`, `application_allowed=false` i
`full_reference_orphan_postflight_complete=false`. Sense SIF, els ponts SIF
queden `NOT_ASSESSED`, no zero. No es prova frescor d'exports, UUID de servidor,
consistència temporal entre màquines o conciliació de materials UC011.

## FK físiques: diagnòstic SELECT-only per phpMyAdmin

[`02_declared_fk_orphan_queries_readonly.sql`](../../scripts/migration/4bd-2026-10-29/02_declared_fk_orphan_queries_readonly.sql)
conté dos SELECT, cap PREPARE, EXECUTE, SET, DDL o DML. El segon genera una fila
per FK declarada a la BD seleccionada. Aquesta preparació no executa els
recomptes ni certifica que la BD no tingui orfes.
La selecció d'esquema i els joins de metadades usen comparació binària dels
identificadors, per distingir esquemes que difereixin només en majúscules.

Per a una FK composta, totes les columnes filles han de ser no NULL abans
d'exigir parella al pare (`MATCH SIMPLE`). El recompte utilitza `NOT EXISTS`,
per tant no multiplica una fila per coincidències de JOIN. Els identificadors
es citen i escapen; el nom de constraint s'emet com a literal hexadecimal.

El generador comprova els bytes necessaris contra `group_concat_max_len`.
Si s'hauria truncat un predicat, retorna `CONCAT_LIMIT_REVIEW` i SQL NULL.
Una referència a un altre esquema retorna `OUTSIDE_SELECTED_SCHEMA_REVIEW` i
SQL NULL: no prepara lectures inter-BD implícites. Cal revisar aquests casos
abans d'una altra consulta controlada. Zero FK enumerades és només inventari
zero: no equival a zero orfes o a cobertura de les relacions de PHP/serveis.

L'execució futura dels SELECT retornats és un pas separat, amb selecció d'entorn,
usuari de lectura, snapshot coherent i evidència dels resultats. En aquest
encàrrec només s'han assajat amb dades sintètiques en nous `migration_lab_*`.

## Proves locals i pendents

Els casos sintètics proven cobertura parcial refusada, taules buides sense GO,
SHA i evidència PHP divergents, canvi d'input durant la comparació, candidats
ambigus i auditoria de ponts existent sense exposar valors. MySQL8.0.40 prova
FK composta, una fila realment òrfena, NULL parcial, límit de concatenació i
referència fora d'esquema. Cap reparació, SQL a BD reals, permisos, factura,
pagament, hash fiscal o registre de ledger.

Continuen pendents els resultats físics reals de FK, l'inventari complet de
referències lògiques, la frescor/consistència dels exports i els postflights dels
consumidors. Les anomalies detectades només generen revisió; no autoritzen
esborrat, correcció automàtica o qualificació comercial/fiscal.
