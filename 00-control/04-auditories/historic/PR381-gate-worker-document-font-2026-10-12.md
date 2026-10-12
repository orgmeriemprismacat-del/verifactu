# Històric PR #381 — document candidat original

> Arxivat el 12/10/2026 per tancament redundant via #677. Font `70e9e2dc9e09a92da870c6c5a3552c758623a596`, blob `288928448d6fd3b45df23e09729455d9d5248b60`. El text següent conserva l'estat històric i els seus PASS antics; no és estat vigent, prova de l'actual main ni autorització de desplegament. [Contrast de contingut](../2026-10-12-pr-antigues-quarta-passada.md).

---

# UC-005 · Lot 3B — connexió del guard a la cua AEAT (DRAFT, NO-MERGE)

**Origen:** PR #218, secció `FiscalQueueProcessor`, reconciliada amb main després de PR #357. **Propietat compartida:** UC-009 / altres fluxos fiscals.

## Implementat a la branca candidata, NO a main

- `FiscalQueueProcessor` obté `RectificationSourceAeatSendGuard` com a dependència opcional al final del constructor, mantenint les signatures i posicions existents.
- `processNext()` valida la integritat del payload amb el procés actual, **després** crida el guard de l'original UC-005 en transacció i **abans** de crear l'intent AEAT o fer el `transport->send()`.
- Si el guard no acredita la font, retorna per `reviewHold()` existent: `REVIEW`, sense nou intent, sense transport HTTP, incidència `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED` idempotent.
- `sif/tests/Integration/FiscalQueueProcessorTest.php`: s'ha incorporat *només* `testRectificationIsHeldForReviewWhenOriginalWasRejected()` de la PR #218 a la classe actual.
- `sif/tests/Unit/RectificationQueuePreflightContractTest.php`: comprova ordre de crides i presència del tractament de `REVIEW`. Registrada al runner UC-005 i lint del workflow.

## Proves i classificació de resultats

- `RectificationSourceAeatStatePolicy` ja integrada a main per PR #357: **10/10 tests PHP reals locals**, mateix hash SHA Git.
- Els sis tests DB del guard i el nou test d'efectes de cua requereixen MySQL 8 i **NO S'HAN EXECUTAT**.
- Els contractes font del nou worker s'han revisat, però no demostren que una transacció real es conservi ni que el transport quedi sense trucades a l'AEAT.
- No hi ha evidència CI satisfactòria. No desplegar ni fusionar fins a executar tests i obtenir revisió UC-009.

## Criteris d'acceptació del worker

1. El bloqueig per original PENDING/REJECTED/mismatch/registre no ALTA/fringerprint absent produeix `REVIEW` i una incidència, amb **zero** transmissions AEAT d'aquesta R i sense crear intent.
2. Original ACCEPTED o ACCEPTED_WITH_ERRORS amb fingerprint coincident permet l'intent i el transport normal, i persisteix el resultat.
3. Factures sense relació `factura_rectificacio` es processen com abans: demostrar no regressió UC-001/004/006/009 i els envios no UC-005.
4. Race entre comprovació i transport: avaluar bloqueig/serialització i possibles actualitzacions concurrents del registre original. El guard ha de mantenir evidència que justifiqui l'acceptació al punt de sortida.
5. MySQL controlat, `php -l`, suite UC-005/009, test del worker amb transport fake, CI i PRE AEAT. No publicar en producció sense validació formal.

**Relació amb PR #348:** productor UC-074 i flux rectificatiu encara en DRAFT, no fusionats. Aquest lot també és DRAFT. No tocar `original/`, `codi-drive/`, `intranet/` ni regenerar SIF.


### Prova addicional executable sense MySQL (09/10/2026)

S'han afegit `sif/tests/Unit/RectificationSourceAeatSendGuardFakePdoTest.php` i `sif/tests/run-uc005-aeat-guard-fakepdo-unit.php` a la candidata. La prova exerceix **el guard de producció real** amb un `PDO` fals que només modela les respostes dels `SELECT`. S'ha executat en còpia local amb **PHP CLI 8.4.24, 13 PASS / 0 FAIL**. Cobreix origen ACCEPTED/ACCEPTED_WITH_ERRORS, no relacionat amb UC-005, PENDING, REJECTED, estat AEAT divergent, no-ALTA, factura inexistent, auditoria inexistent/malformada, fingerprint absent, mutació posterior i UUID buit.

