# Migracions incrementals 4 BD — lots reprenibles i dades no fiscals

**Font de veritat:** PR #1410, main fixat
`6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.  
**Responsabilitat:** estructura de WEB/GESTIO/INTRA/SIF i dades originals
no fiscals; històric econòmic **UC-011 PR #870**.  
**Estat real:** IMPLEMENTAT EN BRANCA, assaig sintètic local limitat;
NO PROVAT MySQL 8 amb dades reals, NO EXECUTAT al hosting, NO MERGED.

## 1. Contracte entre sistemes

L'inventari de camps i la correspondència de claus estan versionats a:
`scripts/migration/4bd-2026-10-29/uc011_handoff_nonfiscal_contract.json`.
No crear cap taula nova d'històric econòmic sense revisió conjunta
amb el responsable d'UC-011.

| Font històrica | Destí no fiscal | Clau preservada | Regla |
| --- | --- | --- | --- |
| gestio.inscripcions | web_dev.inscripcions | ID | matrícula original; IDPAG repetible en grup/pack |
| gestio.curs | web_dev.curs | ID_CURS | curs catàleg |
| gestio.cursos | web_dev.cursos | (id_Curs,ANY,MES,CURS) | edició acadèmica composta |
| gestio.packs | web_dev.packs | ID | pertinença original, sense inferir factura |
| gestio.respGrups | web_dev.respGrups | ID | grup, IDPAG compartible |
| intranet_prisma.motiu_canvi | intra_dev.motiu_canvi | ID | no inventar SIF_UUID_EVENT ni destí |
| gestio.factures, cobraments, dates_cobraments, bestretes, facts_rels | UC-011 | claus de les fonts | NO INSERT en aquest paquet |

Altres 63+14 taules de WEB/GESTIO i les 11 legacy d'INTRA
es governen pels manifests `manifest_incremental.json`,
`verified_pk_map.json` i els generadors privats. Queden excloses
les tres taules del llegat descartades, sense DROP a l'origen:
`calendari_moduls`, `model_calendaris`, `xerrades`.
`intranet_prisma.apartats_` també queda fora de les dades
de menú actiu.

### Política d'autoritat

- ID/PK absent a destí: candidat INSERT, només si no existeix
  una fila divergent i si el parent/integritat està verificat.
- ID present i tots els valors iguals després de conversió MySQL:
  no duplicar, registrar com ja present.
- ID present però qualsevol valor diferent: NO UPDATE, error
  `EXISTING_ROW_DIVERGENT`, lot sencer en ROLLBACK i revisió
  de qui és propietari del camp.
- **Bloqueig previ per taula:** els informes privats de generació
  indiquen `by_table[].changed_existing` (WEB/GESTIO) i
  `*:existing_conflict_review` (INTRA). Quan és superior a zero,
  els lots de la taula són `UNRESOLVED_TABLE_AUTHORITY_CONFLICTS`
  i **no s'apliquen**, encara que continguin altres PK absents.
  El manifest conserva el recompte i cada lot en verifica la
  coincidència amb l'índex global. Fins a decisió de l'autoritat
  de les dades, no existeix una opció automàtica per ometre'l.
- `inscripcions.TELEFON` pot haver estat anonimitzat a WEB_DEV:
  conservar autoritat de DEV, no reemplaçar per font.
- `motiu_canvi.ID_INSC_DESTI`, `SIF_UUID_EVENT` i altres camps
  nous no s'infereixen retrospectivament.
- ACL amb rols 10/11/12/72 no definits: bloquejar permís;
  passwords d'usuaris importats buits i valors de `params`
  desactivats fins a aprovació de l'entorn.

## 2. DDL preflight abans de qualsevol dada

**Només lectura**, en un clon descartable MySQL 8:
`scripts/migration/4bd-2026-10-29/00_prepostflight_readonly.sql`
i les tres consultes de domini
`web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql`,
`gestio_dev/02_nonfiscal_integrity_prepostflight_readonly.sql`,
`intra_dev/10_nonfiscal_integrity_prepostflight_readonly.sql`.

- WEB: revisar 21 CREATE, 9 columnes i l'amplada del DNI;
  aplicar únicament els DDL canònics que realment faltin.
  SQL de 01 a 04 preparats; 05 triggers de snapshots i 06 índex
  de tarifes són fases REVIEW amb el seu DBA/owner.
  Els journals, quotes i outbox no s'omplen amb dades fictícies.
- GESTIO: només staging opcional `legacy_facts_rels_snapshot`,
  propietat de revisió UC-011, no és `web.fact_rels`.
  `gestio_dev.estat` és MyISAM al dump i no entra
  en transacció fins a conversió amb preflight i backup.
- INTRA: 17 taules actuals; revisar cinc CHECK físics i
  `ORIGEN_UPDATED_AT` de notificacions abans d'ALTER.
  UC130 proposa 10 CREATEs en fitxer separat, sense activar
  cap permís ni camp econòmic.
- SIF: 58/146 migracions registrades/canòniques, 88 sense
  entrada al ledger del dump, no necessàriament absents de DDL.
  Només `MigrationRunner` amb SHA/estat/guards després de
  provar cada DDL/trigger/FK. La nova correcció de vuit CHECK
  de dashboard és additiva, no implica importar dades històriques.
  `course_change_event` té divergència física: no aplicar
  cap ALTER per inferència. Les operacions fiscals UC-011 van
  separades.

## 3. Congelar i regenerar SQL privats

Per cada font verificar el SHA256 de
`scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json`.
Copiar fonts fora del repositori i del DocumentRoot (no pujar PII a Git).

```sh
python3 scripts/migration/4bd-2026-10-29/generate_private_commercial_delta.py \
  --source-gestio "/private/gestio (2).sql" \
  --web-dev "/private/web_dev (5).sql" \
  --gestio-dev "/private/gestio_dev (5).sql" \
  --out-private "/private/nonfiscal-input/comercial" \
  --confirm-private-output

