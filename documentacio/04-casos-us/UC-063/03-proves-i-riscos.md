# UC-063 · Proves, riscos, acceptació i evidències

**Tall d'auditoria:** main 3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078 (2026-10-09). Aquesta matriu diferencia **test localitzat**, **test executat**, **evidència revisada** i **evidència absent**. Les proves PHP/MySQL de la UC no s'han executat en aquesta sessió: accés al codi a través del connector GitHub, sense BBDD de proves MySQL ni paritat d'entorn constatada. Per això no hi ha aprovació operativa.

## 1. Inventari de proves existents localitzades al repositori

| Test a main (sif/tests) | Cobertura que es pot deduir del codi del test o el nom | Execució sessió | Resultat de test |
| --- | --- | --- | --- |
| Integration/RedsysPaymentIntentTest.php | Comprovacions de creació, DS_ORDER, snapshot PACK/CURS, idempotència, rebutjos de dades; mètodes revisats a main | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysCoursePaymentIntentServiceTest.php | Serveis preparació curs i llegat, no equival a TPV real | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysPackPaymentIntentServiceTest.php | Servei PACK | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysGroupPaymentIntentServiceTest.php | Servei GRUP | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysGiftPaymentIntentServiceTest.php | Servei REGAL | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysCourseCutoverBoundaryTest.php | Separació legacy/SIF al pagament CURS | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysCourseEndToEndSimulatedTest.php | Circuit simulat de curs, sense substitució d'una operació bancària real | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysAsyncFlowTest.php | Processament posterior d'UC-003 | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysCallbackWorkerTest.php | Worker i cua; hi ha PR #267 i #211 en curs | NO EXECUTAT | **NO VERIFICAT** |
| Integration/RedsysPackWorkerEndToEndTest.php, RedsysGroupWorkerEndToEndTest.php, RedsysGiftWorkerEndToEndTest.php | Simulacions post-acceptació per família | NO EXECUTAT | **NO VERIFICAT** |
| Unit/RedsysDsOrderGeneratorTest.php, Unit/PayloadIdempotencyValidatorTest.php | Generació d'ordres / validador genèric. No prova integració del validador a RedsysPaymentIntentService | NO EXECUTAT | **NO VERIFICAT** |

**Ordre candidata en MySQL de proves aïllat:** executar el runner sif/tests/run-tests.php amb els valors d'entorn de TestDatabase i extensions pdo_mysql, openssl i mbstring configurats. El runner refresca l'esquema: **mai** executar-lo amb cap dada real ni una BD productiva. Després executar el preflight per cada canal sobre preproducció amb mocks o credencials de sandbox, separant el resultat de les proves unitàries i el de la transacció real simulada.

## 2. Matriu d'acceptació executable pendent