Verificació amb `git hash-object` idèntic als blobs GitHub de la candidata:

```text
3e962fa900f8087e3a7408be05572c0cf33497a3  RectificationSourceAeatSendGuardFakePdoTest.php
d49213c7f11fed6c02f9d1fdd620389c197cf138  run-uc005-aeat-guard-fakepdo-unit.php
bcb2e6c9b91e3cce46f030f8839cbe4e6f23eaf9  RectificationSourceAeatSendGuard.php
c792f7105bd0529c06a4a6869a3e63bc3151c55c  RectificationSourceAeatStatePolicy.php
7abf37ab3b6c38e56efd99a9b579d970388dbd44  FiscalCorrectionSourceFingerprint.php
24df774570dd05f78227ee933fb13df90d284450  FiscalCorrectionSourceGuard.php
d3a408682a7c84d07ba2f562c77666382f6200c1  ManualPaymentInvoiceRepository.php
6d2403e986e3e9e552bab898b6eaa24a7e13d109  PayloadIdempotencyValidator.php
```

Les proves utilitzen classes de producció exactes i helpers de test; **no executen MySQL, lock, rollback, `FiscalQueueProcessor::processNext` ni HTTP AEAT**. Registrades al runner UC-005 i al workflow propi. No transformar aquest PASS en un GO de producció.


## Gate addicional: rectificativa òrfena R1 (09/10/2026)

La PR #389 ha fusionat a main el canvi de `RectificationSourceAeatSendGuard` que **rebutja 409** si un element fiscal R1–R5 no té relació `factura_rectificacio`. Comprovació local de la classe byte-idèntica amb 13 casos PASS (F1/F2/F3, R1..R5, tipus desconegut, absent, UUID buit). El test FakePDO versionat al main passa de 13 a **19 casos definits**; la suite completa de 19 **no s'ha executat**.

La candidata del worker afegeix `FiscalQueueProcessorTest::testOrphanRectificativeNeverReachesAeatTransport()`: crea una factura de prova, simula tipus R1 sense vincle fiscal i exigeix `REVIEW`, incidència `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED` i **zero invocacions del transport fake**. Aquesta és una **prova d'integració MySQL pendent d'executar**, no una evidència E2E. Continua DRAFT/NO-MERGE amb regressió UC-009 obligatòria.


## Revisió de l'evidència i la classificació d'incidències (10/10/2026)

**Canvi de tests dins del DRAFT:** el test `testOrphanRectificativeNeverReachesAeatTransport` ara construeix el `FiscalQueueProcessor` amb **`AeatSubmissionAttemptRepository` real** injectat. A més d'exigir `REVIEW`, una incidència i zero `transport->send()`, consulta `aeat_submission_attempt` per exigir **zero intents persistits** per a la mateixa cua. El test continua **pendent d'executar amb MySQL 8**; el constructor normal dels tests existents conserva `attempts=null` per no alterar l'abast d'altres proves.

**Diferència de comptadors:** `FiscalQueueRepository::claimNext` incrementa `fiscal_queue.ATTEMPTS` al reservar, **abans** del preflight; per tant un HOLD pot registrar `ATTEMPTS=1` encara que `aeat_submission_attempt` contingui **zero registres** i no s'hagi fet cap HTTP. No equiparar aquests conceptes ni afirmar que el comptador de reserva és zero. Cal decidir si convé un comptador exclusiu de sortides reals amb la UC-009.

**Canvi de tractament d'errors dins del DRAFT:** un `SifException` del guard (font no admissible) es manté com a `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED`; un `Throwable` no fiscal (avaria SQL, error de runtime, etc.) envia igualment la cua a `REVIEW` **per seguretat**, però registra `UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE`. Això evita atribuir a l'AEAT una manca d'acceptació que pot ser purament tècnica. S'ha afegit comprovació **estàtica** del contracte; falta executar tests reals de totes dues branques i revisar els incidents amb operacions UC-009.

**Estat**: els canvis són de la PR #381, NO són a `main`, NI s'han verificat en MySQL/CI. La prova del ledger i la classificació tècnica queden pendents, igual que no-regressió UC-009 i AEAT TEST/PRE.
