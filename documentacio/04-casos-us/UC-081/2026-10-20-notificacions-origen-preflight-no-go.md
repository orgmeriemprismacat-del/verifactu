# UC-081 — barrera d'identitat d'origen abans de sincronitzar avisos Intranet

**Data de tall:** 20/10/2026  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base de la candidata:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`  
**Estat:** DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT ACOTADAMENT / NO DESPLEGAT / **NO-GO d'activació**.

## Decisió i abast

La [issue #819](https://github.com/orgmeriemprismacat-del/verifactu/issues/819) continua **OPEN**: els dos models històrics de procedència d'incidències, `ID_EVENT_ORIGEN=UUID` (consumidor canònic `SifIncidentSyncRunner`) i `INCIDENT:<ID>` (projector alternatiu de #597, quarantena), no es poden reconciliar ni migrar sense revisar identitats i dades reals. No s'autoritza canviar de model, crear dos escriptors, fer backfill ni aplicar DDL. `AGENTS.md`, el registre canònic i DEC-GOV-2026-10-11-01 continuen vigents.

Aquesta candidata **no resol la decisió d'identitat**: només afegeix un control defensiu de **lectura** a l'únic sincronitzador canònic preparat. Si detecta qualsevol fila legacy/malformada/doble d'incidència SIF, aborta **abans** de la primera projecció en lloc de crear duplicats o silenciar conflictes.

## Fitxers i procedència

| Destí canònic | Acció i propietat | Justificació |
| --- | --- | --- |
| `intranet/SifIncidentNotificationOriginGuard.php` | Nou helper pur + preflight SELECT, sota #819 | Inspecció limitada de `notificacions` sense dades personals ni SQL de mutació |
| `intranet/SifIncidentSyncApplication.php` | Integració selectiva sobre `main@40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10` | Crida guard després de gates de DEV/host/HTTPS, abans de destinataris i `SifIncidentSyncRunner::run()` |
| `intranet/tests/test-uc081-notification-origin-guard.php` | Prova pura i invariants del punt d'integració | Proteccions de formats, duplicats, UUID absents, dades inesperades i absència de DML |
| Aquest dossier | Nou, sense reclassificar històrics | Diferenciació d'implementat/provat/pendents |

**Sense canvis** a `intranet/scripts/sync-sif-incidents.php`, que conserva `exit(2)` abans de dependències o connexions. No es toquen `SifIncidentNotificationProjection.php`, `SifIncidentNotificationBridge.php`, BD, fluxos AEAT, `original/`, `codi-drive/`, permisos ni flags.

## Reconciliació de categories (20/10/2026)

En comprovar l'escriptor canònic s'ha detectat que `NotificacionsService::fromSifIncident()` desa `CATEGORIA='SIF_INCIDENCIA'`, mentre que `SifIncidentNotificationProjection` de la font alternativa utilitza `CATEGORIA='SIF_INCIDENT'`. Un preflight que només llegís `SIF_INCIDENT` seria insuficient i podria ometre conflictes del consumidor que ja existeix a `main`.

**Correcció publicada en aquesta mateixa candidata:** el SELECT inclou **ambdues** categories per a `ORIGEN_SISTEMA='SIF'`, i el test comprova el contracte de tots dos escriptors per impedir futures regressions silencioses. Si l'esquema/dades canvien, es continua fallant tancat. Aquest ampliament és **només de lectura**, no implementa cap reconciliació, no reinterpreta `SIF_INCIDENCIA` com `SIF_INCIDENT` ni habilita cap writer.

La consulta preflight està fora del lock de sincronització; sense validar l'ordre real de concurrència/activacions d'entorn, un PASS d'inventari no garanteix una instantània immutable. Es manté el **NO-GO** i la decisió oberta #819.

## Contracte efectiu

1. `SifIncidentSyncApplication` exigeix encara `INTRA_NOTIFICACIONS_SYNC_ENABLED`, `INTRA_NOTIFICACIONS_EXPECTED_DB=intra_dev`, origen DEV, endpoint HTTPS/host/signature path exacte i actor/rols configurats.
2. Després de validar host/entorn, `assertCompatible(mysqli)` executa només `SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF FROM notificacions WHERE ORIGEN_SISTEMA='SIF' AND CATEGORIA IN ('SIF_INCIDENCIA', 'SIF_INCIDENT') ORDER BY ID ASC LIMIT 1001`.
3. Un inventari de més de 1000 files, `INCIDENT:<ID>`, origen desconegut, UUID invàlid/absent, col·lisió d'origen/UUID, camps imprevistos o desajust origine↔UUID és **REVIEW_REQUIRED** i provoca una excepció sense exposar les identitats consultades; no fa migracions.
4. Una base buida o només amb UUID coherents supera **aquest preflight** però no autoritza la sincronització o el desplegament: `activation_authorized=false` fins i tot en `inspect()` satisfactori. Els gates de configuració, rols, permisos i entorn continuen sent obligatoris.
5. La política de paginació completa/relectura i el bloqueig de només un escriptor del runner canònic no es modifiquen.

## Evidència reproduïble i limitacions

- Tres blobs publicats llegits exactament: helper `44dd324e1ffe3e37904b37f8237ce0d36fd2bb9c`, app `881984cf6b566b34e3c8730a3847f983ae09bbac`, test `5e24dd9455992eaa866e208f2d3529f8d99d2a21`.
- **PHP 8.4.24 local:** `php -l` PASS del helper i test inicial; 36 comprovacions pures `inspect()` PASS en mostra sintètica. Sis comprovacions addicionals del punt d'integració han estat afegides a la versió definitiva del test. La classe canònica i els fitxers remots s'han examinat de manera estructural: **13/13 comprovacions estàtiques PASS** sobre els blobs actuals. Les sis proves afegides no acrediten `mysqli` real.
- **No executat:** connexió `mysqli`/MySQL en `intra_dev`, SELECT sobre files reals, tests PHP complets en checkout autenticat amb dependències, sincronització HMAC, notificador/outbox/SMTP, ACL/rôls de hosting, navegador, PR conjunta #1176, CI funcional, PRE i PROD. Cap inserció/actualització de notificacions.

## Resten pendents — NO-GO

- Resolució de #819 amb taula d'identitats real, decisions i migració revisada si cal: UUID legacy absent, equivalència `INCIDENT:<ID>` ↔ UUID, constraints i efecte sobre `notificacions_usuaris`.
- L'únic runner canònic ha de continuar **desactivat** fins a autorització expressa, verificació d'inventaris i proves en les bases nominades, inclòs SMTP i revocació RBAC.
- #920 és responsable del lifecycle; #864 del panell PAY; #1176 de la integració UC008/081; #1023 del diagnòstic de menú DEV. No s'atribueix aquest helper al codi integrat ni es fan PRs competidores sobre els seus fitxers.

**Accions deliberadament no realitzades:** merge, FTP, desplegament, DDL/DML, flags, execució del runner, correu SMTP, AEAT, secrets o backfill.

**Criteri per fusionar i activar:** revisió del codi i comprovació dels tests natius, decisió d'identitat de #819 i pla d'acceptació d'entorn separats. Aquest control no és una autorització per operar.


## Addenda 21/10/2026 — el preflight passa al bloqueig canònic

**SUPERADA PARCIALMENT** la limitació anterior «la consulta preflight està fora del lock». El codi anterior de #1193 era una verificació read-only però tenia una finestra TOCTOU entre el SELECT i `SifIncidentSyncRunner::run`. Ara `SifIncidentSyncRunner::run` accepta **opcionalment** `?callable $afterLockPreflight = null` com a últim argument, sense modificar els sis arguments existents, i invoca aquest callable **dins del seu `try/finally`, després de `GET_LOCK('prisma_intra_sif_notificacions_v1', 0)` i abans de `$fetchSignedPage` o `projectAuthorizedPage`**. Qualsevol excepció allibera el lock al `finally` sense projectar ni consultar dades remotes.

`SifIncidentSyncApplication` conserva els gates previs de feature flag desactivada, BD `intra_dev`, entorn de font development, HTTPS i path signat. Crida el runner amb `afterLockPreflight: static function (mysqli $lockedDb): void { SifIncidentNotificationOriginGuard::assertCompatible($lockedDb); }`. Així el guard inspecciona les categories `SIF_INCIDENCIA` (canònic) i `SIF_INCIDENT` (històric alternatiu) dins **del mateix lock que usa el sync canònic**. L'escriptor alternatiu continua en quarantena abans de dependències.

**Nova prova preparada en branca:** `intranet/tests/test-uc081-notification-sync-under-lock.php`, que comprova l'ordre `GET_LOCK → preflight → fetch → RELEASE_LOCK`, la compatibilitat dels callers antics, i —només si no hi ha ext-mysqli— executa el runner PHP real amb dobles mysqli per acceptació d'una pàgina buida, rebuig d'origen `INCIDENT:15`, lock no disponible, alliberament del lock i zero fetch si falla el guard. Amb ext-mysqli la prova fa els controls estàtics sense obrir cap connexió real. La prova existent d'orígens ha estat adaptada al nou callback i ja no assumeix que el preflight corre abans del runner.

**Estat de proves del HEAD nou:** fitxers publicats i hashes Git verificables, contracte funcional preparat. **No s'ha executat encara el test PHP natiu complet del HEAD** ni MySQL/HTTP/SMTP/entorns; cap número PASS històric de l'antic HEAD no es reutilitza com a prova d'aquest nou codi. La comprovació estàtica del contracte s'ha de tornar a executar abans d'autoritzar una fusió.

**Límit important:** el lock evita la cursa **entre dos processos del runner canònic que comparteixen aquest mateix lock**, no protegeix automàticament contra un antic escriptor que l'ignori, ni contra migracions/canvis SQL externs. Per això l'issue #819 continua oberta, no hi ha cutover, reconciliació d'identitats, política RBAC nova ni GO de sincronització. **No s'ha fet merge, DDL, DML, FTP, flag ni desplegament.**


## Addenda 22/10/2026 — URL signada estricta i inventari CLI DEV natiu

**Corregit al mateix front #1193, promogut exactament també a #1176; no main/merge/deploy.** A `SifIncidentSyncApplication` s'ha descobert un bypass del binding del transport signat: `parse_url` comprovava HTTPS, host i path però no el camp `port`. Per exemple, una URL sintètica `https://pay-dev.prisma.cat:8443/api/incidents/manage.php` passava el filtre previ i podia dirigir el client HMAC a un servei en un port diferent. Ara **rebutja qualsevol port explícit**, també `:443`, abans de consultar rols o sincronitzar; també es mantenen els rebutjos d'userinfo, query, fragment i HTTP.

