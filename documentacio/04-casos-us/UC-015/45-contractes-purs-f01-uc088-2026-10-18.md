# UC-015 · Integració selectiva de defenses F-01 / UC-088 sense executor fiscal

**Data:** 18/10/2026. **Referència de main:** `2e896a69ed75921cf65d157b1264f8590341eec5`.
**Branca candidata propietària del recorregut PACK–GRUP:** [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), DRAFT/NO-GO. El commit `6f4ff018cac12638ff498498b7923ca3a052aece` hi promociona sis blobs exactes de dos fronts propietaris de les defenses pures. **No s'ha fet merge a main ni canvi de configuració, DDL, cobrament, factura o registre AEAT.**

## Abast i decisions

La regla [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) substitueix (**SUPERADA PER**) la lectura històrica «PACK sempre una F1 única». Una sola confirmació bancària pot correspondre a cobertures fiscals de diferents factures, però això **no** autoritza inferir destinataris des del navegador, ni reutilitzar un cobrament aliè, ni emetre una F1 sense cobertura legal. Les decisions fiscals internacionals, la titularitat tributària i la disponibilitat real de l'executor són requisits independents.

## Procedència verificada de fitxers (còpia exacta dels propietaris)

| Fitxer relatiu a repositori | Blob canònic previ a `main` | Blob publicat al candidat | Propietari |
| --- | --- | --- | --- |
| `sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php` | `a1d2ec6f39caf9902603212b1f1ad979feae1821` | `3de5b27da26237a352190173a1862d5cd2b39e52` | [#1164](https://github.com/orgmeriemprismacat-del/verifactu/pull/1164) |
| `sif/tests/Unit/PackMultiRecipientReceiptPartitionPlannerTest.php` | `112457f38fa1bd8d00a28097d681ac19a73f2c24` | `d1a64295b39756bf5e456190c90159e378fba051` | #1164 |
| `sif/src/Service/PackMultiRecipientAtomicResultGuard.php` | `a2b0dd191120aede33dd68088f5b87ba4cab7fc6` | `04634d0901e658769e7c990ab0834002e9e9f772` | [#1174](https://github.com/orgmeriemprismacat-del/verifactu/pull/1174) |
| `sif/tests/Unit/PackMultiRecipientAtomicResultGuardTest.php` | `f51de331155f3decbaa993225c45ca0de9c4a489` | `01891b1495556a65e64fe4d2b4653ed067d57900` | #1174 |
| `documentacio/04-casos-us/UC-088/05-particio-pack-nif-canonical-2026-10-18.md` | absent | `3d47d558074a158574cb11f313f3ed6e918a884b` | #1164 |
| `documentacio/04-casos-us/UC-088/06-traca-uuid-payment-assignacions-2026-10-18.md` | absent | `61a84ba3e83c0d43ec0d43c528d59171fc8c9041` | #1174 |

**No s'ha inventat cap implementació alternativa.** Els dos PR originals continuen com a fonts separades i no es declaren fusionats. La candidata incorpora els blobs originals, sense modificar-los, i protegeix la seva presència al contracte de font `sif/tests/uc016_shared_consolidation_contract.test.cjs`.

## Què bloquegen realment aquestes defenses

- La partició exigeix `recipient_key` fiscal `NIF:` seguit de **nou caràcters ASCII alfanumèrics canònics en majúscules**, rebutjant `IDOtro`, formes truncades, amb espais o identificadors forans no classificats. La informació prové de la cobertura SIF sota bloqueig, no del nom de l'alumne o del pagador.
- El guard del resultat compara la suma del rebut, la llista de F1 existents i noves, les matrícules/línies i les seves assignacions amb un **únic `UUID_PAYMENT` immutable**. Encara que import, `DS_ORDER` i `IDPAG` siguin iguals, una `payment_allocation` o un lot `enrollment_fund_movement` referenciat a un altre `UUID_PAYMENT` causa error i hauria de fer `ROLLBACK` dins la transacció propietària.
- La comprovació pura no pot acreditar que l'adaptador hagi rellegit `payment_transaction`, `payment_allocation`, `factura` i lots amb `FOR UPDATE` dins de la mateixa transacció: és una **precondició del futur executor**, encara sense implementar.
- El runner existent `sif/tests/run-pack-multi-recipient-no-db.php` instancia `PackMultiRecipientReceiptPartitionPlannerTest` i `PackMultiRecipientAtomicResultGuardTest`; el workflow existent `.github/workflows/uc015-pack-multi-recipient-preflight.yml` els llança sense BD. Contracte addicional estàtic incorporat a la candidata comprova formats, UUID per assignació/lot, presència del runner i que l'executor compartit segueix bloquejant el cas.
- El runtime **continua** entrant a `sif/src/Service/SharedReceiptWorkerBridge.php@372d83d28ca4d642f71b93898dc75a066ced5b85` i cridant `SharedSingleRecipientWorkerBoundary::assertSupported`, que denega un `confirmed_pack_recipients` multireceptor. Això és intencionat: els guards pures no converteixen un executor absent en una ruta de cobrament.

## Dependències reals encara pendents (no dupliquem altres fronts)

1. **[#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856)** és propietari de `PackMultiRecipientFrozenRecipientGuard` i la revalidació del mapa immutable `confirmed_pack_recipients` sobre la cobertura SIF bloquejada. A `main` `PackMultiRecipientLockedCoverageRepository` no el crida i `RedsysPackPaymentIntentService` encara bloqueja aquest tipus de snapshot. No promoure fragments d'una branca divergent a cegues ni activar la ruta sense el connector fiscal complet.
2. Construir un servei d'emissió **N F1 amb un CHARGE** i assignacions per factura/inscripció dins una transacció SIF idempotent i sotmesa a validació tributària. Cal documentar exactament els casos d'exempció, substitució/diferències, drets fiscals de destinatari i cobertura per línia. No és resolt ni per #1164/#1174 ni per un planner.
3. Provar amb MySQL8 aïllat, bloquejos i replays, Redsys TEST signat, PDF/QR/AEAT i notificacions. No provar en PROD ni fer DDL sense autorització expressa. Certificar el camí d'un sol destinatari separadament del multireceptor.

## Evidències i estats

- **PASS de revisió estàtica en aquesta continuació:** SHA de sis blobs iguals als dos fronts propietaris i lectura del codi de guards i tests; inserció del contracte `uc016_shared_consolidation_contract.test.cjs` que exigeix els invariants i el NO-GO de l'executor.
- **NO EXECUTAT en aquesta continuació:** runner complet PHP de `run-pack-multi-recipient-no-db.php`, contracte Node en checkout complet, MySQL, Redsys, SMTP, AEAT, DEV/PRE/PROD.
- **CI (HEAD després de la promoció):** run `39167746958` del workflow multireceptor, job `pack-multi-recipient-pure`, indica `failure` però cal distinguir `runner_id=0` i `steps=[]` de fallades de tests. No es declara PASS/FAIL de PHP per un job sense passos.

**Conclusió:** es protegeix millor el futur cobrament multireceptor, però **UC-015 completa continua NO-GO**. El recorregut de destinatari fiscal únic de #1099 necessita proves funcionals i d'entorn després d'una integració autoritzada.
