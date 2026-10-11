# QA GENERAL · fixtures de preproducció · 10-10-2026

> **Port selectiu al main actual (11/10/2026).** Aquest registre recull execucions i SHAs històrics de la PR #459. El port només reordena la preparació de dues fixtures; **no** acredita el PASS del nou HEAD. La incompatibilitat de regal amb el mapper central continua oberta i es tracta per separat a #559.


**Propietari:** Codex GENERAL. **Branca:** `codex/qa-preproduction-fixtures-2026-10-10`. **Base provada i main recontrastat:** `ebee4d34b01edf27a6aa2dc9d8d68a8dd5ce0ac4`. **Commit dels tests:** `35e70b0daa8429e8cc12591e76f0b383b2f7a6ae`.

Dos tests canviaven `SIF_ENV` a preproducció abans de preparar la base sintètica amb `TestDatabase::fresh()`. El guard rebutjava correctament aquesta operació i les proves no arribaven al comportament fiscal. Aquest lot mou exclusivament la preparació de la fixture abans del canvi d'entorn i conserva les assercions i la restauració d'entorn en `finally`.

## Canvis i resultat

| Test | Abans | Després |
|---|---|---|
| [IssueInvoiceTest::testQualifiedEnvironmentBuildsOfficialSnapshotServerSide](../../sif/tests/Integration/IssueInvoiceTest.php) | FAIL pel guard d'entorn | PASS: snapshot oficial construït pel motor i persistit |
| [GiftAeatInvoicePayloadEnricherTest::testPreproductionGiftBuildsOfficialAeatSnapshotAndPersistsIt](../../sif/tests/Integration/GiftAeatInvoicePayloadEnricherTest.php) | FAIL pel guard d'entorn | Arriba a `issueInvoice`, però FAIL per incompatibilitat entre el builder de regal i el contracte central |

La connexió PDO es crea amb l'entorn `test` i es reutilitza després d'activar preproducció per al codi fiscal. `TestDatabase`, els validadors, els serveis, les migracions i `original/` no canvien en aquesta PR. El blob de `TestDatabase.php` es conserva: `90fa0103e1fa84a1c8a4714cd11e0b4fbb330590`.

## Concurrència i fonts contrastades

