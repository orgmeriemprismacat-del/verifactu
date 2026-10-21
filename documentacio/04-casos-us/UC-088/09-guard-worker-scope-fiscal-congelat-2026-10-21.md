# UC-088/09 — Protecció del worker davant scopes fiscals seleccionats persistits (21/10/2026)

**Base:** `main@a148f983bf7693ed1784b4f8af1153b3bc184c3a`. **Procedència:** funcionalitat de guard de `SharedSingleRecipientWorkerBoundary` (main) i l'auditoria de la PR propietària [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). A #1099 existeix una versió molt més àmplia que depèn de `SharedPaymentFractionIngressBoundary` i altres 265 deltes; **no s'ha fusionat en bloc**, sinó que s'ha reforçat el guard canònic.

## Escenari que protegeix

L'ingrés `RedsysPackPaymentIntentService` rebutja scope per receptor amb #1208, però una intenció antiga, una ruta alternativa o un snapshot ja congelat podria arribar al worker sense passar per aquest ingrés nou. `SharedReceiptWorkerBridge` crida `SharedSingleRecipientWorkerBoundary::assertSupported($frozenSnapshot, $sourceType)` **abans de construir la factura**.

## Implementació

La política actualitzada rebutja amb 409 camps fiscals explícits de selecció `recipient_payment_scope`, `confirmed_recipient_payment_scope`, `selected_inscription_ids`, `recipient_key`, `fiscal_recipients` si apareixen al snapshot arrel, al `confirmed_pack_scope`/scope de grup o a un ítem PACK i la seva `inscription`. **Present-but-null també es rebutja**. Una llista d'`items` explícita però `null` dona 422 en lloc de ser considerada omissió. PACK/GRUP sense aquests camps preserven el camí habitual de receptor únic.

S'ha actualitzat la descripció històrica d'un futur «N factures / un CHARGE» per la norma **DEC-UC088: receptors diferents han de tenir CHARGEs independents**. No s'ha alterat el connector de cobrament, el status, l'emissor de factures, la BD, cap flag ni el worker bridge.

## Test i cobertura

Runner PHP existent `sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php` ampliat amb 21 negatives noves (5 camps × 4 punts del snapshot, més `items=null`). Runner estàtic nou `sif/tests/run-uc088-worker-frozen-scoped-receiver-static.cjs`: **17/17 comprovacions PASS** en V8 aïllat contra cinc blobs exactes de GitHub, incloent la crida real a `SharedReceiptWorkerBridge` i el guard d'ingrés #1208. **PHP natiu / checkout complet, MySQL 8, Redsys sandbox, AEAT/XML, PDF, SMTP i hosting NO EXECUTATS / AJORNATS.** La prova estàtica no acredita una liquidació.

**No és GO de fraccionament:** el nou `PackRecipientScopedPaymentConsentPolicy` segueix pur i el writer antic el rebutja. Falta escriptor autoritzat que lligui cada fracció a `DS_ORDER` i `UUID_PAYMENT` propis, ledger d'intents successius i assignacions. Cap canvi DDL/FTP, flag, dades reals o desplegament.
