# Migració guiada per decisions, taules i camps — 29/10/2026

**Tall de classificació; procediment operatiu SUPERAT PARCIALMENT pel [consolidat08](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).** Les xifres i refs següents són d'aquest tall anterior. La ref propietària revisada335c85c7 ja implementa R/payment_date/identity-first; no implica integració a main ni gates materials resolts. La via actual no genera ACL duplicades ni aplica SQL SIF autònom.

**Tall de #1410:** primer s'ha fixat la classificació d'origen/destí amb les
decisions i el codi; després s'han ajustat còpia, estructura i scripts complexos.
[Matriu de les 95 taules](MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md) ·
[JSON amb els 903 camps](../../scripts/migration/4bd-2026-10-29/table_migration_plan.json).
Aquesta és la referència de classificació; els dossiers de65/83/146 proves són fotografies
anteriors, sense qualificació retroactiva dels nous scripts.

> **Estat i límits actuals:** [no hi ha certificació global de completitud ni d'absència d'errors](MIGRACIO-ESTAT-I-LIMITS-2026-10-29.md).
> gestio.intranet queda fora; factures conserva pendents de conciliació material i integració del propietari.

## Què s'ha de copiar i què s'ha de transformar

| Classificació | Taules | Criteri comprovat |
|---|---:|---|
| COPY | 82 | Destí homònim aprovat, valors i PK originals; només files absents i conflictes en revisió |
| COPY_AND_DERIVE | 3 | `intranet_prisma.usuaris/apartats/funcionalitats`: conservar originals i derivar relacions RBAC |
| OWNER_HANDOFF | 1 | `gestio.factures`: còpia administrativa existent preservada; descomposició SIF sota l'adaptador UC011/#870 |
| REVIEW | 2 | `gestio.params`: secrets/configuració; `gestio.facts_rels`: sense PK física i buit al dump, no prova d'autoritat |
| EXCLUDE | 7 | Tres taules retirades de GESTIO, tres d'INTRA i gestio.intranet d'un altre circuit; custòdia original preservada |

**95/95 taules i 903/903 camps classificats**, sense destí/camp desconegut. Les
regles conserven grups de derivació i no converteixen una llista de camps en un
producte cartesià entre tots els destins. Les columnes noves de destí tenen política
de NULL/default, entrada externa obligatòria o runtime sense backfill. El compilador
rebutja camps sense regla, noms duplicats, proves inexistents i deriva dels SHA.

L'evidència es divideix en cinc components: acadèmic/comercial, econòmic, administratiu,
INTRA i continguts WEB. Cada taula inclou decisions, fitxers consumidors i connexions,
camps originals, correspondències i punts oberts. L'absència d'un consumidor literal
es documenta; no implica esborrar una taula o canviar-ne el mestre.

## Correccions respecte de les interpretacions anteriors

**Remuneració de col·laboradors.** La decisió de propietat del 11/10 defineix
`cobraments`, `dates_cobraments` i `bestretes` com administració de tutors/autors a
GESTIO. No són ingressos d'alumnes. El gate genèric anterior amagava 8 files absents
(3 liquidacions i 5 calendaris) i 5 divergències. Ara el generador i l'executor
exigeixen les columnes administratives exactes, PK original, InnoDB, cap trigger i
revisió de dades sensibles. Una taula del mateix nom amb UUID/AMOUNT es rebutja.
No es creen moviments, cobraments o factures a SIF.

**Inscripcions, CURS, PACK, GRUP i descomptes.** Els originals es conserven als models
WEB aprovats. El DDL promocional diu literalment «NO historic backfill»; els models
temporal, cupó acumulable i afiliació també prohibeixen reconstruir-los amb dades
actuals. No són quatre ETL històrics pendents d'omplir. Les proves originals suficients
s'han de revisar abans de qualificar una matrícula per als circuits nous.

El writer antic de PACK només guardava `PACK|id`; el writer actual congela ordinal,
base, descompte, percentatge i total. Cap PACK del dump té aquest conjunt modern
complet. La tarifa actual i el saldo d'una inscripció no permeten reconstruir-lo.
`TIPUS_DESC=4` tampoc distingeix automàticament afiliació i conveni USOC: el model
nou es conserva NULL per a història sense prova. No es creen quotes ni consentiments.

