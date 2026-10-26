# UC-081 — Auditoria de lifecycle i consolidació acotada (15/10/2026)

**Estat:** PARCIAL / NO-GO operatiu. **No** acredita tancament UC-081, activació, acceptació PRE ni desplegament.
**Base GitHub llegida:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).
**Governança:** `AGENTS.md` (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), `00-control/01-governanca/registre-decisions.md` (blob `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`), protocol decisions del 11/10, `sif/README.md` i dossier UC-008. No s'aprova cap nova regla fiscal, SLA, rol productiu o flag.

## 1. Frontera i regla vigent

UC-081 és el **cicle intern** del cas mare UC-008: alta/deduplicació, prioritat, assignació, recollida d'evidències, accions, resolució motivada, descart i reobertura, amb journal. Comparteix `IncidentLifecycleService` i els dos repositoris; no crear un servei/BD alternatius. El panell oficial de mutació és PAY/SIF `/sif/incidencies/`. Intranet consulta/avisa i ofereix un launch signat, però no resol incidències.

Una acció UC-081 no acredita una reparació material: la factura i el registre AEAT són immutables; diners, documents, cues AEAT, callbacks Redsys, rectificació i accés acadèmic corresponen als UC correctors. Cap tancament es presumeix només per un estat local `SENT`, `CREATED` o una nota històrica. No s'ha detectat una aprovació vigent per executar un reintent indiscriminat.

Les afirmacions històriques d'estat de codi queden **SUPERADES PER aquest tall** de la fitxa antiga `documentacio-pendent-validacio/06-fitxes-funcionals/uc-081.md` que encara diuen «UI pendent» i «backend només en branca», **únicament** pel que fa a la presència del lifecycle i la UI a `main`. El document històric queda íntegre i no es declara desplegament. La font `documentacio-pendent-validacio/07-uml-integrat/uc-081-cicle-complet-incidencia.md` es conserva com a antecedent UML, sense promoció automàtica.

## 2. Recorregut real llegit sobre main

