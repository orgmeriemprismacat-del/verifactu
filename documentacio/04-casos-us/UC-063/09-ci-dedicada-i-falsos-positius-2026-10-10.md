# UC-063 — CI específica, falsos positius 409 i portes de validació

**Data:** 10/10/2026. **Repo:** `orgmeriemprismacat-del/verifactu`. **PR de treball:** [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293), **DRAFT / NO-GO**.

## Resultat d'aquesta continuació

1. **S'han reforçat tres asserts d'integració a** `sif/tests/Integration/RedsysPaymentIntentTest.php`: la col·lisió del `DS_ORDER` que es detecta a la lectura inicial, la col·lisió amb diferència de caixa sota `REPEATABLE READ` i el cas divergent de la reproducció de carrera exigeixen el text específic `DS_ORDER already exists with different data` a més del codi **409**. Això diferencia un error real d'idempotència d'un 409 emès per un validador comercial.
2. El test `testDifferentIntentForSameDsOrderConflicts` ja havia estat corregit per validar el `snapshot` coherent (import `121.00`) i l'excepció específica. Aquest conjunt cobreix els principals falsos positius revisats. **No s'ha executat MySQL real en aquesta continuació.**
3. S'ha creat `.github/workflows/uc063-offline-idempotency.yml` amb tres jobs separats:
   - `UC-063 PHP 8.2 PDO simulation`: `php -l` dels 11 fitxers rellevants i `php sif/tests/run-uc063-offline.php` (11 proves)
   - `UC-063 PHP 8.4 PDO simulation`: mateixa suite simulada amb PHP 8.4
   - `UC-063 MySQL 8.4 races (six isolated tests)`: servei **efímer** `mysql:8.4`, BD `sif_test` creada al job, `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1`, DSN de `127.0.0.1`, extensió `pdo_mysql` i `php sif/tests/run-uc063-mysql-races.php`

**Els jobs de MySQL usen només la base descartable del contenidor GitHub Actions**, mai una BD remota, un backup real ni secrets de producció. El runner torna a validar el nom i host abans de migrar o truncar l'esquema.

## Identitat dels fitxers i estat

| Artefacte | Estat |
|---|---|
| `sif/tests/Integration/RedsysPaymentIntentTest.php` | Assertions 409 reforçades, blob `db978d910876de591c0a4b1a57b514fb330107c3`. Escrit, **sense execució MySQL acreditada** |
| `.github/workflows/uc063-offline-idempotency.yml` | Workflow creat, blob `6316c71d681ffe3abc63d5dd1f7a105f3555df08` |
| `sif/tests/run-uc063-offline.php` i 11 tests | Evidència de **11 PASS** local en PHP 8.4, [fitxa 07](07-evidencia-runner-11-tests-2026-10-09.md); no extrapolar a altres versions |
| `sif/tests/run-uc063-mysql-races.php` | Sintaxi i rebutjos de seguretat verificats, [fitxa 08](08-runner-mysql-guardat-2026-10-09.md), **6 tests MySQL pendents** |

## Estat de GitHub Actions i diagnòstic

A la revisió del commit del workflow, els tres jobs de la CI UC-063 apareixen com **failure**. Les consultes directes a GitHub per la run `38016686893` retornen per als tres jobs `steps: null` (o llista buida), i la descàrrega de logs respon **404 `BlobNotFound`**. Això també havia passat en diversos workflows existents del repositori, tant a `main` com a aquesta PR.

Per tant, **no hi ha evidència que els 11 tests fallin ni que els sis tests MySQL arribin a executar-se en CI**. És una incidència de CI **pendent de diagnosticar**, no es pot atribuir a PHP, Docker, quota o configuració sense logs o annotations útils. No utilitzar cap check com a PASS.

## Accions requerides per poder fusionar

- [x] Escriure 11 tests PDO simulats i acreditar 11/11 PASS amb blobs exactes a PHP 8.4 (fitxa 07)
- [x] Proves integració: validacions de conflicte 409 robustes contra fals positiu, amb assertions de missatge i coherència del snapshot (codi escrit)
- [x] Afegir CI focalitzada per PHP 8.2, 8.4 i MySQL 8.4 descartable
- [ ] Obtindre **logs reals de jobs** i diagnòstic de CI; executar proves PHP 8.2 i 8.4 a la CI o local equivalent
- [ ] Acreditar MySQL 8.4 (T04/T05, col·lació SQL, reús i conflicte), amb `6 passed, 0 failed`, stdout sanejat i SHA
- [ ] Executar regressions comercials CURS, PACK, GRUP, REGAL i USOC i contrastar PR #227/#240/#211/#267
- [ ] Validar autenticació, callbacks i E2E Redsys de sandbox abans de qualsevol desplegament

**Decisió: PR #293 en esborrany. Cap merge ni deploy.**

## Actualització de CI: regressió de reintent PACK — 10/10/2026

El job efímer `uc063-mysql` incorpora **una setena prova** del servei PACK existent: reintent equivalent amb un `DS_ORDER` nou → reusar l'UUID/DS_ORDER canònics de la compra original. El workflow segueix comprovant PHP 8.2/8.4 i les 11 proves de PDO simulat per separat; la part MySQL s'amplia de 6 a **7** i té com a dependències addicionals el servei i test de PACK. Vegeu [fitxa 10](10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md). **No s'ha acreditat cap nova execució PASS de MySQL**; els textos anteriors sobre sis proves documenten la versió prèvia.
