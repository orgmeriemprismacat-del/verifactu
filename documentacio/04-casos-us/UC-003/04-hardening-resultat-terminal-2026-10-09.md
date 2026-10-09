# UC-003 — Hardening del resultat terminal del worker Redsys (lot funcional 09/10/2026)

## Abast i origen

Branca `fix/uc-003-worker-result-contract-2026-10-09`, creada directament des del `main` consultat a la creació (`d0bb549aa1d7229ffcc230beca2d1e1fbc651431`). Aquesta passada és una **correcció funcional petita**, no una reimplantació del cicle Redsys ni un cutover de producció.

- Font implementació de referència: `audit/uc-003-2026-10-07-delivery`, PR #211 (contracte de resultat complet i prova d'incident).
- Component corregit: `sif/src/Service/RedsysCallbackWorker.php`.
- Suite corregida: `sif/tests/Integration/RedsysCallbackWorkerTest.php`.
- Dependència concurrent **NO integrada**: PR #267, `StaleRedsysJobClaimException` + fencing `LOCKED_BY/ATTEMPTS`, que toca el mateix worker/repository i necessita rebase/validació sense perdre `assertCompletedResult`.
- No s'edita `original/`, `codi-drive/`, el model BD ni els components compartits amb UC-002/004/016.

## Defecte verificat sobre el baseline

Abans del lot, `RedsysCallbackWorker::runOne` feia `$this->processor->process(...)` seguit de `$this->queue->markProcessed(...)` sense comprovar el resultat. `RedsysCallbackQueueRepository::markProcessed` acceptava `uuid_factura` i `uuid_payment` opcionals i podia persistir `PROCESSED` amb camps NULL.

## Contracte implementat

`RedsysCallbackWorker::assertCompletedResult(array $result): void` s'executa immediatament després de `processor->process` i **abans** del `markProcessed`:
- `ok === true` obligatori (no val un `true` textual).
- `uuid_factura` i `uuid_payment` presents, tipus `string` i contingut no buit després de `trim`.
- Resultat no conforme ⇒ `SifException::conflict` (409), que el worker classifica com a error funcional i tramita via `INCIDENT`, sense `PROCESSED`.
- La comprovació no modifica transaccions, numeració fiscal, ledger, idempotència ni la política de retry existent.
- El fixture `RecordingRedsysJobProcessor` es modifica perquè la prova d'èxit utilitzi realment un resultat complet; no s'aprofita un fals èxit antic.

## Proves incorporades al codi

1. `testIncompleteSuccessfulResultBecomesIncident`: `ok=true` sense `uuid_payment` no marca `PROCESSED`, conserva els UUID NULL i genera incidència.
2. `testFalseOrBlankTerminalResultNeverMarksProcessed`: rebutja `ok=false`, `uuid_factura=' '`, `uuid_payment=''` i `uuid_factura` no-string; cadascun ha de produir una incidència i cap factura/cobrament terminals.

**Estat de validació d'aquesta passada:** proves afegides i contrast estàtic amb el worker de GitHub; l'execució dinàmica de PHP/MySQL no consta. El runner GitHub Actions de les darreres execucions revisades acaba sense passos (`steps=[]`); això no acredita ni un PASS ni un FAIL funcional. No es fa merge de codi sense revalidació executable.

## Gates abans de merge

- Sintaxi de `sif/src/Service/RedsysCallbackWorker.php` i del test: `php -l` real sobre els fitxers checkout.
- `php sif/tests/run-tests.php` amb MySQL i extensions; classificar regressions preexistents separadament.
- Regressions dedicades de `RedsysCallbackWorkerTest` i #267: claim A/B, `LOCKED_BY`, `ATTEMPTS`, `runOneForDsOrder`, retry, incident i redacció.
- Revisar el diff `main...head` després d'altres merges paral·lels i reconciliar aquest contracte amb #267.
- Validar PRE/entorn/callback signat i flux de factures UC-004; **sense desplegament en aquest lot**.

**Estat de la UC:** DOCUMENTAT/IMPLEMENTAT com a candidat; PROVAT NO, VERIFICAT dinàmic NO, DESPLEGAT NO VERIFICAT.

## Compatibilitat dels handlers existents (lectura estàtica de `main`)

- `sif/src/Service/RedsysInvoicePayloadBuilder.php` L81–97 construeix el bloc `payment` de les notificacions `VALIDATED` abans de cridar `InvoiceService`.
- `sif/src/Service/InvoiceService.php` L109–120 retorna `ok=true`, `uuid_factura` i, si el bloc de cobrament s'ha persistit, `uuid_payment`. El nou contracte exigeix aquesta última postcondició en el worker TPV; la falta de `payment` deixarà d'aparèixer com a èxit fals.
- `RedsysCourseInvoiceService::issueFromIntentSnapshot` L31–38, `RedsysPackInvoiceService::issueFromIntentSnapshot` L27–57, `RedsysGiftInvoiceService` L83–113 i `RedsysUsocInvoiceService` L39–80 consumeixen el payload Redsys i retornen el resultat de `InvoiceService` amb les extensions comercials corresponents.
- `RedsysGroupInvoiceService` L71–118 té dues rutes: emissió amb `InvoiceService` i cobrament posterior; aquesta última retorna explícitament `ok=true`, `uuid_factura` i `uuid_payment` a L174–179.
- `RedsysLegacySyncingProcessor::process` retorna el resultat rebut del dispatcher després de les sincronitzacions (L18–124), sense substituir-ne deliberadament els UUIDs.

Això és **compatibilitat de codi aparent per lectura**, no una prova integrada real. Encara s'han d'executar les variants i comprovar retries després de commit, inclosos els pagaments parcials i UC-004.

## Evidència CI específica PR #314 — 09/10/2026

Les GitHub Actions associades al head `c56f01d8087d60503e37940c37908ae2dcd84caf` han acabat amb conclusió `failure`, però els jobs següents mostren **zero passos** a la resposta de GitHub:

| Workflow | Run | Job | Resultat de passos |
|---|---|---|---|
| SIF PHP MySQL tests | [37889034366](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889034366) | `sif-tests` | `steps=[]` |
| SIF checks | [37889034435](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889034435) | `php-and-sif-tests` | `steps=[]` |
| UC-004 SIF secure flow checks | [37889034394](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889034394) | `static-contract` | `steps=[]` |

**Lectura autoritzada:** aquestes execucions **no validen ni refuten** les assercions funcionals de la UC-003, perquè no hi ha registres de cap `checkout`, `php -l`, migració ni test efectivament executat. Evitar marcar-les com a `PASS` o com a regressió de codi; cal corregir assignació/configuració de runner i repetir, o executar la mateixa suite en un entorn PHP/MySQL controlat amb evidència. No integrar aquest PR funcional amb només comprovacions estàtiques.