python3 scripts/migration/4bd-2026-10-29/generate_private_intra_delta.py \
  --intranet-original "/private/intranet_prisma (3).sql" \
  --intra-dev "/private/intra_dev (2).sql" \
  --out-private "/private/nonfiscal-input/intra" \
  --confirm-private-output

python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode=prepare --private-sql-dir="/private/nonfiscal-input" \
  --out-private="/private/nonfiscal-batches-001" --batch-size=100
```

Cada generador escriu un report amb SHA256 **per SQL privat** i
SHA dels dumps originals. `prepare` rebutja tampering, orígens
diferents, SQL amb estructura no reconeguda, PK repetides i
taules de pagaments/factures o de runtime. Els lots JSONL privats
tenen nom determinista per taula, quantitat i SHA256; **no s'han
de versionar mai els JSONL**, perquè contenen les dades personals
del dump original.

## 4. Reconciliació d'enllaços acadèmics (només origen)

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_nonfiscal_source_lineage.py \
  --gestio="/private/gestio (2).sql" \
  --intranet="/private/intranet_prisma (3).sql" \
  --out-private="/private/lineage-20261029.json"
```

Guarda només SHA de fonts i comptadors:
matrícules amb edició composta candidata absent, packs amb
curs catàleg candidat absent, responsables de grup sense
IDPAG en matrícules, baixes amb motiu absent, i
`motiu_canvi.ID_INSC` sense inscripció font candidata.
Un enllaç candidat absent és **REVIEW**, no un
pagament/devolució/factura ni una alta fiscal.
Amb les fonts i destins en servidors diferents, no usar JOIN
físic entre BDs; fer conciliació offline privada.

### Verificar físicament el contracte UC011 contra els dumps (offline)

El verificador `verify_uc011_handoff_schema.py` comprova els SHA-256
de les quatre fonts originals/destí i només extreu els noms de
taules, camps i PK del DDL. Compara els camps de l'intercanvi
amb `uc011_handoff_nonfiscal_contract.json`. No llegeix
registres personals ni certifica la conciliació de factures.
`gestio.facts_rels` no declara PK en l'origen i queda en
`UC011_LINK_SOURCE_PK_NOT_DECLARED` (font sense files).

```sh
python3 scripts/migration/4bd-2026-10-29/verify_uc011_handoff_schema.py \
  --gestio="/private/gestio (2).sql" \
  --intranet-prisma="/private/intranet_prisma (3).sql" \
  --web-dev="/private/web_dev (5).sql" \
  --intra-dev="/private/intra_dev (2).sql" \
  --out-private="/private/uc011-handoff-schema-proof.json"
```

El resultat es guarda en un fitxer privat amb SHA, codis de revisió
i incidències de DDL, sense dades de matrícula. Un camp o una clau
diferent bloqueja el contracte i exigeix revisió; un resultat
`SOURCE_SCHEMA_PRESERVED_NOT_FISCAL_PROOF` continua sense
autoritzar cap migració fiscal.

