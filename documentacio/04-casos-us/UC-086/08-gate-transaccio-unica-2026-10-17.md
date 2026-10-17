# UC-086 · Barrera prèvia de transacció única del gateway — 17/10/2026

**Implementació pròpia a PR #927; no és merge, desplegament ni validació bancària.** Aquest increment completa una garantia tècnica del connector d'auditoria, però **UC-086 global segueix PARCIAL** fins a completar els punts propietat d'altres fronts, el paquet PAY i les proves de composició.

## Fonts, vigència i contracte

- Repositori: orgmeriemprismacat-del/verifactu; main de contrast inicial d'aquest increment 66495067d3dc8b65868de3b5e1a017ceb46eca06; nou contrast de manifest/main eedccad53b4b5a67bbdd7dc786590c71ec746fcd.
- Branca existent: audit/uc-086-traca-pagaments-20261015; HEAD anterior 64efa9f1ffda522ef9beb7ed163b946f91c25807. No s'obre una PR competidora.
- Fonts llegides: AGENTS.md, registre canònic i protocol DEC-GOV-2026-10-11-01, dossiers UC-086 00–07, classe i tests canònics de #927, manifest PAY de main i #976. Cap nova política fiscal/comercial, credencial o flag.
- **SUPERADA PER aquest increment** l'afirmació anterior que verificar la segona transacció al hook beforeCommit era suficient per prohibir-ne l'execució. No ho és: el callback de la segona transacció ja podia haver fet I/O extern o efectes irreversibles abans que el hook el rebutgés.

## Fallada reproduïble i correcció

**D-086-TX-ONCE-01 — sif/src/Database/TransactionRunner.php** i **sif/src/Service/PaymentActionGateway.php**.

Abans, runService acceptava un TransactionRunner derivat amb un hook beforeCommit que comptava terminals. Després d'un primer COMMIT confirmat, un servei mal connectat podia invocar un segon run: el segon callback s'executava, i només en acabar-lo beforeCommit llançava LogicException. El rollback SQL de la segona transacció no compensa automàticament side effects externs ja produïts.

Ara TransactionRunner proporciona withSingleUse(): un lease local del runner, creat com a tancament compartit, que falla abans de beginTransaction() i de qualsevol callback si ja s'ha intentat un run. withBeforeCommit()/withAfterCommit() preserven el mateix lease si el servei deriva runners addicionals. runService encadena withSingleUse després dels hooks d'auditoria. El primer intent consumeix el lease fins i tot si BEGIN falla o COMMIT és físicament indeterminat: **cap reintent de servei en el mateix adaptador**; recuperar-lo requereix nova petició amb les comprovacions d'idempotència i evidència existents.

El primer terminal ja compromès es preserva; no es fabrica FAILED després d'un COMMIT confirmat. Els errors precommit amb rollback segueixen escrivint FAILED segons el contracte existent. Els COMMIT incerts segueixen produint CommitOutcomeUnknownException i requereixen conciliació read-only, no reintent econòmic cec. El gateway normal run() continua amb la seva pròpia única transacció.

**Límit expressament preservat:** withSingleUse només governa la instància de runner proporcionada. No pretén controlar codi que obri PDO::beginTransaction directament, altres connexions ni sagues amb múltiples commits. RedsysCallbackWorker, notificacions postcommit i les fases de canvi de curs mantenen els seus fluxos ja revisats; no s'introdueix un wrapper global fictici.

## Fitxers i procedència

| Ruta | Classificació | Criteri |
| --- | --- | --- |
| sif/src/Database/TransactionRunner.php | ADAPTAT a #927, pendent integració | Manté hooks before/after i semàntica de COMMIT indeterminat; afegeix lease optatiu |
| sif/src/Service/PaymentActionGateway.php | ADAPTAT a #927, pendent integració | Aplica lease només a runService; preservar causalitat, failed precommit i postcommit |
| sif/tests/Unit/PaymentActionServiceAuditTest.php | AMPLIAT a #927 | Regressions de segona execució abans del callback i de composició de hooks |
| sif/tests/run-uc086-single-transaction-no-db.php | NOU en #927 | Runner focalitzat, PDO/writer sintètics; cap BD ni secrets |
| original/ i codi-drive/ | HISTÒRIC / INALTERAT | No hi ha equivalent legacy apropiat que pugui substituir el runner fiscal |

No s'ha modificat cap fitxer del receptor #968, fraccions #929, baixes #908, USOC #1004, conciliació TPV #916 ni manifest #976.

## Verificació, resultats i barreres

**PASS executats en aquesta continuació en PHP 8.4.24 amb fonts de producció byte-a-byte idèntiques als nous blobs Git:**
- 6/6 comprovacions de TransactionRunner amb PDO fals: segona execució prohibida abans de BEGIN, hooks derivats, lease compartit, BEGIN fallit, COMMIT ambigu i excepció postcommit.
- 6/6 comprovacions de PaymentActionGateway + TransactionRunner i writer fals: segona execució no entra al callback, terminal causal únic, servei normal, rollback per fallada terminal, COMMIT indeterminat sense FAILED fals, run() normal i frontera inicial imbricada refusada.
- php -l dels dos fitxers de producció, de l'excepció i del writer: PASS.

**PASS addicionals del runner versionat, executat ara amb el seu blob exacte `93071771aae1c616bb63ec80af8b6092043bc07d`: 4/4 PASS, 0 FAIL i php -l PASS.** Aquests quatre escenaris se solapen amb els 12 casos aïllats i no s'han de sumar com a casos funcionals independents. Cap dels PASS prova MySQL, HTTP o Redsys real. Les dues regressions ampliades de la suite Unit romanen pendents d'execució conjunta en un checkout. Els PASS històrics de 115 PHP + 19 SQLite de #927@a63c82d5 no s'han repetit en aquest increment.

**NO EXECUTAT:** suite global, MySQL 8, FK/permisos, concurrencies, caiguda real entre COMMIT/ACK, HTTP/HMAC/CSRF, entorns DEV/PRE/PROD, correu/Moodle/PDF/AEAT, GitHub Actions no fiables ni E2E real. Es mantenen ajornaments d'entorn.

## Integració i configuració posterior

- #976 OPEN/DRAFT: a main@eedccad5, manifest blob ec313701...; #976@a9016ff0, blob f0b8b476...: segueixen absents els **cinc** fitxers de #927 identificats a 07-contracte-release-pay-2026-10-17.md. Els fitxers del runner de tests no formen part del runtime del paquet, però TransactionRunner/PaymentActionGateway sí. El manifest no és propietat de #927.
- #968 receptor Redsys/quarantena, #929 causalitat de fraccions, #908 baixa, #1004 USOC i #916 TPV són dependències de codi per completar la cobertura universal; no s'atribueixen com a implementades a main. #994 worker consta ja fusionada, i la traça worker específica segueix en #927.
- Després de coordinació i autorització expressa per integrar: comprovar compatibilitat del main aleshores vigent i conflictes a RedsysCallbackService/Worker, executar tests de gateway i rutes completes, verificar esquema payment_action_event, permisos, imports i paquet PAY i, en fase separada, les proves d'entorn. Sense autorització no hi haurà merge, FTP, flags ni migracions.

**Estat independent:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT aïlladament; no verificat de manera integrada, ni fusionat ni desplegat. **UC-086 NO ACABADA globalment.**
