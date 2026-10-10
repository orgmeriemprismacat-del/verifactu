# UC-012 — Reintent de rebut històric verificat (09/10/2026)

**Estat actual:** invariant pura implementada, testada localment i fusionada a `main`. La integració en servei/repositori/API és **candidata no fusionada** i no es pot desplegar. **UC-012 global NO-GO.**

## 1. Problema traçat fins al codi

La ruta `sif/public/api/claim-payments/register.php` (UC-024) comprova amb `ClaimPaymentReceiptResolver::resolveExisting()` si ja existeix un rebut extern, i valida que aquest sigui un moviment positiu `CONFIRMED`, la factura, el `IDPAG` i l'import. En cas de reintent econòmic retorna `idempotency_reused=true` i `reconciled_existing=true`.

La mateixa API consulta després `ClaimPaymentBalanceGuard::outstandingBalance()`, que retorna **el saldo actual**, i el passa com a `outstanding_after` a `DebtClaimLifecycleService::resolveAfterPayment()` (UC-012, només a la branca candidata #224).

**Error de model temporal:** un primer cobrament P1 pot deixar saldo `25.50` i un segon cobrament P2 pot deixar saldo `0.00`. Quan es repeteix P1, el saldo vigent és `0.00`, però el `PAYLOAD_JSON` immutable de l'esdeveniment de P1 conserva `25.50`. Comparar els dos imports com si fossin el mateix fet produeix 409 per un reintent econòmic legítim. A l'inrevés, prescindir de tota la comparació permetria vincular un `UUID_PAYMENT` aliè, una factura diferent o payload manipulat.

## 2. Contracte de la solució proposada

| Operació | Contracte |
| --- | --- |
| Rebut nou/no acreditat | Comparar el payload econòmic original complet: UUID_PAYMENT, UUID_FACTURA i saldo posterior. Si canvia, conflicte 409 |
| Rebut extern ja verificat per UC-024 | La signatura de l'API i `resolveExisting()` han d'haver comprovat rebut CONFIRMED, tipus, import, factura i IDPAG; el servei rep `verified_existing_receipt=true` només des de les marques servidor `idempotency_reused && reconciled_existing` |
| Reintent de `PAYMENT_LINK` existent | Validar case SOURCE_TYPE/SOURCE_ID, UUID_CASE, EVENT_TYPE=PAYMENT_LINK, RESULT=APPLIED, hash canònic recalculat sobre el PAYLOAD_JSON antic i UUID_PAYMENT/UUID_FACTURA idèntics |
| Saldo vigent diferent del saldo antic | No actualitzar l'esdeveniment antic ni imputar un nou cobrament; retornar l'esdeveniment històric i l'estat **actual** del case |
| Inconsistència d'identitat, import de rebut, hash o JSON | Rebuig tancat 409/reconciliació sense exposar un expedient aliè ni fer cap escriptura |

### Seqüència prevista — ACTUAL vs FINAL candidat

```mermaid
sequenceDiagram
    autonumber
    participant API as UC024 API signada
    participant Receipt as ReceiptResolver
    participant Ledger as Saldo actual
    participant Life as UC012 Lifecycle
    participant Repo as DebtClaimCaseRepository
    API->>Receipt: resolveExisting(rebut, factura, import, IDPAG)
    Receipt-->>API: CONFIRMED i reutilitzat
    API->>Ledger: outstandingBalance(UUID_FACTURA)
    Ledger-->>API: 0.00 (després de P2)
    API->>Life: resolveAfterPayment(P1, balance=0, verified_existing_receipt=true)
    Life->>Repo: verifyHistoricalPaymentLink(P1, case, factura)
    Repo->>Repo: Validar hash i PAYLOAD_JSON de P1 (25.50)
    Repo-->>Life: event original immutable
    Life-->>API: mateix event P1 + estat actual de case
```

L'**ACTUAL de la PR #224/#337** sense aquesta bifurcació interpreta `outstanding_after=0.00` com una modificació del payload de P1 i pot retornar 409. El **FINAL candidat #393** és el diagrama anterior. No afirmar desplegament.

## 3. Procedència verificable i estat per fitxer

| Fitxer | Estat |
| --- | --- |
| `sif/src/Domain/DebtClaimPaymentReplayInvariant.php` | **MAIN**, blob `09611565083be46f0027b17beed5379d066f3c77` |
| `sif/tests/Contract/uc012-payment-replay-invariant-no-db.php` | **MAIN**, blob `61219b141d4a216d535a610c6d46691dc0863afd` |
| `sif/src/Repository/DebtClaimCaseRepository.php` | **CANDIDAT #393**, inclou `verifyHistoricalPaymentLink` |
| `sif/src/Service/DebtClaimLifecycleService.php` | **CANDIDAT #393**, bifurcació autoritativa o estricta |
| `sif/public/api/claim-payments/register.php` | **CANDIDAT #393**, deriva flag del resolver UC-024 |
| `sif/tests/Contract/uc012-payment-replay-no-db.php` | **CANDIDAT #393**, casos fake PDO escrits |
| `sif/tests/Integration/DebtClaimLifecycleServiceTest.php` | **CANDIDAT #393**, escenari de dos cobraments i reintent escrit |
| `sif/tests/Integration/ClaimPaymentInternalApiContractTest.php` | **CANDIDAT #393**, contracte de procedència del flag escrit |

[PR #395](https://github.com/orgmeriemprismacat-del/verifactu/pull/395) fusionada (commit `a0d3d7c4179652095d74bee7b07b6070256d7a54`): **només helper i test pur; sense consumidors**.

[PR #393](https://github.com/orgmeriemprismacat-del/verifactu/pull/393) en esborrany, dirigida a la branca de [PR #337](https://github.com/orgmeriemprismacat-del/verifactu/pull/337), que al seu torn es dirigeix a la branca de [PR #224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224). **Cap merge funcional a main.**

## 4. Proves i evidències

**Executades el 09/10/2026**, PHP CLI 8.4.24 sobre una còpia local dels **mateixos bytes** verificats per `git hash-object` contra els blobs reals de GitHub:

```text
No syntax errors detected in .../DebtClaimPaymentReplayInvariant.php
No syntax errors detected in .../uc012-payment-replay-invariant-no-db.php
UC-012 pure replay invariants + historic receipts: 31 passed, 0 failed
```

Cobertura: 15 invariants originals + 16 nous escenaris de rebut històric, inclosos hash erroni, JSON malformat, inscripció/case/factura/pagament canviats i resultat no `APPLIED`. **31 PASS només de la classe pura**.

**Escrites però NO executades/NO verificades:** contracte de servei+repositori amb PDO simulat, integració MySQL, contracte API servidor, SMTP i E2E de les pantalles. No extrapolar el resultat 31/31 als serveis.

### Gates de la PR funcional abans de cap merge

1. Executar `bash sif/tests/run-uc012-replay-no-db.sh` sobre el checkout complet de la PR #393, guardar stdout, stderr, codi de sortida, PHP i SHA de commit; comprovar SQL zero en replays.
2. Executar MySQL 8 només en BD local **descartable** amb `SIF_ENV=test` i `sif_test*`; `TestDatabase::fresh()` aplica migracions i fa `TRUNCATE`. Comprovar P1 parcial, P2 total, P1 repetit, rebuig sense flag, invoice/source creuats, corrupció d'event i outbox pendent.
3. Verificar integració signada HTTP real i que `verified_existing_receipt` **mai** vingui del JSON del client, ni s'activi si el resolver no ha validat un rebut existent.
4. Conciliar PR #140 i #224, perquè les migracions `debt_claim_case` tenen esquemes incompatibles, i definir deute canònic pagador/factura per grups. L'API UC-024 ja rebutja multi-origen sense assignació explícita amb 409.
5. No habilitar `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED`, SMTP ni el cutover acadèmic fins a resultats i evidències signades de preproducció.

**Classificació final:** DOCUMENTAT; IMPLEMENTAT al lot pur de main i als consumidors candidats; PROVAT el lot pur 31/31; EXECUCIÓ MySQL/CI/HTTP/SMTP PENDENT; PRODUCCIÓ NO VERIFICADA; UC-012 NO-GO.
