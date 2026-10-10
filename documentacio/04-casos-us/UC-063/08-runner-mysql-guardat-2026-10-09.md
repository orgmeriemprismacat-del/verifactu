# UC-063 — Runner d'integració MySQL aïllat i verificacions de seguretat (2026-10-09)

**Implementat a la PR [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293)**: `sif/tests/run-uc063-mysql-races.php`, Git blob SHA **`03683ba0c6756a2fe2c8eda0518b7fd5a973b039`**. Fitxer executat localment contra els guards sense BD: `php -l` **PASS**; refusos de seguretat **PASS**. **Cap prova MySQL real executada** per manca d'extensió `pdo_mysql` i servidor local.

## Propòsit i abast

El runner executa únicament aquests 6 mètodes existents de `RedsysPaymentIntentTest`:

1. `testEquivalentIntentReusesExistingDsOrder` — reús idempotent estàndard
2. `testDifferentIntentForSameDsOrderConflicts` — conflicte 409
3. `testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead` — T04, snapshot de lectura anterior i reús real
4. `testConcurrentDivergentDsOrderReturnsTypedConflict` — T05, snapshot anterior i 409
5. `testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase` — equivalència de col·lació SQL no autoritza reús
6. `testConcurrentCaseInsensitiveDsOrderCollisionIsConflict` — col·lació CI i cursa REPEATABLE READ

**No executa la suite completa SIF**. Cada mètode usa `TestDatabase::fresh()`, que **migra i pot truncar totes les taules del seu esquema de test**. Per això requereix a més guàrdies estrictes.

## Proteccions implementades

- Abans de connectar: `SIF_ENV=test` i `SIF_UC063_ALLOW_RESET=1`. Si no hi són, `exit(2)` amb `[REFUSED]`.
- Exigeix `pdo_mysql`, si no `exit(2)` amb `[INFRASTRUCTURE FAIL]`.
- `TestDatabase::connect()` comprova la configuració: DSN MySQL, **host `127.0.0.1` o `localhost`**, nom `sif_test*` i `SELECT DATABASE()` del servidor per confirmar que és una BD test.
- Comparteix el bloqueig MySQL `GET_LOCK('sif_tests:' + DATABASE(), 0)` de la suite general SIF; impedeix executar dues suites aïllades simultàniament sobre el mateix esquema. `RELEASE_LOCK` al bloc `finally`.
- No inclou secrets ni DSN de cap entorn real. No modifica `original/`, `codi-drive/`, ni les bases de producció.

## Proves executades sense MySQL

Entorn PHP CLI `8.4.24`, PDO general disponible, **`pdo_mysql` absent**. El fitxer local passat per `php -l` té SHA `03683ba0c6756a2fe2c8eda0518b7fd5a973b039`, exactament el blob GitHub.

```text
$ php -l sif/tests/run-uc063-mysql-races.php
No syntax errors detected

$ SIF_ENV=prod php sif/tests/run-uc063-mysql-races.php
[REFUSED] Set SIF_ENV=test and SIF_UC063_ALLOW_RESET=1 on an isolated sif_test* database.
exit 2

$ SIF_ENV=test SIF_UC063_ALLOW_RESET=1 php sif/tests/run-uc063-mysql-races.php
[INFRASTRUCTURE FAIL] PHP extension pdo_mysql is required.
exit 2
```

A la còpia local també es va validar el Git blob SHA exacte de `sif/tests/bootstrap.php`: `36d925aeaedb0bf83b62ef02736514554d22389f`.

## Execució pendent en un entorn MySQL 8 dedicat

**Només quan existeixi una BD buida i descartable `sif_test*` a localhost**, configurada via les variables de `sif/config/sif.php`:

```bash
export SIF_ENV=test
export SIF_UC063_ALLOW_RESET=1
# Configurar per separat un DSN MySQL de test apuntant a 127.0.0.1, sif_test*.
php sif/tests/run-uc063-mysql-races.php
```

Abans i després, registrar identificador de la BD de test, `SELECT VERSION()`, motor InnoDB i col·lació de `redsys_payment_intent.DS_ORDER`, SHA del runner i fitxers modificats, stdout/stderr sanejats, assert 6 PASS / 0 FAIL i hora. **Mai executar contra producció ni reutilitzar dades reals.**

## Gate

**VALIDAT**: sintaxi PHP, guàrdies sense opt-in, fallada neta sense `pdo_mysql`, coincidència de SHA del runner.

