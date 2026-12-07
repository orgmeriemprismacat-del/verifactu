# UC-112/64 · La retirada verificada no pot reobrir una obligació ja cobrada

**Data:** 19/10/2026 · **Candidata conjunta:** [PR #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181). Correcció realitzada al **front propietari** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), commit `279ba83da0d7b57c93eb39dad19f5848f2c865a2`; només es traslladen els dos blobs aprovats, no la resta de la branca UC-016/GRUP.

## Defecte

`VerifiedIntentRetirementService::retire()` valida el journal, notificacions, pagament bancari, claim i cua per `DS_ORDER`, però en bloquejar l'operació comercial CURS/USOC només exigia `UUID_FACTURA` nul. Una transacció econòmica ja vinculada per `UUID_PAYMENT` pot existir amb factura encara en `REVIEW`. L'absència de número de factura no és prova d'impagament; deixar `UUID_INTENT=NULL` i `READY_FOR_PAYMENT` faria l'obligació reutilitzable per un checkout posterior.

## Implementació

- En la relectura de `commercial_operation` sota `FOR UPDATE`, el ramal individual (no GRUP/PACK) rebutja qualsevol `UUID_PAYMENT` no buit, al costat de la comprovació existent de `UUID_FACTURA` i `STATUS=INTENT_CREATED`.
- L'actualització condicional de cancel·lació comercial ara afegeix `AND UUID_PAYMENT IS NULL`, de manera que una incoherència o carrera no pot desbloquejar la intenció.
- El ramal `shared=true` (GRUP/PACK) no s'altera, perquè té cobertura fiscal i reclamacions pròpies.
- El circuit de retirada continua exigint prova bancària expressa de tancament final i impagament i no toca la matrícula ni genera factures/pagaments/retorns de Redsys.

## Regressions propietàries

`sif/tests/Unit/Uc112VerifiedCourseIntentRetirementTest.php` afegeix `testPaidButUninvoicedOperationCannotRetire`, amb CURS i USOC_ALUMNE, sense mutacions ni retirada; i `testUnpaidRetirementReleaseRequiresPaymentCas`, que comprova l'UPDATE protegida amb `UUID_PAYMENT IS NULL`.

**Estat:** els canvis són codi en PRs obertes, **no fusionats a main**. Revisió estructural del predicate i CAS: PASS. **NO EXECUTAT** el test PHP complet del blob nou, les dues sessions MySQL8, Redsys/HMAC, CHARGE/AEAT/PDF/SMTP, DEV/PRE/PROD, DDL/flags ni desplegament. UC-115 PAUSADA i DEC-UC112-RENEWAL ACORDADA.