Per reduir la dependència d'inventaris no presents, s'ha publicat un **CLI de diagnòstic read-only** `intranet/scripts/uc081-notification-origin-preflight.php`. És executat únicament des de CLI amb `SIF_ENV=development`; tot altre entorn retorna `ENVIRONMENT_BLOCKED` i exit 2 *abans de dependències o BD*. A DEV utilitza `ConnexioIntranet::prepare` amb connexió restrictiva exactament `intra_dev`, consulta fins a 1001 files de les categories `SIF_INCIDENCIA` i `SIF_INCIDENT` i reutilitza `SifIncidentNotificationOriginGuard::inspect`. Sortida JSON: recomptes i codis de revisió, **mai UUID, id d'origen, URL, detalls, credencials o SQL**. Una consulta denegada o fallida retorna `QUERY_FAILED`, exit 2 i error genèric. Fins i tot el resultat compatible conserva `activation_authorized=false` i `production_authorized=false`. No obre cap writer, no aplica migracions, no fa backfill.

**Evidència nativa executada, PHP CLI 8.4.24**, amb fitxers productius/de tests extrets byte-exactes de GitHub (hashes Git publicats a `documentacio/05-proves-i-evidencies/UC-081/2026-10-22-notification-native-underlock-cli.json`): 46/46 comprovacions d'identitat PASS, 28/28 del runner i el transport PASS, 39/39 del CLI PASS = **113/113**; 7/7 lints PASS. Control negatiu: aplicació abans del fix del port blob `8d5db09a481bc0470cba1734bccf802b500bce61` falla el nou test (exit 255); la corregida `ad6aedb83437f81c653557bb65979093b7c97c04` passa 28/28. La classe real de sync, el guard, l'app i els tests van usar dobles de `mysqli`, amb bridge de projecció buida i auxiliars de categoria/rol simulats: **no** s'ha utilitzat DB/MySQL, notificacions, HMAC ni SMTP. La suite de 113 comprovacions és offline, no prova funcional completa en entorn.

L'eina CLI i la seva prova nativa són incloses al workflow offline de la #1176, però **no** s'ha acreditat CI amb passos executats ni una execució d'inventari real. Tota lectura de BD històrica, equivalència UUID/`INCIDENT:<ID>`, migració, cutover, política de destinatari, SLA i rol PRE continuen pendents d'aprovació i proves. L'issue #819 continua **OPEN**. Cap merge, DDL/DML, FTP, flag, sync, AEAT o desplegament.