**NO VALIDAT**: l'execució de les sis proves de la BD, bloquejos/REPEATABLE READ/col·lació InnoDB reals, les cinc rutes comercials i CI/E2E. La PR #293 continua en **DRAFT / NO-GO per merge i desplegament**.

## Auditoria del contracte de les sis proves — 2026-10-10

S'han contrastat **els sis noms del runner** contra els mètodes públics realment definits a `sif/tests/Integration/RedsysPaymentIntentTest.php`: **6/6 EXISTEIXEN**. No és una prova d'execució MySQL: és un contrast estàtic dels punts d'entrada del runner.

**Troballa i correcció de fals positiu:** `testDifferentIntentForSameDsOrderConflicts` canviava `expected_amount` de `120.00` a `121.00` però **no** el camp `snapshot.payment.amount`. El validador `CourseIntentSnapshotValidator` podia llençar 409 **abans** de comparar `sameIntent`; el test obtenia un 409 sense provar la idempotència. La prova de la PR ara sincronitza `snapshot` amb l'import `121.00`, comprova el missatge específic `DS_ORDER already exists with different data` i verifica que només queda **una** intenció a BD. Aquest canvi només afecta la prova, no els pagaments ni les dades reals.

**Validació:** contrast estàtic del codi abans/després verificat a GitHub. **La prova corregida no s'ha executat** amb MySQL perquè l'entorn actual no té `pdo_mysql` ni servidor de test. Els 11 tests de PDO simulat ja executats anteriorment no canvien de codi; aquesta correcció d'integració continua en el gate **NO-GO**. Comprovació del runner amb la configuració real: `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD` en `sif/config/sif.php`, més `SIF_ENV=test` i `SIF_UC063_ALLOW_RESET=1`; cap valor real o credencial no s'ha divulgat.

## Ampliació transversal al PACK — 10/10/2026

El runner original de **sis proves** es manté descrit anteriorment com a evidència històrica. La seva versió actual de la PR #293 afegeix una setena prova dirigida **`RedsysPackPaymentIntentServiceTest::testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder`**, que preserva el reús del `DS_ORDER` canònic encara que el checkout PACK hagi generat un altre identificador. El test ja existeix a `main`; s'ha confirmat el nom i la semàntica inspeccionant el fitxer. No es canvia `RedsysPackPaymentIntentService.php`. **Runner nou: 6 proves UC-063 + 1 PACK, totes les 7 pendents d'execució real MySQL.** [Fitxa 10 de diferències entre canals](10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md).

## Evidència local del runner ampliat a 7 proves — 10/10/2026

S'ha reconstruït localment el runner **actual** de la PR #293 a partir dels bytes del GitHub privat, juntament amb el `bootstrap.php` i l'autoload SIF. Les tres peces locals coincideixen amb els Git blob SHA de GitHub:

| Fitxer | Git blob SHA verificat | `php -l` |
| --- | --- | --- |
| `sif/tests/run-uc063-mysql-races.php` | `9a1e0c4f9c3dd39ada6fda793368dab8902ad1ff` | **PASS** |
| `sif/tests/bootstrap.php` | `36d925aeaedb0bf83b62ef02736514554d22389f` | **PASS** |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` | **PASS** |

PHP CLI: `8.4.24`, PDO general disponible, **sense `pdo_mysql`**. Execucions reals de les proteccions del runner **actual de set proves**, no d'una versió antiga:

```text
$ SIF_ENV=prod php sif/tests/run-uc063-mysql-races.php
[REFUSED] Set SIF_ENV=test and SIF_UC063_ALLOW_RESET=1 on an isolated sif_test* database.
exit=2

$ SIF_ENV=test SIF_UC063_ALLOW_RESET=1 php sif/tests/run-uc063-mysql-races.php
[INFRASTRUCTURE FAIL] PHP extension pdo_mysql is required.
exit=2
```

Aquestes dues comprovacions s'aturen **abans d'obrir cap connexió MySQL**. La classe de proves PACK `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder` i els sis mètodes de Redsys s'han comprovat per nom contra les classes del repositori: **7/7 noms existents**.

**Interpretació estricta:** guard rails i sintaxi **VERIFICATS** al SHA nou, **zero proves MySQL executades**, ja que falta el driver i l'entorn MySQL 8 dedicat. No afirmar `7/7 PASS` fins a executar-les a `sif_test*`; PR #293 **DRAFT / NO-GO**.