| ID | Escenari | Resultat exigible | Estat |
| --- | --- | --- | --- |
| UC63-T01 | Alta correcta CURS | Intent PENDING + UUID + DS_ORDER + snapshot congelat, sense cap CHARGE | PENDENT PROVA |
| UC63-T02 | Duplicat equivalent mateix DS_ORDER | Reutilitzar UUID, exactament una fila | PENDENT PROVA |
| UC63-T03 | Duplicat DS_ORDER però import/snapshot diferents | Conflicte tipificat i cap mutació de l'existent | PENDENT PROVA |
| UC63-T04 | Carrera de dues sessions MySQL amb payload idèntic | Una sola intenció, dues respostes coherents, sense error HTTP 500 | PENDENT, RISC CRÍTIC |
| UC63-T05 | Carrera de dues sessions MySQL amb payload divergent | Una intenció, una resposta conflictiva tipificada; no modificar l'existent | PENDENT, RISC CRÍTIC |
| UC63-T06 | POST invàlid/manca HMAC/rol absent/replay id request | HTTP apropiat, sense intent | PENDENT PROVA |
| UC63-T07 | CURS: import diferent del saldo, fracció no autoritzada | Bloqueig abans de Redsys, sense deure doble | PENDENT PROVA |
| UC63-T08 | PACK: suma i ordre d'inscripcions o titular incongruent | Rebuig, sense estructura comercial parcial | PENDENT PROVA |
| UC63-T09 | GRUP: pagaments ja existents/mescla participants | Idempotència comercial i no duplicació factura | PENDENT PROVA; revisar #240 |
| UC63-T10 | REGAL: reserva vençuda, ús, pagament o codi duplicat | Rebuig/conciliació sense nova factura | PENDENT PROVA |
| UC63-T11 | USOC: canvi de pagador i split fiscal | Identitat fiscal autoritativa i cobertura correcta | PENDENT PROVA |
| UC63-T12 | Retorn TPV sense notificació servidor | No marcar cobrament ni factura automàticament | PENDENT E2E |
| UC63-T13 | Callback correcte duplicat/tardà amb nova DS_ORDER | Un únic fet monetari per transacció; reconciliació de competidors | PENDENT E2E; UC-003, #267 |
| UC63-T14 | Factura prèvia empresa + pagament posterior | No emetre una segona factura | PENDENT E2E; UC-004 |
| UC63-T15 | Baixa/canvi de curs entre intenció i callback | Conserva evidència de cobrament i concilia destinació; no aplica deute obsolet | PENDENT E2E; UC-026/027 |
| UC63-T16 | Doble enviament formulari / refresh navegador | No duplica càrrec ni nova obligació | PENDENT E2E |
| UC63-T17 | Host erroni, credencial absent, Redsys gateway caigut | Fail-closed, error comprensible, no fuita de secrets | PENDENT PROVA |
| UC63-T18 | Disponibilitat preproducció PHP i esquema | Migració existent, unique DS_ORDER, permís de BD, UTC/timezone, flags i URL coincidents | PENDENT VALIDACIÓ OPERATIVA |
| UC63-T19 | Dades sensibles en HTML/JSON/logs | Sense exposar snapshot complet, dades bancàries o clau HMAC | PENDENT REVISIÓ DE SEGURETAT |
| UC63-T20 | Migració de còpies cap a web/ | Dependències i rutes adaptades, resultats de regressió comparables a main, zero fitxers duplicats sense motiu | PENDENT, BLOQUEJADA PER PR |

## 3. GitHub Actions observat

A main 3b50a7b5... el servei GitHub informa d'una execució fallida d'**UC-111 integration verification**, run **37874491012**, job **113639819116**, 2026-10-09. Les comprovacions de commit generals retornaren una llista d'estats buida. Els logs del job no foren accessibles (404 BlobNotFound) i el resum de steps no exposà passos; per tant **causa de la fallada NO VERIFICADA** i **cap prova d'UC-063 superada a CI**. No imputar aquesta fallada a UC-063 sense diagnòstic.

## 4. PRs relacionades i evitació de duplicats

| PR | Estat constatat 2026-10-09 | Interferència amb UC-063 | Decisió |
| --- | --- | --- | --- |
| #27 | MERGED (CURS, integració autoritativa) | Components CURe i endpoint existent a main | Reutilitzar; no refer l'adaptador |
| #227 | OPEN/DRAFT, no mergeable/divergida | Cambia repo RedsysPaymentIntentRepository i course-intent, pàgines web i worker | No tocar compartits abans de reconciliar/rebase + proves |
| #240 | OPEN/DRAFT, no mergeable | Modifica sif/public/api/redsys/intents/create.php, grup i proves | No fusionar ni copiar fins resolver conflictes |
| #211 | OPEN/DRAFT, no mergeable | Callback worker UC-003 | Separar de creació UC-063 |
| #267 | OPEN/DRAFT, mergeable | Worker + fencing; frontera posterior | Revisió i proves worker abans merge; sense canvis aquí |
| #230, #231, #232, #238 | Closed sense merge directe (segons consultes) | Desenvolupament de canals reutilitzat/reconciliat en altres branques | Revisar descendència abans de cherry-pick, evitar duplicar |

## 5. Riscos i mitigacions

