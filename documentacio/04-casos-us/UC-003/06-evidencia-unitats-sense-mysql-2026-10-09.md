# UC-003 — Evidència executable dels guards Redsys sense MySQL

Data: **09/10/2026**. Branca de treball: `fix/uc-003-redsys-fencing-result-2026-10-09`, PR [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340).

## Verificació executada del candidat actual: 7 PASS

**Data:** 09/10/2026. **Entorn:** PHP 8.4.24 CLI, extensió `PDO`, sense `pdo_mysql`, credencials Redsys o BD real. **Resultat:** `7 passed, 0 failed`, exit code **0**. També han passat les comprovacions `php -l` dels **10 fitxers PHP** utilitzats (10/10 sense errors).

Les còpies de treball s'han recuperat individualment de GitHub i s'han confrontat amb `git hash-object`. **Tots 10 blobs coincideixen amb GitHub**:

| Fitxer | Git blob SHA |
|---|---|
| `sif/src/Service/RedsysCallbackWorker.php` | `3c74bfda34425b5874e526620eaf3102c223824e` |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c2cdd9de9da44ba44ec1aa46f9696e4f8ec64780` |
| `sif/src/Domain/UuidGenerator.php` | `7576a02193023ac92b6385964a7a40986fac3d23` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Exception/StaleRedsysJobClaimException.php` | `46e64605830b8cdb093aaf4b4b14cfaee3e4c432` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/bootstrap.php` | `36d925aeaedb0bf83b62ef02736514554d22389f` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/tests/Unit/RedsysCallbackGuardUnitTest.php` | `ec5696edfba356a196707fab078eab1847caa1b7` |
| `sif/tests/run-uc003-guard-unit.php` | `b31f78d2c5f29f5fe8bb7d82a6b264ff5f511d52` |

Comanda executada sobre aquests fitxers, després de `php -l`:

```bash
php sif/tests/run-uc003-guard-unit.php
```

```text
[PASS] testWorkerResultGuardAcceptsCommittedInvoiceAndPayment
[PASS] testWorkerResultGuardRejectsIncompleteOrUnsuccessfulPayloads
[PASS] testRepositoryGuardRejectsInvalidResultsWithoutDatabaseAccess
[PASS] testWorkerRejectsMalformedInvocationBeforeQueueAccess
[PASS] testQueueRejectsMissingWorkerIdentityBeforeAcquiringClaim
[PASS] testQueueRejectsInvalidTargetedClaimBeforeDatabaseAccess
[PASS] testRejectedLeaseFencesAllTerminalTransitionsWithoutMysql
UC-003 guard unit: 7 passed, 0 failed
```

Empremta de la sortida local amb versió PHP, 10 línies de lint i els 7 PASS: **SHA-256 `20bb0a46816142a9e2e287791467021455ad1c5143b74a747575e5ebc75d16f3`**.

**Interpretació:** PROVAT i VERIFICAT per al contracte PHP pur en els blobs indicats. **No** s'ha executat cap SQL ni concurrència MySQL, cap E2E de pagament/facturació ni GitHub Actions correctament; el job remot [#37948692176](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37948692176) continua sense passos executats (`steps=[]`). La suite dirigida de **18 casos MySQL** i la integritat fiscal de [#368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368) encara són gates pendents. El merge i el desplegament continuen bloquejats.

## Objectiu i límit