**Factures.** Els quatre CSV previs només transportaven identitat per conciliació.
El nou paquet material conserva els **24 camps originals de factures i els 10 de
relacions**, incloent `data_pagament` i `E_FACT`, i referencia els arguments exactes
`HistoricalInvoiceLegacyPayloadAdapter::prepare(invoice, links, evidence)`.
No s'ha creat un segon builder. `evidence` queda buit i els requisits d'emissor,
receptor, imports, línies, document i verificació original queden explícits per fila.
E_FACT no es converteix en «emesa abans de cobrament»; data_pagament no crea CHARGE.
La propagació de payment_date està implementada en la ref propietària335c85c7 revisada després; el camp original no es perd i la importació material continua bloquejada.

## Preparadors executables i sortides

| Eina | Funció i sortida |
|---|---|
| `build_table_migration_plan.py` | DDL efectiu + decisions/codi → pla de taules/camps; cap lectura de valors de files |
| `additive_schema_runner.py` | Pla/revisió/replay de DDL WEB/INTRA a partir de SQL canònic; cap ledger alternatiu |
| `prepare_gestio_estat_engine.py` | MyISAM→InnoDB només d'estat, preservant files, metadades i comptador |
| `prepare_idpag_sequence_schema.py` i `reconcile_idpag_highwater.py` | Prerequisit CREATE buit/CHECK/NONE/REVIEW i fase monòtona posterior, separades; cap ID reservat |
| Generadors directes + `nonfiscal_batch_runner.py` | Deltes privats, dry-run, bloqueig de divergències, transaccions, represa i readback |
| `export_intra_rbac_snapshot.py` | Dump del destí actual → 17 columnes tècniques de 7 relacions, SHA/prova de schema/PK, cap nom/password/configuració |
| `prepare_intra_rbac_backfill.py` | Generador existent de candidats RBAC: camps ROLS → relacions usuari/rol/permís; no és autoritzador runtime; SQL final manté ROLLBACK |
| `prepare_commercial_history_review.py` | Cohorts privats per IDs/IDPAG i requisits acreditats de PAY; sense preus, notes, marcadors o snapshots inventats |
| `prepare_uc011_material_handoff.py` | Lots privats amb arrays originals/evidència pendent per a l'adaptador UC011; repetir verifica exactament els mateixos bytes |

Tots els outputs amb identificadors o dades són fora del checkout i es creen
0600/0700. El preparador RBAC també rebutja sobreescriptura, camins dins Git i
sortides que apunten al mateix fitxer; stdout/error no publica recursos de persona.

## Ordre per preparar i aplicar posteriorment a DEV

Aquest encàrrec només ha executat preparació offline i proves a `migration_lab_*`.
Les ordres següents no autoritzen SQL al hosting.

1. Fixar la candidata, els sis dumps privats i el checkout revisat de #870. El pipeline
   valida SHA, les 95 taules i els 903 camps **abans de generar cap delta de files**.
   Si manca un camp o una evidència, s'atura abans de crear el paquet de dades.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --source-dir /privat/fonts --out-private /privat/lot-nou
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/fonts --uc011-owner-checkout /privat/checkout-uc011 \
  --out-private /privat/lot-nou
```

2. Revisar `table_migration_plan.json` del paquet. Contrastar l'estat actual del destí,
   backup/restauració, engines, columnes, índexs, FK i CHECK abans del DDL. Utilitzar els
   plans estructurals WEB/INTRA, conversió d'estat i CHECK IDPAG; UC130 és opcional i
   exigeix propietari/DBA. No importar un bootstrap sobre un destí ja poblat.
3. Fer dry-run complet de la còpia directa sobre clon. Revisar autoritat dels registres
   divergents; aplicar només taules revisades amb `--only-table`, conservar journal i
   verificar els valors/IDs. El paquet continua marcat parcial si altres taules són REVIEW.
4. Reexportar **el destí real després de la còpia** per a RBAC. El dump INTRA aportat
   encara és buit i el pipeline ho assenyala; no genera concessions sobre una base buida.

```sh
python3 scripts/migration/4bd-2026-10-29/export_intra_rbac_snapshot.py \
  --current-target-dump /privat/intra-actual.sql --expected-sha256 SHA_REVISAT \
  --out-private /privat/rbac-actual.json --private-report /privat/rbac-proveniencia.json
