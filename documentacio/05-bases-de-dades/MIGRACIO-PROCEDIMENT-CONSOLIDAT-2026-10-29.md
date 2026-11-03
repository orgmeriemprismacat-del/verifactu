# Procediment de migració consolidat després de l'auditoria

### 03/11/2026 — prova de completesa del paquet privat abans del dry-run

Comprovació addicional implementada al mateix preparador/repositori, sense
crear un runner alternatiu: [`verify_nonfiscal_batch_bundle.py`](../../../scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py).
Després de `prepare_four_db_migration.py --mode prepare` i abans de
`nonfiscal_batch_runner.py --mode dry-run`, verificar **el paquet sencer**
de dades no fiscals, no només un chunk seleccionat:

```sh
python3 scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py \
  --bundle /privat/preparacio-nova/batches
```

Opcionalment passar `--expected-manifest-sha256` extret del report
privat de la mateixa preparació per fixar la identitat exacta. L'eina
refusa lots omesos/renumerats, SHA manipulats, PK repetides, rangs de
recompte inconsistents, destinacions SIF/UC011, canvis de categoria
REVIEW i inconsistència dels conflictes existents. Només retorna
recomptes i codis tècnics; **sempre** `application_allowed=false`.
Codi 0 = integritat offline, **no** GO a MySQL.

[Contracte i proves](../../../documentacio/05-bases-de-dades/MIGRACIO-VERIFICACIO-COMPLETESA-LOTS-NOFISCALS-2026-11-03.md).
S'han executat 10 casos sintètics locals PASS amb helpers simulats
del runner; execució de la suite sobre tot el repo i CI pendent de
confirmació independent. L'aplicació a MySQL 8 descartable i
els bloquejos d'UC011/propietaris continuen pendents.



**Continuació 26 vigent (30/10):** [preparació unificada del handoff UC011](MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md). El preparador general reutilitza el productor dels cinc CSV dins scope=all, amb pins i comprovació del paquet final. Es conserven els quatre CSV d’identitat, material i perfil seleccionat. Dades en revisió; cap importació habilitada, SQL real, canvi de ledger, activació o merge.

**Antecedent25 (30/10; orquestració separada superada parcialment per C26):** [transport UC011 i revisió d’identitats](MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md). El preparador emet els cinc CSV i el manifest compatibles amb el lector existent, amb tots els literals conservats. Les 81 identitats no qualificades continuen en revisió; cap importació habilitada. Mateix MigrationRunner, ledger i 148 SQL. Cap SQL real, activació o merge.