1. **Productors:** l'API interna `POST /api/incidents/manage.php` verifica HMAC, actor/rol, timestamp i replay mitjançant `InternalApiAuthenticator`, abans de cridar `IncidentLifecycleService`. Obertures automàtiques es fan als workers Redsys, PDF/document i cua AEAT, amb `IncidentRepository::openDetailedWithJournal()` als camins reconsolidats d'UC-008. La dada real d'origen i l'estat terminal s'han de verificar en cada worker; no es dedueix que *tots* els detectors estiguin connectats.
2. **Persistència:** `errors_verifactu` conserva capçalera, UUID, font, recurs, correlació, estat i idempotència. `sif_incident_action` és journal d'accions append-only amb `OPEN`, assignee, actor, motiu, evidència i hash de payload. Migració de lifecycle `2026_09_29_000010_add_incident_lifecycle.sql` present a `main`, **no** significa aplicada en cada BD. Alta nova i `OPEN` comparteixen transacció en l'API i els productors adaptats; replay equivalent reutilitza. No s'afegeix un `OPEN` històric al reutilitzar una capçalera antiga.
3. **Consulta:** PAY `/sif/incidencies/index.php` + `app.js` -> `actions.php` (POST, sessió SIF, CSRF) -> servei `summary/list/view`. El servei elimina les claus/hashes interns de `list/view`. L'API interna ofereix també `sync_page` per al projector de notificacions. Rols lectors no poden mutar el lifecycle.
4. **Gestió:** `assign/addEvidence/resolve/dismiss/reopen` passen per `TransactionRunner` i `IncidentActionRepository::append()`. `RESOLVED` exigeix `closure_criteria`, `resolution_notes` i evidència; `DISMISSED` necessita justificació; `REOPEN` només admet capçaleres tancades quan és una nova acció. La resposta `ok` és persistència local, no prova del resultat de destinació.
5. **Intranet:** `intranet/sif-verifactu.php`, JS i AJAX `sifIncidents.php` són read-only, amb sessió/CSRF; `sifPanelLaunch.php` crea llançament signat i validat per entorn. `SifIncidentPanelRuntimeGate` retorna 503 llevat d'activació **explícita** en DEV amb bootstrap de sessió. No activar flags en aquesta auditoria.
6. **Avisos:** `intranet/scripts/sync-sif-incidents.php` conté el lector `sync_page` i la projecció local de notificacions, però **surt incondicionalment amb `exit(2)` abans de carregar dependències**, de manera que aquesta via NO processa avisos en cap entorn. És una quarantena expressa pendent de la [issue #819](https://github.com/orgmeriemprismacat-del/verifactu/issues/819), no pas una execució funcional. `SifIncidentSyncApplication` manté gates propis restringits a DEV; la coexistència de dos writers i les claus d'origen no estan conciliades. No s'ha acreditat SMTP/outbox de UC-081 ni destinatari real; és un contracte pendent, no un correu enviat.

**Errors/recuperació:** POST sense HMAC, sessió, CSRF, rol o dades vàlides -> error; idempotència amb hash incompatible -> conflicte; concurrència i duplicat -> rollback/recuperació segons el caller; incidència reoberta -> no repetir a cegues un `RESOLVE` d'un cicle anterior; HTTP/timeout posterior al commit -> reconciliar per clau i estat abans de repetir, sense càrrec, factura, AEAT o correu duplicats. `sif/scripts/preflight-incidents-panel.php`, E2E i validació d'evidències existeixen però **no s'han executat en entorn** aquí.

## 3. Procedència i classificació de fitxers

| Fitxers o grup | Estat a main | Classificació de promoció |
| --- | --- | --- |
| `sif/src/Service/IncidentLifecycleService.php` blob `9bcf9cc80d69498eb783e1c2af82e01535473d5e` | Lifecycle, ACL, projecció de lectura, tancaments | **Ja consolidat**, defectes de replay pendents a #733; no duplicar implementació |
| `sif/src/Repository/IncidentRepository.php` blob `83812c081f6a68509af86a91faa70a171a2ce19f` i `IncidentActionRepository.php` blob `285e01c16ac21b2cdb6be0cccb8007c9e4598203` | Alta atòmica + journal; dades fiscals intactes | **Ja consolidat**, esquema/MySQL real pendent |
| `sif/public/api/incidents/manage.php`, `sif/public/sif/incidencies/{index.php,actions.php,app.js,style.css}` | API interna + UI integrada | **Ja consolidat**. `app.js` té reparació d'errors **només en #864 OPEN/DRAFT**; no comptar-la a main |
| `intranet/SifInternalIncidentClient.php`, `SifPanelLaunchToken.php`, `ajax/sif/{sifIncidents.php,sifPanelLaunch.php}`, `sif-verifactu.php`, `js/sif-verifactu.js` | Comparats amb `codi-drive/intranet-actual/`: main endurix secret/HTTPS/host/path, gate DEV i URLs same-origin | **Adaptats i ja consolidats**. No substituir per blobs de procedència divergents |
| `intranet/css/sif-verifactu.css` | Blob main = codi-drive `538e4fe27aed5a407a17c4617ecd376c452636af` | **Ja consolidat, idèntic** |
| `codi-drive/intranet-actual/preflight-sif-verifactu-menu.php` blob `52a5b023095817364509fcf87ef26e93cc262a36` | No hi ha homòleg canònic verificat | **Pendent de promoció o substitució**: #733 conserva preflight/bridge i dependència de menú/sessió; no copiar script sense revisar connexions i operativa |
| `original/intranet/` | No és el runtime SIF i no conté el panell UC-008 en el baseline revisat | **Referència històrica**, no substitut de PAY ni acreditació de producció |
| `intranet/SifIncidentNotificationProjection.php` i `intranet/scripts/sync-sif-incidents.php` | Projector/consumidor canònic present | **Ja consolidats al repo**, operativa restringida i conciliació funcional #819 pendent |
| `documentacio-pendent-validacio/{06-fitxes-funcionals/uc-081.md,07-uml-integrat/uc-081-cicle-complet-incidencia.md}` | Històric amb estats mixtos del 29/09 | **Substituït només en qualificació d'estat per aquest tall**; històric conservat, UML encara subjecte a revalidació de cada ruta |
| `sif/tests/run-uc081-boundary-contract.php` | Nova comprovació CLI estàtica de fronteres, sense BD ni xarxa | **Afegit en aquesta PR**, no substitueix proves de lifecycle |

Diferent de codi-drive **no** significa defecte. En particular, no restaurar les URLs absolutes a `intranet.prisma.cat`, el fallback PROD del launch ni secrets febles de la font antiga.

## 4. Solapaments i defectes que aquest lot no duplica

- **#864 OPEN/DRAFT** (`d9a3e6d8234129812216122fda9e689268d4eb78`): adapta errors de `sif/public/sif/incidencies/app.js` i runner `sif/tests/run-uc008-panel-mutations.cjs`. Les seves 41 proves locals són evidència **de branca**, no del main revisat.
- **#733 OPEN**: conservar correccions de `IncidentLifecycleService::assign/addEvidence/close/reopen` de #236 sense reemplaçar codi actual: replay d'un `RESOLVE` després de `REOPEN`, equivalència material de `closure_criteria`, concurrència i rollback. **Reproducció a executar:** mateix `incident_id` i mateixa idempotency key de RESOLVE, seguida de REOPEN i retry de RESOLVE; verificar `ESTAT`/journal/no mutació, resposta tipificada i criteri de tancament. `IncidentActionRepository::append` hash inclou details/evidence però no `closure_criteria` separat; cal revisió de política/versionat de hash per no invalidar idempotència antiga. El codi revisat pot retornar `status=RESOLVED` en una reutilització encara que l'estat vigent sigui `OPEN`. **Defecte estàtic comprovat, comportament MySQL NO REPRODUÏT aquí.**
- **#819 OPEN**: conciliació de projector/identitat d'origen i dos writers de notificacions; no activar el runner alternatiu ni inventar missatges SMTP.
- Productors AEAT/Redsys/documents compartits amb UC-003/004/009/010, sota prova de rollback i lock específica. `documentacio/04-casos-us/UC-008/13-reconciliacio-workers-open-journal-i-historic-2026-10-12.md` confirma la recuperació de `OPEN` al main d'aquell tall, però ressalta que **job ERROR + incidència** del worker documental no comparteixen necessàriament una sola transacció.
- Les PR històriques #236, #315, #347, #358, #373, #401/#402/#416 i #615 estan tancades sense fusió segons consulta actual; això no nega la presència de deltes ja incorporats per altres commits a main.

## 5. Proves i acceptació

**Revisió estàtica efectuada:** 16/16 invariants textuals comprovats mitjançant lectura dels 13 fitxers exactes del main fixat i reproducció independent dels predicats en JavaScript (16 PASS, 0 FAIL). **No s'ha executat el runner PHP nou** en un checkout complet: el contrast és una prova estàtica del contracte, no una execució PHP/DB. Inclou lectura de `main`, blobs, API, servei, repositoris, DDL, panell, gate d'Intranet i fitxers de procedència. **Test afegit:** `php sif/tests/run-uc081-boundary-contract.php`, només comprova invariants textuals de seguretat/frontera i produeix JSON `static_source_contract_only`. Un PASS d'aquest test **no** prova un ús real d'incidències ni valida rols, SMTP o PRE.

**CI sobre el HEAD inicial de la PR #920:** GitHub Actions reporta 8 workflows en `completed/failure` (entre ells `SIF PHP MySQL tests` run `38809755726` i `SIF checks` run `38809755936`). Els jobs `sif-tests` (`116679705565`) i `php-and-sif-tests` (`116679706664`) han retornat **`steps=[]`** en la consulta de passos. Classificació: **FAIL de CI / execució funcional no acreditada**; no deduir que el runner PHP ni MySQL hagin arribat a executar-se. És evidència remota del SHA `de5e3b6899dd1a5c908c3ee05bb2887e8b14e8d2`, anterior només a aquesta actualització documental.

**NO EXECUTAT aquí:** `php sif/tests/run-tests.php` (MySQL 8 test exclusiu), `IncidentLifecycleTest`, `IncidentConcurrencyTest`, PHP lint del repo complet, HTTP HMAC/CSRF/launch real, sync d'avisaments, scripts PRE i E2E gestor, migracions, històric/backsfills, enviament de correus o AEAT. Els runs antics i les proves de #864 no s'atribueixen a aquesta revisió.

**Gates abans d'acceptar UC-081:** configuració per entorn i secrets propis; migració/índex UNIQUE real verificat sense executar DDL en producció; cobertura de dos replays separats per REOPEN i de criteri de tancament incompatible; concurrència MySQL 8 i rollback; rol read-only denegat; alta/OPEN atòmics als workers; menú/sessió/launch Intranet; projecció de notificacions i receptor autoritzat; prova d'objecte de destinació resolt abans de tancar; E2E sintètic `ASSIGN → ADD_EVIDENCE → RESOLVE → REOPEN` a PAY-PRE, JSON real d'evidències, revisió específica d'estat i autorització de desplegament.

**Prohibicions respectades:** sense merge, FTP, deploy, DDL, flags, credencials, escriptures a `original/` o `codi-drive/`, ni reparació fiscal automàtica. El codi compartit amb fronts actius no es modifica. **UC-081 continua oberta.**


## 6. Addenda de revalidació independent — 16/10/2026

### Tall nou de main i naturalesa de l'evidència

- `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (contrast independent, no substitueix ni reescriu el tall original de 15/10). `AGENTS.md` i registre de decisions: blobs `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3` i `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`.
- Font executable compartida no modificada en aquesta PR: `IncidentLifecycleService.php@9bcf9cc80d69498eb783e1c2af82e01535473d5e`, `IncidentRepository.php@83812c081f6a68509af86a91faa70a171a2ce19f` i `IncidentActionRepository.php@285e01c16ac21b2cdb6be0cccb8007c9e4598203`. L'API, el panell PAY i la migració continuen presents a `main`; **presència no acredita runtime, migració aplicada ni desplegament**.
- Les **16 invariants estàtiques** del comprovador de la #920 s'han tornat a avaluar independentment en JavaScript sobre **15 fonts llegides directament del SHA de main**: **16 PASS / 0 FAIL**, en el contracte estructural estricte. No és execució del runner PHP ni de MySQL/HTTP. El nom anterior de l'invariant `intranet_notification_sync_cli` suggeria falsament un worker executable perquè només cercava textos dins codi inassolible. **SUPERADA PER** `intranet_notification_sync_quarantined`: comprova que `exit(2)` precedeix el primer `require`. Aquesta correcció és exclusivament de prova, no reactiva el runner. Cap PASS funcional de sync.

### Incidència addicional a la frontera AEAT — pendent de #733

A `main`, `sif/src/Repository/IncidentRepository.php::resolveAeatQueueReview()` (línies 445–459 del tall) fa un `UPDATE errors_verifactu` de `OPEN/IN_PROGRESS` a `RESOLVED` sense afegir l'esdeveniment corresponent a `sif_incident_action`. Hi arriben **dues rutes** integrades: `sif/src/Service/AeatReviewReconciliationService.php` (blob `e19537fe35ebea8bc72dd991eac8f608ce41f5fd`) i `sif/src/Service/AeatEvidenceReconciliationService.php` (blob `e570122e08a7478951ddf3583f7a9d763af66f37`). Ambdues registren l'operació AEAT a `OperationalEventRepository`; això no és equivalent, per si mateix, a l'històric d'accions de la UC-081.

**Troballa de codi, no fallada MySQL reproduïda.** Cal decidir si la transició automàtica AEAT es journalitza també com a acció UC-081 (preservant actor SYSTEM, causa, idempotència i atomicitat) o si s'aprova/documenta una excepció amb una vista de timeline traçable. Sense aquesta qualificació, **no és legítim afirmar que qualsevol tancament automàtic genera journal UC-081**. No editar aquests serveis o els repositoris en aquest lot; són frontera compartida amb UC-008/AEAT i [issue #733](https://github.com/orgmeriemprismacat-del/verifactu/issues/733).

**Prova a incorporar al front propietari:** crear una incidència `AEAT_*` correlacionada amb un `fiscal_queue` en `REVIEW`, persistir evidència terminal coherent, executar cadascuna de les dues reconciliacions en una BD MySQL de proves i comprovar `errors_verifactu.ESTAT`, `sif_incident_action` (estat anterior/nou, motiu, actor i correlació) i `OperationalEventRepository`. Forçar rollback a mitja transacció i repetir la mateixa reconciliació per verificar que no apareixen tancaments ni accions duplicats. Respectar el criteri real de resposta AEAT; `SENT` no equival necessàriament a `ACCEPTED`.

### Traça de la quarantena de notificacions, procedència i límits

- `intranet/scripts/sync-sif-incidents.php@1ede80af779ace2d61caa717c1886e19bce904a0`: al tall `main`, `exit(2)` incondicional **abans** de `require`, PDO i la crida `incidentNotificationProjectionPage`. Classificació: **ja al main, però quarantena efectiva**; no considerar avisos projectats.
- `intranet/SifIncidentSyncApplication.php@40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10`: classe de segona via amb gates de DEV; classificació: **present i restringida, pendent de reconciliació** a #819; no activar ni duplicar writer.
- Comparació de blobs de les set peces de la pantalla/bridge entre `intranet/` i `codi-drive/intranet-actual/`: sis **divergents però adaptades** (client, launch, dos AJAX, pàgina i JavaScript) i el CSS **idèntic** (`538e4fe27aed5a407a17c4617ecd376c452636af`). El canònic preserva el gate DEV, els AJAX same-origin i el no-retorn implícit a PROD. La diferència amb l'origen no és defecte ni motiu de restauració.
- `codi-drive/intranet-actual/preflight-sif-verifactu-menu.php`: **pendent de determinar/promoció validada**, en dependència de #733; no copiar a cegues ni presentar un `menu.bridge` executat. `original/` preservat.

### Qualificació d'errors i acceptació

1. **Replay RESOLVE → REOPEN → retry de l'antic RESOLVE:** `IncidentLifecycleService::close()` retorna el target `RESOLVED` quan `IncidentActionRepository::append()` reutilitza acció, encara que l'estat actual ja sigui `OPEN`; `closure_criteria` no forma part del hash de `IncidentActionRepository`. Defecte estructural observat en fonts; comportament transaccional **NO EXECUTAT**. La [issue #733](https://github.com/orgmeriemprismacat-del/verifactu/issues/733) és propietària de la prova i correcció; no crear patch competidor.
2. **Errors del panell:** la [PR #864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864) és oberta/DRAFT; els seus tests Node no proven el JavaScript de `main` ni el navegador real.
3. **Proves executades en aquesta revalidació:** comprovació de presència/ordre de codi en JS (16/16), contraste de blobs de `codi-drive` i dues rutes AEAT. **NO EXECUTAT**: runner PHP, lint complet, SIF/MySQL/rollback, HTTP/HMAC/CSRF, PRE, SMTP, AEAT, migracions i E2E. Les fallades de CI anteriorment amb `steps=[]` no són un FAIL funcional demostrat.
4. **GO:** `PARCIAL / NO-GO`. Aquest canvi afina la prova i la documentació de la #920; no modifica fitxers productius, decisions fiscals ni l'assignació de responsabilitats. No merge/FTP/DDL/flags/deploy.

**SUPERADA PER aquesta addenda, només en la qualificació operativa:** la lectura prèvia del consumidor `sync_page` com si el CLI `sync-sif-incidents.php` pogués projectar avisos; es conserva l'històric i tota altra evidència del 15/10 sense promoció indiscriminada.


### Evidència suplementària de verificació del test PHP publicat

Sobre una còpia temporal **byte a byte idèntica** al blob `4b896fd393a4469dd9fda0c4d5dacacc545ef75f` de `sif/tests/run-uc081-boundary-contract.php`, `git hash-object` ha reproduït exactament aquest SHA i **`php -l` amb PHP 8.4.24 ha retornat «No syntax errors detected» (PASS)**. El runner **NO** s'ha executat contra les 13 fonts en un checkout complet ni s'han fet proves PHP/MySQL de lifecycle.

Comprovacions de controls negatius de l'invariant en JS sobre el fitxer `sync-sif-incidents.php` del `main` fixat: **7/7 PASS** (quarantena present; eliminar/moure `exit(2)`, alterar el missatge o el consumidor produeix la denegació esperada; el runner conté la nova asserció i no l'antiga). Són proves estructurals, no d'entorn.

**CI revisat del commit `a0183de010f446451282e3867d99807d30e2b7fd` anterior a aquesta addició documental:** vuit workflows GitHub Actions han notificat `completed/failure`. En particular, `SIF PHP MySQL tests` [run 38842562969](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38842562969) i `SIF checks` [run 38842562922](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38842562922) mostren els jobs `sif-tests` / `php-and-sif-tests` amb `steps=[]`. **FAIL d'orquestració CI / cap execució de test acreditada** en aquests jobs; no atribuir-lo a una regressió PHP. Aquest registre no predetermina l'estat de CI dels commits posteriors.


## 7. Reauditoria nova del tall ac7ca979 — 16/10/2026

Aquesta passada parteix de les fonts actuals, sense atribuir-se les execucions anteriors. **Main fixat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Candidata existent #920:** `13a4c41467d6ab67db13188c261e367ada6cfd6f`, OPEN/DRAFT i no fusionada en iniciar aquesta passada. No es crea una candidata competidora.

### Canvi consolidat i frontera

S'afegeix `.github/workflows/uc081-boundary-contract.yml` a aquesta mateixa candidata: checkout, PHP 8.4, lint del runner i execució del contracte estàtic. Els filtres cobreixen les tretze fonts que llegeix el runner, el mateix runner i el workflow. Permís únic `contents: read`; sense serveis MySQL, secrets, migracions, cron, flags ni activacions. El workflow UC-008 existent conserva els seus tests i no s'edita. Configurar CI no acredita que hagi executat passos ni tanca UC-081.

Governança rellegida: AGENTS, README arrel/documentació/SIF/Intranet, registre de decisions (blob `3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904`), protocol DEC-GOV-2026-10-11-01, plantilla PR i ENVIRONMENTS. Cap regla funcional/fiscal nova aprovada ni substituïda.

### Recorregut revalidat i errors

- API interna POST `/api/incidents/manage.php`: autenticador HMAC abans del dispatch; summary/list/view/sync_page són lectura i open/assign/evidence/resolve/dismiss/reopen utilitzen el lifecycle compartit.
- Panell PAY `/sif/incidencies/actions.php`: actor de sessió i CSRF; consulta i mutació delegades al mateix servei. La UI `app.js` de main continua blob `b3c1c87c317e6d3a63860cbb9c54abd465aee198`; #864 OPEN, head `d9a3e6d8234129812216122fda9e689268d4eb78`, no fusionada. No s'atribueixen a main els seus handlers corregits.
- ASSIGN porta a IN_PROGRESS; ADD_EVIDENCE manté estat; RESOLVE/DISMISS tanquen; REOPEN retorna OPEN. El servei bloqueja la capçalera i usa TransactionRunner/journal. Persistència pròpia: errors_verifactu i sif_incident_action. Evidència i notes no proven el resultat remot de la reparació.
- Conflicte de clau/payload, actor sense rol, evidència buida i estat incompatible han de fallar; timeout després de commit exigeix consulta/reconciliació abans de repetir un efecte. Continuen pendents els replays de cicles antics i closure_criteria fora del hash (#733 OPEN). Defecte llegit al servei/repositori; no reproduït en MySQL aquí.
- Dos callers AEAT rellegits, blobs `e19537fe35ebea8bc72dd991eac8f608ce41f5fd` i `e570122e08a7478951ddf3583f7a9d763af66f37`: invoquen resolveAeatQueueReview, que actualitza la capçalera sense journal UC-081. L'OperationalEvent no substitueix automàticament aquesta traça. Prova de tancament, replay i rollback pendent de #733; sense patch competidor.
- Intranet només consulta i crea launch signat, amb gate DEV i 503 previ a sessió quan desactivat. El CLI alternatiu surt amb 2 abans de dependències; s'ha executat aquesta denegació amb configuració sintètica invàlida de BD. El feed/projectors (#819 OPEN) i destinataris/SMTP no queden acceptats. UC-081 no emet documents ni mou diners: qualsevol correcció material continua al seu UC.

### Procedència recontrastada

Les set peces de bridge/pantalla s'han recuperat independentment de main i codi-drive al mateix tall. Client, launch, pàgina, JavaScript i dos AJAX: sis blobs diferents, **adaptats i ja consolidats**, mantenint les proteccions i URLs same-origin. CSS: **ja consolidat idèntic** `538e4fe27aed5a407a17c4617ecd376c452636af`. No restaurar versions antigues.

El preflight de menú de codi-drive (`52a5b023095817364509fcf87ef26e93cc262a36`) obre ConnexioIntranet i consulta apartats: **pendent de determinar/promoció validada**, propietat #733, no executat ni copiat. Inventari de l'arrel original/intranet consultat: cap peça SIF del bridge en aquell nivell; no es dedueix absència de tots els detectors legacy de subcarpetes. Original immutable.

Fitxa funcional històrica (`0df40f99e538e75c4a95029d58ec280ea4e113c8`) i UML (`81bfe48e3b64e4ec73556f5999476d3f9e0ee8a2`) rellegits: estats i recomptes antics no acrediten aquest main. **SUPERADA PER aquesta secció** només la qualificació actual de proves/implantació; es conserva íntegrament l'històric i no es promociona l'UML sencer.

### Execució local reproduïble

PHP **8.3.6 CLI**, còpia parcial de fonts recuperades via GitHub, sense checkout complet ni BD. Els **19 fitxers locals** (18 de main més runner de #920) s'han reescrit amb bytes exactes i s'han contrastat mitjançant Git blob SHA-1 abans de repetir les proves.

| Ordre | Resultat executat | Límit |
| --- | --- | --- |
| `php sif/tests/run-uc081-boundary-contract.php` | **16 PASS / 0 FAIL**, exit 0 | Invariants textuals; no lifecycle runtime |
| `php intranet/tests/test-uc008-intranet-boundary.php` | **44 PASS / 0 FAIL**, exit 0 | Constructors, token sintètic, gates/entrypoints desactivats i fonts; no HTTP/sessió real |
| `php intranet/tests/test-alternate-incident-sync-disabled.php` | **PASS**, exit 0 | Subprocés real retorna 2 i missatge esperat abans de DB/HMAC |
| `php -l` sobre els 16 PHP recuperats | **16 PASS** | No és lint de tot el repositori |

**SUPERADA PER aquesta evidència local**, exclusivament per aquest tall i aquests bytes, l'afirmació anterior que el runner PHP no s'ha executat. El PASS del runner continua sent estàtic. No s'atribueix cap PASS de PHP 8.4 ni de CI a aquestes execucions locals PHP 8.3.

Manifest de les 18 fonts de main:
| Ruta | Blob Git |
| --- | --- |
| `sif/src/Service/IncidentLifecycleService.php` | `9bcf9cc80d69498eb783e1c2af82e01535473d5e` |
| `sif/src/Repository/IncidentRepository.php` | `83812c081f6a68509af86a91faa70a171a2ce19f` |
| `sif/src/Repository/IncidentActionRepository.php` | `285e01c16ac21b2cdb6be0cccb8007c9e4598203` |
| `sif/public/api/incidents/manage.php` | `f7bb29912f3cad2cb9ca713d53b0f300df42741b` |
| `sif/public/sif/incidencies/actions.php` | `a3b3d80685a3ce9562b38441fe6f266640d201f7` |
| `intranet/ajax/sif/sifIncidents.php` | `f9d09ae67f3551374b9cebe0dc442b7c7d04b56a` |
| `intranet/ajax/sif/sifPanelLaunch.php` | `cb0408b3bfdc539adaa8c8582eecd283e6ce84c4` |
| `intranet/SifIncidentPanelRuntimeGate.php` | `f80cd6e3d36231613b0afdd021ba0f588cc6428b` |
| `intranet/sif-verifactu.php` | `0f66a1b015c9189459e80ef3677038339ccf4f2a` |
| `intranet/js/sif-verifactu.js` | `17fc401500ad96c636547168d5e2f430f7127276` |
| `sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql` | `f46960e3f1e831b1bda3584bd7b0ccf26fda1703` |
| `intranet/scripts/sync-sif-incidents.php` | `1ede80af779ace2d61caa717c1886e19bce904a0` |
| `intranet/SifIncidentSyncApplication.php` | `40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10` |
| `intranet/SifInternalIncidentClient.php` | `4d5142da474e0d2cd839e19439d3197b49c740cb` |
| `intranet/SifPanelLaunchToken.php` | `69d9de368ee0aaa576abc360c503b7568e43c259` |
| `intranet/css/sif-verifactu.css` | `538e4fe27aed5a407a17c4617ecd376c452636af` |
| `intranet/tests/test-uc008-intranet-boundary.php` | `ec7bb918b24bf953a55dd2136512d5ac93974e92` |
| `intranet/tests/test-alternate-incident-sync-disabled.php` | `6a8a55e00ca3047e0e7eeecc2d73db0c66b26b3c` |

Runner candidat sense canvis: `4b896fd393a4469dd9fda0c4d5dacacc545ef75f`.

### Pendents i estat de lliurament

**DOCUMENTAT:** revalidació en #920. **IMPLEMENTAT:** workflow nou només en candidata, runner ja en candidata; runtime compartit preservat. **PROVAT LOCALMENT:** tres runners i 16 lints anteriors. **VERIFICAT:** bytes de 19 fitxers i resultats locals. **DESPLEGAT:** no.

**NO EXECUTAT:** suite SIF global, MySQL/concurrència/rollback, HMAC transport real, navegador/rols/sessió/CSRF, menú de la instal·lació, SMTP, AEAT, E2E PRE i comprovació física d'esquema/configuració. No s'executen les verificacions ajornades d'altres fronts ni s'aplica DDL.

Abans d'entorn cal preparar configuració pròpia, secrets externs i permisos, verificar migració i UNIQUE sense suposar-los aplicats, resoldre #733/#819/#864, política de rols/SLA/notificacions i autorització específica de PRE (el gate actual només admet DEV). Fixtures i evidència del destí real són requisits d'E2E, no s'inventen dades o destinataris.

**UC-081 PARCIAL / NO-GO operatiu**, pendent de codi compartit, decisions i proves d'entorn. Cap merge, FTP, migració, activació de flags o desplegament.


## 8. Continuació d'implementació — 16/10/2026

**SUPERADA PER [la implementació de recuperació](2026-10-16-implementacio-recuperacio.md)**, només en branca #920, la qualificació anterior de replay/closure_criteria/journal AEAT com a codi sense correcció candidata. S'han adaptat els tres fitxers canònics de nucli; no es duplica #864 ni #819. Els resultats i limitacions anteriors es conserven com a evidència del seu tall.

Nou control negatiu executat amb servei/repositoris del main fixat i model PDO: 4 PASS / 10 FAIL; mateixos 14 escenaris amb el patch: 14 PASS / 0 FAIL. Contracte estàtic 16/16, frontera Intranet 44/44 i writer alternatiu denegat PASS; lint local PHP PASS. MySQL local no ha pogut obrir sockets; no es declaren SQL/locks/concurrència/callers AEAT/hosting verificats.

Cap backfill, migració, flag, FTP, activació, merge o desplegament. Main no modificat; UC global encara PARCIAL, amb pendents detallats al nou document i README.
