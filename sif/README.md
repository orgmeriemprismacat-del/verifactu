# SIF PrisMa · Nucli executable

**Actualització posterior al build C51 (06/11):** [acord explícit de la responsable](../00-control/01-governanca/DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01.md) per substituir únicament els cinc triggers i dos CHECK de la via DEV delimitada. L’excepció general està aprovada; cada destí encara exigeix revisió actual del servidor/pla i permís extern vinculat. Cap SQL real executat, activació, desplegament o merge.

La font executable qualificada continua essent el commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, ZIP SHA-256 `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde` i perfil `current91-c51` SHA-256 `e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`. Un HEAD documental posterior no substitueix aquests bytes.

**Text històric qualificat al build:** es conserva íntegrament a continuació. La seva pendència d’aprovació queda SUPERADA només per l’excepció finita d’aquests set objectes; el permís del pla físic concret i la resta de límits continuen vigents.

**C51 — via d’aplicació preparada (06/11):** [guia d’aplicació controlada de les quatre BD](../documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md). Mateix MigrationRunner i ledger, sense seeds; substitucions limitades a cinc triggers i dos CHECKs amb permís explícit vinculat al destí. Preparació i assaig separats de l’aprovació pendent de l’excepció a DEV; cap SQL real ni activació. C50 es conserva com a reproducció anterior.

**Continuació C50 (05/11; preparació qualificada en branca):** [guia ordenada de migració de les quatre BD](../documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md). La preparació C50 està qualificada amb la font i el perfil finals R7: 171 proves de font/comparador, prepare, verify i comparació offline completats amb sortida 0. Els vuit productors natius, en els contextos reals C46/R3/R4/R5, acrediten 374 documents SIF (335+39), 368 vincles WEB, nou anotacions de duplicats i tres de llinatge; el lector global acredita 64.351 identitats exactes. El postflight final de les quatre BD ha acabat en REVIEW vàlid (sortida 2), amb els complements de preservació i rols coneguts acotats a la guia; el report genèric i els seus recomptes desconeguts es conserven. Les 121 SL continuen només a GESTIO, sis vincles WEB resten ajornats i els 31 casos administratius coneguts continuen protegits. Els segells de transport i extracció són externs al ZIP. DEV, CI remota, hosting i el guard no lliscant del prefix superior a 14 requereixen els controls posteriors revisats. Aquesta qualificació no recertifica tot el material fiscal antic ni implica que totes les taules estiguin poblades.

Les entrades C46–C49 següents conserven el seu tall històric; els «39 en revisió» d’aquell tall ja no descriuen l’estat de preparació actual.

**Continuació C46–C49 (05/11):** [guia vigent de reproducció i traspàs](../documentacio/07-operacio-i-desplegaments/GUIA-REPRODUCCIO-MIGRACIO-4BD-C46-2026-11-05.md). Mateix MigrationRunner, importador UC011 i pont documental; cinc cohorts separades de 72+10+243+2+8 casos qualificades en laboratori. Dels 495 buits d’identitat: 335 preparats i provats localment, 39 en revisió i 121 SL conservats només a GESTIO. Preparació reproduïda i 19 passos offline locals superats; això no acredita aplicació DEV, totes les dades migrades ni CI remota. Les entrades anteriors conserven el seu tall històric.

**Continuació C45 (05/11):** [pont documental històric i revisions](../documentacio/07-operacio-i-desplegaments/MIGRACIO-PONT-HISTORIC-I-REVISIONS-C45-2026-11-05.md). Mode acotat dins del writer/outbox existent per als 72 casos, perfil pur de deu R addicionals i integració de dos commits de main. La qualificació de material deixa 292 revisions; els reports C43/C44 es conserven. Preparació i proves locals separades de l’aplicació real, CI i hosting.