- [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166), head `c85b6ea14abed733e10046d8aa34d0abf82bce52`, comparteix ambdós tests i `TestDatabase`. La prova de regal encara tenia l'ordre erroni. No s'ha importat la candidata UC-004.
- [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229), head `39cdc906581fe14112175e27ca3deec4139695e6`, comparteix `IssueInvoiceTest` i conserva l'ordre erroni. La [fitxa vigent UC-001](../../documentacio/04-casos-us/UC-001/00-fitxa-i-estat-2026-10-09.md) adverteix que aquesta candidata és divergent i no s'ha de fusionar.
- [#144](https://github.com/orgmeriemprismacat-del/verifactu/pull/144), head `7388f77d00d0f642ecc4cd0c9bfeb17024f61e34`, inclou una versió antiga d'`IssueInvoiceTest` sense el mètode afectat. #439 i #422 no comparteixen els dos fitxers segons les llistes consultades.
- Consultats els protocols de coordinació, registre de decisions, índexs i dossier UC-001. No existeix `documentacio/04-casos-us/UC-017/` en aquesta base; s'han llegit com a antecedents, sense elevar-los a estat verificat, la revalidació UC-017 del 04/10 i F-119 del 08/10 a `documentacio-pendent-validacio/07-uml-integrat/`.
- La cerca de PR obertes amb `UC-017` al títol no retorna cap resultat; això no demostra absència de feina en altres xats. La incompatibilitat queda assignada a coordinació GENERAL + propietari UC-017/UC-001 abans d'ampliar el canvi als serveis compartits.
- `main` no ha avançat respecte de la base després del `fetch` previ a publicació. Les branques de les UC no s'han modificat.

## Composició de la prova local

Windows, PHP CLI **8.4.22**, MySQL **8.0.40** sintètic escoltant només a `127.0.0.1:13319`, base `sif_test_general`. Credencials efímeres, configuració explícita buida de secrets externs i AEAT desactivat. No s'utilitza cap BD de preproducció real.

Exportats **1.044 fitxers de `sif/` amb bytes Git exactes** de la base. Per superar el bloqueig de migració ja documentat, només s'ha afegit a la còpia QA la migració `2026_10_04_000034_prepare_course_change_event_legacy.sql` de [#391](https://github.com/orgmeriemprismacat-del/verifactu/pull/391), head `f549d0ed1fd5a757b55d325ca6c689deefc419f5`, blob `9c914b416c622ffd8bb2f4df125030ca21e931d6`. Després de reproduir els dos errors de la baseline s'han substituït els dos tests pels d'aquest lot.

**La prova depèn d'aquesta migració candidata, absent de main; no és una execució de main pur ni prova d'integració de #391.** No s'han importat els patches #399 ni #458, ni s'ha carregat tota la suite global.

El runner local requereix `sif/tests/bootstrap.php` i les dues classes, converteix warnings en excepcions i comprova la restauració dels set valors d'entorn que la prova de factura modifica. Executa primer els dos mètodes afectats sobre la base i després tots els mètodes públics `test*` de les dues classes sobre els fitxers corregits.

## Evidència executable

| Execució | Resultat |
|---|---|
| Baseline dels dos mètodes | **0 PASS / 2 FAIL**, tots dos amb `Destructive test actions require SIF_ENV=test.`, exit 1 |
| Classe `IssueInvoiceTest` completa després | **19 PASS / 0 FAIL** |
| Classe `GiftAeatInvoicePayloadEnricherTest` completa després | **1 PASS / 1 FAIL** |
| Total després | **20 PASS / 1 FAIL**, exit 1; stderr buit |
| Protecció de la BD | **4/4 rebuigs** per `preproduction`, `PREPRODUCTION`, `production`, `prod`, amb una factura sintètica sentinella conservada després de cada intent |
| Control positiu del guard | **1/1 PASS**: retorn a `test`, reset permès i factura sentinella eliminada de la BD propietat de la prova |
| Entorn i sintaxi | Sense fuites dels valors d'entorn observats; lint dels dos PHP i `git diff --check` correctes |

Durada del procés aïllat, incloent inicialització i aturada: **91,4 s**. MySQL aturat al final; verificat que no resta cap procés `mysqld.exe` ni listener del port de QA. Les connexions `TIME_WAIT` observades després de l'aturada no són listeners.

Els cinc controls del guard són comprovacions addicionals, no cinc tests de la suite global. No s'han executat enviaments AEAT, notificacions, E2E de canal ni comprovacions de compliment fiscal extern.

## Incompatibilitat descoberta, encara pendent

El builder `LegacyGiftInvoicePayloadBuilder` invoca `GiftAeatInvoicePayloadEnricher` en preproducció i afegeix `aeat_fields` i `aeat_header`. La prova arriba a `InvoicePayloadValidator::validate`, que els rebutja amb:

```text
Caller-supplied AEAT structures are forbidden; the central fiscal mapper owns them
```

És coherent amb la frontera actual documentada d'UC-001: les estructures natives AEAT les construeix el motor central. Les assercions de persistència del regal queden sense executar. No s'ha suprimit el payload, canviat l'expectativa a un error ni desactivat el validador per obtenir un PASS.

El següent lot funcional necessita contrastar els consumidors de `LegacyGiftInvoicePayloadBuilder`, `ManualGiftInvoicePayloadBuilder`, `RedsysGiftInvoiceService` i el context fiscal autoritatiu, amb el propietari UC-017/UC-001. Cal conservar staging/cobertura comercial i justificar la classificació fiscal abans de canviar el contracte. Aquest resultat local no prova per si sol el comportament d'un canal desplegat.

## Relació amb els lots anteriors i traçabilitat

Aquest lot tracta l'obstacle de fixtures dels casos F04 i F10 del [registre de #399](https://github.com/orgmeriemprismacat-del/verifactu/blob/1058f46be8b0b46f3d2bc5f28bdb5d44db040693/00-control/05-qualitat-i-cobertura/coordinacio-general-2026-10-09-sintaxi-sif.md) i executa el següent pas previst per [#458](https://github.com/orgmeriemprismacat-del/verifactu/pull/458). **F10 passa localment; F04 continua fallant per la incompatibilitat descrita.** El resultat històric global de 1.694 PASS / 31 FAIL es manté sense recalcular: no s'ha repetit aquella suite.

Logs i runner locals ignorats a `sif/var/qa-preproduction-fixtures-20261010/`; es conserven, sense publicar dades ni configuració d'entorn.

| Artefacte | SHA-256 |
|---|---|
| `attempt-v1/before.log` | `1e8e6112416b8ffb30e30debd0453c66d181da8d8b3e0f655242cac1eba79781` |
| `attempt-v1/sif-suite.log` | `ec7794a84628fb9f46e9e559b2bf2377e17ef94a7b36846f2d867442facf284c` |
| `attempt-v1/sif-suite.stderr.log` | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` (buit) |
| `run-targets.php` | `b9f8c6ecc3ae63b49e0bb905fa4f6f9264eec297d294d374bea5bfde49505f7a` |

**DOCUMENTAT / IMPLEMENTAT:** ordre segur de les dues fixtures. **PROVAT:** 21 mètodes existents i cinc controls del guard. **VERIFICAT:** 20 mètodes, guard i restauració d'entorn; no el flux de persistència del regal. **PENDENT:** incompatibilitat UC-017/UC-001, dependència #391, CI executable del HEAD publicat i regressió global. **DESPLEGAT:** no. Candidata DRAFT, cap merge.

El CI remot del HEAD d'aquest lot es registrarà a la PR després de publicar-lo. Els bloquejos previs d'Actions no substitueixen aquesta consulta ni constitueixen proves superades.