**Antecedent24 (30/10; criteri de manifest superat parcialment per C25):** [contractes històrics UC011, postflight temporal INTRA i inventari de transformacions](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Cinc exports privats per al reconciliador existent, amb REVIEW sense manifest acceptat als casos no qualificats; ETL INTRA reutilitzat i permisos sense falsos recomptes d’origen. Els 148 SQL i el ledger es conserven. Cap SQL real, importació fiscal, activació o merge.

**Antecedent23 (30/10):** [lectures qualificades, represa ordinària dashboard i revisió de responsabilitats](MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Mateix MigrationRunner/ledger,148 SQL i plans88/89/90 conservats. Validació DDL/INSERT abans dels filtres, errors de lectura bloquejats i progrés físic qualificat abans del registre. Cap SQL a DEV, seeds, importació fiscal, activació o merge.

**Antecedent22 (30/10):** [guard de capacitat UC090 al runner ordinari, diagnòstic PACK i postflight WEB](MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md).148 SQL i plans88/89/90 conservats; mateix runner/ledger. La revisió de components PACK no modifica preus, marcadors o IDs. Només laboratori i fitxers privats; cap SQL real, seeds o activació.

**Antecedent21 (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

**Via vigent de preparació de #1410.** Aprovat reprendre-la amb «comença doncs»:
[EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08.md).
Reutilitza els instruments existents i en delimita la composició. No implica
migració real, activació, desplegament, merge ni certificació del paquet global.

**Antecedent20 (30/10):** el mateix MigrationRunner implementa el
prefix1–89: els88 pendents originals i una correcció additiva de capacitat UC090.
[Contractes, ERD, diferències, proves i dependències](MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md).
Les set substitucions de CHECK sobre dos noms estan autoritzades per EXEC20
només als laboratoris aïllats; el límit90 es rebutja abans de PDO. Les fonts146
anteriors, el ledger i els exports històrics es conserven. La qualificació tècnica
no resol divergències històriques, UC011, permisos o model de mailing, ni
acredita aplicació real. La modalitat per sobre14 continua bloquejant DEV.

**Antecedent19:** el mateix MigrationRunner prepara el prefix original
**1–37**; per sobre de14 només laboratoris aïllats. Els onze CREATE27–37
incorporen estructura sense backfill comercial o financer. El mateix ledger,
ordre i fonts immutables es conserven. Replay sense feina: dos plans globals
amb postflight de cada fitxer; controls complets abans dels canvis pendents.
El límit38 es rebutja abans de connectar. Resten51 fitxers per qualificar i
les substitucions de CHECK proposades encara no estan autoritzades.
[Contractes, consumidors, ERD i proves](MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md) ·
[Proposta limitada de CHECK](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md).
Aquest estat no acredita aplicació a DEV, importació UC011 o activació.

**Antecedent17, amb abast històric:** el mateix MigrationRunner prepara el prefix original
**1–20**, amb governança/declaracions/USOC buits i singleton inicial.
Per sobre de14 el destí és **exclusivament laboratori aïllat**, rebutjat abans
de connectar si és DEV. [Contracte del prefix](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md)
i [implementació/proves de transicions](MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md),
sota [EXEC17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md).
Només sis substitucions de cinc noms als passos15/16/18; cap DROP CHECK/TABLE.
Procedència segons ledger, vectors parcials del primer pendent i cossos/context
exactes. La finestra DROP/CREATE no és atòmica: absència d’un predecessor
registrat → revisió, sense avançar el ledger. Els previews futurs no autoritzen
fragments executables. El17 crea/verifica l’estructura del ledger de seeds
sense seeds; el20 prova zero efecte i omet l’UPDATE. Límit21 no qualificat.
Resten68 fitxers amb desenvolupament/qualificació pendent, no només desplegament.
Els talls15/16 i les seves proves es conserven com a antecedents amb els seus SHA.

Els quatre SQL autònoms anteriors es conserven com a antecedent, **fora del camí
d'aplicació**. Especialment al SIF, el DDL creat sense completar els fitxers
canònics deixa guards/ledger descoordinats. No executar després `migrate()` per
intentar reparar-ho ni escriure el ledger manualment. Si hi hagué aplicació
parcial, cal primer inventari de lectura del seu estat real.

## Matriu operativa única

| Fase | Eina / propietari | Entrada → resultat | Escriptures i límit |
| --- | --- | --- | --- |
| Classificació | `build_table_migration_plan.py`, decisions i components #1410 | Fonts pinades + DDL/codi → propietat de taules/camps | Offline; cobertura de classificació, no conciliació material. |
| Preparació | `prepare_four_db_migration.py` | Sis dumps pinats + ref propietària → deltes, lots, dossier de divergències, diagnòstics i plans privats | Offline, cap connexió; `application_allowed=false`. |
| Revisió material privada | `prepare_private_divergence_dossier.py` reutilitza captures i comparadors | PK conflictives i camps diferents d'origen/destí inicial → JSONL privat amb credencials redactades | No resol conflictes ni genera SQL corrector; configuració exclosa i manifest intacte. |
| Còpia administrativa de factures | `reconcile_administrative_invoice_history.py` reutilitza parser, PKmap,24 columnes i comparador exactes | Original pinat + export GESTIO amb SHA extern → agregats i índex privat dels casos | Només lectura de fitxers; no es reclassifica com a taula copiable ni s'importa/corregeix cap factura. |
| Estructura WEB/INTRA | `additive_schema_runner.py` i SQL canònics | Metadades actuals → pla físic revisable → aplicació/postflight | DDL explícit, fora de transaccions de lots; objectes divergents en revisió. |
| Estructura GESTIO | `prepare_gestio_estat_engine.py` | Pla actual d'`estat` → conversió InnoDB amb preservació | Només motor, dades/metadades preservades; dates zero revisades. |
| Prerequisit IDPAG | `prepare_idpag_sequence_schema.py` | Estat actual → CREATE_TABLE / ADD_SINGLETON_CHECK / NONE / REVIEW | Crea estructura buida si falta; cap inicialització/reserva. |
| Pla SIF | `sif_dev/prepare_pending_migrations.py` → `sif/scripts/plan-structure-migrations.php` | Pla offline existent + inspectors canònics → bloquejos coherents amb ledger/context | Planner de lectura; la modalitat executable següent és separada. No certifica tota la ruta. |
| Preflight ordinari del primer bloc SIF | `Uc010MigrationSafetyGuard`, invocat per runner i inspectors | Metadades/dades actuals → qualificació o bloqueig dels tres primers noms pendents | Conserva el contracte ordinari. No adopta pointer ni qualifica tots els pendents. |
| Prefix canònic SIF i identitat tècnica | `MigrationRunner::planStructurePrefix/migrateStructurePrefix` → `sif/scripts/apply-structure-migration-prefix.php` | Pla actual90 + revisió privada de fonts/context/ledger → prefix1–90 | Mateix lock/ledger; governança/declaracions buides i singleton inicial. El8 només claims tècnics;15/16/18 transicions exactes dels cinc noms aprovats, només laboratori. El17 no aplica seeds;20 sense UPDATE. Límit91 rebutjat; CHECKs atòmics sota EXEC20, capacitat89 i reconciliació additiva90; absència després de DROP TRIGGER en revisió. |
| Prova de conflictes inicials | `snapshot_conflict_resolution.py` + comparadors existents | Cinc dumps pinats + manifest immutable → revisió privada SHA → comprovació actual de totes les PK conflictives | SELECT a la mateixa connexió/lock/transacció; cap acceptació de divergències o modificació d'índex. |
| Còpia incremental | `generate_private_commercial_delta.py`, `generate_private_intra_delta.py` → `nonfiscal_batch_runner.py` | Deltes privats → dry-run/apply/verify amb represa | Només WEB/GESTIO/INTRA autoritzats. No sobreescriu mateixa PK divergent; SIF/factures/RBAC exclosos. |
| Efectes laterals de la còpia | Gate del mateix `nonfiscal_batch_runner.py` | Grants directes i catàleg actual, sota bloqueig de metadades → absència acreditada de triggers | En tots els modes MySQL i represa, abans d'INSERT i abans de finalitzar; desconegut o trigger present queda en revisió. Cap GRANT o canvi de triggers. |
| Preflight de la família outbox SIF | `WebInvoiceRelationOutboxMigrationGuard` reutilitzat per runner i inspectors | Primer fitxer pendent de la família i estat físic → controls seleccionats abans del DDL/no-op/registre | Cobreix els dos preludes i el fitxer històric; no acredita equivalència completa ni recuperació global. |
| Postflight de totes les projeccions copiables | `reconcile_current_copy_targets.py` reutilitza els dos generadors | Originals pinats + exports actuals amb SHA explícits → comparació de totes les files d'origen | Offline; inclou ALREADY_PRESENT fora dels lots. No prova frescor/servidor dels exports ni orfes/esquema/fiscalitat. |
| Referències i FK | `reconcile_current_references.py`, builders de lineage/ponts, SQL de FK i `collect_declared_fk_orphans.py` | Originals + exports actuals amb SHA → candidats/PHP/ponts; connexió dedicada SELECT-only → recompte de FK visibles vinculat a esquema/UUID/SHA | Preparador offline només emet requisits; recollida posterior separada. Quiescència declarada, visibilitat global no certificada. Cap acceptació global. |
| Finalització tècnica WEB | `finalize_web_data_migration.py` → verify existent + highwater existent | Paquet i procedència + verify fresc + pla revisat → mínim monòton IDPAG | Només INSERT monòton existent; no DDL, IDs nous o activació. Abast WEB_PACKAGE_ROWS_ONLY o paquet + conflictes WEB pinats revalidats; revisió global separada. |
| Permisos INTRA | `export_intra_rbac_snapshot.py` → `scripts/migration/prepare_intra_rbac_backfill.py` | Export fresc del destí postcòpia → candidats revisats | Única generació RBAC; significat dels permisos i grants existents revisats; SQL candidat conserva ROLLBACK. |
| Històric UC011 | CSV/material #1410 → eines propietàries #870; perfil126b afegeix handoff tècnic R | Fonts i proves → conciliació per SOURCE_ID/UUID; dos CSV exactes → builder/preview R propietaris invocats separadament | #1410 no importa ni duplica el writer o classificador; ready/eligible continuen false sense gates materials. |
| Postflight comercial PACK/GRUP/USOC | `prepare_commercial_history_review.py` | Fonts inicials pinades o export WEB amb SHA extern → candidats per matrícula i JSONL privat | Comprova també packs(ID_PACK,ID_CURS), cobertura DDL/INSERT i identitat; sense preus, marcadors, deduplicació, elegibilitat o backfill històric. |
| Descomposició condicional de rectificatives | Component econòmic + `data_transformations.json` → UC011 seleccionat126b | Claim canònic de la R + proves externes → contracte de4 camps de `factura_rectificacio` | `source_fields=[]`, `UC011_OWNER_REVIEW_ONLY`, `automatic_data_write=false`; cap original/mode/motiu inferit de grup o IDPAG. |
| Relacions de rectificatives existents | `prepare_uc011_existing_lineage_projection.py` reutilitza lector SIF i cobertura CREATE/INSERT existents | Snapshot SIF pinat → CSV tècnic4 camps + JSONL privat lossless | Preserva totes les files i multiplicitats; no canvia els quatre CSV previs ni el descriptor126b i no selecciona un consumidor nou. |
| Consumidors administratius GESTIO | Cinc mètodes existents d’`Intranet` → `AdministrativeGestioConnection` | Observacions i destinataris/estat de trobades → GESTIO; catàleg de trobades → WEB | Cinc operacions tancades, configuració DEV/TEST separada sense fallback; lector històric SELECT-only intacte. Provisionament i permisos pendents, sense SMTP activat. |
| Consumidors i sincronització | WEB/PAY, workers existents de relacions/resums i autoritzadors | Dades conciliades + contractes → verificació funcional | Fase pròpia: estructura/còpia no acrediten cutover o dret comercial. |
| Assaig de còpia amb destí complet dins l'abast | `test_full_existing_copy_mysql.py` reutilitza bootstrap, parsers i runner de lots existents | Totes les files inicials de23 taules sense conflictes → preservació abans/després de la còpia | Només laboratori; no restaura tota la BD ni triggers, no aplica taules divergents i no prova el DDL sobre tot el destí poblat. |
| Regressió del prefix14 SIF | `test_sif_first_block_snapshot_mysql.py` + runner/CLI canònics |95 taules/307 CREATE-ALTER i58 registres originals →72 registres via14 passos | Només nou laboratori; interrupció real, represa/replayCLI i originals preservats. Aquest assaig no carrega totes les dades SIF o triggers originals. |
| Assaig d’identitat amb històric SIF | `test_sif_populated_identity_preflight_mysql.py` reutilitza l’exercici canònic del prefix | Totes les files originals de `factura`, `factura_linia` i `fact_rels` → preflight de lectura, prefix14 i comprovació de preservació | Només còpia nova aïllada; claims tècnics des de relacions originals, sense importador o writer fiscal. No restaura dades de totes les95 taules ni els triggers originals. Estat i resultat a la continuació16. |
| Assaig DDL sobre dades ja poblades | `test_populated_ddl_mysql.py` reutilitza les dues fases del mateix helper |119.200 files inicials en10 taules afectades → DDL canònic → preservació/postflight/replay | Inclou409 inscripcions divergents que no es resolen; només laboratori, sense SIF, UC130 opcional o triggers originals del dump. |

## Eines conservades amb ús delimitat

`copy_web_production_to_development.php` és el copiador antic de destinació
buida. No és la via incremental actual: el manifest antic encara inclou la
intranet retirada i té altres condicions. Bootstrap legacy, greenfield i
migracions incrementals tampoc són intercanviables. No esborrem aquests fitxers
ni n'ampliem implícitament l'autorització.

El reconciliador antic per `(sèrie,any,número)` queda com a diagnòstic històric
explícit, mai com a comprovador d'absència que autoritzi importar. La via
propietària usa identitat d'origen/UUID i contempla aliases d'arxiu.

## Preparació offline i procedència UC011

El preparador segueix amb preflight dels pins, classificació abans de files,
sortides privades i SHA dels scripts, contractes i manifest de lots. El resum
ara inclou `batch_manifest_sha256`, que el finalitzador exigeix.

`--uc011-owner-checkout` i `--uc011-owner-ref` s'apliquen també al material UC011.
Els perfils revisats són `3cd6e2c6...`, `335c85c7...`, `90b2a1e2...` i
`126b54e3...`: el perfil90b2 vincula20 fitxers de font/decisió/proves, inclòs el gate propietari
de claims i les entrades CLI. R, data de pagament i conciliació identity-first
tenen implementació en aquestes refs; això no prova integració a main, proves
materials, correcció funcional completa o desplegament. Una ref desconeguda
declara capacitats UNKNOWN; una ref coneguda amb bytes diferents es rebutja.
No s'executa ni copia la implementació propietària a #1410.
La continuació10 prepara amb checkout/ref90b2 explícits; els perfils i paquets
anteriors335 es conserven sense reetiquetar-los. El nou servei propietari exigeix
claims nets/aplicats canònicament abans d'importar. [Contracte i límits](MIGRACIO-UC011-CONTRACTE-CLAIMS-2026-10-29.md).
No es presenta cap perfil com a revisió automàtica de qualsevol HEAD futur.

La continuació11 selecciona explícitament126b54e3, amb32 fitxers pinats, sense
canviar la selecció per defecte ni reetiquetar els paquets anteriors. Afegeix
la provenance de font/implementació als quatre CSV tècnics existents i compon
el [handoff tècnic R](MIGRACIO-UC011-RECTIFICATIVES-HANDOFF-2026-10-29.md):
dues projeccions exactes, duplicats i orfes preservats, descriptor del builder
propietari. Les altres refs retornen explícitament que aquest handoff nou no
s'ha preparat. Cap comanda propietària s'executa des del preparador general.
Els pins de tots els dumps es tornen a verificar abans del report final.

La continuació12 contrasta també la ref propietària dd905b3f, sense adoptar-la:
conserva la compatibilitat de dues CSV però afegeix lineage opcional que el
perfil126b no revisa. Un harness sintètic offline ha reproduït un camp
`candidate` de tipus i valor dependents de les relacions/ordre en aquella ref.
Els gates continuen falsos; no s'ha modificat el propietari ni aprovat les145
relacions que aquest cita. [Contracte observat, SHA i límits](MIGRACIO-UC011-REVISIO-LINEAGE-CONTRACTE-2026-10-29.md).
El preview126b de436 R no acredita una revisió completa del lineage existent.

La continuació13 prepara separadament la projecció tècnica de145 relacions,
amb143 UUID de R i dues multiplicitats. Conserva quatre literals originals
per fila en JSONL, a més del CSV compatible amb el contracte propietari.
NULL/cadena buida es poden distingir al JSONL, i no es col·lapsen parents.
El defecte de representació continua observat als mateixos bytes en35a99ab9;
no s'ha repetit el harness ni canviat perfil o descriptor. Dades preparades
no equivalen a consumidor seleccionat, lineage validat o imports autoritzats.
[Projecció, contracte i límits](MIGRACIO-UC011-PROJECCIO-LINEAGE-EXISTENT-2026-10-29.md).

La continuació15 manté seleccionat126b i torna a verificar els seus32 pins.
Corregeix les metadades antigues que encara presentaven R/data de pagament com
a absents, i explicita el destí condicional `factura_rectificacio`: els quatre
camps exigeixen proves propietàries externes, sense còpia directa de columnes
legacy. El material segueix sense elegibilitat/importació aprovades. La ref
propietària observada2562697 afegeix múltiples originals i preflights més amplis,
però no s’ha seleccionat: conserva els bytes del defecte `candidate` ja reproduït.
No es copia ni executa el seu writer. [Fonts i límits actuals](MIGRACIO-UC011-REVISIO-LINEAGE-CONTRACTE-2026-10-29.md).

També es compon la comparació dels24 camps de la còpia administrativa
`gestio_dev.factures`, fins ara exclosa del postflight copiable. Els snapshots
aportats tenen64.472 files origen i64.407 destí:64.376 coincidències literals,
65 absents i31 divergències, sense només destí, PK NULL o duplicats. Cap de
les31 és només una igualtat Decimal amb diferent representació numèrica;
el canvi de tipus FLOAT→DECIMAL es revisa separadament. Això no prova corrupció
fiscal ni tria una font d'autoritat. L'índex privat96 casos permet revisar-los
sense generar SQL corrector. [Contracte de conciliació administrativa](MIGRACIO-FACTURES-HISTORIC-ADMIN-CONCILIACIO-2026-10-29.md).

El component econòmic i el pla regenerat precisen la regla: es preserven
íntegres les files existents, sense pressuposar que la còpia sigui completa.
`automatic_data_write=false` i la propietat UC011 dels absents/divergències
continuen intactes. No s'amplien les allowlists del runner ni es creen
fallbacks WEB per amagar absències de GESTIO.

Els paquets materials mantenen `evidence={}`, revisió obligatòria i importació
desautoritzada. No s'infereixen CHARGE, devolucions, saldos o elegibilitat del
camp PAGAMENT o d'un IDPAG compartit. El resum ja no publica afirmacions fixes
que R/data_pagament no existeixin a tot el projecte.

Exemple de preparació offline, sense credencials. La carpeta de sortida ha de ser
nova i externa al checkout. La política per defecte `review` deixa les dates zero
en revisió; `preserve-legacy` és una opció explícita, no una conversió de dates.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --source-dir /privat/fonts --out-private /privat/paquet-nou
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode prepare --source-dir /privat/fonts --out-private /privat/paquet-nou \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

## Ordre de dades WEB i IDPAG

El contracte privat `web_data_execution_sequence.json` descriu:

1. Inventari actual i revisió de possibles canvis parcials.
2. Plans estructurals revisats: IDPAG buit si falta, altres deltes WEB i motor
   GESTIO quan pertoqui. Quiescència, sessió dedicada i postflight.
3. Dry-run, resolució explícita de conflictes i aplicació dels lots autoritzats.
4. Verify de tots els lots WEB del paquet, sense límits o seleccions parcials.
5. Postflight dels originals amb exports nous, incloses files que ja existien.
6. Pla nou de finalització tècnica i highwater, sense habilitar assignadors.

La revisió del punt3 parteix ara d'`initial_divergence_review/divergences.jsonl`
privat: PK i camps divergents, no una aprovació. El preparador també produeix
`reference_diagnostics.json` i conserva les tres sortides antigues de lineage/ponts
reutilitzant els mateixos builders una sola vegada. En aquest preparador els
destins són els snapshots inicials pinats, no un postflight live. Per al punt5,
repetir els comparadors amb exports nous consistents i seguir els
[diagnòstics SELECT-only de FK físiques](MIGRACIO-POSTFLIGHT-REFERENCIES-2026-10-29.md).

La continuació11 emet `declared_fk_postflight_requirements.json` offline i
aporta el [collector de recomptes SELECT-only](MIGRACIO-POSTFLIGHT-FK-RECOLLIDA-2026-10-29.md).
Aquest reutilitza el generador SQL i tokenizer existents; fixa identitat,
sessió i catàlegs visibles abans/després. No fa SET, transaccions o locks i
exigeix quiescència declarada. El rebut només cobreix les FK declarades visibles
per aquella connexió; `schema_wide_fk_coverage_certified=false` sempre, també
amb zero orfes coneguts. Zero FK, truncacions i pares fora d'esquema segueixen
UNKNOWN. S'ha exercit només en laboratoris nous, no en les quatre BD DEV.

La política3 del diagnòstic de ponts afegeix el discriminador ENROLLMENT que
consulta el lector econòmic PHP acreditat. Es compta separadament com a
`READER_CANDIDATE_REFERENCE_ONLY`, amb IDs i tags no canònics en revisió.
Conserva INSCRIPCIO, la comparació exacta d'UUID i els gates globals; no afirma
un alias universal, una FK física, identitat d'origen o dret sobre factures.
[Evidències PHP i comptadors](MIGRACIO-ENROLLMENT-REFERENCIES-LECTOR-2026-10-29.md).
La preparació12 amb els sis dumps ha observat zero tags ENROLLMENT en les
dues taules SIF avaluades. Són zeros explícits d'aquells snapshots, no una
certificació de totes les referències o dels registres actuals del hosting.

El manifest no executa aquests passos ni certifica haver-los completat. El
finalitzador sí reutilitza mecànicament el verify fresc en cada `plan` i `apply`,
exigeix totes les taules WEB del paquet i comprova manifest, tots els payloads,
pins originals, report de preparació i identitat UUID de servidor/esquema.
Un canvi entre lots es rebutja abans d'escriure el següent lot.

El finalitzador rebutja paquet WEB buit, verify parcial, conflictes, absents,
divergències o pla desactualitzat. Reutilitza el lock i l'INSERT monòton canònics:
no crida l'allocator operatiu. Manté sempre
`historical_reconciliation_complete=false` i `allocator_enabled=false`.
Les files ALREADY_PRESENT fora dels lots, la frescor d'un export i els gates
operatius/fiscals requereixen la conciliació separada; no hi ha GO automàtic.

**Continuació14: protecció d'efectes laterals al runner existent.** El readback
de la fila no detectaria un trigger que escriu una altra taula, inclosa MyISAM.
Ara tots els modes MySQL i la represa exigeixen visibilitat de triggers amb
grants directes i absència de qualsevol trigger de la taula legacy copiable.
S'adquireix un bloqueig de metadades dins la transacció abans de comprovar
motor/columnes/PK/triggers; es manté fins al COMMIT/ROLLBACK i es revalida el
gate abans de finalitzar. Sense visibilitat acreditada, el lot queda en revisió
abans d'inserir. El control s'estén des del que ja hi havia a tres taules
GESTIO, amb el mateix contracte conservador del servei SIF de grants directes.
No s'afegeixen comptes/grants o fingerprints al journal, ni es concedeixen
permisos, es canvien triggers o s'amplien allowlists. La preparació offline no
certifica l'estat futur del servidor.
[Ordre, proves MyISAM/concurrència i límits](MIGRACIO-LOTS-GUARD-TRIGGERS-2026-10-29.md).

**Continuació09: contracte tècnic de coincidència actual implementat.**
El verifier conserva l'índex immutable dels979 conflictes de tota la preparació.
El nou [reconstructor de conflictes](MIGRACIO-REVISIO-CONFLICTES-SNAPSHOT-2026-10-29.md)
permet acreditar només els que ara coincideixen exactament amb la projecció
pinada, després de comprovar-los a la connexió efectiva abans del lot i abans
del highwater. Inclou taules WEB amb conflictes sense cap lot. El manifest no
s'edita i els conflictes GESTIO/configuració mantenen revisió global.

La reconstrucció offline real ha reproduït els979 conflictes i ha preparat
un contracte per als963 de15 taules WEB copiables. **No ha resolt les divergències
reals ni les ha comprovat al hosting.** Sense aquella coincidència actual,
el paquet continua bloquejat. Acceptar valors divergents o triar una altra
font d'autoritat exigeix decisió dels propietaris i no està implementat aquí.
El preparador continua fixant els dumps inicials; no s'han substituït per exports
nous per alterar el recompte. El postflight nou continua sent una comparació,
no una resolució automàtica o un GO global.

Per al prerequisit IDPAG, seguir les [accions V2 i precondicions](MIGRACIO-DADES-IDPAG-PREREQUISIT-2026-10-29.md).
Per als lots, conservar el dry-run, journal i verify de
[`nonfiscal_batch_runner.py`](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py).
La finalització tècnica exigeix credencials privades, destí explícit i escriptors
realment aturats (`PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`); exemple de pla
només sobre laboratori:

```sh
python3 scripts/migration/4bd-2026-10-29/finalize_web_data_migration.py \
  --mode plan --schema migration_lab_web --bundle /privat/paquet-nou/batches \
  --private-plan /privat/finalitzacio-web.json
```

El postflight complet de les projeccions es fa **offline amb exports nous i
consistents**, substituint els tres SHA pels revisats. Rebutja la deriva dels
inputs i no escriu a cap BD. Exit 2 indica revisió pendent.

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_current_copy_targets.py \
  --legacy-gestio /privat/fonts/gestio-original.sql \
  --intranet-original /privat/fonts/intranet-original.sql \
  --web-dev /privat/exports-nous/web.sql --web-dev-sha256 SHA_WEB_REVISAT \
  --gestio-dev /privat/exports-nous/gestio.sql --gestio-dev-sha256 SHA_GESTIO_REVISAT \
  --intra-dev /privat/exports-nous/intra.sql --intra-dev-sha256 SHA_INTRA_REVISAT \
  --out-private /privat/postflight-nou
```

Comparar amb la mateixa política de dates aprovada durant la preparació. Els noms
dels dos originals poden variar, però el seu contingut ha de coincidir amb els pins.

## INTRA: una sola via de permisos

Els deltes INTRA només emeten els tres SQL base de dades. Ja no divideixen
ROLS ni generen la família paral·lela `04_*_CANDIDATE.sql`. El report delega
permisos amb `rbac_handoff`: no s'han analitzat/autoritzat grants.

L'export RBAC produït durant preparació prové del dump inicial pinat, no del
destí postcòpia. Després de copiar/verificar cal exportar el destí actual i
reutilitzar el generador existent, que revisa rols desconeguts, privilegis ja
existents, significat READ i digest exacte. Poblar taules no substitueix els
autoritzadors runtime legacy/normalitzats ni prova revocacions o cutover.

## SIF: pla canònic i prefix delimitat del primer bloc

### Continuació16: abast actual i verificació

El prefix1–14 conserva la selecció original i no llisca al repetir-lo. Vincula
nou helpers, tots els146 SQL i els defaults heretats d’outbox/declaracions.
El default de la columna STATUS pot canviar ACTIVE→APPROVED només en una
taula buida; el default de TAULA queda fixat a la revisió. Els triggers
complexos es comparen sencers, inclòs BEGIN…END. El context buit dels
mètodes anteriors manté el rebuig dels triggers extra, com abans.

Proves focals amb el guard reforçat:26 casos MySQL/228 comprovacions i100 pures
de governança, més158 pures prèvies del primer bloc repetides;46/598 i21 pures
del guard additiu ampliat;53 pures prefix/CLI,13 del planner i lints correctes.
Tot CHECK addicional desconegut de declaracions queda en revisió, inclosos els
permissius, sense DDL ni registre. El reassaig estructural14 amb el guard
reforçat ha passat58→72 en112,553s, amb interrupció, represa i replayCLI,
preservant els58 i el singleton.

La prova poblada r3 amb el guard reforçat és correcta en531,778s: carrega
63.977 factures,63.977 línies i77.390 relacions originals,205.344 files en total,
amb FK i unicitat actives. El mateix runner crea63.977 claims tècnics des de
relacions originals existents;10 grups abans i12 després tenen recompte zero.
Conserva totes les columnes originals, governança/singleton, els58 registres
originals del ledger i els comptadors carregats al laboratori. Els14 registres
nous només els crea el runner; resultat72, postflight `APPLIED`, guard `DO 0`
i replay sense registres nous. No importa ni modifica factures, crida el writer
fiscal o certifica les dades/triggers de totes les95 taules, els comptadors
originals del dump o la custòdia documental.

La suite Python completa anterior al reforç ha executat430 casos:429 correctes
i un error del fixture nou, amb nom temporal massa llarg, abans de CREATE.
S’ha escurçat només aquell prefix; aquella passada no es presenta com a suite
correcta del codi reforçat, que té les proves focals actuals separades.
El reassaig r2 s’ha interromput abans de desar la comprovació
final de preservació; no acredita PASS encara que el runner hagués completat
els14 passos a la còpia. El resultat acreditat és la còpia nova r3, amb fonts i
runtime actuals revalidats; no es reconstrueix la prova perduda del reassaig r2.
[Evidència final16 i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix14-historic-sif.json).

La preparació offline final conserva3.075 candidates/60 lots/37 taules,
amb40 pins runtime i13 contractes actuals; els lots són byte a byte idèntics
als assajats. No obre connexions i manté `application_allowed=false`.

Els CSV i recomptes de preparació provenen del snapshot original: el fitxer de
claims inicial pot tenir0 files encara que el backfill posterior en creï63.977.
Després de qualsevol aplicació controlada, cal reexportar claims/relacions i
repetir preflight i conciliació abans del handoff UC011. No usar els CSV
anteriors com si acreditessin l’estat postmigració o autoritzessin importar.

### Antecedents15 i anteriors, amb l’abast del seu tall


La [matriu executiva dels88 fitxers](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md)
compon els inventaris existents:21 amb DROP,4 amb DML persistent,12 amb triggers
i3 amb DDL dinàmic; precondicions,121 prerequisits declarats i recuperació global
pendent. Routing acreditat per23 fitxers i65 UNKNOWN; la continuació14 afegeix
la procedència documental UC013 del prelude estàtic. No és un graf semàntic
complet ni l’executor. També explicita el risc condicional d’ordre dels passos42/43.
La continuació15 afegeix a la matriu la referència a la modalitat delimitada,
sense canviar els efectes inventariats dels SQL originals o el routing UNKNOWN.

El pla Python existent continua descrivint els 88 pendents del snapshot.
`StructureMigrationPlan` comprova aquest report contra
`MigrationRunner::files()/seedFiles()`; en mode live de lectura compon
`Uc010MigrationReadinessInspector` i `MigrationRunner::inspect()` i contrasta
esquema, UUID i ledger real. No executa ni analitza de nou SQL amb un parser
alternatiu, no adopta objectes ni registra migracions parcials.

Exemple offline, sense credencials ni connexió:

```sh
php sif/scripts/plan-structure-migrations.php \
  --reviewed-plan=/ruta/privada/sif_pending_plan.json \
  --expected-plan-sha256=SHA256_REVISAT_DEL_FITXER
```

Exit 1 indica pla de revisió produït, no autorització; exit 2 indica entrada
bloquejada. El mode live-readonly exigeix esquema/UUID/DSN explícits. En aquest
encàrrec només es prova en laboratori, sense connexions DEV/producció.

**IMPLEMENTACIÓ15:** el mateix `MigrationRunner` ofereix
`planStructurePrefix()` i `migrateStructurePrefix()`, amb CLI
`apply-structure-migration-prefix.php`. L’abast desenvolupat s’amplia del
primer bloc de tres als vuit primers fitxers del prefix original revisat,
sense desplaçar la finestra
en un replay. Comparteix inventari complet, lock, hashes i registre canònic;
exigeix ledger existent exacte i no el crea ni repara. Revalida la revisió
privada, la identitat servidor/esquema, sessió/context de triggers, fonts,
ledger i estat físic abans/després de cada fitxer. Només el runner registra
el fitxer complet després del postflight. No executa seeds.

La recuperació és específica per l’estat buit inicial acreditat: zero execucions
USOC, versions i activacions, i singleton inicial ID1/pointer NULL/lock0.
El CHECK final absent s’afegeix; columna generada/índex/CHECKs/triggers existents
només s’accepten si són exactes. Objectes divergents o el CHECK predecessor
antic queden en revisió. No s’executen DROP ni l’UPDATE de pointer del tercer
original: es prova el seu efecte nul en aquell estat, sense adoptar ACTIVE,
modificar el singleton o inventar història. Els passos4–7 afegeixen la
serialització USOC per inscripció, RELEASE_ID/índex AEAT, dues taules de
reclamació buides amb les seves FK/CHECK i unicitat del canvi de curs actiu.
No activen els circuits. Objectes divergents, duplicats o pares incompatibles
queden en revisió. El pas8 crea/verifica el registre de cobertura tècnica
i completa només les identitats absents des de `fact_rels`/factures existents,
amb el classificador canònic `HistoricalInvoiceLegacyCoveragePreflight`.
No importa factures, genera UUID/hashes fiscals o crida el writer #870.
L’assaig integrat ampliat té una evidència pròpia al tall final següent.
[Contracte, CLI i precondicions](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md).

L’assaig natiu restaura95 definicions/307 CREATE-ALTER del snapshot, els58
registres originals del ledger i el singleton inicial en un esquema nou.
Una interrupció després del primer DDL i abans del registre deixa aquell pas
pendent; el mateix pla reprèn, completa i registra tres fitxers. Ledger final61,
els58 registres originals i tots els camps del singleton intactes; replay
amb zero registres nous, també mitjançant el CLI real. Aquell assaig limitava
el suport a3 i rebutjava4; es conserva com a prova històrica, no com a prova
dels nous4–7. No és
una restauració de totes les dades SIF ni dels triggers originals del dump.
La passada r2 va detectar collation de connexió diferent entre el PDO de la
prova i ConnectionFactory; r3 usa el context real del CLI i passa, sense
relaxar el guard. Els intents anteriors es conserven amb el seu resultat.

El guard focal d’identitat tècnica té45 casos purs i19 casos MySQL amb120
comprovacions correctes, més tres lint PHP. Verifica taula absent, parcial
exacta i completa, i rebutja divergències sense sobreescriure. Reutilitza el
classificador existent i registra només mitjançant el runner. És una prova
acotada del guard8; el resultat integrat final és separat a continuació.

Assaig final amb fonts congelades: **429 proves Python correctes, zero omissions**,
amb tots els opt-in de fonts privades/MySQL activats. El snapshot SIF restaura95
definicions/307 CREATE-ALTER i els58 registres originals del ledger; el mateix
runner completa els vuit passos, ledger66, després d’una interrupció real entre
DDL i registre. Conserva tots els registres originals i camps del singleton;
replay i CLI real afegeixen0, límit9 rebutjat. No restaura totes les dades SIF
ni els triggers originals; el backfill8 amb història es prova separadament amb
fixtures sintètiques, no sobre tot el dump fiscal. La preparació offline genera
3.075 candidates/60 lots/37 taules, amb39 pins runtime i13 contractes, sense
connexions. [Evidència final15](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix-canonic-consumidors.json). Cap autorització d’aplicació integral.


**Al tall15 faltaven80 fitxers; al tall16,74; al tall17,68.**
`STRUCTURE_ONLY_EXECUTION_NOT_IMPLEMENTED` continua descrivint aquest límit
global. Els59 fitxers assajats o95 DDL compilats no equivalen a aplicar i
registrar els88 originals. En aquell tall15 el límit9 es rebutjava; al tall16
el límit rebutjat era15; al tall17 és21, només laboratori per sobre14. No hi ha fallback automàtic. No forçar
`migrate()`, que manté tots els pendents i després seeds, ni fer-lo passar per
només estructura. #1410 ha de continuar qualificant els passos additius,
mixtos i backfills que li pertoquen. En particular, el pas8 d’identitat legacy
pertany a l’estructura/backfill de #1410, no a l’importador fiscal de #870;
la seva recuperació tècnica ja forma part del prefix de8. Les
substitucions de triggers/restriccions i altres estats no provats requereixen
revisió pròpia. [Ruta pendent i conflictes concrets de triggers](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).

**Distinció dels recomptes:** el prefix dels SQL originals executats literalment
sota prohibició de DROP continua sent zero, perquè el primer fa DROP CHECK.
La modalitat delimitada té una ampliació implementada fins a vuit fitxers,
amb INSERT tècnic explícit al vuitè. L’assaig natiu anterior dels tres primers
i les proves focals són diferents de l’assaig integrat final58→66. Cap dels dos recomptes autoritza SQL al hosting: no s’ha fet
cap aplicació real ni s’ha certificat l’estat actual de les BD DEV.

La continuació14 corregeix un buit concret posterior: el guard d'outbox només
es cridava al prelude dinàmic, però el prelude estàtic anterior podia fallar
abans amb FK3780 o registrar un no-op sobre filles divergents. La mateixa
classe protegeix ara els dos preludes i el fitxer històric posterior, abans
i després de cadascun al runner. Amb alguna filla absent, el pare ha de ser
compatible amb els bytes del fitxer estàtic corresponent (unicode_ci al
prelude, ascii_bin a l'històric); no s'adapta SQL. Si les dues filles existeixen,
s'apliquen els controls seleccionats abans del no-op. Els inspectors existents
consulten el mateix guard quan un d'aquests tres noms és el primer pendent;
`StructureMigrationPlan` n'hereta el bloqueig. No qualifiquen CHECK, defaults,
prefixos d'índex, índex del pare o triggers d'aquestes taules com a equivalència
completa, ni la concurrència DDL al SIF.
SQL/hashes, seeds, ordre i registre canònic es conserven. Aquesta correcció14,
per si sola, no
desbloquejava els tres primers pendents SIF ni creava un executor estructural;
aquest buit acotat el cobreix la modalitat15 descrita més amunt.
[Controls i assaig dels tres fitxers](../05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md).

La continuació11 reforça el guard existent
`SifUnregisteredDashboardSchemaGuard`:52 columnes físiques, índexs, totes les
FK i triggers, inclosa prova conservadora de visibilitat amb grants directes
i `partial_revokes`. Conserva els estats admesos de zero taules o cinc completes
sense CHECK. No adopta objectes, no modifica SQL canònics ni ledger i no crea
un executor alternatiu. [Proves i límits del guard](../05-proves-i-evidencies/MIGRACIO-SIF-DASHBOARD-GUARD-2026-10-29.md).
[Dossier concret del primer bloc canònic pendent](MIGRACIO-SIF-PRIMER-BLOC-CANONIC-2026-10-29.md).

La continuació12 omple el dispatch d'aquests tres noms al guard existent.
El primer exigeix el CHECK predecessor exacte i ENFORCED i dades compatibles.
El segon rebutja columna/índex/CHECKs/triggers preexistents sense registre;
el tercer exigeix singleton/pointer/lock/journal coherents i bloqueja qualsevol
adopció NULL→ACTIVE pendent de conciliació. Això no declara invàlids tots els
altres estats legacy: els deixa sense qualificar per a revisió material.

`DirectTriggerMetadataVisibility` extreu el gate ja provat del dashboard,
sense duplicar-lo. Manté els grants directes i `partial_revokes`; els dos
guards amb noms de CHECK/trigger d'esquema exigeixen visibilitat de tot aquell
namespace, no només de les taules visibles. Grants només de taula, rols o
estats no qualificables deixen revisió. No es concedeixen privilegis.
En aquell tall12, els inspectors reutilitzaven automàticament aquest guard
sense canviar la via executiva de MigrationRunner, SQL, seeds o ledger. La
modalitat delimitada15 s’afegeix després, mantenint el contracte ordinari.
[Controls i proves del primer bloc](MIGRACIO-SIF-PREFLIGHT-PRIMER-BLOC-2026-10-29.md).

**SUPERADA PARCIALMENT PER15** la conclusió anterior que no existia cap
recuperació del primer bloc: l’absència del CHECK final i la columna/índex
exactes preexistents tenen ara la via additiva acotada. Els estats divergents,
la governança no buida, ACTIVE/pointer i qualsevol cas fora del contracte
continuen bloquejats. El routing funcional no s’infereix d’aquesta qualificació
tècnica; les revisions materials i d’entorn segueixen pendents.

## Seqüència pendent fins al resultat conjunt

1. **Entorn/DBA:** obtenir l’inventari i exports actuals consistents, amb
   identitat de servidor/esquema i backups, inclosos canvis parcials des del
   snapshot. Els assaigs locals no substitueixen aquest pas d’aplicació posterior.
2. **Migració #1410:** revisar i aplicar separadament els DDL WEB/GESTIO/INTRA
   i prerequisit IDPAG, dry-run i lots copiables, represa/verify i postflight
   de totes les projeccions i referències. Mantenir les PK divergents en revisió;
   el propietari de dades ha de resoldre’n l’autoritat abans d’un resultat global.
3. **INTRA/permisos:** exportar el destí postcòpia i fer servir l’únic generador
   RBAC existent, amb revisió de semàntica/grants i autoritzadors. #1410 no
   transforma el candidat amb ROLLBACK en una autorització de permisos.
4. **SIF/runner:** revisar l’estat actual i el prefix privat nou. Si satisfà
   el contracte exacte i la verificació corresponent, la modalitat delimitada
   prepara els primers catorze, amb el backfill tècnic d’identitat inclòs, per a
   una actuació posterior autoritzada. Implementar/qualificar els altres74, efectes
   mixtos i estats de represa; no augmentar el límit sense prova ni usar
   `migrate()` per eludir els bloquejos. Els58 fitxers marcats sense revisió
   estàtica entre els88 no són58 execucions qualificades.
5. **UC-011/#870:** seleccionar un perfil propietari compatible i corregit,
   conciliar claims, factures administratives absents/divergents i lineage,
   revisar evidències fiscals/materials i custòdia real. #1410 lliura material
   i contractes; no decideix originals, modes, motius o elegibilitat d’importació.
6. **Consumidors/UC-090 i altres propietaris:** validar els ponts i resums amb
   les fonts conciliades, provisionar el connector administratiu GESTIO i
   comprovar els lectors/escriptors pendents de cutover. No sintetitzar notificacions,
   imports comercials o esdeveniments històrics per omplir taules noves.
7. **Verificació conjunta posterior:** recomptes origen/destí/absents/divergents/
   orfes actuals, exclusions preservades, idempotència i funcionalitat del codi
   al seu entorn. La revisió, activació, desplegament i merge són passos separats;
   aquest desenvolupament i les proves locals no els acrediten.

## Exclusions, proves i treball pendent

Es mantenen fora del circuit `gestio.intranet`, credentials/configuració reals,
esdeveniments/notificacions històriques inventades i snapshots amb NO historic
backfill. WEB.fact_rels inicial no es reimporta a cegues. UC011 conserva originals,
emissor, receptor, rectificatives, aliases, relacions i conciliació material.

Continuen pendents les autoritats de dades divergents, l'estat real dels destins,
les decisions materials de conflictes que encara difereixen, la qualificació
executiva dels74 pendents SIF restants, les proves materials i els consumidors WEB que
encara accedeixen a factures amb connexió WEB o no tenen contracte DDL acreditat.
No es creen WEB.factures o subscriptors per amagar aquests problemes.

La continuació15 corregeix els cinc mètodes administratius d’Intranet que
encara llegien/escrivien `aobservacions` i `mailing_trobades` a WEB. El connector
administratiu separat només admet cinc operacions tancades; el lector històric
GESTIO continua SELECT-only i les lectures del catàleg de trobades segueixen
WEB. Hi ha65 comprovacions de configuració,110 dels mètodes amb dobles i15
natives correctes. La configuració privada DEV/TEST, el compte efectivament
separat i els permisos es provisionen després, sense GRANT/REVOKE en aquest
encàrrec. No s’activa SMTP ni es reprodueixen avisos històrics.
[Consumidors, proves i límits](MIGRACIO-CONSUMIDORS-ADMIN-GESTIO-2026-10-29.md).

L'[assaig de totes les files destí de23 taules](../05-proves-i-evidencies/MIGRACIO-ASSAIG-DESTI-COMPLET-23-TAULES-2026-10-29.md)
amplia la mostra81 anterior:301.797 files inicials i una sentinella sintètica
només destí,2.831 files noves, represa/replay i preservació de totes les
preexistents dins l'abast. El bootstrap DDL precedeix aquesta càrrega; aquest
assaig no és una prova dels ALTER sobre301.797 files ja carregades ni del
comportament dels triggers originals. Les taules amb conflictes i les taules
sense lots continuen fora d'aquest assaig, amb revisió global pendent.

La continuació13 afegeix un [assaig DDL poblat separat](../05-proves-i-evidencies/MIGRACIO-ASSAIG-DDL-POBLAT-2026-10-29.md):
carrega primer119.200 files de les10 taules existents afectades, incloses
118.621 inscripcions, i aplica després34 operacions WEB,5 INTRA core, motor
GESTIO i prerequisit IDPAG. Verifica totes les columnes originals, PK,
comptador IDPAG, comentaris, camps històrics nous NULL i21 taules WEB noves
buides, amb replay sense DDL pendent. Els modes SQL canònics del laboratori
es conserven. Les409 inscripcions divergents es preserven tal com són; no és
una resolució de divergències o una verificació de tot el hosting.

La continuació10 corregeix un consumidor concret segons la propietat ja aprovada:
`SifLegacyInvoiceMutationGuard` llegeix factures històriques a GESTIO i matrícules
a WEB, mantenint primera consulta SIF i bloqueig sense fallback. Els lectors UC001
que ja estaven ben separats es conserven. Els callbacks legacy escriptors són
dependències de cutover UC014/UC017 i `subscriptors` de UC125; no es traslladen
escriptors a GESTIO ni s'inventen taules. [Evidència de consumidors](MIGRACIO-CONSUMIDORS-GESTIO-WEB-2026-10-29.md).

[Continuació13: DDL poblat, còpia administrativa i projecció del lineage existent](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-ddl-poblat-historic-admin-lineage.json).
La preparació final revalida també aquests dos reports de lectura i els
mateixos sis pins de fonts. Les sortides privades amb PK/valors no es publiquen
a Git. El primer intent parcial aturat per precisar el text de política es
conserva sense report final; no es reetiqueta com a paquet complet.

[Continuació14: guards d'efectes laterals i preparació actual](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-guards-efectes-laterals.json).
426 proves Python correctes, zero omissions, amb tots els opt-in de dades i
MySQL; 15 casos natius PHP d'outbox amb 243 comprovacions, més 98 i 13 regressions
pures. S'han repetit la preservació de 301.797 files existents i l'assaig DDL
després de carregar 119.200 files. El paquet offline conserva les 3.075 candidates,
60 lots i 37 taules; manifests/payloads idèntics als assajats, amb els pins de codi
actuals. La classificació només refresca el SHA del registre de governança,
sense canviar propietat, 95 taules, 903 camps o polítiques d'escriptura.
La matriu executiva es regenera amb les notes actuals; l'inventari estàtic
anterior d'efectes es conserva íntegre. Cap resultat és un GO global.

[Continuació12: preflight canònic SIF, candidats del lector i destí complet dins l'abast](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-preflight-enrollment-desti-complet.json).
L'assaig final qualifica també els bytes actuals dels tests després del petit
ajust de selectors Docker; els logs previs es conserven amb els seus pins.
La matriu d'efectes s'ha regenerat amb els intervals revisats del guard ampliat.

[Continuació11: collector FK, guard físic SIF, handoff R i preparació final](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-fk-uc011-guards.json).
La prova del preview complet registra el primer error de memòria128MiB i la
repetició correcta amb512MiB; no acredita capacitat del hosting o importació.

[Continuació10: diagnòstics, dossier privat, consumidors i perfil UC011](../05-proves-i-evidencies/migracions-4bd-2026-10-29/diagnostics-consumidors.json).

[Continuació09:248 proves, reconstrucció de conflictes i preparació final](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-conflictes-sif.json).
[Tall anterior de consolidació i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/consolidacio-postauditoria.json).
Les proves distingeixen sintètics, dades privades de laboratori, mostres prèvies
i plans read-only. Cap resultat acredita una migració integral al hosting.
Sense SQL a BD reals, activació, desplegament o merge.


## Continuació18: estructura21–26 i corpus incremental

[Implementació, recuperació i límits](MIGRACIO-SIF-ADDITIUS-I-DASHBOARD-LAB-2026-10-29.md).
El guard UC010 conserva les traces existents al21. El mateix guard additiu
completa journal22, hashes nullable23, índexs24 i lookup26. El25 reutilitza
el guard dashboard existent, amb perfil estable legacy/canònic al binding;
els vuit CHECKs absents del snapshot es difereixen al88, sense atribuir-los
al no-op del25. El context i els postflight cobreixen els contractes complets.

L’increment observat78→84 conserva294.413 originals en quatre taules,63.977
claims i totes les cel·les/timestamps del ledger anterior. El controlador de
l’assaig inicial es va interrompre; les comparacions i dos replays es van
recuperar des dels checkpoints, amb rebut separat. No es reetiqueta aquella
execució com a unittestPASS. El codi reforçat posteriorment es vincula a les
seves pròpies proves i revisió actual, sense canviar els SHA dels talls previs.

UC011 HEAD observat d88f5a0: cinc commits/tretze paths des de303a40f,48 blobs
verificats;35 fonts crítiques i els32 pins del perfil126b conservats. Canvis
privats de publicació CSV/manifest i preflight d’inscripcions, sense adopció
automàtica de perfil o execució del writer. El defecte CandidateIndex conserva
els mateixos bytes. El tram27–37 continua dins #1410;38 necessita tractament
del CHECK, fora de l’excepció de cinc triggers. Globalment encara NO-GO.


## Continuació19: creacions comercials i contractes pendents

Els onze CREATE27–37 són recuperables amb qualificació completa, mantenint
ASCII de hashes, generated, claus i CHECKs. El snapshot real té un default0900
en un pare amb UUID explícitament Unicode; el guard admet aquell perfil
acreditat i conserva estrictes les claus. No es converteix cap columna del pare.
L’assaig conjunt detectà aquesta diferència respecte l’oracle sintètic inicial;
el fracàs i els bytes antics es conserven, i les proves actuals tenen SHA propi.

Els dos pins d’evidència de classes R propietàries UC011 es comproven al
checkout126b seleccionat, mentre els77 de repositori es comproven al candidat
actual. No igualar fitxers perquè tinguin el mateix nom o copiar-los per fer
passar els hashes. El preparador conserva40scripts/13contractes, tots els
mapeigs95taules/903camps i els mateixos lots no fiscals, sense connexió.

La proposta següent identifica set substitucions sobre dos CHECKs exactes,
sense ampliar la regla de cinc triggers d’EXEC17. UC090 presenta dos defectes
concrets de codi/DDL: quatre accions no admeses pel constructor i ACTION_CODE30
insuficient per a l’acció de35caràcters. Cinc proves PHP reprodueixen el primer;
no s’ha ampliat l’allowlist ni afegit una migració fora del ledger per amagar
el segon. No són simples pendents de hosting. L’aplicació integral continua NO-GO.
