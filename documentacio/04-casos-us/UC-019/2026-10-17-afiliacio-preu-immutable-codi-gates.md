# UC-019 · Snapshot immutable d'afiliació ordinària WEB → PAY/SIF (17/10/2026)

**Base canònica contrastada:** `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. **Increment preparat, no fusionat:** `audit/uc019-denied-offer-proof-20261017` / PR #1060. **Estat global: CODI PARCIAL EN BRANCA / NO-GO de tall, migració o cobrament.** Seguir `AGENTS.md`, `DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01`, `DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01` i `DEC-FRAC`.

## Defecte exacte anterior, no un simple canvi de nom

El lector `sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php` de main (blob `ff533d51b42e03d02fe49dbe7757116f666071b1`) rellegia `preu.IMPORT` i `descomptes.PREU` amb `CURRENT_TIMESTAMP`. Amb matrícula de base 100/net 80 i modificació posterior de base a 120 mantenint net 80, reconstruïa incorrectament un descompte 40 en lloc del descompte real 20 de l'alta. `A_PAGAR=80` sol no certifica la base ni la procedència. No es corregeix retornant a SQL de `original/` o `codi-drive/`.

## Codi desenvolupat i propietat

| Fitxer | Acció | Traçabilitat |
| --- | --- | --- |
| `web/inc/Uc019AffiliateEnrollmentPriceFreeze.php` | **Nou WEB**, mètode `freeze` per al writer propietari; compara preu validat amb `curs/preu/descomptes` rellegits `FOR UPDATE` amb 0/2 files rebutjades. `assertInnoDb` exigeix 5 taules transaccionals. Només INSERT de snapshot, **no** inicia ni confirma transaccions. | Blob `dc12d24ecb06abf3702cbbe21307bd6a260ae8ac`. **Pendent de crida al writer #978**. |
| `sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php` | **Adaptat**: només SELECT `usoc_affiliate_enrollment_price_snapshot` per ID_INSC; comprova IDPAG, CURS/ANY/MES/HORES, ID_PREU, discount ref, exactitud decimal i A_PAGAR. Sense consulta a catàleg viu ni inferència d'entitat pagadora. | Blob `417e70b0f34d7dd4b3565df25a3de4b5fc8fb2ef`. Consum existent des de `LegacyCourseSnapshotRepository` a main, fitxer compartit amb #978 **no modificat**. |
| `web/database/migrations/2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql` | **DDL preparat, NO aplicat**: PK matrícula, UNIQUE IDPAG, cèntims DECIMAL, CHECKs i triggers d'immutabilitat UPDATE/DELETE. | Blob `c07ea5ce5ff24031daef4313b7baded45fc6502a` |
| `web/database/diagnostics/2026_10_17_uc019_affiliate_snapshot_readonly.sql` | SELECT d'engines, índexs, triggers i estat d'inscripcions; cap backfill. | Blob `47b112642b2ede10018aed4cc089f55347caea51` |
| Tests PHP i Node | Regressions de lectura, pagador, edició, concurrència simulada, catàleg canviat, monedes malformades i DDL. Manté runners històrics com a entrypoints reexecutables, amb anotació **SUPERADA PER** el nou reader. | Llista i execucions a sota |
| `sif/config/pay-domain-deployment.json` | Afegeix només `webRuntimeFiles: inc/Uc019AffiliateEnrollmentPriceFreeze.php` a l'entrada SIF prèvia de #1060. | 901 entrades SIF, 651 WEB runtime en aquest HEAD; reconciliar additivament el manifest solapat amb #978, sense eliminar-ne dependències |

## Contracte exacte per al front propietari del writer WEB (#978)

**Pendent d'integració en `web/ajax/enviarInscripcio.php`; no modificar aquí el fitxer que ja és propietat de #978.** En la mateixa transacció InnoDB d'alta i abans del `commitTransaction()`, després de `$idInserit > 0`, per al model `AFFILIATE_DISCOUNT`:

1. Exigir que `$approvedPrice` sigui exactament el resultat de `CourseRegistrationPriceGuard::validate()`, `discount_type === 4` i cap promoció. **Si el flag general permet esquivar el guard, fallar tancat** per a `TIPUS_DESC=4` en lloc d'usar `$_POST` o els floats del llegat. Actualment `CourseRegistrationDevActivation::mustValidateSubmittedDiscount` força el guard amb tipus 2, però no pas amb tipus 4 quan el flag és OFF.
2. Invocar `Uc019AffiliateEnrollmentPriceFreeze::freeze($connexio->connexio, (int)$idInserit, (int)$idPag, (int)$idPreuServidor, (int)$any, (string)$edicioBD, (string)$codiCursBD, (string)$hores, $approvedPrice)` abans de `$uc107Attempt->complete` i del commit WEB. La funció no crea una matrícula nova, no modifica quotes finançades ni emet factura.
3. Qualsevol error de lectura, InnoDB, tarifa caducada, base diferent amb net igual, import o clau duplicada fa `ROLLBACK` del writer complet; no conservar alta sense snapshot, ni SMTP postcommit, ni reserva UC107 aparentment confirmada.
4. En recuperació d'IDPAG existent, primer revalidar matrícula + snapshot immutable en lloc de fer un segon INSERT. Provar el lock UC107, la cua d'email i el rollback real en dues sessions.

**Conseqüència deliberada:** com que el lector PAY/SIF ara és fail-closed, qualsevol afiliació històrica sense snapshot immutable retorna error/revisió i **no** inventa imports a partir del catàleg vigent. Cal procediment explícit d'acreditació històrica; no backfill automàtic per `preu/descomptes`.

## Proves executades sobre bytes rellegits i límits

- `php web/tests/uc019_affiliate_freeze_mysqli_simulated_test.php`: **46 PASS / 0 FAIL**, simulador mysqli; curs/preu limitats i `FOR UPDATE` comprovats, base 100→120/net 80 rebutjada, InnoDB/INSERT invalids rebutjats.
- `php sif/tests/run-uc019-affiliate-frozen-snapshot-no-db.php`: **48 PASS / 0 FAIL**, lector real + PDO simulat; diners exactes, context, 0/2 files, model d'afiliació, esquema absent = 503.
- Runners compatibilitat amb la nova política: `run-uc019-affiliate-discount-pure.php` (suite 48 + 3), `run-uc019-affiliate-tariff-scope-pure.php` (suite 48 + 5), **PASS** local. Aquestes suites reutilitzen les 48 assercions base; no sumar-les com si fossin casos nous.
- `node web/tests/uc019_affiliate_immutability_sql_contract_test.cjs`: **16 PASS / 0 FAIL**, estructura DDL/diagnòstic i wiring contract per inspecció; **no** valida DDL a MySQL.
- `php -l` dels PHP nous i adaptats, `node --check` del runner Node: **PASS**. Blobs de codi/tests coincidents amb els bytes locals executats per SHA Git.
- `sif/tests/run-uc019-web-model-reader-pure.php`: mock actualitzat al nou lector, **pendent executar** en un checkout complet juntament amb dependències de `LegacyCourseSnapshotRepository`. CI HEAD, tests UC019 d'altres mòduls i E2E **NO EXECUTATS**.

**Gates posteriors:** verificar esquema real i 5 engines InnoDB, claus únics, triggers, GRANT SELECT-only PAY / INSERT-only WEB, concurrència InnoDB, reversió completa UC107, doble connexió, tarifa amb canvi concurrent, SOAP si s'escau, HMAC/CSRF, Redsys, callback/worker, factures/PDF/AEAT, PRE i acceptació fiscal. **No executar** aquestes operacions sense autorització. Les tarifes/requisits comercials no constitueixen qualificació fiscal.

## Relació amb els altres fronts / SUPERADA PER

La manca de prova immutabilitzada diagnosticada a #1058 **queda coberta pel codi del lector, helper i DDL en branca** però **NO pel recorregut operatiu** fins que el writer #978 fa la crida, el schema s'aplica amb permís i hi ha proves reals. La descripció històrica «no existeix lector immutable» és **SUPERADA PARCIALMENT PER** aquesta PR; «UC-019 parcial/NO-GO» continua vigent. #996 continua propietària del guard de `VALID_DESC=2` i del contracte AP postdenegació; no s'ha creat cap implementació competidora. #963 i #968 no són absorbides. `original/` i `codi-drive/` intactes. Cap merge, DDL, dades, SMTP, FTP, flag o desplegament realitzat.
