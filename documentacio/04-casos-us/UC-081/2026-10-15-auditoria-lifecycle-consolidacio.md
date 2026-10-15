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
6. **Avisos:** `intranet/scripts/sync-sif-incidents.php` usa feed `sync_page` i projecció local de notificacions, sense ser font fiscal. La sincronització alternativa `SifIncidentSyncApplication` està bloquejada fora de DEV. No s'ha acreditat SMTP/outbox de UC-081 ni destinatari real; aquest és un contracte a decidir, no un enviament de correu existent.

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