**Continuació 43 vigent (04/11):** [traspàs controlat](../documentacio/07-operacio-i-desplegaments/MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md).149 migracions pel mateix runner, hold additiu inactiu per defecte i permís històric limitat a65 fonts.65+7 importacions/replays assajats al laboratori sense alterar l'històric, comptadors o cadena fiscal. [Pont documental WEB/UC011 pendent](../documentacio/05-bases-de-dades/MIGRACIO-CONTRACTE-PONT-DOCUMENTAL-HISTORIC-UC011-2026-11-04.md);302 revisions materials obertes. Cap aplicació DEV, activació fiscal, desplegament o merge.

**Antecedent C38 (04/11):** [consolidació de branques i tancament tècnic](../documentacio/05-bases-de-dades/MIGRACIO-CONSOLIDACIO-I-TANCAMENT-PENDENTS-2026-11-04.md). Historials preservats, cinc resolucions revisades i14 polítiques ja acreditades reflectides al catàleg:146 destins coneguts/155 revisions. Sense aprovació material, dades DEV aplicades o merge a main.

**Antecedent37 (03/11):** [actualitzar les còpies no fiscals amb els originals aportats](../documentacio/05-bases-de-dades/MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md). Autoritat expressa C37; abans/després privat, mateix runner i guards, PK/IDPAG preservats i tercer estat en revisió. UPDATE separat dels INSERT; factures, configuració i permisos protegits. Preparació per a aplicació posterior.