La CI GitHub Actions té un bloqueig de facturació/quota del compte (descrit a la [coordinació general #308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308)). En paral·lel, la reproducció MySQL general està bloquejada **abans dels tests** per la incompatibilitat històrica `course_change_event.UUID_CHANGE` / `UUID_EVENT`, responsabilitat compartida amb UC-006/010. No s'ha modificat cap migració per aquest test.

S'ha afegit un test **pur sense MySQL** que fa servir el codi efectiu del worker i repositori. El worker s'instancia amb `ReflectionClass::newInstanceWithoutConstructor` per provar el guard privat sense iniciar la cua; la persistència utilitza una subclasse `PDO` sense connexió que garanteix que les entrades incorrectes es rebutgen **abans** de preparar SQL.

## Fitxers nous

- `sif/tests/Unit/RedsysCallbackGuardUnitTest.php` — 7 mètodes de prova: els 3 guards del resultat, dues fronteres de peticions malformades i la simulació de lease rebutjat per les 3 transicions terminals. Inclou 10 resultats invàlids per al worker i 10 per al repositori.
- `sif/tests/run-uc003-guard-unit.php` — runner dirigit executable independentment de migracions, credencials Redsys i `pdo_mysql`.

La suite també queda descoberta pel runner general `sif/tests/run-tests.php` quan la infraestructura es recuperi, ja que busca fitxers `Unit/*Test.php`.

## Verificació històrica anterior (snapshot de 6 proves)

Les taules i la sortida de la secció següent corresponen **a la versió anterior** del test i no substitueixen l'acreditació nova de 7 PASS anterior.

### Procediment i garanties de fidelitat

Entorn de verificació disponible: **PHP 8.4.24 CLI**, amb extensió `PDO`. El repositori privat no és accessible per clonació directa en aquest entorn. Els fitxers necessaris s'han obtingut individualment del GitHub connectat, reconstruïts com a còpies locals de treball i confrontats amb `git hash-object` sobre el **SHA real del blob remot** abans d'executar els tests. No hi ha hagut connexió MySQL, Redsys ni serveis operatius.

| Fitxer verificat | SHA de blob contrastat |
|---|---|
| `sif/src/Service/RedsysCallbackWorker.php` | `3c74bfda34425b5874e526620eaf3102c223824e` |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `70b4404a11b35de6fc91827de99cd0cfc5abc056` |
| `sif/src/Domain/UuidGenerator.php` | `7576a02193023ac92b6385964a7a40986fac3d23` |
| `sif/src/Exception/StaleRedsysJobClaimException.php` | `46e64605830b8cdb093aaf4b4b14cfaee3e4c432` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/bootstrap.php` | `36d925aeaedb0bf83b62ef02736514554d22389f` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/tests/Unit/RedsysCallbackGuardUnitTest.php` | `9a2eae13935ba74bfd33eefab4d1cbdf80d25b4d` |
| `sif/tests/run-uc003-guard-unit.php` | `4df5e43e2111bc4916117c945d4d3dfe7f6ab029` |

### Execució històrica

Comanda:

```bash
php sif/tests/run-uc003-guard-unit.php
```

Sortida observada, amb totes les dependències anteriors coincidents byte per byte:

```text
[PASS] testWorkerResultGuardAcceptsCommittedInvoiceAndPayment
[PASS] testWorkerResultGuardRejectsIncompleteOrUnsuccessfulPayloads
[PASS] testRepositoryGuardRejectsInvalidResultsWithoutDatabaseAccess
[PASS] testWorkerRejectsMalformedInvocationBeforeQueueAccess
[PASS] testQueueRejectsInvalidTargetedClaimBeforeDatabaseAccess
[PASS] testRejectedLeaseFencesAllTerminalTransitionsWithoutMysql
UC-003 guard unit: 6 passed, 0 failed
```

`php -l` sense errors, sobre els blobs exactes, als fitxers de producció `RedsysCallbackWorker.php` i `RedsysCallbackQueueRepository.php` i als dos fitxers de proves nous.

## Interpretació correcta de la cobertura

**PROVAT (aïllat):** el resultat terminal vàlid es permet, els resultats terminals fallits/incomplets es rebutgen (codi funcional 409), el repositori els atura abans d'accedir a la connexió; els paràmetres de worker/DS_ORDER malformats es rebutgen amb 422 abans de cap accés PDO i, amb un PDO simulat de zero files afectades, les tres transicions finals generen l'excepció de claim caducat i transmeten ID/owner/ATTEMPTS. **El simulador no emula locks ni transaccions concurrents MySQL.**

**PENDENT DE PROVAR:** `SELECT ... FOR UPDATE` i fencing `LOCKED_BY/ATTEMPTS` a MySQL; claims simultanis, recuperació, retries i incidents de la suite de 18 casos, idempotència real, transaccions fiscals, variants CURS/PACK/GRUP/REGAL/USOC i preproducció.

**DESPLEGAMENT:** cap. **MERGE:** pendent; ni els 6 PASS històrics ni els **7 PASS actuals** constitueixen el gate de tota la UC.

S'ha preservat el codi original i no s'ha introduït cap secret o dades de producció.

## Addenda posterior — setena prova i identitat buida a `claimNext`

**Estat històric en redactar aquesta addenda:** implementat i revisat estàticament; en aquell moment encara pendent d'execució. **Posteriorment, s'ha executat amb 7/7 PASS**, segons la secció inicial. El repositori `RedsysCallbackQueueRepository::claimNext` ara comprova `trim($workerId) !== ''` abans de començar una transacció. S'afegeix `testQueueRejectsMissingWorkerIdentityBeforeAcquiringClaim` amb `PDO` no connectat; el runner espera **7** mètodes.

Els **6 PASS / 0 FAIL anteriors** provenen del *snapshot previ*, amb els blobs `RedsysCallbackQueueRepository.php = 70b4404a11b35de6fc91827de99cd0cfc5abc056`, `RedsysCallbackGuardUnitTest.php = 9a2eae13935ba74bfd33eefab4d1cbdf80d25b4d` i `run-uc003-guard-unit.php = 4df5e43e2111bc4916117c945d4d3dfe7f6ab029`. Per tant, **NO es poden atribuir aquests 6 PASS al nou snapshot complet**.

Blobs del candidat que ara **sí han estat acreditats per execució** (a la secció inicial):

| Fitxer | SHA candidat |
|---|---|
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c2cdd9de9da44ba44ec1aa46f9696e4f8ec64780` |
| `sif/tests/Unit/RedsysCallbackGuardUnitTest.php` | `ec5696edfba356a196707fab078eab1847caa1b7` |
| `sif/tests/run-uc003-guard-unit.php` | `b31f78d2c5f29f5fe8bb7d82a6b264ff5f511d52` |

**Gate unitari superat:** s'ha repetit `php -l` i `php sif/tests/run-uc003-guard-unit.php` amb `7 passed, 0 failed`, acreditat a la secció inicial. Les 18 proves d'integració encara necessiten MySQL.

## Troballa d'integritat P1 addicional

[Issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368): la migració de `redsys_callback_queue` no imposa claus foranes sobre `UUID_FACTURA` ni `UUID_PAYMENT`. Els guards garanteixen camps presents/no buits, **no l'existència ni la vinculació del registre de cobrament a la factura**. Cal decidir una verificació amb la capa fiscal i els propietaris UC-004/006/010 i afegir proves MySQL abans d'acreditar un go/no-go fiscal. No s'ha modificat SQL històric.

## Workflow específic desacoblat de MySQL

S'ha creat `.github/workflows/uc003-redsys-guard-unit.yml` (SHA de blob GitHub `aba2315de0f63c1260f2e7603062a69647688b50`). S'ha reconstruït el **mateix fitxer en un entorn PHP local**, confrontant `git hash-object` i comprovant la sintaxi YAML amb un parser. La comprovació del document de workflow ha passat: 3 disparadors (`pull_request`, `push`, `workflow_dispatch`), un job `guard-unit` amb 4 passos, configuració PHP 8.4, `php -l` de les peces de la UC i execució del runner pur `php sif/tests/run-uc003-guard-unit.php`.

**Estat:** workflow *documentat i validat estructuralment*, **no executat remotament**. GitHub Actions segueix subjecte al bloqueig Billing/quota. La validació YAML no acreditava els tests per si sola; **les 7 unitats ja han passat en un entorn local separat**. El cicle de facturació amb MySQL continua pendent.

### Primera execució remota del workflow aïllat (NO ACREDITADA)

GitHub Actions ha detectat i disparat el workflow `UC-003 Redsys guard unit (no MySQL)`: [run 37948692176](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37948692176), job `guard-unit` ID `113881549065`, conclusió `failure`, **`steps=[]`** a la consulta de passos. Cap comanda `php -l` ni el runner unitari consta executada. És consistent amb el bloqueig general del compte, però no equival a un diagnòstic funcional. Estat del HEAD actual: **7 PASS locals amb blobs exactes de GitHub; 0 tests acreditats en CI** (el run remot no ha executat cap pas).

**Lint addicional del runtime CLI:** s'ha recuperat també `sif/scripts/process-redsys-callback-queue.php` de GitHub (blob `6e1b211550e2cb8cbbc856e479d0ea365bc232a5`) i s'ha confirmat `git hash-object` idèntic. `php -l` de l'script **PASS** amb PHP 8.4.24. Total acumulat: **11 fitxers PHP contrastats amb GitHub i lint PASS**; els 7/7 PASS unitaris i el SHA-256 del log anterior es mantenen (el log acreditat conté els 10 fitxers de la seva execució, no aquest lint addicional). El test de 18 casos `sif/tests/Integration/RedsysCallbackWorkerTest.php` encara no s'ha executat ni té un lint acreditat.

## Validació addicional del CLI i del test d'integració (PHP 8.4.24)

S'ha recuperat el contingut **complet** dels dos fitxers que faltaven al lint ampliat, amb bytes comprovats mitjançant `git hash-object` davant del SHA oficial de GitHub:

| Fitxer addicional | SHA contrastat | Resultat |
|---|---|---|
| `sif/scripts/process-redsys-callback-queue.php` | `6e1b211550e2cb8cbbc856e479d0ea365bc232a5` | `php -l` PASS |
| `sif/tests/Integration/RedsysCallbackWorkerTest.php` | `2bf46cf7384c791772f9c898ff978dadec0494c2` | `php -l` PASS |

S'ha repetit en una única sessió la verificació dels **12 fitxers PHP** i del runner unitari, amb resultat **12/12 lint PASS**, **7/7 unitats PASS, 0 FAIL, exit 0**. Hash SHA-256 del log únic que inclou versió PHP, 12 línies de lint, 7 PASS i resum: **`c3240e93cae1484dddb1e5b1a6bae0752473e1ac421526018dfbd6259923e27f`**.

El test d'integració de 18 casos ara té **sintaxi acreditada**, però **no s'ha executat**. L'entorn aïllat només disposa de l'extensió base `PDO` (sense `pdo_mysql`), i el circuit de migracions SIF continua bloquejat pel conflicte compartit `UUID_CHANGE`/`UUID_EVENT` documentat a #308. Cal mantenir aquests resultats separats: un lint PASS no és una prova integrada.
