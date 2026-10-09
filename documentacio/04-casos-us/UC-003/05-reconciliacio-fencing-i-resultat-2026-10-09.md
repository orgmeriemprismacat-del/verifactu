# UC-003 — Reconciliació del worker Redsys: resultat fiscal i fencing (09/10/2026)

## Decisió i fonts

Aquest lot es va iniciar des del `main` `2235b2d2f86e6960253caf463a55180f4eaeddea` i se'n va reconstruir la branca, preservant els sis fitxers de codi/dossier originals del lot, damunt de `main` `c87108f8420071bd2427594c2cd5c130f2c3378e`, sense tocar cap branca aliena. Les noves entrades de control i índex són canvis posteriors d'aquesta branca. Construeix **una candidata conjunta** perquè les PR [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) i [#314](https://github.com/orgmeriemprismacat-del/verifactu/pull/314) coincideixen als mateixos fitxers `RedsysCallbackWorker.php` i `RedsysCallbackWorkerTest.php`. La [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) és font funcional d'alguns guards, no s'ha importat en bloc.

La documentació anterior `04-hardening-resultat-terminal-2026-10-09.md` es conserva a `main`, sense duplicació. El present dossier distingeix els dos riscos P0 i els gates que queden oberts.

## Àmbit precís del lot

- `sif/src/Service/RedsysCallbackWorker.php`: processament d'un claim, bloqueig de doble finalització, protecció de resultat complet i `--ds-order` dirigit.
- `sif/src/Repository/RedsysCallbackQueueRepository.php`: adquisició dirigida `claimByDsOrder`, alliberament dirigit `recoverStaleLockByDsOrder`, `WHERE ... LOCKED_BY = ? AND ATTEMPTS = ?` a transicions finals, i guard addicional de resultat fiscal en `markProcessed`.
- `sif/src/Exception/StaleRedsysJobClaimException.php`: error explícit de lease perdut.
- `sif/scripts/process-redsys-callback-queue.php`: opció CLI dirigible per `DS_ORDER`.
- `sif/tests/Integration/RedsysCallbackWorkerTest.php`: 18 tests (inclou tests de #267, #314 i dues regressions noves).

No es modifica `original/`, `codi-drive/`, `web/`, `intranet/`, `sif/database/migrations/`, `InvoiceService`, `PaymentService` ni els handlers comercials CURS/PACK/GRUP/REGAL/USOC.

## Invariants de seguretat

**I-1: èxit complet.** El worker comprova `ok === true`, `uuid_factura` i `uuid_payment` com a strings no buits, **abans** de `markProcessed`. Si no es compleix, es genera conflicte 409 i el circuit existent el deriva a `INCIDENT` sense marcar `PROCESSED`.

**I-2: defensa en profunditat.** La mateixa precondició es comprova directament a `RedsysCallbackQueueRepository::markProcessed`: una crida alternativa o futura no pot saltar-se el guard del worker.

**I-3: owner i generació.** Un treball només pot acabar en `PROCESSED`, `RETRY` o `INCIDENT` quan `STATUS = PROCESSING`, `LOCKED_BY` coincideix i `ATTEMPTS` continua sent el de l'adquisició. Un worker que perd el claim genera `StaleRedsysJobClaimException`, sense gravar una incidència imputable al nou propietari. També cobreix reutilitzar el **mateix worker ID** en una generació posterior.

**I-4: execució dirigida.** Amb `--ds-order` només es recupera/adquireix l'ordre indicada, amb validació prèvia de paràmetres; una execució malformada no ha de recuperar claims aliens.

**I-5: atomicitat de la incidència.** La transició d'estat `INCIDENT` i la inserció a `errors_verifactu` es fan a la mateixa transacció quan el worker la gestiona; rollback en fallada de persistència.

## Matriu de regressions implementades al test d'integració

| Escenari | Prova |
|---|---|
| Claim una vegada i no robable | `testWorkerClaimsQueuedJobOnce` |
| Commit del claim abans de processar | `testRunOneProcessesClaimedJobAfterClaimCommit` |
| Èxit amb factura i cobrament | `testSuccessfulWorkerPersistsInvoiceAndPaymentResult` |
| Resultat incomplet ⇒ incidència | `testIncompleteSuccessfulResultBecomesIncident` |
| Resultat false, buit o tipus incorrecte | `testFalseOrBlankTerminalResultNeverMarksProcessed` |
| Protecció directa del repository | `testRepositoryRejectsIncompleteMarkProcessedEvenWhenClaimOwned` |
| Retry tècnic, conflictes i idempotència d'incidències | Proves d'error i reprocessament existents |
| Claim caducat vs. nou worker | `testOldWorkerCannotCompleteOrRetryClaimReacquiredByAnotherWorker` |
| Claim caducat amb ID de worker reutilitzat | `testClaimGenerationRejectsSameWorkerIdAfterRecovery` |
| `DS_ORDER` selectiu sense impactar altres ordres | `testTargetedWorkerNeverClaimsAnotherDsOrder` |
| Execució malformada sense alterar locks | `testMalformedWorkerInvocationDoesNotRecoverAnotherClaim` |

## Consumidors i regressions transversals contrastats per lectura de codi

A més dels 18 tests propis, existeixen proves reals al repositori que exerciten el worker, el dispatcher o els handlers de facturació Redsys. No s'han executat, però s'han revisat les invocacions afectades i els contractes de factura/cobrament:

- `sif/tests/Integration/RedsysAsyncFlowTest.php`: callback validat → cua → `PROCESSED` amb `uuid_factura` i `uuid_payment`; exclusió de claims concurrents.
- `sif/tests/Integration/RedsysCourseEndToEndSimulatedTest.php`: curs, pagaments parcials i complets, projecció legacy i idempotència.
- `sif/tests/Integration/RedsysPackWorkerEndToEndTest.php`: facturació PACK, replay i cobrament.
- `sif/tests/Integration/RedsysGroupWorkerEndToEndTest.php`: GRUP i cobraments successius.
- `sif/tests/Integration/RedsysGiftWorkerEndToEndTest.php`: REGAL i recuperació sense dobles emissions.
- `sif/tests/Integration/RedsysGiftRecoveryBoundaryTest.php`: verificació estàtica del procés abans de `markProcessed`, retry i recuperació.
- `sif/tests/Integration/RedsysCallbackDispatcherTest.php`, `RedsysCallbackQueueScriptTest.php`, `RedsysCallbackTest.php` i `sif/tests/Database/RedsysCallbackQueueSchemaTest.php`: dispatch, CLI, callback i esquema.
- `sif/tests/Integration/RedsysUsocInvoiceServiceTest.php`: verificar la variant USOC amb factura alumne i cobrament.

El guard no exigeix factura **completament pagada**: exigeix que el callback de Redsys representi almenys un cobrament real vinculat a una factura. Això és compatible conceptualment amb `PARTIALLY_PAID`, sense acreditar l'execució dels E2E. La nova signatura `markProcessed/markRetry/markIncident` s'ha fet servir al worker i als tests dirigits de la branca conjunta. Encara falta la cerca/exercici exhaustiu de possibles consumidors que no estiguin dins del circuit principal.

## Estat i gates d'integració

- **DOCUMENTAT:** Sí, aquesta fitxa i l'auditoria precedent.
- **IMPLEMENTAT a la branca candidata:** Sí.
- **VERIFICAT estàticament:** Pendent de contrast final de tota la branca amb `main`.
- **PROVAT amb PHP/MySQL real:** **NO**; no presentar els 18 tests com a aprovats. La plataforma GitHub Actions ha retornat jobs amb `steps=[]` en l'anterior PR #314.
- **INTEGRAT a main:** NO a la creació del dossier.
- **DESPLEGAT/PREPRODUCCIÓ:** NO ACREDITAT.

**Condicions abans de merge:** (1) `php -l` als cinc fitxers PHP; (2) execució amb MySQL de `RedsysCallbackWorkerTest` i, com a mínim, `sif/tests/run-tests.php`; (3) comprovació del diff final contra el `main` més recent; (4) validació de la compatibilitat dels consumidors `markProcessed/markRetry/markIncident` i del CLI; (5) no confondre `main` amb producció.

## Transferència Codex / altres xats UC

Aquesta branca integra selectivament les PR #267 + #314. **No completar cap merge massiu** de #211/#267/#314 sobre aquests cinc fitxers sense comparació de SHA, perquè faria perdre una part dels controls. Els altres xats de UC-002/004/016/063 poden seguir en paral·lel: cap de les seves carpetes ni fitxers s'han modificat aquí. Quan aquesta candidata sigui validada i integrada, referenciar les PR anteriors com a fonts/supersedides sense eliminar el seu historial.