**Antecedent36 (03/11):** [revisió final i perfil global vinculat al servidor](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El runner exigeix també UUID al perfil global; la intranet GESTIO retirada queda preservada/exclosa segons EXEC04. Guia amb fases INTRA i diagnòstic ACL complet. Quatre proves amb dos MySQL8.0.40 reals, només laboratoris sintètics; cap aplicació DEV.

**Antecedent35 (03/11):** [contracte UC011 consolidat i paquet requalificat](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Tres fitxers exactes de #1410 actualitzen el contracte de nou fonts afcda, separat del perfil de factures126b/32 pins. Suite propietària existent:146/146 proves natives amb fixtures sintètics. Mateix preparador, MigrationRunner i ledger; dades i aplicació real pendents.

**Antecedent34 (01/11):** [plans vinculats al servidor i transport del paquet preparat](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Quatre executors existents incorporen BD/UUID al pla revisat i rebutgen un altre servidor abans del lock. Plans antics regenerats i postflight additiu complet obligatori; SQL canònics i política de dades conservats. Preparació i transport privats, sense aplicació real.

**Antecedent33 (01/11):** [preparació, materials i verificació del paquet complet](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix preparador verifica un paquet generat o transferit amb SHA extern, pins i tots els artefactes; sense connexió ni aplicació. Plantilla documental sense secrets i funcions de destins aclarides. L’encàrrec actual és preparar; dades i aplicació real continuen separades.

**Antecedent32 (31/10):** [inventari de tots els destins i instruccions completes](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix planificador enumera 301 taules previstes; la cobertura de 95 fonts no acredita totes les dades de destí. El mateix runner de lots admet servidors diferents amb perfils complets per esquema i UUID esperat. Polítiques de població i revisions materials pendents explícites; cap migració real o activació.

**Antecedent31 (31/10):** [procediment únic, preparació tancada i gates](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Contracte WEB de35 operacions i diagnòstic GESTIO de 13 actives/opcionals qualificats.95 fonts/903 camps,31 polítiques i20 regles amb mecanisme o exclusió explícita; revisions materials i aplicació separades. SIF>14 continua LAB-ONLY; cap SQL real a DEV/producció o merge.

**Antecedent30 (31/10):** [postflight offline unificat](../documentacio/05-bases-de-dades/MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31.md). El preparador compon còpies, referències, factures administratives i RBAC estricte sobre quatre exports explícitament pinats. Report vàlid en REVIEW, sense autoritat d’aplicació; permisos postcòpia i dades materials pendents. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent29 (30/10; comparació temporal conservada per C30):** [equivalència temporal en la conciliació](../documentacio/05-bases-de-dades/MIGRACIO-CONCILIACIO-EQUIVALENCIA-TEMPORAL-2026-10-30.md). Els generadors i el dossier reutilitzen el comparador del runner també per a files preexistents. Preparació offline completa revalidada; 976 divergències reals continuen en revisió. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent28 (30/10; integritat conservada per C29):** [integritat del paquet preparat](../documentacio/05-bases-de-dades/MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30.md). El preparador vincula els productes de cada etapa i revalida el conjunt abans/després de publicar el report. Dos guards UC010 consolidats selectivament; mateix MigrationRunner, ledger i 148 SQL. Proves locals i dades en revisió; cap SQL real, activació o merge.

**Antecedent27 (30/10; cobertura dels productes completada per C28):** [preflight compartit i integritat del report](../documentacio/05-bases-de-dades/MIGRACIO-PREFLIGHT-COMPARTIT-I-INTEGRITAT-REPORT-2026-10-30.md). La CLI qualifica fonts, estructura i contractes abans de generar dades, i revalida el seu marcador final després de publicar-lo. Commits externs del guard preservats; mateix MigrationRunner, ledger i 148 SQL. Les revisions de dades continuen obertes; cap SQL real, activació o merge.

**Antecedent26 (30/10; preflight només de hashes superat parcialment per C27):** [preparació unificada del handoff UC011](../documentacio/05-bases-de-dades/MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md). El preparador general reutilitza el productor dels cinc CSV dins scope=all, amb pins i comprovació del paquet final. Es conserven els quatre CSV d’identitat, material i perfil seleccionat. Dades en revisió; cap importació habilitada, SQL real, canvi de ledger, activació o merge.

**Antecedent25 (30/10; orquestració separada superada parcialment per C26):** [transport UC011 i revisió d’identitats](../documentacio/05-bases-de-dades/MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md). El preparador emet els cinc CSV i el manifest compatibles amb el lector existent, amb tots els literals conservats. Les 81 identitats no qualificades continuen en revisió; cap importació habilitada. Mateix MigrationRunner, ledger i 148 SQL. Cap SQL real, activació o merge.

**Antecedent24 (30/10; criteri de manifest superat parcialment per C25):** [contractes històrics UC011, postflight temporal INTRA i inventari de transformacions](../documentacio/05-bases-de-dades/MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Cinc exports privats per al reconciliador existent, amb REVIEW sense manifest acceptat als casos no qualificats; ETL INTRA reutilitzat i permisos sense falsos recomptes d’origen. Els 148 SQL i el ledger es conserven. Cap SQL real, importació fiscal, activació o merge.

**Antecedent23 (30/10):** [lectures qualificades, represa ordinària dashboard i revisió de responsabilitats](../documentacio/05-bases-de-dades/MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Mateix MigrationRunner/ledger,148 SQL i plans88/89/90 conservats. Validació DDL/INSERT abans dels filtres, errors de lectura bloquejats i progrés físic qualificat abans del registre. Cap SQL a DEV, seeds, importació fiscal, activació o merge.

**Antecedent22 (30/10):** [guard de capacitat UC090 al runner ordinari, diagnòstic PACK i postflight WEB](../documentacio/05-bases-de-dades/MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md).148 SQL i plans88/89/90 conservats; mateix runner/ledger. La revisió de components PACK no modifica preus, marcadors o IDs. Només laboratori i fitxers privats; cap SQL real, seeds o activació.

**Antecedent21 (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](../documentacio/05-bases-de-dades/MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

> **Antecedent20 (30/10):** [qualificació SIF1–89, set transicions CHECK, correccions UC090 i evidències](../documentacio/05-bases-de-dades/MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md). Conserva146 SQL i afegeix una migració de capacitat; mateix runner/ledger, sense seeds. Només laboratori per sobre14. Les notes següents dels talls anteriors són història; no impliquen aplicació real o absència de revisions de dades.

> **Antecedent #1410, continuació19:** el mateix runner prepara el prefix1–37; per sobre14 només laboratori. [Onze CREATE, consumidors, ERD i proves](../documentacio/05-bases-de-dades/MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md), postflight per fitxer, dos plans al replay sense feina i retenció del ledger. Límit38;51 fitxers encara per qualificar. [Substitucions CHECK proposades](../documentacio/05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md) sense autorització. Cap SQL real, seed o activació.
> **Continuació14:** el guard existent comprova ara els tres fitxers de la família outbox abans del DDL/no-op/registre, també als inspectors quan un d'ells és el primer pendent. [Assaig i límits dels controls seleccionats](../documentacio/05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md); no acredita recuperació global o equivalència completa.

> **UC-088 · circuit local complet (27/10/2026):** [checkout per receptor, intent independent, callback i liquidació atòmica](../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Migració additiva i acceptació local amb dades sintètiques; flag DEV/TEST OFF a les plantilles. Sense activació o desplegament.

> **UC130 · checkout selectiu sobre main (26/10/2026):** [consumidor CURS, consentiment, fraccions/replay i launch PAY dins el mateix arbre de fonts](../documentacio/04-casos-us/UC-130/25-checkout-selectiu-main-2026-10-26.md). Preparat/provat localment, desactivat i pendent de validació DEV; no requereix importar tot #1099/#1319.


> **Bases de dades (confirmació 10/10/2026):** [Mapatge físic de bases de dades](../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

`sif/` conté el nucli executable del Sistema Informàtic de Facturació de PrisMa i les peces necessàries per integrar-lo amb web, intranet, Redsys, dades legacy i AEAT.

## Responsabilitats

El SIF concentra o ha de concentrar:

- emissió i rectificació de factures;
- numeració fiscal;
- registres i cadena de hash;
- cobrament, assignació, devolució, saldo i compensació;
- intents i callbacks Redsys;
- idempotència amb validació de payload;
- documents fiscals i custòdia;
- cues, reintents i incidències;
- registre d'auditoria;
- integració AEAT;
- sincronització controlada cap als sistemes legacy.

## Estructura

- `src/`: domini, serveis, repositoris, contractes, HTTP, AEAT i infraestructura.
- `public/`: endpoints HTTP i panell/recursos exposables.
- `database/`: migracions, permisos i seeds.
- `scripts/`: preflight, previews, processos, workers, reconciliacions i eines operatives.
- `tests/`: proves unitàries, integració i suport de test.
- `config/`: variables i contractes de configuració documentats.
- `resources/`: recursos auxiliars del SIF.
- `tools/`: eines de suport documental/tècnic.

## Frontera de confiança

Els canals externs poden iniciar accions, però les decisions econòmiques/fiscals sensibles s'han de revalidar al servidor amb dades autoritatives. El navegador no és font de veritat per preus, titulars, imports pagats, rols o identitat fiscal.

## Regles estructurals

- no editar factures emeses com si fossin registres mutables;
- usar rectificació/subsanació/anul·lació segons el cas;
- no reutilitzar una clau idempotent amb un payload materialment diferent;
- no considerar un callback Redsys com a únic origen de veritat sense validació;
- no exposar secrets al navegador ni al repositori;
- separar persistència funcional, auditoria i evidència;
- fallar tancat quan una operació crítica no pot validar identitat, permisos o estat.

## Estat d'una funcionalitat

Per cada UC cal distingir:

| Estat | Significat |
| --- | --- |
| Documentat | requisit o flux definit |
| Implementat | codi executable integrat |
| Provat | proves automatitzades/reproduïbles |
| Evidenciat | resultat associat al commit/CI/entorn |
| Desplegat | aplicat a l'entorn objectiu |

## Execució

- Proves i entorn local: [`tests/README.md`](tests/README.md)
- Configuració: [`config/README.md`](config/README.md)
- Persistència: [`database/README.md`](database/README.md)
- Scripts operatius: [`scripts/README.md`](scripts/README.md)
- Codi: [`src/README.md`](src/README.md)
- Superfície HTTP: [`public/README.md`](public/README.md)

## Producció

Un preflight tècnic verd o una suite verda **no autoritzen per si sols producció**. Cal mantenir separats els checks tècnics, l'evidència de preproducció, la configuració real, la seguretat, la restauració i la decisió formal d'activació.
