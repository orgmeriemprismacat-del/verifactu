# Procediment de migració consolidat després de l'auditoria

**Via vigent de preparació de #1410.** Aprovat reprendre-la amb «comença doncs»:
[EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08.md).
Reutilitza els instruments existents i en delimita la composició. No implica
migració real, activació, desplegament, merge ni certificació del paquet global.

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
| Pla SIF | `sif_dev/prepare_pending_migrations.py` → `sif/scripts/plan-structure-migrations.php` | Pla offline existent + inspectors canònics → bloquejos coherents amb ledger/context | Només lectura; no nova classificació SQL, executor, seeds o ledger. |
| Predecessors del primer bloc SIF | `Uc010MigrationSafetyGuard`, ja invocat per runner i inspector | Metadades/dades actuals → qualificació o bloqueig dels tres primers noms pendents | Només SELECT; no adopció de pointer, reparació, execució o cobertura de tots els pendents. |
| Prova de conflictes inicials | `snapshot_conflict_resolution.py` + comparadors existents | Cinc dumps pinats + manifest immutable → revisió privada SHA → comprovació actual de totes les PK conflictives | SELECT a la mateixa connexió/lock/transacció; cap acceptació de divergències o modificació d'índex. |
| Còpia incremental | `generate_private_commercial_delta.py`, `generate_private_intra_delta.py` → `nonfiscal_batch_runner.py` | Deltes privats → dry-run/apply/verify amb represa | Només WEB/GESTIO/INTRA autoritzats. No sobreescriu mateixa PK divergent; SIF/factures/RBAC exclosos. |
| Efectes laterals de la còpia | Gate del mateix `nonfiscal_batch_runner.py` | Grants directes i catàleg actual, sota bloqueig de metadades → absència acreditada de triggers | En tots els modes MySQL i represa, abans d'INSERT i abans de finalitzar; desconegut o trigger present queda en revisió. Cap GRANT o canvi de triggers. |
| Preflight de la família outbox SIF | `WebInvoiceRelationOutboxMigrationGuard` reutilitzat per runner i inspectors | Primer fitxer pendent de la família i estat físic → controls seleccionats abans del DDL/no-op/registre | Cobreix els dos preludes i el fitxer històric; no acredita equivalència completa ni recuperació global. |
| Postflight de totes les projeccions copiables | `reconcile_current_copy_targets.py` reutilitza els dos generadors | Originals pinats + exports actuals amb SHA explícits → comparació de totes les files d'origen | Offline; inclou ALREADY_PRESENT fora dels lots. No prova frescor/servidor dels exports ni orfes/esquema/fiscalitat. |
| Referències i FK | `reconcile_current_references.py`, builders de lineage/ponts, SQL de FK i `collect_declared_fk_orphans.py` | Originals + exports actuals amb SHA → candidats/PHP/ponts; connexió dedicada SELECT-only → recompte de FK visibles vinculat a esquema/UUID/SHA | Preparador offline només emet requisits; recollida posterior separada. Quiescència declarada, visibilitat global no certificada. Cap acceptació global. |
| Finalització tècnica WEB | `finalize_web_data_migration.py` → verify existent + highwater existent | Paquet i procedència + verify fresc + pla revisat → mínim monòton IDPAG | Només INSERT monòton existent; no DDL, IDs nous o activació. Abast WEB_PACKAGE_ROWS_ONLY o paquet + conflictes WEB pinats revalidats; revisió global separada. |
| Permisos INTRA | `export_intra_rbac_snapshot.py` → `scripts/migration/prepare_intra_rbac_backfill.py` | Export fresc del destí postcòpia → candidats revisats | Única generació RBAC; significat dels permisos i grants existents revisats; SQL candidat conserva ROLLBACK. |
| Històric UC011 | CSV/material #1410 → eines propietàries #870; perfil126b afegeix handoff tècnic R | Fonts i proves → conciliació per SOURCE_ID/UUID; dos CSV exactes → builder/preview R propietaris invocats separadament | #1410 no importa ni duplica el writer o classificador; ready/eligible continuen false sense gates materials. |
| Relacions de rectificatives existents | `prepare_uc011_existing_lineage_projection.py` reutilitza lector SIF i cobertura CREATE/INSERT existents | Snapshot SIF pinat → CSV tècnic4 camps + JSONL privat lossless | Preserva totes les files i multiplicitats; no canvia els quatre CSV previs ni el descriptor126b i no selecciona un consumidor nou. |
| Consumidors i sincronització | WEB/PAY, workers existents de relacions/resums i autoritzadors | Dades conciliades + contractes → verificació funcional | Fase pròpia: estructura/còpia no acrediten cutover o dret comercial. |
| Assaig de còpia amb destí complet dins l'abast | `test_full_existing_copy_mysql.py` reutilitza bootstrap, parsers i runner de lots existents | Totes les files inicials de23 taules sense conflictes → preservació abans/després de la còpia | Només laboratori; no restaura tota la BD ni triggers, no aplica taules divergents i no prova el DDL sobre tot el destí poblat. |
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