python3 scripts/migration/prepare_intra_rbac_backfill.py \
  --input /privat/rbac-actual.json --partial-known-only --report /privat/rbac-preview.json
```

5. Revisar els nou camps ACL anòmals i el significat de permisos; el rol 0 només es
   conserva si existeix al catàleg. L'emissió de SQL exigeix SHA i aprovacions semàntiques
   expresses; l'eina no aplica permisos ni substitueix el gestor de permisos.
6. Revisar els cohorts comercials d'origen/destí; conservar la còpia antiga i la seva
   traçabilitat. No emplenar les taules amb prohibició de backfill per fer-les coincidir
   amb la forma d'un writer modern. La reutilització operativa necessita prova original.
7. Passar `uc011_material_handoff/{evidence-required.json,items/*.jsonl}` i els CSV
   tècnics al propietari #870. Enriquir l'evidència amb custòdia autoritzada i executar
   els seus validators; cap importador/factura/pagament nou des de #1410.
8. SIF manté les 88 fases pendents inventariades: 30 exigeixen revisió, 22 contenen
   operacions prohibides en aquest encàrrec. El guard UUID conserva SQL/hashes originals;
   no executar-ho tot en bloc ni editar el ledger a mà. Postflight i prova funcional al
   hosting són posteriors, amb autorització específica.

## Resultats locals d'aquest tall

- Pla complet: 95 taules / 903 camps, 0 bloquejos de classificació física. Continuen
  les revisions de subscriptors absent i dos DDL opcionals/propietaris pendents.
- Paquet no fiscal: **3.059 candidates / 60 lots / 37 taules**, 16 dates zero fora
  del mode per defecte i **979 divergències actives** mantingudes sense sobreescriptura.
- Incremental amb 81 files preexistents de mostra: **2.815 inserides i verificades**
  de 23 taules; interrupció/represa. 244 candidates de taules amb conflictes no aplicades.
- Material UC011: **64.472 elements / 645 lots**, 24 + 10 camps originals, 0 relacions
  originals al dump, totes les files no elegibles. Repetició amb mateix SHA verificada.
- Cohorts comercials: **3.037** matrícules a l'origen i **3.014** al WEB, sempre sense
  qualificació operativa. PACK: 679/661; GRUP: 1.323/1.319; temporals: 254/254;
  TIPUS_DESC=4: 781/780. Cap conjunt de marcadors monetaris PACK modern complet.
- INTRA separat continua provat: 1.893 files per defecte o 1.896 preservant dates zero;
  737 relacions RBAC candidates, 9 camps anòmals, cap permís activat.
- **200 proves locals correctes:** 164 unittest 4bd, 6 ledger, 13 RBAC i 17 PHP/MySQL.
  Estructures i dades només en clons MySQL 8.4.13 sense xarxa. El codi propietari de
  #870 s'ha comprovat també sobre un argument material sense evidència: el rebutja.

## Dependències de consumidor que no es resolen copiant més taules

`intranet/Intranet.php` encara usa la connexió WEB per aobservacions, mailing_trobades
i suspesos malgrat la propietat GESTIO. Cal separar connexió/consultes al cutover,
inclòs el JOIN amb cursos; no duplicar les taules de nou a WEB. El portal tutor no
té PHP promogut a la carpeta final: els consumidors originals no s'han presentat com
codi desplegable. Aobservacions.dni de 10 caràcters i suspesos.codicurs de 13 tenen
riscos de compatibilitat futura explicitats, sense una ampliació funcional inventada.

Mailing només té id/nom/mail/usuari: no acredita consentiment ni permet fabricar
subscriptors. La taula subscriptors que escriu un endpoint no té DDL acreditat. Els
callbacks legacy de factures també continuen dependència de cutover WEB→PAY/SIF.

**Preparació implementada i provada localment; migració real i desplegament NO executats.**
Les dades divergents, la semàntica ACL, la prova comercial/fiscal i els consumidors
pendents no queden aprovats pel recompte de proves.
