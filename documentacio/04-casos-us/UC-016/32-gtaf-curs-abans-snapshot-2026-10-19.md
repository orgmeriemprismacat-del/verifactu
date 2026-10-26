# UC-016 — Elegibilitat del curs GTAF abans de congelar el GRUP (19/10/2026)

**Baseline:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`; front propietari [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), integradora [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), encara DRAFT / NO-GO.

## Regla que ja existeix a WEB

`web/PagamentGrupAutomatic.php` presenta GRUP només si les inscripcions actives tenen una edició de `curs` existent amb `GTAF` no buit, inclosa la comprovació de tots els membres per `IDPAG`. El snapshot fiscal SIF fins ara només llegia `NOM_CURS`, dates i hores; si `GTAF` es retirava entre la vista i l'intent, la SIF no tornava a comprovar la mateixa elegibilitat.

## Correcció executada sobre la branca propietària

`sif/src/Repository/LegacyGroupSnapshotRepository.php@0398db56e7a2eee4586bba5d5b9c88aef34a0087` consulta també `GTAF`; si falta, és nul, o només conté espais, denega el snapshot amb conflicte 409 abans de crear l'intent. Retorna el mateix conjunt de claus del curs anterior, excloent `GTAF` després de validar-lo: **no canvia la forma del JSON congelat ni la comparació d'un `DS_ORDER` pendent vàlid**. Es conserven les garanties de `IDPAG` actiu mixt, màxim 2.000 membres, saldo per inscripció i responsable únic. No s'emeten imports, no es modifica WEB ni es recupera codi V1.

## Proves

La regressió `sif/tests/Unit/LegacyGroupSnapshotRepositoryTest.php@af793403972a246de7e636639371f9431339677e` valida `GTAF` en el resultat SQL, el rebuig quan és nul/buit/blanc i que la clau `GTAF` no es publica al snapshot. El runner `sif/tests/run-uc016-group-responsible-cardinality-no-db.php@8d089f201f0eadc3f5e1bba34729f3daabac0b8c` incorpora el nou mètode (**9 mètodes previstos**, sense PDO real).

**PASS local real, però acotat:** PHP 8.4.24 normal i `php -n -d extension=pdo.so`; sintaxi PASS i **7/7 casos de mètode aïllat PASS** (GTAF vàlid, nul, buit, blancs i curs absent). No és l'execució de la classe completa ni del runner Git, ni prova què existeix a la BD productiva. [Evidència JSON](../../05-proves-i-evidencies/UC-016/2026-10-19-course-gtaf-check-no-db.json).

**Pendent:** prova en `web_dev/sif_dev` amb sessions/connexions reals i curses de canvi de curs, callback Redsys, conciliació, SMTP, AEAT, PDF i PRE/PROD. No s'ha activat cap flag, fet DDL, merge ni desplegament. UC-016 global **PARCIAL / NO-GO**.