## SIF: planificació canònica de lectura, aplicació pendent

La [matriu executiva dels88 fitxers](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md)
compon els inventaris existents:21 amb DROP,4 amb DML persistent,12 amb triggers
i3 amb DDL dinàmic; precondicions,121 prerequisits declarats i recuperació
pendent. Routing acreditat per23 fitxers i65 UNKNOWN; la continuació14 afegeix
la procedència documental UC013 del prelude estàtic. No és un graf semàntic
complet ni un executor. També explicita el risc condicional d'ordre dels passos42/43.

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

**Encara falta la ruta d'execució estructural SIF coordinada per fitxer amb els
efectes mixtos, els guards i el ledger.** No es presenta aquest planner com si
la implementés. Els 59 fitxers assajats o95 DDL compilats no equivalen a aplicar
i registrar els 88 originals. No forçar el runner general amb DML/seeds/DROP ni
fer-lo passar per només estructura.

El primer pendent canònic, `2026_10_02_000033_allow_usoc_course_change_execution.sql`,
ja fa `DROP CHECK`. Els dos següents substitueixen triggers amb `DROP` i el
tercer també actualitza `sif_version_state`. El prefix executable respectant
literalment la prohibició de DROP és, per tant, zero fitxers. Un flag «sense seeds»
no resol aquests efectes ni autoritza saltar-los. Cal delimitar amb el propietari
UC010 els efectes de governança i amb UC011 el seu backfill d'identitat; si es
volen permetre efectes avui prohibits, cal una decisió expressa que els autoritzi.
La preparació pot continuar completant la matriu d'efectes, precondicions i
recuperació per fitxer, sense executar-los ni registrar fragments com a aplicats.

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
SQL/hashes, seeds, ordre i registre canònic es conserven. Aquesta correcció no
desbloqueja els tres primers pendents SIF ni crea un executor estructural.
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
Els inspectors reutilitzen automàticament aquest guard; no es canvia la via
executiva de MigrationRunner ni SQL, seeds o ledger.
[Controls i proves del primer bloc](MIGRACIO-SIF-PREFLIGHT-PRIMER-BLOC-2026-10-29.md).

Els estats incompatibles inicials del dossier11 continuen bloquejats. Un
predecessor qualificat només permet revisió manual; el prefix d'execució
autoritzat segueix sent zero sota les prohibicions vigents.

## Exclusions, proves i treball pendent

Es mantenen fora del circuit `gestio.intranet`, credentials/configuració reals,
esdeveniments/notificacions històriques inventades i snapshots amb NO historic
backfill. WEB.fact_rels inicial no es reimporta a cegues. UC011 conserva originals,
emissor, receptor, rectificatives, aliases, relacions i conciliació material.

Continuen pendents les autoritats de dades divergents, l'estat real dels destins,
les decisions materials de conflictes que encara difereixen, la coordinació
executiva SIF, les proves materials i els consumidors WEB que
encara accedeixen a factures amb connexió WEB o no tenen contracte DDL acreditat.
No es creen WEB.factures o subscriptors per amagar aquests problemes.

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
