# Control de lliurament UC-003: worker Redsys (09/10/2026)

**PR prioritària:** [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) — `fix/uc-003-redsys-fencing-result-2026-10-09`. Reconciliació selectiva de [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) (claim ownership / `DS_ORDER`) i [#314](https://github.com/orgmeriemprismacat-del/verifactu/pull/314) (resultat terminal fiscal complet), aquest últim derivat de #211. Els tres PR d'origen estan preservats; evitar merges superposats.

## Estat auditable

| Activitat | Estat | Evidència |
|---|---|---|
| Inventari i auditoria original/codi-drive/main | DOCUMENTAT | `documentacio/04-casos-us/UC-003/00-...` fins `03-...`; PR #299, integrada |
| Validar resultats abans de `PROCESSED` | IMPLEMENTAT EN BRANCA | `RedsysCallbackWorker::assertCompletedResult` |
| Validar també en persistència | IMPLEMENTAT EN BRANCA | `RedsysCallbackQueueRepository::markProcessed` |
| Fencing `LOCKED_BY + ATTEMPTS` a terminal/retry/incident | IMPLEMENTAT EN BRANCA | `StaleRedsysJobClaimException`, SQL de transicions |
| CLI `--ds-order` i claim dirigit | IMPLEMENTAT EN BRANCA | `sif/scripts/process-redsys-callback-queue.php` |
| 18 proves dirigides | DEFINIDES; NO EXECUTADES | `sif/tests/Integration/RedsysCallbackWorkerTest.php` |
| Comparació estructural del diff | PASS ESTÀTIC | Sense `original/`, `codi-drive/`, handlers ni migracions |
| Unitats PHP sense MySQL | **7 PASS, 0 FAIL** | `php sif/tests/run-uc003-guard-unit.php`, PHP 8.4.24, 10 blobs SHA GitHub contrastats, dossier `06-...` |
| Lint PHP del guard, CLI i integració | **12/12 PASS** | Blobs GitHub exactes (inclou script CLI i test de 18 casos), PHP 8.4.24 |
| Integració SQL/MySQL | BLOQUEJADA / PENDENT | Esquema general i CI, no s'han executat els 18 tests dirigits |
| Merge a `main` | PENDENT; PR #340 DRAFT | No merge automàtic sense evidència |
| PRE/PROD i operativa real | NO VERIFICAT | Fora de l'abast |

## Dependències de merge

1. Reparar o obtenir runner; conservar els **7 PASS purs** i el lint **10/10** acreditats, i adjuntar execució MySQL del test dirigit, de `sif/tests/run-tests.php` i preflights corresponents.
2. Comprovar que els consumidors reals de `markProcessed/markRetry/markIncident` accepten la nova signatura amb owner i intent. Verificar curs, pack, grup, regal i USOC; relacionar amb UC-004 abans de pagament.
3. Revalidar SHAs de `main` perquè avança de manera independent en diversos xats, i comprovar que no s'han superposat canvis dels altres casos.
4. Obtenir evidència E2E en preproducció i autoritzar desplegament per separat, sense confondre un merge documental o de codi amb posada en servei.

## Proves de CI sense execució

A la PR #340, GitHub Actions: [SIF PHP MySQL tests](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37922660458), [SIF checks](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37922660562), [UC-004 static-contract](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37922660501). Els jobs consultats han finalitzat amb `failure` i han retornat `steps=[]`, de manera que no constitueixen cap prova funcional executada.

**Coordinació:** ja s'ha avisat #267, #314 i #308 (CI). La font #211 té altre codi no migrat; cap dels seus canvis de factura UC-004/preproducció es dóna per integrat per aquesta PR.

**Regla de qualitat:** DOCUMENTAT/IMPLEMENTAT no impliquen PROVAT/VERIFICAT/DESPLEGAT.

## Actualització posterior: boundary de claim i referencialitat

- **IMPLEMENTAT en branca:** `RedsysCallbackQueueRepository::claimNext` rebutja `workerId` buit abans de `beginTransaction()`; regressió `testQueueRejectsMissingWorkerIdentityBeforeAcquiringClaim`. Runner pur ampliat a **7 tests executats i aprovats**.
- **PROVAT (unitari pur):** 7 PASS / 0 FAIL verificats sobre els blobs nous de #340, `git hash-object` per 10 fitxers i `php -l` 10/10 PASS amb PHP 8.4.24. Evidència i empremta del log al dossier 06. **Proves MySQL 18/18 no executades.**
- **P1 pendent:** [issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368) — la cua emmagatzema `UUID_FACTURA` i `UUID_PAYMENT` sense demostrar-ne referencialitat. El contracte complet és necessari, però no suficient per acreditar existència/vinculació fiscal. Gate de revisió conjunta UC-004/006/010, no alterar migracions del ledger.
- **Infraestructura general:** [PR #308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308) ha documentat bloqueig Billing/quota de GitHub Actions i l'obstacle MySQL per `UUID_CHANGE/UUID_EVENT` en `course_change_event`; l'arranjament de migracions històriques és competència compartida, no part del canvi UC-003.

## CI específica afegida

`.github/workflows/uc003-redsys-guard-unit.yml` executarà lint PHP i el runner de 7 guards quan GitHub Actions estigui disponible, sense dependència de les migracions SIF/MySQL. Blob `aba2315de0f63c1260f2e7603062a69647688b50`: sintaxi YAML i estructura validades sobre còpia local byte-a-byte (`git hash-object` coincident). **No hi ha cap execució de CI acreditada**; no canviar la qualificació de les unitats del nou HEAD fins a la reproducció PHP real.

## Gate unitari validat aïlladament

El nou candidat del worker, repositori, excepcions i runner s'ha provat en còpia amb **10 blobs GitHub SHA exactes**, PHP 8.4.24. `php -l` 10/10 sense errors; runner `7 passed, 0 failed` (exit 0). SHA-256 del log: `20bb0a46816142a9e2e287791467021455ad1c5143b74a747575e5ebc75d16f3`. Vegeu `documentacio/04-casos-us/UC-003/06-evidencia-unitats-sense-mysql-2026-10-09.md`.

**No canvia el gate de merge:** els 18 tests dirigits MySQL, cursa real/lock, suites comercials CURS/PACK/GRUP/REGAL/USOC, vinculació fiscal issue #368 i PRE/PROD continuen pendents. GitHub Actions pot fallar per quota amb `steps=[]`, diferenciar de tests locals validats.

## Comprovació final de sintaxi del lot PHP

Recuperats els 12 fitxers del runtime/test de la UC-003 des de GitHub i confrontats els blobs `git hash-object`. **12/12 `php -l` PASS**; en la mateixa execució **7/7 unitats PHP PASS**, zero errors. SHA-256 del registre d'aquesta execució: `c3240e93cae1484dddb1e5b1a6bae0752473e1ac421526018dfbd6259923e27f`. El CLI `sif/scripts/process-redsys-callback-queue.php` i el test `sif/tests/Integration/RedsysCallbackWorkerTest.php` tenen sintaxi acreditada, però **les 18 proves d'integració continuen sense executar-se**. Dossier `06-evidencia-unitats-sense-mysql-2026-10-09.md` actualitzat. No hi ha activació PRE/PROD.