| Risc | Severitat | Acció d'acceptació |
| --- | --- | --- |
| SELECT/INSERT DS_ORDER sense recuperació explícita d'UNIQUE en create() | ALT | Test carrera MySQL; dissenyar transacció/relectura i retry tipificat si hi ha evidència |
| Sessió web sense prova d'abast/CSRF de cada canal | ALT | Test negatiu de manipulació POST i tokens per pantalla |
| Còpia de codi-drive interpretada com a producció | ALT | Manifest de desplegament + hash i evidència de preproducció i producció |
| PRs divergides en API/repositori/worker | ALT | Rebase selectiu; auditar diff per fitxer; proves de regressió |
| Factura prèvia i pagaments parcials | ALT | E2E amb cobertures de pagament/empreses, no duplicar UUID_FACTURA |
| Caducitat i abandonament del TPV | MITJÀ | Política TTL, replay i vista de conciliació; cap càrrec per intent |
| Fals CI verd per manca d'estats | ALT | Comprovar checks i logs concrets, no tractar [] com a PASS |

## 6. Evidència mínima abans de validar o desplegar

Per cada test: data UTC/local, commit del runner i SHA dels fitxers afectats, esquema/versió MySQL, entorn sandbox, DS_ORDER pseudonimitzat, identitat de negoci anonimitzada, instrucció executada, expected vs actual, logs sanejats, estat banc/worker, UUID_INTENT/UUID_FACTURA/UUID_PAYMENT i consulta de reconciliació, validador, resultat signat. **No incloure secrets Redsys, NIF reals ni dades bancàries.**

**Gate:** 100% de proves positives T01-T20 aplicables, cap bloqueig crític pendent, pagaments reconciliats i prova de paritat de desplegament. Fins llavors UC-063 **PARCIALMENT DOCUMENTADA/IMPLEMENTADA, NO PROVADA NI DESPLEGADA acreditadament**.

## 7. Actualització T04/T05: proves incorporades, no executades

La branca `audit/uc-063-race-ds-order-2026-10-09` incorpora dues proves de reproducció a `RedsysPaymentIntentTest.php`, amb dues connexions, transacció REPEATABLE READ, duplicat idèntic i diferent. **No s'ha executat cap test PHP/MySQL en aquesta intervenció; T04/T05 continuen PENDENTS d'evidència real.** Vegeu [04-carrera-ds-order-2026-10-09.md](04-carrera-ds-order-2026-10-09.md) per a mètodes, SQL i gates de merge.

## 8. Proves del tractament d'errors sense MySQL — 2026-10-09

