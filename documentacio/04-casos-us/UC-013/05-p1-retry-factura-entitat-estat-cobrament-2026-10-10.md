# UC-013 — P1: reintent de factura d'entitat no pot degradar el cobrament (10/10/2026)

**Branca:** `fix/uc-013-idempotent-entity-status-2026-10-10`  
**Base GitHub observada en crear la branca:** `main@ae49cceb9a42f6e2bed8ff82170cc7a4d202e842`  
**Abast:** només `UsocFinancingCaseRepository::recordEntityInvoice()`, una regressió d'integració i aquest document. No modifica `original/`, `codi-drive/` ni desplega.

## Troballa reproduïble a partir del codi (sense afirmar execució)

- `sif/src/Repository/UsocFinancingCaseRepository.php` (main, blob `ddaf27a6c0323f85502ec7b4afaded98de624db6`), `recordEntityInvoice()` línies 85–129.
- Quan `UUID_ENTITY_INVOICE` ja coincideix, el codi original continuava fins a un `UPDATE` que escriu `STATUS='ENTITY_INVOICED'` i transforma `ENTITY_PAYMENT_STATUS='PARTIAL'` en `'PENDING'`.
- `UsocEntityInvoiceService::issueEntityFromExplicitInput()` crida de nou aquest mètode després de `InvoiceService::issueInvoice()` també quan la factura s'ha reutilitzat idempotentment. Codi main blob `6e3594543b6db0ada7a6350d6e4ecec1c320da68`, línies 27–78.
- Comprovat també el codi del repositori a les PR #152/#223 (blob `61362d81bc60be5fb3a96e49723a44711688e85c`): conserven aquesta assignació; no hi ha una correcció equivalent en aquestes candidates.
- El problema és una **regressió d'estat deduïda del SQL real**, no una incidència acreditada de producció.

## Correcció mínima

Quan un cas ja té exactament el mateix UUID de factura d'entitat, `recordEntityInvoice()` retorna la fila existent i no reescriu `STATUS`, `ENTITY_PAYMENT_STATUS` ni `CORRELATION_ID`. Manté el rebuig preexistent quan el UUID és diferent. Les noves vinculacions conserven el flux original.

**No** es canvien numeració, creació fiscal, pagament, conciliació automàtica, import monetari, APIs, migracions o contractes d'altres UC. Evita importar la PR #223 completa.

## Quatre perspectives

| Perspectiva | Estat |
|---|---|
| ORIGINAL | Fonts històriques immutables; no s'atribueix al legacy aquest checkpoint nou |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**; manca versió desplegada i accés a BD |
| DESENVOLUPAT | Main tenia el reset; branca de correcció té guard de retry + regressió |
| FINAL | Un retry idempotent de la mateixa factura no canvia l'estat financer ni el checkpoint |

## UML de l'acció d'emissió repetida (repositori)

**ACTUAL a main abans d'aquesta correcció:**
```mermaid
sequenceDiagram
    participant UI as Intranet USOC
    participant S as UsocEntityInvoiceService
    participant R as UsocFinancingCaseRepository
    participant DB as usoc_financing_case
    UI->>S: issueEntityFromExplicitInput (retry)
    S->>S: issueInvoice (idempotency_reused=true)
    S->>R: recordEntityInvoice (mateix UUID)
    R->>DB: UPDATE STATUS=ENTITY_INVOICED, PARTIAL→PENDING
    DB-->>R: estat degradat
    R-->>S: cas
```

**FINAL candidat d'aquest lot:**
```mermaid
sequenceDiagram
    participant UI as Intranet USOC
    participant S as UsocEntityInvoiceService
    participant R as UsocFinancingCaseRepository
    participant DB as usoc_financing_case
    UI->>S: issueEntityFromExplicitInput (retry)
    S->>S: issueInvoice (idempotency_reused=true)
    S->>R: recordEntityInvoice (mateix UUID)
    R->>DB: SELECT cas existent
    DB-->>R: UUID i estats actuals
    alt mateix UUID ja associat
        R-->>S: retornar cas sense UPDATE
    else diferent UUID
        R-->>S: CONFLICT
    else vinculació nova
        R->>DB: vincular UUID i inicialitzar estat
    end
```

## Traçabilitat i regressió

| Acció | Pàgina/entrada | Servei i SQL | Dades | Prova |
|---|---|---|---|---|
| US13-A06 retry factura entitat | `alumnes-usoc-financament.php` → `ajax/alumnes/usocFinancament.php` → HMAC `manage.php` | `UsocEntityInvoiceService::issueEntityFromExplicitInput` → `UsocFinancingCaseRepository::recordEntityInvoice` | `usoc_financing_case.UUID_ENTITY_INVOICE`, `STATUS`, `ENTITY_PAYMENT_STATUS` | `UsocEntityInvoiceServiceTest::testEntityInvoiceRetryPreservesPartialPaymentState` |

La prova crea la factura, simula a la BD un checkpoint `PARTIAL/ENTITY_PARTIAL`, reintenta l'emissió amb la mateixa clau i comprova que no degradi els dos estats ni dupliqui cas/UUID. És una regressió MySQL definida, **NO EXECUTADA** en aquest avanç.

**Gates:** `php -l`, runner SIF/MySQL, GitHub Actions al SHA final, revisió PR contra el `main` en moviment i coordinació amb UC-002/003/005/006/019 i PR #408. `FOR UPDATE` necessita validació del context de transacció; no queda solucionat aquí.

**NO-GO merge / NO-GO deploy** fins que la prova i els checks actuals siguin satisfactoris. PR #387 continua essent la traçabilitat global i UML general; aquest fitxer documenta exclusivament l'acció afectada.


## Ampliació de regressió (10/10/2026)

La mateixa prova `testEntityInvoiceRetryPreservesPartialPaymentState` conserva ara tres checkpoints sota reintents repetits del mateix `UUID_ENTITY_INVOICE`:
1. `ENTITY_PAYMENT_STATUS=PARTIAL`, `STATUS=ENTITY_PARTIAL` → sense degradació.
2. `ENTITY_PAYMENT_STATUS=PAID`, `STATUS=FINANCING_RECONCILED` → sense desfer conciliació.
3. `ENTITY_PAYMENT_STATUS=PAID`, `STATUS=REVIEW_REQUIRED` → sense esborrar una revisió manual.

La prova també exigeix `idempotency_reused=true` en tots els reintents i que el recompte de factures segueixi essent 2. Els checkpoints es preparen directament a MySQL per aïllar la mutació de `recordEntityInvoice()`; **no equivalen a un pagament bancari complet simulat end-to-end**. El runner real amb MySQL i evidència CI continua **PENDENT**. Aquesta addenda no autoritza merge ni desplegament.