## 5. Assaig de lots i represa — NO executar a DEV fins a GO

Prerequisits: clon MySQL 8 descartable, backup-restauració
verificats, aturar tots els escriptors WEB/INTRA, permisos,
registre d'auditoria i validació de dades amb el mateix tall
físic d'origen. El runner **no** modifica configuració global
de MySQL ni pot obrir `sif_dev`.

En una fase posterior aprovada, amb variables d'entorn privades
`PRISMA_MIGRATION_DB_HOST`, `_PORT`, `_USER`,
`_PASSWORD`, `PRISMA_MIGRATION_DEV_APPROVED=YES`,
`PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES`,
PyMySQL instal·lat i operador autoritzat:

```sh
python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode=apply --bundle=/private/nonfiscal-batches-001 \
  --execute --confirm=APPLY_REVIEWED_NONFISCAL_DEV_BATCHES \
  --max-batches=10

python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode=verify --bundle=/private/nonfiscal-batches-001
```

Cada lot:
1. Verifica HASH individual, files esperades i estat privat del journal.
2. Comprova DB, modes SQL estrictes, FKs, motor InnoDB, PK
   física exacta, columnes del destí i GET_LOCK exclusiu.
3. Dins transacció, SELECT per PK amb FOR UPDATE; compara
   totes les columnes font presents sense assumir que
   les addicionals de destí es poden inventar.
4. INSERT parametritzat de PK absent, SELECT posterior per
   verificar la fila escrita; commit si tot el lot coincideix.
5. En error, ROLLBACK de tot el lot; journal privat amb
   codi i taula, **sense valors personals ni SQL**.
6. En reprendre, els lots de journal COMMITTED es tornen
   a verificar i els següents es processen. Un COMMIT
   sense anotació després de caiguda es detecta per PK
   i valors existents, sense una segona inserció.
7. Postflight per taula; segona passada ha de donar
   0 inserts, 0 missing i 0 conflictes abans d'acceptació.

Les files amb dates zero, conversió de tipus o col·lació
ambigua, motors MyISAM i les claus no declarades
(`reptes_enquestes`, `informe_tutor`) són NO-GO del
subconjunt fins a MySQL8 de prova i decisió DBA.

## 6. Frontera i dependències de la UC-011

La PR #1410 **no crea noves taules d'històric econòmic**.
La PR #870 rep l'extracció de:
`gestio.inscripcions.ID`, `IDPAG`, `FACTURA_RELACIONADA`,
edició `ANY/MES/CURS`, `curs.ID_CURS`,
`cursos.(id_Curs,ANY,MES,CURS)`, `packs.ID`,
`respGrups.ID`, baixa i `intra.motiu_canvi.ID`.
També es custodien separadament les fonts originals
`gestio.factures`, `cobraments`, `dates_cobraments`,
`bestretes`, `facts_rels` per al reconciliador #870.

SQL SELECT-only per a CSV privats, sense registre fiscal escrit:
`uc011_source_legacy_web_export_readonly.sql` i
`uc011_source_intranet_changes_export_readonly.sql`.
El paquet UC-011 de #870 té quatre CSV addicionals
(`legacy`, `sif`, `claims`, `relations`) que han
d'estar al **mateix tall consistent**; en absència de claim,
no es crea un `UUID_FACTURA` per número aparent.
El pacte fiscal del segon fil és independent.

## 7. Cobertura de codi vs validació d'entorn

| Component | Implementat a PR #1410 | Pendent de qualificació |
| --- | --- | --- |
| DDL WEB + INTRA + GESTIO | Scripts canònics i candidats preparats | MySQL8, idempotència DDL, índex/FK/trigger |
| DDL SIF | Catàleg 146 + guards i 8 CHECK | Ledger real, dependències UC-010/UC-011 i MySQL8 |
| Dades WEB/GESTIO | Generador PK absent, SHA per fitxer | Conversió materials, autoritat de divergències |
| Dades INTRA | Generador de dades i ACL separades | Dates zero, permisos/roles, login DEV |
| Lots no fiscals | Prepare/apply/verify, journal, ROLLBACK | Integració amb MySQL8, concurrència i hosting |
| Handoff UC011 | Contracte JSON i SELECT tècnics | Conciliació fiscal per document a #870 |

**Cap dels elements anteriors no ha estat executat contra
les bases reals, ni integrat a main.** No hi ha GO fiscal
ni operatiu per dades originals fins a l'assaig.
