# UC-015 · Revalidació incremental CI, SIF i branques concurrents (10/10/2026)

> **Font de veritat de la inspecció:** `main@ae49cceb9a42f6e2bed8ff82170cc7a4d202e842` (consulta GitHub del 10/10/2026). Aquesta nota és **incremental** respecte de la PR #392 (fitxa, inventari i 12 UML) i la PR #413 (acceptació dirigida PACK); **no substitueix** els documents d'aquelles PR. No s'ha llegit cap desplegament, BD de producció ni SMTP.

## 1. Estat de les candidates (NO FER MERGE EN BLOC)

| PR | Àmbit propi / estat contrastat | Dependència o decisió |
|---|---|---|
| [#392](https://github.com/orgmeriemprismacat-del/verifactu/pull/392) | DRAFT, 4 fitxers exclusivament documentals dins `documentacio/04-casos-us/UC-015/`; HEAD `b9eaba85966312f9b1553e270f3a8d2d5dd9c27a` | Revisar els 12 UML, enllaços i SHA contra main; no afirmar validesa funcional pel merge de docs |
| [#413](https://github.com/orgmeriemprismacat-del/verifactu/pull/413) | DRAFT, 7 fitxers del verificador i unitats; HEAD `f9a169304a3050e5a6588f51a8fa5bacc403639d` | Bloqueig de merge per worker compartit #340 i prova MySQL/E2E |
| [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) | DRAFT, propietària UC-003 de `RedsysCallbackWorker`, `RedsysCallbackQueueRepository` i `process-redsys-callback-queue.php`; HEAD `c2f18eadb5365e2ad6e9a920c039e1dddfa9a5ed` | No duplicar worker/fencing dins UC-015; validar MySQL, concurrència i règim terminal |
| [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) | DRAFT UC-063; recuperació/idempotència `DS_ORDER`; HEAD `3ee1705403f20e738fdc9efea5b2633145adec44` | Curses de generació/replay, prova real MySQL i contracte amb UC-015 |
| [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | DRAFT; productor/consumidor navegador `gp2` PACK/GRUP en `codi-drive/web-actual/`; HEAD `9844c88b40909f9b4ae64872cf2a97f93e8a5461` | Cutover TTL, enllaços antics, reemissió, secret i paritat dels dos checkouts |
| [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216) | DRAFT històrica, 53 fitxers i alteracions solapades a SIF/web | No fusionar massiva: substituir part worker per #340, consumidor per #413, navegador per #271 |

**Divergència mesurada** amb `main@b0e78ccddde6be4e216fa4e75a60441e480bd65e`: #392 = 10 ahead / 29 behind (4 fitxers); #413 = 9 ahead / 29 behind (7 fitxers). Main ha tornat a avançar fins al SHA d'aquesta capçalera; **cal recomparar en l'instant de qualsevol merge**. Cap de les dues PR toca `original/` ni duplica el worker. No reobrir la implementació comercial fusionada via #246.

## 2. Quatre estats contrastats; fonts i SHA de blob a `main`

| Peça | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT | FINAL / validació |
|---|---|---|---|---|
| Alta PACK | `original/web/ajax/enviarInscripcioPack.php@817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1`: dades via `$_GET` (línies 17–67) | **NO VERIFICAT** | `codi-drive/web-actual/ajax/enviarInscripcioPack.php@2984d114e02b2686e1756856a281706117e364d8`: guard POST/origen, UUID, replay, reserva | Provar inserció N, rollback i doble clic amb MySQL; no copiar tot el fitxer a `web/` |
| Callback legacy | `original/web/realitzaPagamentPackAutomatic.php@2663169e20954190f312b441aa7fcd6c60ad1d5f`: dades de consulta `GET`, codi de comunicació (línies 1–45) | **NO VERIFICAT** | SIF centralitza callback/cua/factura/cobrament | No reactivar emissió fiscal en el callback històric |
| Checkout web | baseline original preservada; NO és prova de prod | **NO VERIFICAT** | `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php@dc9f6b9976409fbc38d501fe1b4141f811b9eb31`: `PackPaymentGate::assertCanPrepare`, `SifPaymentIntentClient::create`, validació import i `DS_ORDER` (aprox. línies 52–129) | Validar Redsys test i contracte amb checkout alternatiu |
| Checkout pay | baseline original ≠ prod | **NO VERIFICAT** | `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php@4cdc1443a2dfef4e2b37989cde773ffad5f27561`: contracte SIF similar | Paritat de configuració, includes, HTML, retorn i dades |
| Gate comercial | no equiparar original a runtime | **NO VERIFICAT** | `codi-drive/web-actual/inc/PackPaymentGate.php@00487684f073185c4c13136d1155c936092e7b2a`, `assertCanPrepare(mysqli,array)`; N>=2, dades servidor | Comprovar SQL, saldo, fraccionament i ordinal sobre BD aïllada |
| Worker actual | no equivalent al legacy | **NO VERIFICAT** | `sif/src/Service/RedsysCallbackWorker.php@122f305eec4303619ad53d0a647b07c201e9b409`, només `runOne` (línies ~21–64) | #340 aporta `runOneForDsOrder`, fencing i guard terminal; NO està integrat |
| Verificador actual | no existeix a original | **NO VERIFICAT** | `sif/scripts/verify-redsys-pack-preproduction.php@0aa2de804aceb18ab529a4a0a77df43a8197b789`: `--execute` crida `process-redsys-pack.php` (línies ~110–119) | #413 canvia al CLI cua dirigit i evidència persistent; falla tancada sense #340 |

**Estats:** DOCUMENTAT (inspecció estàtica) / IMPLEMENTAT (blobs identificats) / PROVAT (només si execució acreditada) / VERIFICAT (només amb resultat) / DESPLEGAT (només amb evidència d'entorn). Les quatre primeres columnes no són intercambiables.

## 3. Compatibilitat estàtica #340 ↔ #413

- `#340@sif/src/Service/RedsysCallbackWorker.php@3c74bfda34425b5874e526620eaf3102c223824e`: exposa `runOneForDsOrder(PDO,string,string,DateTimeImmutable)` i `processClaimedJob`; persisteix el terminal amb `LOCKED_BY` i `ATTEMPTS` com a fencing.
- `#340@sif/scripts/process-redsys-callback-queue.php@6e1b211550e2cb8cbbc856e479d0ea365bc232a5`: reconeix `--ds-order=`, commuta a `runOneForDsOrder` i retorna JSON `ok`, `targeted`, `ds_order`, `claimed`, `processed`, `retried`, `incidents`.
- `#413@sif/src/Service/RedsysPackWorkerAcceptanceGate.php@fd6c136e5a927fd29eaf8b5cbfc9694706468c23`: `supportsTargetedWorker`, `validDsOrder`, `workerChecks` exigeixen els camps i estrictament 1 claimed / 1 processed / 0 reintents / 0 incidents.
- `#413@sif/scripts/verify-redsys-pack-preproduction.php@d38da4df9b5a054284a07b7b1bb5a4f0d7ef33d1`: guard abans de preflight i execució; `--execute` només worker dirigit, després comprovant persistit; mode manual `--diagnostic-process` separat.

**Conclusió limitada:** interfícies compatibles per inspecció de fonts. Ni la concurrència ni els efectes fiscals/DB no estan verificats. Una comprovació de fragments textuals en `supportsTargetedWorker` tampoc substitueix una prova del CLI complet.

## 4. GitHub Actions: esbrinar fallada abans de culpar el PHP

S'han inspeccionat els runs `#413` `38009940426` (UC-015), `38009940400` (SIF MySQL), `38009940405` (SIF checks) i `#392` `38009960715` (UC-111).
- Resultat API: `status=completed`, `conclusion=failure`.
- Jobs exemple: `114087361316` (UC-015) i `114087361151` (MySQL), creats i finalitzats entre `2026-10-10T00:38:50Z` i `00:38:53Z`; `runner_name=""` i `steps=[]`. També `114087427275` (docs) sense passos.
- La descàrrega de logs retorna `BlobNotFound` (HTTP 404). **No hi ha prova que les ordres php/phpunit/MySQL s'hagin arribat a iniciar.**
- Inferència prudent: incidència prèvia a la seqüència de passos/assignació de runner o d'infraestructura; **causa exacta NO VERIFICADA**. Ni PASS ni defecte PHP acreditat. Investigar estat d'Actions/runner, quota, polítiques i reexecutar quan sigui possible.

Entorn PHP local consultat en aquesta represa: `PHP 8.4.24` i `openssl, PDO`, sense `pdo_mysql` ni `mbstring`; no és un banc adequat per certificar la suite MySQL. La PR #413 **documenta històricament** 8 PASS / 0 FAIL del seu runner offline i 3 lint PASS sobre blobs concrets; **no s'han reexecutat aquí**. No convertir-ho en prova d'E2E.

## 5. Decisió executada i seguiment Codex

**Acció d'aquest tall:** nova branca pròpia només de traçabilitat/CI. Aquest fitxer additiu no modifica cap codi, esquema, `original/`, `codi-drive/`, altre UC ni diagrama de #392. No es traslladen fitxers a `web/` sense comprovar includes, consumidors, asset versioning i paritat de desplegament.

**Bloquejos per ordre:**
1. #340: PHP lint + MySQL 8 + dos workers, claims caducats/reutilització ID, resultats terminals i regressions CURS/PACK/GRUP/REGAL/USOC.
2. #413: lint complet, suite dirigida després de #340, execució amb `--ds-order` i comparació de comprovant persistit + doble callback. `--execute` ha de continuar fallant tancat abans d'integrar dependència.
3. #293: idempotència davant col·lisions `DS_ORDER` i concurrència en MySQL.
4. #271: política d'enllaços `gp2`, expiració i fallback legacy abans de cutover; provar navegador i dues vies de checkout.
5. Redsys test/preproducció, AEAT/fiscal, outbox SMTP (UC-058), projecció legacy i signatura/registre d'entorn; tot amb evidències anonimitzades.

**Dictamen UC-015:** IMPLEMENTACIÓ A MAIN PARCIAL + DOCUMENTACIÓ VIGENT CANDIDATA A #392 + ACCEPTACIÓ DIRIGIDA CANDIDATA A #413; CI i E2E NO VERIFICATS, ACTUAL PRODUCCIÓ NO VERIFICAT. **NO-GO merge funcional sense gates, NO-GO desplegament.**

## 6. Troballa posterior: `original/` ha canviat a `main` (INCIDÈNCIA DE PROCEDÈNCIA)

En contrastar la fitxa #392 amb `main` posterior s'ha detectat una **diferència real de blob** dins d'un directori que el projecte declara immutable:

- `original/web/realitzaPagamentPackAutomatic.php` al tall documental `main@a3f576f8cd0b55eb55b566a14543aaab14440860` i a la branca #392: blob `995799cd7d0c3512b842b01b90f9187c41ca30b6`.
- El mateix path a `main` consultat el 10/10/2026: blob `2663169e20954190f312b441aa7fcd6c60ad1d5f`.
- El commit `d8f38d6436d122ac1051ca0df871f36f6383f669` (**2026-10-10 02:01:33 UTC**, missatge `textDadesAccessCampus`) mostra una modificació al fitxer de PACK (al voltant de línies 723+; **9 addicions i 6 supressions** al fitxer, segons comparació general). L'hunk examinat altera text i condicions del correu d'accés al campus, retirant un text i condicionant una comunicació amb `!$cursHaComencat || ($cursHaComencat && $inscripcioOberta)`. No és prova directa de regressió fiscal, però sí que trenca la immutabilitat del testimoni històric.
- Aquest commit modifica **70 fitxers dins `original/`**. Entre `a3f576f8...` i el `main` posterior es detecten múltiples altres divergències dins `original/`; no es poden considerar totes automàticament vàlides ni atribuir-les a aquesta UC.

**Decisió de seguretat d'aquesta UC:** no editar ni revertir de manera automàtica `original/`, perquè podrien estar-hi intervenint altres xats/Codex. Preservar ambdós SHAs i revisar amb el propietari del repositori la política de baseline immutable; si s'ha de restaurar, fer-ho en PR separada i contrastada amb tota la feina concurrent. **GAP-015-PROV-01 OBERT**: la comparació de la UC-015 contra `original/` ha de declarar quin commit històric immutable és la referència, no prendre el HEAD mòbil com a prova de l'original antic. No modificar els documents històrics de #392 sense una revisió coordinada.

## 7. Contrast nou de paritat dels dos checkouts (HTML/CSS/JS)

Comparació **línia per línia amb LCS** sobre les dues còpies de `main` reconsultades:
- `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php@dc9f6b9976409fbc38d501fe1b4141f811b9eb31` (**523 línies**).
- `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php@4cdc1443a2dfef4e2b37989cde773ffad5f27561` (**530 línies**).
- LCS **516 línies iguals**; només **tres blocs de diferència**: capçalera/assets (web ~291–294 vs pay ~291–297), rutes d'asset de pantalla (~516–517 vs ~519–520), footer Bootstrap/FontAwesome (~520 vs ~523–527). En el contingut comparat, el **bloc de negoci PHP checkout, gates i intenció SIF és textualment equivalent**. Això **no acredita paritat runtime** per diferències d'entorn i d'assets.
- El checkout web carrega `https://www.prisma.cat/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js?ver=2.0` i `.../css1619773569/efectuarPagamentGrup.min.css?ver=5.0`. El JS en `codi-drive/web-actual/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js` és blob `42ac8ad99ecb25695790f1eaf8d03ea9d7eb5c34`, **idèntic** a `original/web/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js`: **no traslladar-lo per suposar una modificació**. El CSS de web en repo és blob `fedb8ade503294baac94f0b4ebfba7fda93f902a`.
- El checkout de pay carrega `https://pay.prisma.cat/js/mostrarEfectuarPagamentGrup.min.js?ver=2.0` i `https://pay.prisma.cat/css/efectuarPagamentGrup.min.css?ver=5.0`. Les rutes **`codi-drive/pay-prisma-cat-canvis-verifactu/js/mostrarEfectuarPagamentGrup.min.js` i `.../css/efectuarPagamentGrup.min.css` retornen 404 en l'API de continguts de GitHub**. Això és **absència a la còpia repositori examinada**, no prova d'absència a `pay.prisma.cat` desplegat.

**GAP-015-ASSET-01:** inventariar assets reals (origen i versió), resolució de rutes/servidor, dependències jQuery/Bootstrap, esdeveniments JS i proves en els **dos** dominis abans de promoure checkout a `web/` o tancar paritat. No copiar whole-file ni modificar URLs sense un test de navegador i sense comprovar producció.

## 8. Prova estàtica dirigida executada en aquesta represa (no PHP/E2E)

S'ha executat una bateria **de 15 assertions textuals via lectura dels blobs exactes de GitHub**, amb resultat **15 PASS / 0 FAIL** sobre els quatre components:
- Gate #413: `sif/src/Service/RedsysPackWorkerAcceptanceGate.php@fd6c136e5a927fd29eaf8b5cbfc9694706468c23`.
- Verificador #413: `sif/scripts/verify-redsys-pack-preproduction.php@d38da4df9b5a054284a07b7b1bb5a4f0d7ef33d1`.
- Worker #340: `sif/src/Service/RedsysCallbackWorker.php@3c74bfda34425b5874e526620eaf3102c223824e`.
- CLI #340: `sif/scripts/process-redsys-callback-queue.php@6e1b211550e2cb8cbbc856e479d0ea365bc232a5`.

Assertions comprovades: (1) gate `method_exists`; (2) format canònic `DS_ORDER`; (3) `claimed/processed` estrictament 1 enter; (4) `retried/incidents` estrictament 0; (5) worker amb `runOneForDsOrder`; (6) `claimByDsOrder`; (7) `recoverStaleLockByDsOrder`; (8) parsing CLI `--ds-order`; (9) ruta CLI dirigida; (10) camps JSON `targeted/ds_order`; (11) guard abans del preflight; (12) modes d'execució no compatibles rebutjats; (13) `--limit=1 --ds-order`; (14) comprovant persistit; (15) absència de processador manual dins del bloc `--execute` del candidat.

**Abast de la prova:** strings i ordenació de fragments en codi font retornat per GitHub, sense parsejar PHP ni executar worker, callback ni SQL. Els **15 PASS no acrediten cap funcionalitat en temps d'execució**; només incrementen la confiança en la coherència del contracte candidat. Les proves requerides de PHP lint, `sif/tests/run-uc015-tests.php`, MySQL 8 amb dos workers, navegador i E2E segueixen **PENDENTS**.

## 9. Execució PHP real de la unitat offline #413 (represa posterior)

**Execució efectuada en sessió local el 10/10/2026**, amb `PHP 8.4.24 (cli)`, sobre cinc fitxers reconstruïts en un arbre temporal **fora del repositori**, sense modificació de `main` ni de la branca #413. S'ha verificat `git hash-object` abans de cada test:

| Fitxer reconstruït exactament | Blob Git verificat | php -l |
|---|---|---|
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` | PASS |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` | PASS |
| `sif/src/Service/RedsysPackWorkerAcceptanceGate.php` | `fd6c136e5a927fd29eaf8b5cbfc9694706468c23` | PASS |
| `sif/tests/Unit/RedsysPackWorkerAcceptanceGateTest.php` | `66527f39867bc10f8fcd4e3b75abb0e409b55e15` | PASS |
| `sif/tests/run-uc015-worker-gate-offline.php` | `6a4fc9d1a40a30608bd0111192d3e880f9e0987b` | PASS |

Ordre real:
```bash
git hash-object sif/src/autoload.php # repetit sobre els cinc fitxers
php -l sif/src/autoload.php # repetit sobre els cinc fitxers
php sif/tests/run-uc015-worker-gate-offline.php
```

**Resultat verificat:** `8 passed, 0 failed`, exit 0, stdout SHA-256 exacta `e5fa3b35330afa4cd4d10415974a90d8bcb22075f737cb303ffc3ecd628423c4`. Tests aprovats: `testAcceptsCanonicalOrderAndRejectsUnsafeValues`, `testFullySuccessfulTargetedWorkerIsAccepted`, `testRejectsUnrelatedOrUntargetedWorker`, `testRejectsZeroOrMultipleClaimsAndUnprocessed`, `testRejectsRetriesAndIncidents`, `testRejectsTruthyStringsAndMissingCounters`, `testRejectsFailureStatusEvenWithSuccessCounters`, `testMissingWorkerScriptIsFailClosed`.

**Limitacions exactes:** `pdo_mysql` i `mbstring` absents de PHP local; el runner deliberadament no obre cap BD ni fa Redsys ni exercita el CLI productiu. No s'ha fet `php -l` del verificador complet o del worker #340 en aquesta execució, ni la suite selectiva MySQL. Aquests 8 casos no acrediten l'èxit del flux complet ni resolen la CI GitHub amb jobs sense passos. El SHA-256 de stdout coincideix amb l'evidència històrica declarada a #413; aquí s'ha **reexecutat** i no només citat.
