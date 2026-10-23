# UC-008 + UC-081 · Integració selectiva executable (18/10/2026)

**ESTAT: CODI COMBINAT EN BRANCA INTEGRADORA; NO A MAIN.** Cap merge de PR, desplegament, FTP, modificació de BD, migració, reprocessament AEAT, secrets o flags. Aquesta candidata no certifica encara UC-008 ni UC-081.

## 1. Tall immutable i procedència

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Base exacta del lot: `main@ae658a01e82964281ab362dd01c89dd441b589c4`; tree `b92484bb39768911e9cd8f47665add766537923d`.
- Branca: `integration/uc008-uc081-selective-20261018`.
- Es pren cada fitxer amb **el SHA blob exacte de la PR origen**, en quatre commits ordenats i separables. No es fa merge de les branques divergides, ni cherry-pick de documents de control no inclosos en els seus canvis.
- [#1159](https://github.com/orgmeriemprismacat-del/verifactu/pull/1159) HEAD `2786c2cbe9176301876af5b35e0e61836bdf6388` → commit integrador `9597b770d959460f9f10525a87a5c4cfbc11484a`, 14 fitxers.
- [#864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864) HEAD `d9a3e6d8234129812216122fda9e689268d4eb78` → `fcdb2167bd31e1b8edbe84909817362011190e56`, 6 fitxers.
- [#920](https://github.com/orgmeriemprismacat-del/verifactu/pull/920) HEAD `68e8e6b073c5ac81e4ca9adacd2469676b731b51` → `dd2cb92776b02ae3ce3f6fe26bd8a89325c33b08`, 13 fitxers.
- [#1023](https://github.com/orgmeriemprismacat-del/verifactu/pull/1023) HEAD `7fe1895ba9519e23491a84038e9e30e285d2a960` → `1d04c0ddc4c7b3ed1a2cd96e76e7131e2c866a1c`, 4 fitxers.
- Comparació posterior al quart commit: **4 commits ahead, 0 behind, 37 rutes** respecte de la base. Els quatre conjunts de rutes són disjunts. En les onze rutes modificades preexistents, el blob de main coincideix amb el blob de base de la PR font; les modificacions no sobreescriuen millores posteriors.
- `original/` i `codi-drive/` no es modifiquen. Històrics documentals de #864/#920 i fonts #236/#315 romanen conservats.

## 2. Recorregut integrat al codi candidat

1. **INTRANET, default-off**: `SifIncidentPanelRuntimeGate` rebutja fora de DEV. Pàgina `intranet/sif-verifactu.php` i JS canònic amb caché per sessió; POST només de consulta a `intranet/ajax/sif/sifIncidents.php` amb sessió, CSRF i HMAC. El llistat i el resum no mostren zero fals quan el servei no respon.
2. **SIF panel**: `sif/public/sif/incidencies/app.js` (font #864) tracta cinc mutacions, els errors HTTP/JSON estrictes i el resultat ambigu sense reintentar automàticament.
3. **Lifecycle/journal UC-081**: `IncidentLifecycleService`, `IncidentActionRepository`, `IncidentRepository` (font #920) endureixen replay d'ASSIGN, ADD_EVIDENCE, RESOLVE, DISMISS i REOPEN, el hash v2 del criteri de tancament i journal d'AEAT. Es preserven els hashes legacy; cap backfill històric, nova escriptura fiscal antiga ni canvi del worker AEAT fora del patch font.
4. **Bridge i evidències**: preflight intranet PRE només de verificació local (sense SQL/HTTP), revisions Git i timestamps comprovats al SIF, incloent bridge i menú; la verificació final és deliberadament fail-closed.
5. **Menú UC-081**: diagnòstic **DEV-only** de #1023, amb `ConnexioIntranet` read-only i consulta `intra_dev`; no és un preflight de menú PRE ni autoritza DML o activació.

**No integrat ni substituït per aquest canvi:** projector d'avisos #819, front real de navegació/menú i rols, lector restrictiu `intra_pre`, sessions/launch real sobre servidor, SMTP, PDF, Redsys, nous fluxos AEAT o reparacions d'altres UCs. La regla d'UC-008 és gestionar l'expedient i la traça, no reparar indirectament una factura o tramesa.

## 3. Validacions i criteri de sortida

**Comprovat durant la preparació:**
- HEAD, estats i fitxers de les quatre PR contra GitHub.
- Comparació de propietat de fitxers, 37 paths disjunts.
- Blobs exactes de quatre fitxers sensibles llegits de la branca integradora i comparats amb la font (repositori d'accions, JS panell, pàgina intranet i classificador menú).
- Històrics de les PR fonts: #1159 (24 PHP purs natius i 39 V8 simulant mòduls Node), #864 (41 Node aïllats), #920 (lògica parcial aïllada i tests nous no executats sobre HEAD final), #1023 (24 PHP offline). **Són evidències històriques a SHA/àmbit d'origen, no proves noves de la composició**.

**Preparat en aquest mateix lot:** `.github/workflows/uc008-integrated-offline.yml`, PHP 8.4 / Node 22, permisos read-only, lint i runners sense BD per a UC-008/081, JS SIF, client intranet, bridge/menú i comprovació de denegació de production. Un workflow publicat no és un PASS; consultar els passos del run.

**PENDENT / NO EXECUTAT en aquesta composició:** suite completa PHP/MySQL, locks/replay/transaccions i journal sobre base test; navegador/HTTP/CSRF/sessió/HMAC, logout/relogin, menú i recursos, projector, SMTP, document fiscal, Redsys, AEAT real i E2E PRE. Les verificacions d'entorn ajornades continuen ajornades.

## 4. Bloquejos i següents passos

- **Risc integrador prioritari:** provar junts el JS de #864 i el lifecycle de #920, inclosos `409` d'ordres obsoletes, `closure_criteria`, rollback atòmic, antigues claus d'idempotència i `ADD_EVIDENCE` posterior a REOPEN. Un PASS de regressions sintètiques no verifica locks MySQL.
- El menú PRE continua fora d'abast: `InvoiceReadDatabaseConnection` restringeix `SIF_ENV` a development/test. No usar el preflight DEV #1023 per fabricar un `menu.bridge` de PRE ni relaxar el guard sense decisió i prova.
- No duplicar la projecció #819 ni activar el writer alternatiu `intranet/scripts/sync-sif-incidents.php`.
- Revalidar la revisió instal·lada, rols/ACL, seguretat, fitxers de navegació originals, dades i esquemes quan s'autoritzi DEV/TEST/PRE.
- Revisar qualsevol nou commit de main i de les PR font abans de portar la candidata a main. La publicació d'aquesta branca no canvia l'estat dels PR d'origen.

**Estat final del desenvolupament d'aquesta candidata:** COMPOSICIÓ PUBLICADA EN BRANCA, verificació funcional conjunta pendent. **UC-008 NO TANCADA; NO-GO PRE/PROD.** Sense autorització expressa no es farà merge, FTP, flags, migració, AEAT ni desplegament.

Històric i referències SUPERADA PARCIALMENT: els estats antics de «codi només en #864/#920/#1023/#1159, sense candidat conjunt» queden superats **només dins aquesta branca integradora**, no a main ni a producció. Es conserven tots els dossiers originals.

## 5. Manifest i primer CI del candidat

- [Manifest JSON dels 37 blobs font](16-manifest-blobs-integracio-2026-10-18.json): per cada path, PR, HEAD d'origen, estat added/modified i SHA blob exacte. És un inventari de procedència, no una afirmació de desplegament ni de codi integrat a main.
- La PR d'integració és [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176), DRAFT.
- Primer workflow combinat de #1176: run [39152052579](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39152052579) completed/failure; job `integrated-offline` amb `steps=null`. No hi ha prova executable acreditada, ni FAIL funcional reproduït. Els workflows UC-081 `39152052513` i UC-008 evidence `39152052541` tenen el mateix patró. Cal executor CI operatiu o execució local **dels fitxers exactes d'aquest HEAD** per superar la barrera.
- Els tests de PHP 24/24 del validador i 20/20 del bridge corresponen a l'extracció local exacta de #1159 (blobs preservats en el candidat); no s'han executat ni acreditat encara els runners conjunts UC-081 o UI SIF en aquesta branca. NO-GO.

## 6. Enduriment de handoff de sessió i cache (18/10, PR #1176)

**Defecte de codi reproduït per inspecció del candidat compost:** el bootstrap `intranet/inc/comprovarSessio.php` (blob `d5a14eb918583ba487a547574c0c5df4635c324a`) fa una deserialització amb allowlist Usuari/Text, revalida les credencials i refresca rols. Però `intranet/ajax/sif/sifIncidents.php` i `intranet/ajax/sif/sifPanelLaunch.php` tornaven a aplicar `unserialize($_SESSION['usuari'])` sense la mateixa allowlist. No hi havia necessitat funcional de deserialitzar una segona vegada: `$sessionUser` ja és la instància validada pel bootstrap.

**Correcció sobre aquesta branca integradora, sense tocar les quatre PR fonts:** els dos endpoints fan servir `$usuariObject = $sessionUser ?? null` i exigeixen `instanceof Usuari`. Es conserven la barrera de funcionalitat default-off, mètode POST, CSRF, actor/rol, client HMAC, launch i errors. No s'introdueix una altra classe de sessió ni una segona font de rols. Blobs nous: read `ea03b97eac25fbb16ddedcfbd92e41c997ac9e2a`; launch `c79fd23787eabb1225d1eb6d8731f73e3d2b09c7`.

**Enduriment complementari de cache:** el marcador aleatori per sessió de la pàgina intranet es vincula amb HMAC a `[usuari validat, rols vigents normalitzats]`. Un canvi d'usuari o revocació/modificació de rols invalida el namespace anterior, fins i tot si el login reutilitza la sessió PHP. No es desa el nom d'usuari ni el CSRF a la clau del navegador. L'HTML continua publicant només un valor opac de 32 hex. Pàgina blob `ab0e6bb8b6efde852488a0674f32a642dfc8c851`.

**Proves delimitades:**
- Inspecció exacta dels quatre blobs GitHub: 12 comprovacions estructurals PASS per bootstrap, reús de l'actor i eliminació de la segona deserialització, CSRF, cache i rol.
- PHP 8.4 CLI local, 5/5 comprovacions pures de la derivació HMAC: estabilitat, separació d'actors, revocació de rols, normalització de l'ordre/case i rotació de la llavor. No usa BD ni sessió real.
- Nova prova versionada `intranet/tests/test-uc008-session-handoff.php` (blob `b4d41be2d96b5d13c90871a20c33575bb9229fa9`, 16 assertions previstes). Executa inspecció del codi canònic i aïllament de scopes offline; integrada al workflow junt amb `php -l` dels dos AJAX i la pàgina.
- **NO EXECUTAT** encara el runner PHP complet en un checkout de la branca ni el PHP del controlador HTTP amb sessió real. GitHub Actions `steps=null` continua bloquejant la prova del candidat.

**SUPERADA PARCIALMENT** la lectura anterior que donava per suficient un scope aleatori per sessió sense lligam a identitat ni rols. No es modifica el contracte ni l'estat del productor PRE: menú `intra_pre` i les validacions d'entorn continuen pendents. Cap merge a main, desplegament, FTP, migracions, flags, AEAT ni escriptures sobre dades reals.

## 7. Contracte integrat del panell i recuperació d'operacions ambigües (18/10/2026)

**Fonts:** JS del panell SIF provinent de #864, combinat amb `sif/public/sif/incidencies/actions.php` ja integrat i `IncidentLifecycleService` de #920. El flux de `assign/evidence/resolve/dismiss/reopen` conserva els camps de correlació, clau idempotent i, per al tancament, `closure_criteria` i `resolution_notes`; el servei aplica idempotència i bloqueig de lifecycle. L'error HTTP `409` significa conflicte o ordre obsoleta, no un permís per regenerar un idempotency key i repetir sense llegir l'estat.

**Defectes reproduïbles per inspecció del codi anterior:** el panell SIF podia dibuixar zeros falsos si summary/list responien `{ok:true}` sense estructura; dos `view` asíncrons podien arribar desordenats i deixar l'ID anterior com a selecció activa; i un doble submit o resultat ambigu podia obrir una segona mutació amb nova clau abans de revalidar la primera. No s'ha reproduït cap pagament, factura ni incident real.

**Correcció a la branca integradora, sense modificar les PR d'origen:**
- `sif/public/sif/incidencies/app.js` exigeix `total`, `open_total`, `critical_open` i `by_status` numèrics coherents, `count` exacte i llista d'incidències explícita. Malformed read no és «zero».
- `loadDetail` usa una seqüència creixent: una resposta `view` tardana queda descartada i no modifica `currentIncidentId`. El tancament manual del detall invalida peticions anteriors i es comprova que `incident.ID` concorda amb la petició.
- `runMutation` permet només una mutació en vol; exigeix postcondició `incident_id` del registre sol·licitat i `uuid_action` no buit. En `409`, `5xx`, xarxa/JSON ambigu o èxit sense justificant de journal, bloqueja noves ordres fins a una relectura completa satisfactòria. No reintenta automàticament; `400/401/403/404/422` poden tornar a validar-se o corregir-se sense declarar un commit ambigu.
- Les claus d'idempotència continuen generades amb random criptogràfic i no es reutilitzen des de l'UI sense confirmar el cicle; el servei continua essent l'única autoritat de replay/ordre/journal.

**Proves:** el runner `sif/tests/run-uc008-panel-mutations.cjs` s'ha ampliat amb 14 regressions (7 resums/detalls i 7 dobles clics/reintents/relectura de la mateixa incidència), mantenint les 41 de #864. Hi ha **56 casos preparats** en total, però **NO EXECUTATS amb Node CLI** en aquesta integració. Sintaxi de l'app i runner verificada en V8 sobre blobs exactes de GitHub. S'han executat, de forma independent i amb stubs de DOM/HTTP, les funcions productives exactes en V8: **13/13 validacions de summary/list, 3/3 escenaris de vista asíncrona i 6/6 invariants de mutació/recuperació PASS**, sense simular MySQL. Aquests 22 casos de comprovació aïllada **no** equivalen als 54 del runner i no es poden sumar als PASS Node històrics de #864.

**Pendent:** execució Node 22 nativa dels 54 casos, CI amb passos útils, MySQL 8 real amb locks/rollback/replay de #920, navegador/rols/CSRF/launch, cas corrector i evidència PRE. Cap merge, canvis fiscals, FTP, migracions, flags ni desplegament. UC-008 encara NO-GO.

## 8. Relectura obligatòria després d'un resultat ambigu — consolidació de UI i lifecycle

**Semàntica confirmada del codi:** `actions.php` retorna, per a les mutacions d'UC-008, `incident_id` i `uuid_action` des del servei de lifecycle. Un `ok:true` sense aquest justificant no acredita que la mutació s'hagi registrat al journal. La generació d'una clau idempotent nova no és un reintent segur d'una operació amb resposta desconeguda.

**Adaptació implementada a la branca integradora:** `sif/public/sif/incidencies/app.js` rebutja falsos zeros del llistat/resum, descarta respostes de detall desordenades i invalida peticions quan es tanca el detall. També serialitza mutacions de la UI; si hi ha `409`, `5xx`, error de xarxa/JSON, falta de justificant o actualització posterior fallida, impedeix una altra mutació fins a la relectura **de la mateixa incidència que originàriament s'ha enviat**. Llegir una incidència diferent o tancar el detall no desbloqueja un resultat ambigu; `400/401/403/404/422` es distingeixen com a denegacions confirmades. No es reintenta cap ordre automàticament ni es modifica la política fiscal o d'idempotència del servei.

**Regressions versionades:** `sif/tests/run-uc008-panel-mutations.cjs` passa de les 41 regressions de #864 a **56 casos preparats** (7 validacions de lectura/detall, 7 de concurrència, rebuts i relectura). El workflow combinat comprova sintaxi tant del JS com del runner abans d'executar-lo. **NO EXECUTAT amb Node CLI natiu**: les comprovacions realment executades aquí són funcions productives exactes en V8 amb DOM/HTTP/PHP simulats: 13/13 contractes purs summary/list, 3/3 casos de selecció, 6/6 invariants de mutació i 3/3 casos nous de review per `409` amb canvi i retorn de selecció; sintaxi JS i runner PASS en V8. Aquestes comprovacions se solapen conceptualment i no són 25 PASS independents del runner de 55.

**Verificacions pendents:** Node CLI de tot el runner del HEAD, MySQL real de #920 per a locks i replay, HTTP amb sessió/CSRF, transport i E2E, així com la recuperació quan el cas corrector és fiscal o documental. No es presenta la PR com a autorització de merge ni de desplegament.

## 9. Selecció pendent i bloqueig de l'expedient anterior

**Defecte addicional de concurrència de UI:** quan `loadDetail(B)` començava, el panell encara conservava `currentIncidentId=A` fins a la resposta HTTP. Una ordre llançada mentre B carregava podia continuar aplicant-se a A. Ara l'inici d'una selecció diferent fa `currentIncidentId=null` i oculta el detall antic fins que la resposta de B verifica `incident.ID`; si falla, no hi ha cap incidència activa per mutar. Una relectura de la mateixa incidència no desfà el detall fins a completar-se.

**Proves:** una regressió nova `new pending detail disables mutation of prior selected incident` incorporada a `sif/tests/run-uc008-panel-mutations.cjs`, total **56 casos Node preparats**, NO EXECUTATS amb Node CLI/CI en aquest HEAD. Execució V8 de la funció `loadDetail` exacta amb respostes HTTP diferides: selecció A confirmada, canvi a B deixa ID actiu nul, recepció confirmada de B fixa l'ID B (3/3 invariants PASS). Sintaxi V8 de JS i runner PASS. No és una prova DOM/browser real ni MySQL.

## 10. Confirmació independent al journal de la incidència original (18/10/2026)

**Defecte reproduït sobre el JS anterior de la #1176:** si l'operador enviava una acció a A i després seleccionava B mentre arribava la confirmació d'A, el panell actualitzava B i mostrava èxit sense tornar a llegir A. Una resposta HTTP `ok=true` amb `incident_id` i `uuid_action` no era prou evidència per atribuir el justificant al journal consultable de la incidència original. A més, després d'un ACK d'escriptura, un `403` produït durant la lectura del journal s'interpretava falsament com a denegació definitiva de l'escriptura i deixava desbloquejar noves ordres.

**Correcció selectiva publicada al candidat #1176:**
- `verifyMutationReceipt(id, uuid)` fa un POST same-origin a `actions.php` amb `action=view` sobre **l'ID original capturat abans d'enviar** i exigeix `incident.ID` coherent, `actions` array i `UUID_ACTION` igual al justificant del lifecycle. No intercanvia el detall visual quan s'ha seleccionat una altra incidència.
- Només després d'aquest readback pot aparèixer èxit; un formulari d'evidència només es reseteja després d'una confirmació i refresc correcte. Si l'usuari està consultant B, l'èxit identifica explícitament «incidència #A» en comptes d'atribuir-lo implícitament a B.
- `writeAcknowledged` distingeix errors **de la fase d'escriptura** d'errors **de verificació posterior**. Un `401/403` de relectura posterior a l'ACK manté `mutationNeedsReview=true`; no equival a una denegació de la mutació original. Sense justificant coherent, no hi ha reintent automàtic ni confirmació de resultat.

**Evidència limitada de l'actualització:**
- Control negatiu en V8 de la funció productiva anterior: ACK d'A amb selecció posterior de B mostrava èxit després de llegir únicament B; un `403` de readback posterior a ACK deixava `mutationNeedsReview=false`.
- Funcions exactes extretes del JS corregit i executades en V8 amb stubs de lectura: 5/5 casos de confirmació/no-confirmació i 4/4 casos de `403/401/500`/journal correcte, PASS; sintaxi del JS i runner PASS.
- El runner original `sif/tests/run-uc008-panel-mutations.cjs` ja té **59 casos declarats** (36 creats pels dos bucles i 23 explícits), incloent journal absent, selecció canviada i readback `403`; aquests 59 casos **no s'han executat de manera íntegra amb Node natiu**.
- Nou `sif/tests/run-uc008-journal-receipt.cjs`: deu comprovacions purament offline de les funcions productives extretes, de les quals **10/10 PASS en V8 amb mòduls Node simulats**. Afegit al workflow conjunt (lint + execució Node); no s'ha acreditat encara una execució Node CLI de la branca, ni un navegador real.

**Límit encara crític (NO-GO):** un resultat de transport ambigu sense ACK i sense journal visible pot rebre un readback manual posterior mentre la primera petició encara acaba. El panell encara no disposa d'un procediment durable per **reutilitzar exactament la mateixa clau d'idempotència i el mateix payload** després de reiniciar la pàgina; generar una clau nova continua sent un risc de duplicació. Aquest risc exigeix contracte de recuperació/persistència del comandament o decisions explícites abans d'habilitar el procés en entorns. No marcar UC-008 completa només perquè el readback d'un ACK funciona.

**No tocat:** servei i repositoris propietat de #920, fiscalitat i workers, `original/`, `codi-drive/`, BD o flags. El projector #819 i el menú PRE continuen dependències independents. No merge, desplegament o acceptació d'entorn.

## 12. Recuperació autoritativa amb clau idempotent exacta

**SUPERADA PARCIALMENT la cerca de correlació al `view` descrita en les primeres versions d'aquest dossier.** A la candidata #1176 s'ha afegit el helper read-only `IncidentOperationRecovery` i l'acció `recover` del controlador del panell. La identitat de l'operació es comprova al journal amb `IDEMPOTENCY_KEY`, `INCIDENT_ID`, `ACTOR_ID`, `ACTION_TYPE` i `CORRELATION_ID`; el `UUID_ACTION` confirma l'escriptura. No es fa cap DML ni se suposa que una fila absent signifiqui una petició fallida. El client només allibera la marca si el SIF retorna `RECORDED`, justificant no buit i `retry_authorized=false`. En qualsevol altra situació continua bloquejat.

[Contracte nou, dades, SHAs, proves natives 15/15 i pendents](18-recuperacio-autoritativa-clau-exacta-2026-10-18.md). **NO-GO:** no hi ha ledger pre-submit durable entre sessions/dispositius, ni proves de MySQL real/HTTP/CSRF/E2E. Els fronts #920/#819/#1023 mantenen la seva responsabilitat, sense merge o deploy.

## 11. Continuïtat del bloqueig després de reload: implementació acotada i NO-GO global

**SUPERADA PARCIALMENT** la fotografia de l'apartat 10 que deia que no hi havia cap recuperació després de recarregar. En aquesta branca integradora, el panell disposa ara d'un **guard fail-closed amb `sessionStorage`** per la mateixa sessió i pestanya; això no és una custòdia durable global ni un retry automàtic.

[S'ha documentat el contracte executable, totes les rutes i les decisions encara pendents al dossier 17](17-recuperacio-pendent-sessio-2026-10-18.md). Comprovar especialment que `sif/public/sif/incidencies/index.php` genera un scope opac HMAC vinculat a l'actor i sessió PHP; que `operationBase` grava abans del POST només acció, incident, correlació i idempotency key (sense notes/evidència); i que el marcador bloqueja noves comandes després de reload fins que `view` troba la mateixa `CORRELATION_ID` i `ACTION_TYPE` al journal original. Errors de storage, registres corruptes, lectures fallides i journal absent no alliberen cap bloqueig. Una resposta HTTP de write confirmada exigeix a més coincidència de `UUID_ACTION`.

**Regressions de codi executades:** `sif/tests/run-uc008-pending-recovery.cjs` (20/20 PASS) i `sif/tests/run-uc008-journal-receipt.cjs` (10/10 PASS) amb V8 i mòduls Node simulats, executant les funcions productives exactes dels blobs publicats. El workflow combinat inclou ambdós runners i `node --check`, però la seva execució amb Node CLI / CI no ha quedat acreditada; no tractar els 30 PASS aïllats com a tests E2E o MySQL.

**P1 PENDENT DE DECISIÓ, no considerat implementat:** recuperació inter-pestanya, inter-dispositiu i inter-sessió, o davant d'esborrat de storage. Sense un ledger o procediment autoritatiu no es pot garantir que un nou login no generi una altra clau. Tampoc es conserva el payload sencer ni es permet reenviar automàticament la comanda pendent. No donar GO d'UC-008 ni activar el panell en PRE/PROD. La implementació parcial no altera ni esborra les decisions i pendents d'idempotència de #920.

## 13. Sincronització amb el nou HEAD propietari de #920 (19/10/2026)

El primer lot integrador de #920 provenia del HEAD `68e8e6b073c5ac81e4ca9adacd2469676b731b51`. El front propietari va avançar, amb una base fast-forward i sense canvis en altres repositoris, al HEAD `4f96156b25383ed204070ed1c3a3f60437465deb` (tres commits nous).

**Blobs portats exactament de la font propietària a #1176**, després de comprovar que cada destí encara era idèntic al blob de la font antiga:
- `sif/src/Service/IncidentLifecycleService.php` → `82decaf2df1742f33a4e01a1ed3f62497a03d0ff`. Replays d'ASSIGN exigeixen estat, responsable, prioritat i absència de dades de tancament residuals. Replays de REOPEN exigeixen `OPEN`, sense responsable ni metadades de tancament antigues. Errors 409, no reutilització falsa.
- `sif/tests/Integration/IncidentLifecycleRecoveryTest.php` → `264db0dd3c84a4f636374ccca01f113db2628529`. Quatre casos nous de drift de prioritat, tancament i responsable després de journal.
- `sif/tests/run-uc081-boundary-contract.php` → `7a47b1f7c247fd0fa559508bb32e9cbf7bfbb65a`. Tres nous controls estàtics per aquests invariants.

**Verificació disponible:** els tres hashes resultants de la candidata coincideixen amb la font #920; 11 comprovacions estàtiques sobre les tres fonts exactes: 11 PASS / 0 FAIL. **NO executats** encara el runner PHP complet UC-081 ni tests MySQL/locks amb aquests SHA. El ledger, journal i migracions fiscals no s'han modificat.

La candidata també incorpora l'enduriment transversal de claus idempotents descrita a [dossier UC-008/19](19-idempotencia-claus-exactes-collacio-2026-10-19.md): `IncidentActionRepository`, `IncidentRepository` i `IncidentOperationRecovery` rebutgen reutilitzacions amb clau recuperada diferent byte-a-byte encara que la consulta SQL sota VARCHAR col·lacionat l'hagi retornat. El propietari #920 ha rebut avís a la seva PR; els dos canvis del repo en aquesta integradora no es fan passar per integrats a la branca font.

**SUPERADA PARCIALMENT** la fotografia inicial del manifest de 37 blobs de PR font: és un snapshot de procedència, no un manifest complet de l'últim HEAD. Revalidar les fonts i main abans d'un futur merge. Estat: IMPLEMENTAT en branca / PROVES CONJUNTES PENDENTS / NO-GO / NO DESPLEGAT.


## Integració de les correccions AEAT finals i regressions UI — 20/10/2026

**Candidata conjunta:** PR #1176, branques fonts [#920](https://github.com/orgmeriemprismacat-del/verifactu/pull/920), [#864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864), [#1159](https://github.com/orgmeriemprismacat-del/verifactu/pull/1159), [#1023](https://github.com/orgmeriemprismacat-del/verifactu/pull/1023). **No integrada a `main`**. Aquest increment no canvia SLA, rols ni flags i no toca projectors.

### Darrera conciliació selectiva del nucli #920

El `IncidentLifecycleService` ja era byte-idèntic al HEAD #920. El `IncidentRepository` de #1176 mantenia un guard addicional que la font encara no tenia: `hash_equals($key, $row['IDEMPOTENCY_KEY'])` per evitar col·lisions de col·lacions SQL que no són igualtats de bytes. **Només** s'ha actualitzat el mètode `resolveAeatQueueReview()` des de la font; la guarda byte a byte de `findByIdempotencyKey()` roman intacta.

La versió conjunta ara exigeix prefix literal `AEAT_`, última acció `ID, NEW_STATUS` coherent amb `errors_verifactu.ESTAT`, RESOLVE SYSTEM traçable i rollback/savepoint si hi ha divergència, sense fabricar OPEN històric. També conserva la comparació byte-exacta de `IncidentActionRepository`.

S'han importat **exactament** els blobs de #920:
- `sif/tests/Support/Uc081MemoryPdo.php`: `52920e5d7a40b2bfbefc93c50ddc41705e979019`;
- `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`: `36364ff9d5b2f5a6eec23e06b08236af71335729`, **36 tests preparats**;
- `sif/tests/run-uc081-boundary-contract.php`: `2ec8d0d90402e4b30c3006f8bea8f915db8477f6`.

El dossier UC-081 s'ha ampliat amb la font i les advertències pròpies de la integradora. No es pot afirmar que el runner PHP complet dels 36 escenaris s'hagi executat en aquest HEAD.

### Proves reals sobre JavaScript de #1176

S'han executat els **runners versionats** de #1176, amb el JavaScript/HTML dels blobs GitHub corresponents, en **V8 amb substituts de `node:fs`, `node:vm`, `node:crypto`, DOM, HTTP i Storage**. No equival a executar Node CLI natiu, navegador real, servidor PAY ni sessió real:

| Runner | Resultat |
| --- | --- |
| `run-uc008-panel-mutations.cjs` | **60/60 PASS** |
| `run-uc008-pending-recovery.cjs` | **39/39 PASS** |
| `run-uc008-journal-receipt.cjs` | **13/13 PASS** |
| `run-uc008-previous-session-refresh.cjs` | **11/11 PASS** |
| `run-uc008-logout-contract.cjs` | **9/9 PASS** |
| **Total d'aquestes cinc suites V8** | **132/132 PASS** |

Al runner general del panell es va corregir **només un patró de test** per reconèixer el missatge català en singular o plural (`comanda`/`comandes`), sense relaxar el bloqueig funcional. L'app integradora manté un control més estricte que l'owner #864: custòdia pre-POST en `sessionStorage`, `REVIEW_REQUIRED` amb readback del journal, validació del justificant de commit i bloqueig de noves claus en resultat incert. No s'ha reemplaçat per un reintent cec de #864.

### Notificacions: nova dependència protegida, no consolidada

S'ha obert [#1193](https://github.com/orgmeriemprismacat-del/verifactu/pull/1193), un guard read-only del sync canònic DEV amb inventari d'**ambdues categories** `SIF_INCIDENCIA`/`SIF_INCIDENT` i identitats UUID versus `INCIDENT:<ID>`. Aquest codi **NO** està a #1176 ni resol l'arquitectura de la issue #819. Les identitats legacy, l'outbox, la destinació dels avisos, el control de cursa abans del lock i una possible migració continuen pendents. No habilitar cap escriptor alternatiu.

**Resten NO EXECUTATS:** suite PHP íntegra #1176, MySQL 8, col·lacions/locks/rollback real, sessionStorage interdispositiu/ledger pre-submit durable, navegació Intranet/menu PRE, RBAC/CSRF/HMAC, notificacions reals/SMTP, AEAT, browser E2E, deployment. **UC-008/UC-081 encara PARCIAL / NO-GO operatiu.** Cap merge, FTP, DDL, flags ni desplegament.


## 21/10/2026 — notificacions: guard sota lock integrat sense activar el sync

**Aquesta addenda SUPERADA PARCIALMENT** la frase anterior «#1193 no inclosa en #1176». S'ha incorporat **selectivament** la font [#1193](https://github.com/orgmeriemprismacat-del/verifactu/pull/1193) al mateix front integrador [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176), sense fer merge ni canviar `main`.

**Fitxers copiats byte-idèntics des de #1193:** `intranet/SifIncidentSyncRunner.php`, `intranet/SifIncidentSyncApplication.php`, `intranet/SifIncidentNotificationOriginGuard.php`, `intranet/tests/test-uc081-notification-origin-guard.php`, `intranet/tests/test-uc081-notification-sync-under-lock.php` i el dossier [UC-081 de notificacions](../UC-081/2026-10-20-notificacions-origen-preflight-no-go.md). Els SHA de contingut es van comparar amb els blobs de la font a cada promoció, sense diferència. La prova d'origen es va actualitzar a posteriori per reconèixer la nova ubicació del callback; aquest últim blob també coincideix amb el propietari.

### Límit de concurrència cobert amb codi

La versió inicial del guard feia SELECT abans del `GET_LOCK` del runner, amb una finestra TOCTOU. El runner té ara l'últim argument opcional `?callable $afterLockPreflight = null`; crida el callback **dins del bloqueig consultiu canònic i abans del fetch de pàgina**, i garanteix `RELEASE_LOCK` en el `finally` en cas d'excepció. Els callers de sis arguments són compatibles. La `SifIncidentSyncApplication` manté el flag i la base només DEV, l'host HTTPS i els rols configurats, i envia el guard com a `afterLockPreflight`, **mai com a segon writer**.

La consulta només llegeix `ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF` per a les categories `SIF_INCIDENCIA` i `SIF_INCIDENT`, amb límit de 1001. Origen `INCIDENT:<ID>`, UUID no coherent, col·lisions o inventari massa gran bloquegen la projecció abans de cap mutació. El runner alternatiu manté la barrera `exit(2)`. **No** es normalitzen inventaris ni s'assignen destinataris.

**Evidència real en aquesta continuació:** 20/20 invariants estructurals PASS sobre vuit fitxers GitHub de la candidata conjunta (ordre lock/guard/fetch/release; gates originals; categories; no DML en el guard; test de lock; escriptor alternatiu en quarantena). S'ha preparat el test PHP natiu `test-uc081-notification-sync-under-lock.php` i `php -n` al workflow `.github/workflows/uc008-integrated-offline.yml`, que ha estat actualitzat també per a lint i triggers. **Encara no hi ha PASS acreditat de l'execució PHP nativa ni de CI del nou HEAD**. Les 132 regressions JS V8 del lot anterior es referien a l'app d'incidències abans d'aquest canvi de notificacions, que no l'ha modificada.

### Pendents de codi/decisió/entorn (NO-GO)

- **#819:** triar i aprovar mapping UUID / `INCIDENT:<ID>`, sanejar incidents sense UUID, inventari real, possible migració i comprovació de permisos/RBAC/SMTP. El lock canònic **no coordina** altres escriptors que l'ignorin.
- **UC-008/081:** custòdia immutable pre-submit entre pestanyes/dispositius/actors o procediment formal de revisió, sense generar mai una clau nova d'una ordre incerta; no programar una nova política sense decisió aprovada.
- **Intranet PRE:** policy d'accés a `intra_pre` read-only, rols/menú/assets i proves de sessió/navegació, sense canviar el lector DEV/TEST per bypass.
- **Verificacions:** PHP natiu offline de HEAD, MySQL locks/col·lacions/rollback, HTTP/HMAC/CSRF, navegador, concurrència, outbox, SMTP i E2E.

**Estat:** codi implementat i present en candidata conjunta, no integrat a `main`, no validat en entorn; NO-GO d'activació. Sense flag, deploy, DDL/DML, FTP, dades reals ni segon writer.


## 22/10/2026 — inventari d'origen sense escriptures, URL signada estricta i proves natives

Nou lot additiu de la #1176, seleccionat des de [#1193](https://github.com/orgmeriemprismacat-del/verifactu/pull/1193): `SifIncidentSyncApplication.php` blinda host/path HTTPS i rebutja ports explícits en el SIF signed URL; `intranet/scripts/uc081-notification-origin-preflight.php` permet un **inventari CLI DEV, només SELECT**, sobre `intra_dev` amb el lector canònic. Consulta max 1001 files de categories `SIF_INCIDENCIA` i `SIF_INCIDENT`, retorna només recomptes i codis d'error redaccionats. Fora de `SIF_ENV=development`, exit 2 `ENVIRONMENT_BLOCKED` abans de dependències. A DEV sense BD autoritzada, exit 2 `QUERY_FAILED`. Cap operació d'alta/rectificació, notificació, correu ni sincronització real.

`intranet/tests/test-uc081-notification-origin-cli-no-db.php` executa sis entorns sintètics i verifica absència de secrets/DSN, denegació del CLI i no-DML; `test-uc081-notification-sync-under-lock.php` prova, amb fake mysqli, el guard de port i que una URL normal es continua sotmetent a RBAC. El workflow offline de la integradora inclou el lint/runner/denegació en producció.

**PROVA EXECUTADA LOCAL PHP 8.4.24** amb **set fitxers byte-idèntics a GitHub**: `test-uc081-notification-origin-guard.php` 46/46, `test-uc081-notification-sync-under-lock.php` 28/28, `test-uc081-notification-origin-cli-no-db.php` 39/39, total **113 PASS / 0 FAIL**, i 7/7 lint PASS. Control negatiu: app pre-correcció port, blob `8d5db09a481bc0470cba1734bccf802b500bce61`, exit 255; app corregida blob `ad6aedb83437f81c653557bb65979093b7c97c04`, test 28/28 PASS. La llista completa de SHA correctes i les limitacions es troben a [l'evidència versionada](../../05-proves-i-evidencies/UC-081/2026-10-22-notification-native-underlock-cli.json).

**Limitacions concretes:** es varen substituir els components de prova `mysqli`, bridge de pàgina buida, audience resolver i dos fitxers de categories, **no** la classe canònica del runner/guard/app ni els tres scripts de test. Sense dades personals, MySQL/InnoDB/locks reals, HMAC/HTTP, SMTP, navegació Intranet o E2E. Passar un inventari **NO** autoritza flags o migració ni resol l'issue #819. Continua PENDENT l'aprovació del ledger durable UC008, payload/procedència atòmica amb #920, rols/menú PRE i política de notificacions. PR DRAFT, no merge, no deploy, no DDL/DML.


## 22/10/2026 — Bloqueig de paquet PAY identificat (issue #1226)

**NOU BLOQUEIG REAL de publicació del codi integrador**, independent dels pendents de decisió. El manifest compartit `sif/config/pay-domain-deployment.json` de `main` (blob `5472b4dcab7afdc9d0f47d026742b43758fb6b7d`, 965 entrades `sifFiles`) ja inclou el panell `public/sif/incidencies` i lifecycle, però NO declara:
- `src/Http/IncidentDurableRequestGuard.php`
- `src/Service/IncidentCommandPreparation.php`
- `src/Service/IncidentOperationRecovery.php`

`actions.php` de #1176 invoca `IncidentCommandPreparation::enabled()` fins i tot amb la flag durable OFF, usa `IncidentOperationRecovery` per consulta i sempre pot consultar el guard de redacció d'errors. Sense els tres fitxers en el paquet privat PAY, el nou controlador podria fallar amb classes absents. **No és segur desplegar-lo així.**

En lloc d'editar el manifest compartit que altres fronts (#976/#1099/#1115) mantenen simultàniament, s'ha publicat un **contracte executable de paquet** `sif/tests/run-uc008-pay-manifest-gate.cjs` a aquesta branca. Valida que les tres rutes apareixen exactament una vegada a `sifFiles` i que les fonts físiques existeixen. `--require-ready` retorna exit 2 quan falten rutes, hi ha duplicats, no existeixen fitxers o el JSON és invàlid. En mode offline d'inspecció imprimeix només `manifest_ready`, llistes de rutes i `release_authorized=false`; no altera cap fitxer ni concedeix GO.

**Proves natives executades Node.js 22.16.0 amb fixtures sintètiques:** 6/6 PASS; manifest sense tres rutes `--require-ready` exit 2; manifest complet + fonts sintètiques exit 0; manifest invàlid exit 2; `node --check` PASS. L'inventari real de main s'ha llegit amb GitHub i confirma 0/3 rutes; **NO s'ha executat el builder PAY sobre un checkout real**. Les rutes només s'hauran d'afegir al manifest **vigent** pel front propietari, preservant els altres canvis, segons [issue #1226](https://github.com/orgmeriemprismacat-del/verifactu/issues/1226).

La porta d'inspecció s'ha afegit al workflow offline de la #1176, però el mode estricte és un bloqueig de **release** i no una prova que el codi estigui desplegable. [Evidència delimitada](../../05-proves-i-evidencies/UC-008/2026-10-22-pay-runtime-manifest-gate.json). **Encara NO-GO:** manifest pendent, model durable/DDL no aprovats, binding immutable del payload amb #920, identitats #819, MySQL/ACL/CSRF/menú PRE i E2E. Cap merge, FTP, SQL, flags o deploy.