A la branca de la [PR #293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) s'han afegit **9 tests unitàris simulats** a `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php`. Empren `PDO`/`PDOStatement` simulats, el repositori i el **servei real**, sense connexió de xarxa ni base de dades, quan s'executen amb el runner `sif/tests/run-uc063-offline.php`. La darrera versió del test té blob GitHub **`ca9b27db5d39808513e8a7f55c208da8093abbe2`**.

| Mètode | Comportament a comprovar | Estat |
|---|---|---|
| `testEquivalentDuplicateReusesCommittedWinner` | `23000/1062`; mateix DS_ORDER i payload → mateix UUID, reús, lectura FOR UPDATE | **PASS (PDO simulat, 09/10)** |
| `testDivergentDuplicateBecomesConflict409` | Terminal diferent → conflicte 409 | **PASS (PDO simulat, 09/10)** |
| `testDifferentSqlFailurePropagatesWithoutRetry` | `42000/1064` → es propaga, sense relectura | **PASS (PDO simulat, 09/10)** |
| `testDuplicateOfDifferentKeyDoesNotBecomeSuccessfulReplay` | `23000/1062` sense guanyador DS_ORDER → no fals èxit | **PASS (PDO simulat, 09/10)** |
| `testDuplicateCodeWithNonIntegritySqlStatePropagates` | Codi `1062` amb SQLSTATE `HY000` → no recuperació indeguda | **PASS (PDO simulat, 09/10)** |
| `testForeignKeyIntegrityErrorDoesNotRecover` | SQLSTATE `23000` però codi `1452` → no recuperar | **PASS (PDO simulat, 09/10)** |
| `testChangedFrozenSnapshotBecomesConflict409` | Snapshot immutable diferent → 409 | **PASS (PDO simulat, 09/10)** |
| `testReplayReturnsWinnerStatusWithoutPrivateSnapshot` | Estat `REVIEW` conservat i cap snapshot/PII al contracte | **PASS (PDO simulat, 09/10)** |
| `testExistingIntentOnFirstSelectNeverInserts` | Primera consulta ja troba la intenció → cap INSERT ni bloqueig | **PASS (PDO simulat, 09/10)** |

**Evidència real actualitzada (09/10/2026):** s'han reconstruït els **nou fitxers PHP necessaris** amb SHA de GitHub exactes. **PHP 8.4.24: `php -l` PASS 9/9 fitxers i `php sif/tests/run-uc063-offline.php` 9 PASS, 0 FAIL**, sobre el servei i repositori reals amb un doble de PDO. Consulteu l'[evidència amb fitxers, SHA i sortida](05-evidencia-execucio-php-simulat-2026-10-09.md). **No** valida MySQL/InnoDB, el TPV ni els tests d'integració T04/T05.

Per reproduir aquesta cobertura sense MySQL: `php sif/tests/run-uc063-offline.php` sobre una còpia íntegra de la branca. Per validar concurrència real T04/T05, configurar **exclusivament** base local `sif_test*`, `SIF_ENV=test`, `pdo_mysql`, migracions correctes i executar `php sif/tests/run-tests.php`. Aquest runner modifica/trunca l'esquema de test; **prohibit executar-lo en producció**.

**CI:** els checks GitHub fallaven en pocs segons, els jobs inspeccionats no tenien passos llegibles i els logs retornaven `404 BlobNotFound`. No hi ha evidència que la causa sigui el codi o la infraestructura. Mantenir PR #293 en **DRAFT / NO-GO** fins a execució real, revisió dels logs/CI i regressions per canals.

## 9. Regressió DS_ORDER col·lació CI — nova cobertura (2026-10-09)

La migració d'`redsys_payment_intent` utilitza `COLLATE utf8mb4_unicode_ci`: l'índex `UNIQUE(DS_ORDER)` i `WHERE DS_ORDER = ?` poden identificar com a iguals valors amb caixa diferent. **`sameIntent` ara exigeix igualtat estricta del DS_ORDER** perquè un valor diferent no sigui classificat com a replay.

| Prova nova | Capa | Resultat esperat | Estat |
| --- | --- | --- | --- |
| `testDifferentCaseDsOrderFoundInitiallyIsConflict409` | Unitària PDO simulat | 409, 0 INSERT | **PASS (PDO simulat, SHA actual)** |
| `testDifferentCaseDsOrderAfterInsertRaceIsConflict409` | Unitària PDO simulat | 409 després d'error duplicat i relectura | **PASS (PDO simulat, SHA actual)** |
| `testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase` | MySQL integració | 409 a la primera consulta collated CI; 1 fila original | **Escrita, NO executada** |
| `testConcurrentCaseInsensitiveDsOrderCollisionIsConflict` | MySQL integració | 409 en carrera REPEATABLE READ, 1 fila original | **Escrita, NO executada** |

**No confondre les versions:** el document [05](05-evidencia-execucio-php-simulat-2026-10-09.md) acredita **9/9 PASS sobre el servei blob `20264fcb555bc6161f3134b0247cef330f93403b` i test blob `ca9b27db5d39808513e8a7f55c208da8093abbe2`**. El codi actual de la branca és servei `48808f7c52d5c580fd79f618850d70ab1854d137`, unit test `3e78bf13dcc7e812e4c607bd4d792df37c3611a9`, integració `cb24962c5e0d1f166bf15c4fbf2b93cb1ab4a12a`. **11 proves simulades en codi, no executades com a bloc en l'HEAD actual; MySQL no executat.**

Vegeu [06 · Auditoria de col·lació, seqüències i gates](06-collisio-ds-order-collation-2026-10-09.md). `original/` immutable, `codi-drive/` sense tocar, PR #293 en DRAFT i NO-GO.

## 10. Evidència d'execució vigent — 11 PASS (09/10/2026)

S'ha executat **efectivament** el runner unitari amb PHP 8.4.24 sobre una còpia local dels **nou fitxers exactes** de GitHub (9/9 SHA `git hash-object` coincidents, 9/9 `php -l` PASS). El resultat ha estat **11 passed, 0 failed**, incloent les dues proves de `DS_ORDER` amb caixa diferent. El servei provat té blob `48808f7c52d5c580fd79f618850d70ab1854d137` i la suite unitària blob `3e78bf13dcc7e812e4c607bd4d792df37c3611a9`.

**Documentació d'evidència més recent:** [07 · runner 11/11 PASS, SHA i sortida real](07-evidencia-runner-11-tests-2026-10-09.md). L'evidència [05](05-evidencia-execucio-php-simulat-2026-10-09.md) correspon als 9 tests del codi anterior i es conserva només com a històric.

**No confondre els nivells:** la suite unitària emula PDO, **no** MySQL/InnoDB; els tests de col·lació reals i la cursa REPEATABLE READ a `RedsysPaymentIntentTest.php` encara **no s'han executat**; tampoc CI ni E2E. **NO-GO de merge/desplegament** fins a aquestes validacions.

## 11. Runner focalitzat de MySQL — guardat i no executat a BD

Fitxer afegit a PR #293: `sif/tests/run-uc063-mysql-races.php`, SHA de blob `03683ba0c6756a2fe2c8eda0518b7fd5a973b039`. Executa de manera dirigida **6 tests**: reús normal, 409 normal, 2 reproduccions de cursa REPEATABLE READ i 2 proves de col·lació CI. El runner comparteix el bloqueig `sif_tests:dbname` amb el runner general i exigeix `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1`, `pdo_mysql`, DSN localhost i nom `sif_test*` validat per `TestDatabase::connect()`.

**Verificat localment (PHP 8.4.24):** `php -l` PASS (blob SHA idèntic a GitHub); sense opt-in → `REFUSED`, exit 2; amb opt-in però sense `pdo_mysql` → `INFRASTRUCTURE FAIL`, exit 2. **Zero proves MySQL executades** en aquesta intervenció. La migració i `fresh()` poden truncar dades **només** d'una base de test, mai executar sobre producció.

[08 · Instruccions de QA i gates del runner MySQL](08-runner-mysql-guardat-2026-10-09.md). **NO-GO merge/desplegament** fins a 6/6 amb MySQL i regressions dels canals.

## 12. Evitar fals 409 en prova MySQL de reús divergent — 2026-10-10

La prova `RedsysPaymentIntentTest::testDifferentIntentForSameDsOrderConflicts` estava mal aïllada: modificar `expected_amount` sense actualitzar el `snapshot.payment.amount` feia que `CourseIntentSnapshotValidator` pogués retornar **409 abans** d'executar `sameIntent`. A la branca PR #293 s'ha corregit el test per generar un snapshot coherent a `121.00`, comprovar el **missatge específic del conflicte DS_ORDER**, i exigir **una única fila**. No canvia la implementació productiva. Els sis noms invocats pel runner MySQL específic són presents a la classe d'integració (**6/6 verificats estàticament**). [Fitxa 08 actualitzada](08-runner-mysql-guardat-2026-10-09.md). **Execució MySQL encara PENDENT; no extrapolar PASS de les proves simulades.**

## 13. Matriu de compatibilitat del reintent PACK — 10/10/2026

**Regressió de canal incorporada a la PR #293, sense modificar el servei PACK.** El runner `run-uc063-mysql-races.php` compta ara **set tests**: sis de reús/cursa/col·lació `DS_ORDER` i `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder` del servei PACK existent. A diferència de CURS i del servei genèric, en PACK un nou `DS_ORDER` del checkout ha de reusar la intenció canònica PENDING original, no forçar 409. Aquest comportament es recolza en un **test existent de `main`**, però l'execució MySQL del nou runner continua **PENDENT**. No inferir 7/7 PASS. [Vegeu la fitxa 10](10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md).

## 14. Precondicions del schema efectiu DS_ORDER — 10/10/2026

**Millora de qualitat del test MySQL:** les dues proves de col·lació invocades per `run-uc063-mysql-races.php` verifiquen ara, després de `TestDatabase::fresh()`, els invariants efectius `INFORMATION_SCHEMA.COLUMNS.COLLATION_NAME='utf8mb4_unicode_ci'` i `INFORMATION_SCHEMA.TABLES.ENGINE='InnoDB'` per `redsys_payment_intent`. Si l'entorn real difereix de la migració, la prova falla abans d'atribuir el resultat al servei. Canvi limitat a `sif/tests/Integration/RedsysPaymentIntentTest.php` (blob `8f9dfb6cdd3aee26b866723c64787e4e4765a36f`). **L'execució MySQL segueix pendent**, sense cap modificació del DDL ni del servei. [Fitxa 11](11-precondicions-esquema-collacio-2026-10-10.md).
