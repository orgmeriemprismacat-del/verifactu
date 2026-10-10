# UC-012 — Gate de replay APPLIED i acreditació del rebut (10/10/2026)

**Estat real:** [PR #403](https://github.com/orgmeriemprismacat-del/verifactu/pull/403) **fusionada**: el helper pur rebutja qualsevol `PAYMENT_LINK` que no tingui `RESULT=APPLIED`, inclòs en el camí ordinari. [PR #393](https://github.com/orgmeriemprismacat-del/verifactu/pull/393) continua **DRAFT** contra la branca de #337, no a `main`. UC-012 global: **NO-GO**.

## Problema corregit a main

`sif/src/Domain/DebtClaimPaymentReplayInvariant.php::assertEventIdentity()` comprova estrictament `UUID_CASE`, `EVENT_TYPE=PAYMENT_LINK`, `RESULT=APPLIED` i hash canònic. Abans, `RESULT` es comprovava només a `assertRecordedPaymentFact()`, de manera que un caller de `DebtClaimCaseRepository::recordPaymentLink()` podia reutilitzar un event existent `REQUESTED` o `FAILED` si la resta del payload coincidien.

**Evidència executable real:** PHP CLI 8.4.24; lint dels 2 fitxers correcte; `UC-012 pure replay invariants + historic receipts: 34 passed, 0 failed`. Els fitxers comprovats localment per `git hash-object` coincideixen exactament amb els blobs de la PR:
- `sif/src/Domain/DebtClaimPaymentReplayInvariant.php`: `3a5954f5df7c4a54b4c2a8eb45d325f486c47546`
- `sif/tests/Contract/uc012-payment-replay-invariant-no-db.php`: `c9500865bd17673993db4118cdc326947c0f6058`

La suite cobreix 31 escenaris previs + rebuig nou dels estats `REQUESTED`, `FAILED` i resultat absent. Aquest PASS **no** és una prova de MySQL, el servei, API o SMTP.

## Seguretat del context acreditat (PR #393)

Inspecció de la candidata `fix/uc012-historic-payment-replay-2026-10-09`:

| Component | Contracte candidat |
| --- | --- |
| `sif/public/api/claim-payments/register.php` | Calcula **al servidor** la condició `idempotency_reused === true && reconciled_existing === true` només després de `ClaimPaymentReceiptResolver::resolveExisting()`. Passa la condició com a **tercer argument** de `resolveAfterPayment()` |
| `DebtClaimLifecycleService::resolveAfterPayment($actor,$input,bool $verifiedExistingReceipt=false)` | No consulta ni confia en `$input['verified_existing_receipt']`. Només quan el tercer argument és `true` verifica l'event històric i el saldo immutable via repositori |
| `DebtClaimCaseRepository::verifyHistoricalPaymentLink()` | SELECT sense mutació; valida el hash original, `PAYLOAD_JSON`, `UUID_CASE`, `UUID_PAYMENT`, `UUID_FACTURA`, `RESULT=APPLIED` |
| Sense acreditació d'un rebut existent | Reproducció estricta del hash del saldo històric. En saldo diferent: 409 i reconciliació, **mai** nou moviment econòmic |

La frontera explícita evita que un tercer consumidor passi directament un boolean controlat pel navegador dins del mateix payload. **L'argument és de confiança de servidor: si una integració nova el connecta al JSON del client, trencaria el contracte i ha de ser rebutjada en revisió.** Actualment `sif/public/api/debt-claims/manage.php` no ofereix l'acció `resolveAfterPayment`: només prepare/complete_notice, delivery i view_open.

## Proves pendents i gates

**Codi i contractes escrits a #393:** 17 escenaris al loop del fake PDO + 2 de repositori directes = **19 previstos**, inclòs un `verified_existing_receipt=true` forjat a `$input` que ha de fallar, i l'existència de dues marques del resolver. També existeix el test MySQL amb P1 parcial, P2 total, reintent P1 i control que només hi hagi dos `PAYMENT_LINK`. **Aquests 19 + MySQL encara NO estan executats/verificats.** Inspecció textual de 8 punts de connexió: 8/8 coherents; això **no és** una execució de PHP.

| Gate | Acceptació | Estat |
| --- | --- | --- |
| GC-12-01 | `bash sif/tests/run-uc012-replay-invariant-no-db.sh` | **34/34 PASS locals**, blobs idèntics a main |
| GC-12-02 | `bash sif/tests/run-uc012-replay-no-db.sh` al checkout COMPLET #393 | **PENDENT**, 19 casos escrits (no afirmar 19/19) |
| GC-12-03 | MySQL 8 en base `sif_test*` descartable; `TestDatabase::fresh()` trunca dades de prova | **PENDENT** |
| GC-12-04 | API signada real UC-024 + rebut confirmat, IDPAG, import, hash i factures d'empresa | **PENDENT** |
| GC-12-05 | Outbox, SMTP, concurrència de reintents, rollback, UC-096 pròrrogues | **PENDENT** |
| GC-12-06 | Convergència de migracions i clau de deute de #140 i #224 | **BLOQUEJAT** |

**Protecció de treball paral·lel:** #393 → #337 → #224 són PR en cascada, no promoure a main mentre #140/#224 mantinguin esquemes incompatibles. El helper pur de #403 ja és a main i la candidata #393 s'ha alineat byte a byte amb els dos blobs actualitzats. Cap canvi sobre `original/`, `codi-drive/`, producció ni feature flags.
