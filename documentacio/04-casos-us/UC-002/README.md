# UC-002 — Estat de consolidació i auditoria documental

> **ACTUALITZACIÓ FINAL DE L'AUDITORIA · 02/11/2026:** s'ha incorporat a la branca documental `main@befc1c18e5e1120c3b4804986b54f874eb9cdacf` (merge de branca `56f5f7af59cc658ba40b32ecec2eb118e6545660`), **sense fusionar la PR #1420 a main**. La branca conté la [matriu de 12 gates amb responsables](2026-11-02-matriu-tancament-responsables-evidencies.md), sis diagrames Mermaid i els annexos funcionals/fiscals. Les observacions històriques sobre 158 o 47 commits pendents queden superades pels merges de branca documentats; el recompte de commits pot variar si main torna a avançar. **NO-GO funcional**: proves ajornades #1239, SAVE_SEND #1237, comprovacions de BD i rutes DEV/PRE; 503/410/403 i flags OFF. Aquesta conciliació només acredita correspondència Git, no validació de hosting.


> **SEGONA CONCILIACIÓ · 02/11/2026, després del nou main:** la [PR #1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420) incorpora també `main@0654d87f1fc8b04aba96ddbe10086393998ee27f` mitjançant el commit **`602c0ae5ed4a11cb4b25be0c5f2eada2aacec7a1` a la branca documental**. La comprovació GitHub immediata dóna **behind=0**, **12 fitxers exclusivament documentals**, PR `DRAFT`, `merged=false`. La [matriu de tancament G-01..G-12](2026-11-02-matriu-tancament-responsables-evidencies.md) diferencia revisió de documents i GO econòmic/operatiu; **#1237, #1239, 503/410/403 i flags OFF continuen intactes**. Les notes següents de 29/10 i del primer tall 02/11 són fotografies històriques, no un estat vigent de distància de branca. No s'ha fet merge a main, DDL ni desplegament.



> **BRANCA CONCILIADA AMB MAIN · 02/11/2026:** la [PR documental #1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420) incorpora el `main@dd9fb575890413e0dae155faa0a2c60c76aef890` amb un **merge a la branca** (commit `dbfd8b2f754c0a621d79dee707aea6ffabdb054c`); comparació GitHub **behind=0, ahead=35**, només **11 paths documentals dins d'UC-002**, sense PHP/JS/SQL/config. **No s'ha fusionat a main**, la PR continua DRAFT i els permisos/acceptació/desplegament no s'han habilitat. [Addenda de revalidació i canvi de topologia DEV/PRE](2026-11-02-revalidacio-main-entorns-i-gates.md). El tall històric preconciliació mostrava 158 commits de main pendents: ha quedat **SUPERAT** per aquest merge de branca. La Intranet DEV/PRE comparteix host però no prefix; les rutes absolutes preparades exigeixen inspecció Apache, sessions i HTTP abans de qualsevol cutover. **503/410/403, flags OFF i #1237/#1239 continuen intactes.** La lectura funcional dels documents del 29/10 continua referida al seu SHA immutable.

> **ESTAT DOCUMENTAL VERIFICAT — 29/10/2026 · [main@6a92f061](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7):** [Auditoria completa, matriu de requisits i riscos](2026-10-29-auditoria-documental-main.md) · [UML operativa del codi real i de les barreres](2026-10-29-uml-operativa-main.md). **DOCUMENTACIÓ PARCIAL**, i no hi ha acceptació funcional ni desplegament acreditats. **PR #1331 fusionada a main el 27/10/2026**, amb el postcommit ordinari i la recuperació UC-002; en conseqüència, les descripcions antigues «candidata #1331», «EN BRANCA» i «fora de main» de les addendes 26/10 **són històriques i han quedat superades per aquesta nota**. La PR **#1218 continua OPEN/DRAFT**: no confondre la seva recuperació de família UC-023 amb el recuperador ordinari UC-002 ja a main. **#1243 segueix OPEN/DRAFT; #1261 OPEN.** El pilot i la projecció són opt-in OFF; els controladors Intranet continuen HTTP 503, els GET econòmics antics HTTP 410 i SAVE_SEND 403/HOLD. Els tests conjunts PHP/Node/MySQL/HTTP segueixen pendents a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## Documentació preparada i revalidada a la PR #1420 (29/10–02/11/2026)

Aquests fitxers **complementen** les decisions i l'històric, però **no substitueixen** proves funcionals ni la documentació fiscal global. Els fitxers del 29/10 es basen en el SHA de l'[auditoria inicial](2026-10-29-auditoria-documental-main.md); les addendes de 02/11 incorporen les decisions i els contrastos posteriors:

| Funció | Document canònic d'aquesta consolidació | Estat |
| --- | --- | --- |
| Visió d'implementació i incoherències | [Auditoria, inventari i matriu requisit→document→diagrama→codi→prova](2026-10-29-auditoria-documental-main.md) | **PREPARAT EN PR**, no integrat a main |
| Fitxa funcional completa de la UC | [Actors, abast, pre/postcondicions, fluxos, errors, decisions i criteris](2026-10-29-fitxa-funcional-vigent.md) | **PREPARAT EN PR**, runtime Intranet 503 |
| Contractes tècnics i API | [HTTP efectiu vs. preparat, HMAC, payloads, ACK, errors, flags, transaccions, recuperació](2026-10-29-contractes-api-i-arquitectura.md) | **PREPARAT EN PR**, acceptació pendent |
| Persistència i migracions | [SIF/WEB, fons, claims, DDL notes i preflight](2026-10-29-persistencia-migracions-preflight.md) | **PREPARAT EN PR**, esquemes reals no validats |
| Proves | [24 suites versionades, 24 escenaris, registres i evidència pendent](2026-10-29-matriu-proves-i-evidencies.md) | **PREPARAT EN PR**, 24 suites no executades conjuntament |
| Compliment fiscal | [Matriu obligació normativa vs. decisió tècnica, SIF/AEAT, declaració global](2026-10-29-traçabilitat-fiscal-sif-verifactu.md) | **PREPARAT EN PR**, conformitat global no acreditada |
| Modal i notes | [Consulta SIF read-only, controls de notes i frontera SAVE_SEND](2026-10-29-consulta-modal-notes-save-send.md) | **PREPARAT EN PR**, HTTP 503 / SAVE_SEND 403 |
| Conciliació amb altres UC | [PR verificades i blobs reals UC-023/047/058; contradiccions documentals](2026-10-29-contrastos-transversals-i-procedencia.md) | **PREPARAT EN PR**, sense tocar fronts propietaris |
| **Revalidació 02/11** | [Main nou, 24 suites invariants, entorns Intranet compartits i preflight de rutes](2026-11-02-revalidacio-main-entorns-i-gates.md) | **PREPARAT EN PR**, reconciliació inicial feta, HTTP pendent |
| **Portes de tancament** | [12 gates amb propietaris, evidències, criteris de GO/NO-GO i límits del merge documental](2026-11-02-matriu-tancament-responsables-evidencies.md) | **PREPARAT EN PR**, acceptació funcional NO-GO |
| UML operativa | [6 diagrames Mermaid, inclòs el de casos d'ús, i barreres actives](2026-10-29-uml-operativa-main.md) | **PREPARAT EN PR**, no verificada en entorn |

**Punts de tancament encara oberts:** [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) per notes/SAVE_SEND i [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) per acceptació d'entorn, a més dels fronts UC-023/047/058. La PR #1331 es va fusionar; #1218 segueix OPEN/DRAFT. No retirar `503/410/403` ni activar flags/DDL/SMTP amb aquesta consolidació documental.

> **Correcció de classificació d'UC-023 al mateix SHA:** el CLI privat `sif/scripts/recover-uc023-web-family.php` i el servei `sif/src/Service/Uc023FamilyPostcommitRecovery.php` **també existeixen a main**, malgrat que el dossier històric del 26/10 els descrigués com a exclusius de #1218. [Blobs, PR i propietaris contrastats](2026-10-29-contrastos-transversals-i-procedencia.md). La PR #1218 **continua OPEN/DRAFT** i l'endpoint de primera F1 manual continua **503**; presència de blobs no és merge global, activació ni prova funcional. El README d'UC-047 també conserva una frase antiga sobre #946 «no integrada» tot i constar **MERGED**; es deixa al front propietari UC-047.

> **Nota cronològica:** els apartats següents documenten principalment el tall 23-26/10/2026 i es conserven per traçabilitat. Per decidir què és a `main` al SHA 29/10, prioritzeu els documents vigents de la taula anterior i el codi verificat; les dates i estat de PR estan fixats a l'auditoria.



> **Recuperació ordinària i avís (candidata #1331):** el CLI privat existent `recover-uc002-web-payment.php` no s'atura ara en la projecció de WEB: quan el COMMIT WEB està confirmat, reprèn de manera acotada UC-047/058 dels cobraments SIF originals amb idempotència, `retry_payment=false` i sense SMTP. Respecta `--list` inspect-only, `--apply` autoritzat i flags OFF. No és un segon executor ni implica 100% implementat/validat de la UC global. [Traça](../UC-058/2026-10-26-uc002-ordinary-postcommit-outbox.md).



> **Rebut ordinari després de COMMIT · candidata #1331 (26/10/2026):** `register.php` reutilitza la projecció WEB i encadena UC-047 `VERIFIED` i outbox manual UC-058 sota flags independents OFF, sense segon emissor ni endpoint de correu inexistent. S'exigeixen ACK original, origen bancari, una assignació, una inscripció, cèntims exactes i F1/A no rectificada abans de considerar `QUEUED_OR_REUSED`. [Dossier UC-058](../UC-058/2026-10-26-uc002-ordinary-postcommit-outbox.md). Codi **EN BRANCA**, no validat ni desplegat; `SAVE_SEND` continua pendent a #1237 i la porta general d'acceptació a #1239.



> **Reauditoria de cablejat 26/10/2026 · PR #1331 (DRAFT):** la recuperació d'una fracció manual ja projectada a WEB reprèn resum UC-047 i outbox UC-058 per UUID_PAYMENT original, amb IDPAG i imports revalidats abans del primer writer. [Dossier](2026-10-26-recuperacio-postcommit-uc023-047-058.md) i [24 controls estructurals de fonts/503](../../05-proves-i-evidencies/UC-002/2026-10-26-uc023-047-058-wiring-1331-structural.json). La candidata continua fora de main, i el circuit complet manté barreres 503/410/flags OFF i dependències de notes, activació i proves ajornades a #1239. **Aquesta addenda no declara UC-002/023/047/058 completament implementades ni desplegades.**


**Tall revisat:** 23/10/2026 · **main després de #1247:** `cbab095a18307217c046c15d6cdac1951dad1fad`.  
**Estat:** COBRAMENT ORDINARI SOBRE F1/A EXISTENT **INTEGRAT COM A CODI AMB PILOT OFF**; **NO VALIDAT**, **NO ACTIVAT**, **NO DESPLEGAT**. La UC-002 global continua **PARCIAL / NO-GO**.

## Codi integrat a main

| PR | Abast |
|---|---|
| [#1231](https://github.com/orgmeriemprismacat-del/verifactu/pull/1231) | Consulta alumne mínima (protecció GET 410, lector read-only amb 503) |
| [#1240](https://github.com/orgmeriemprismacat-del/verifactu/pull/1240) | 57 paths selectius: notes, guards, repositori WEB, projector i DDL només versionat |
| [#1241](https://github.com/orgmeriemprismacat-del/verifactu/pull/1241) | 14 paths d'intranet tancats amb 503 i regressions de UI |
| [#1242](https://github.com/orgmeriemprismacat-del/verifactu/pull/1242) | Guards del replay extern a `PaymentService` i helper de cobertura neta |
| [#1244](https://github.com/orgmeriemprismacat-del/verifactu/pull/1244) | Política pura de pilot, 17 proves PHP natives i manifest PAY 965→981 |
| [#1245](https://github.com/orgmeriemprismacat-del/verifactu/pull/1245) | `register.php`, assignació de fons i coexistència amb projecció llegat sota pilot OFF; manifest PAY 981→982 |
| [#1247](https://github.com/orgmeriemprismacat-del/verifactu/pull/1247) | `SifPaymentWorkspace.php` i regressió de projecció/decisió, amb els controladors encara sota HTTP 503 |

L'endpoint SIF ja és el registre canònic existent, **no hi ha nou money writer**. `Uc002OrdinaryPilotPolicy` exigeix `SIF_UC002_ORDINARY_CORE_ENABLED=1`, entorn no productiu, `INTRANET`, `MANUAL/TRANSFERENCIA`, `CHARGE` i `INTRANET|PAGAMENT|COMMAND:<UUIDv4>`. Fora del pilot no s'usa la nova derivació d'assignacions ni el nou projector; un client no autoritzat no pot activar la ruta via un camp de formulari. El segon flag `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED` també està OFF.

## Mantenir els bloquejos de publicació

- `intranet/alumnes-pagaments.php` i POST `intranet/ajax/alumnes/efectuarPagament.php`: **503 predispatch**, mai registrar CHARGE des del navegador abans de l'acceptació.
- GET monetaris antics de Consulta alumne: **410**. Lector del modal SIF i POST de notes: **503**. `SAVE_SEND`: **403**; outbox de notes `HOLD_POLICY`, sense SMTP.
- Les dues DEC de `SAVE_SEND` **ACORDADES**: alumne de la matrícula **i** Secretaria amb ambdós correus obligatoris. La consulta de Secretaria des de BD amb `getauthSecretaria()`, la UI, la plantilla, la confirmació i els reintents continuen en el front d'intranet [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237), no en un segon lector SIF.
- Cap DDL aplicat, cap flag activat, cap FTP/AEAT/SMTP/entorn desplegat per aquests merges.


**Tall de pantalla #1247:** el consumidor de decisió/consulta de pagament ordinari està integrat a `main` com a codi amb `read_integrity`, detecció d'identitats contradictòries, cèntims exactes i atribució de matrícules. Els tres controllers que el carreguen (`efectuarPagament.php`, `mostrarModalInfoPag.php`, `uc002ModalConsulta.php`) fan HTTP 503 i `return` abans del `require_once`; la regressió de projecció està escrita, **no executada** en aquest tall. `SAVE_SEND` resta al front d'intranet de notes #1237, UC-023 primera F1 i UC-058 avís de rebut són independents.

## Branca i fronts pendents

- [#1243](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243) **DRAFT**, reconciliada a `6c6d228eede5c392bed5ae3f890ebe969225e0c7`, `behind=0`. Només tres fitxers diferents: un dossier històric, `SifInternalApiClient::queueManualReceiptNotice` (avís de rebut/UC-058) i `SifInternalInstallmentClient` (connector UC-023). **No són pendents de desenvolupament del cobrament ordinari UC-002**; no importar-los en bloc.
- [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218) **DRAFT**, reconciliada a `a405fa649469d422056fdeca73f993021c49e1ea`, 0 commits per darrere de main, **270 fitxers encara diferents** que inclouen fronts d'altres UC. Preserva els blobs actuals de `main` dels escriptors SIF i manifest PAY, així com el README canònic i el workspace ja integrat. **No fusionar-la sencera.**
- UC-023 primera F1/transferència excepcional, UC-047 resum llegat i UC-058 notificacions de rebut conserven fronts i propietaris independents.

## Porta conjunta de proves integrada com a codi (sense executar)

- [Runner UC-002](../../../sif/tests/run-uc002-acceptance-gate.php): `php sif/tests/run-uc002-acceptance-gate.php --list` inventaria **13 suites PHP + 11 Node = 24**. `--offline` és el mode de regressions pures i de CLI simulades. `--mysql-test` només queda disponible en un `sif_test*` local autoritzat expressament; no executar-lo sense aprovació.
- [Dossier d'integració del gate](2026-10-23-gate-24-suites-selectiu.md): tests i autoprova versionats, **sense cap PASS atribuït a les 24 suites conjuntes**. El preflight d'integració de PAY comprova les 13 dependències del cobrament ordinari; els vuit components d'avís de rebut corresponen a UC-058 i mantenen seguiment independent.
- Les barreres d'intranet **503**, els antics GET **410**, el `SAVE_SEND` **403/HOLD_POLICY**, el pilot ordinari i la projecció WEB **OFF** no es modifiquen. L'acceptació executada i el cutover continuen ajornats a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## Evidències i fase posterior

- **17/17 PASS PHP 8.4.24 reals** només per la política pura del pilot, amb hash de dos fitxers coincident entre execució local i GitHub.
- **18/18 comprovacions estructurals** de la composició SIF prèvia a #1245, **NO** equivalen a `php -l` del nou endpoint ni a prova funcional/BD.
- [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) conserva ajornades **24 suites conjuntes (13 PHP + 11 Node)**, `php -l` de les peces compartides, MySQL8/InnoDB i concurrència, HMAC/ACL/CSRF/HTTP, navegador, recuperació d'ACK i postcommit, sense activar cap endpoint.
- **DOCUMENTAT / IMPLEMENTAT (codi main amb pilot OFF):** sí pel subflux ordinari sobre F1/A existent. **PROVAT E2E / VERIFICAT EN ENTORN / DESPLEGAT:** no. **GO fiscal/operatiu:** no.

Seguiment i decisió: [DECISIONS-FRACCIONAMENT-2026-10-11](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), i dossier de [nucli selectiu](2026-10-23-sif-core-selective-pilot-off.md).

[DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01.md): continuació de #2322, capçalera agrupada immutable, saldos i rebuts per matrícula, cobrament CURS i manual seleccionat, comprovació de sortides i rectificació total per diferències. Rectificació parcial/substitució i baixes que exigeixen cobertura exclusiva no resoltes; no GO, flags ni desplegament. 36 comprovacions PHP pures i lint PASS, QA física pendent.
