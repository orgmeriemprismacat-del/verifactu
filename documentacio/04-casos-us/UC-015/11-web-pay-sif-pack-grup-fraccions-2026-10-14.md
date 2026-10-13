# UC-015/UC-016 — Connexió WEB–PAY–SIF PACK/GRUP: rebut, fraccions i cobertura

**Data:** 14/10/2026. **Estat:** codi complementari preparat en branca `fix/pack-group-web-pay-sif-fractions-20261014`; no integrat a main fins al merge. **NO-GO d'activació, PRE i PROD.** Proves PHP/CI, MySQL8 real (dues connexions), Redsys, callback, PDF/QR/AEAT, FTP i E2E no acreditades per aquesta branca. **PENDENT VALIDACIÓ FISCAL** dels casos especials.

**Decisions ja aprovades, sense cap reinterpretació comercial nova:** [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md), [pagador declarat PAY atòmic #788](../../../00-control/01-governanca/IMPLEMENTACIO-PAGADOR-PAY-ATOMICA-PACK-GRUP-2026-10-12.md), [matriu canònica P1](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). La regla general de factura única històrica #240 ha quedat **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. Cap exclusió comercial de fraccionament queda aprovada pel fet de fallar tancat.

## Circuit i fronteres de confiança

1. **WEB, accés autoritzat:** `web/PagamentGrupAutomatic.php` i les rutes de PACK/GRUP envien l'usuari cap al PAY **del mateix entorn**. `PackPaymentGate` rellegeix les matrícules, contracte comercial, preu base i descompte independent per línia, import pagat projectat i identitat fiscal des de WEB; rebutja imports, ordinals o abast contradictoris. La WEB mai no és el ledger fiscal.
2. **PAY, confirmació editable:** `/confirmarFacturacioPack/` i `/confirmarFacturacioGrup/` validen token HMAC, sessió, CSRF, nonce, caducitat i scope reconstruït. Identitat del **pagador declarat** = declaració operativa del rebut; **destinatari fiscal** = NIF/nom/adreça de factura. No inferir titular bancari verificat de la declaració PAY ni substituir silenciosament la part fiscal històrica `commercial_operation_party.PAYER`.
3. **Intenció SIF:** client intern PAY→SIF signat; congelar `billing_confirmation`, `declared_payer`, abast, import i `DS_ORDER`. Revalidar cobertura sota locks. Rebutjar amb conflicte **abans de Redsys** el pagador/abast alterat, token invàlid, relacions no conciliades, deute sobrepagat, destinatari incompatible o una intenció prèvia amb estat REVIEW/REVOKED/CANCELLED/caducat.
4. **Redsys i callback:** generar `DS_MERCHANT_AMOUNT` en **cèntims enters** des del contracte validat, no amb `float *100`; la resposta SIF de GRUP també ha de quadrar en `uuid_intent`, IDPAG, tipus/font, import, moneda, terminal, estat PENDING i DS_ORDER. Callback validat pel SIF (signatura + import + ordre + intent congelat) passa per worker; un retorn de navegador OK no genera cobraments. Conservar i conciliar callbacks de comandes legacy sota el seu contracte anterior, no inventar una F1 nova.
5. **Liquidació compartida:** `SharedReceiptWorkerBridge` → `InvoiceService::settleSharedConfirmedReceipt` amb `SharedSifReceiptRoutePreparationService`/cobertura SIF, sense confiar en el saldo WEB. **Un CHARGE confirmat per rebut real i DS_ORDER**, N `payment_allocation`, lots `enrollment_fund_movement` i prova del pagador/titular original `shared_receipt_fund_ownership` per matrícula i factura. Primer assignar la part pendent de F1 vàlida; emetre F1 **només per la part cobrada no coberta**. Tot en un únic commit amb outbox; projecció WEB, correus i sincronitzacions després de commit, idempotents i recuperables. Replay conserva CHARGE, factures i lots originals i no reinterpreta el pagador.
6. **GRUP i PACK no són un traspàs posterior de particulars a escola.** L'assumpció de deute de GRUP per escola és una operació posterior separada, encara amb decisió d'autoritat i executor pendents ([DEC-UC006-GRUP-ESCOLA](../../../00-control/01-governanca/DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT.md)). Canvis/baixes de participants tampoc no s'han d'aplicar com una mutació silenciosa del snapshot d'una compra confirmada.

## Complement implementat en aquesta branca (14/10)

- `web/inc/PackPaymentGate.php`: elimina el bloqueig incondicional de **fraccions PACK de receptor fiscal únic** exclusivament amb opt-in DEV/TEST coherent; confirma que 0 < import del rebut <= pendent WEB i congela `legacy_paid_before`/`legacy_pending_amount` per detectar discrepàncies. Rebuig per defecte intacte quan no hi ha opt-in. El percentatge comercial es calcula en enters, sense conversió `float`.
- `sif/src/Service/PackSharedProjectedBalanceGuard.php`: sota transacció i `lockForNewInvoice`, contrasta els dos imports projectats contra **contracte, pagat i pendent** del ledger SIF. Si falta evidència, divergeix o hi ha subcèntims: **409 abans de crear la intenció Redsys**. No reconcilia automàticament divergències de migració.
- `sif/src/Service/RedsysPackPaymentIntentService.php`: connecta aquest guard abans de cridar l'emissor d'intents, preservant la deduplicació de `DS_ORDER` i el worker atòmic existent.
- `web/pagina_efectuar_pagament_grup_automatic.php`: elimina arrodoniments prematurs en els rebuts PACK/GRUP del camí SIF, mostra l'import **del rebut** i construeix Redsys a partir de cèntims exactes; verifica resposta completa de GRUP. El circuit antic queda diferenciat, no reinterpretat.
- `sif/src/Service/RedsysGroupPaymentIntentService.php`: els reintents PENDING de GRUP retornen el mateix contracte verificable que una intenció nova. No generen un segon CHARGE.
- Flags **OFF per defecte**: `SIF_SHARED_RECEIPT_ATOMIC_ENABLED`, `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED` i nou `SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED`. L'últim és un guard del checkout PAY/WEB; SIF conserva el seu guard de DEV/TEST i `sif_dev/sif_test`. Requereixen revisió dels processos PHP i del manifest de release; **no activar-les** sense E2E.
- Proves escrites, no executades encara: `web/tests/uc015_pack_fraction_checkout_test.php`, `sif/tests/Unit/PackSharedProjectedBalanceGuardTest.php`; runners/CI actualitzats. No qualificar-les de PASS fins obtenir resultats reproduïbles.

## Destinataris fiscals

- **Únic receptor real, consistent i congelat:** candidat per al worker compartit amb F1 prèvia, fraccions successives i mixt; la factura comuna només quan és legítima. Factures preexistents són immutables, pagador declarat i destinatari fiscal poden ser persones diferents, però el preflight exigeix que el receptor fiscal ja autoritzat quadrï amb el SIF.
- **Dos o més receptors fiscals reals:** `PackMultiRecipientReceiptPartitionPlanner`, `PackMultiRecipientLockedPreflightService` i `PackMultiRecipientAtomicResultGuard` són **preflight/planificació pura, NO emissió real multi-F1**. No hi ha encara executor transaccional que faci N F1 de receptors diferents + un CHARGE + totes les assignacions/lots/AEAT de forma comprovada. Per PACK/GRUP és **NO-GO i 409/REVIEW abans de Redsys**, sense tractar-los com un receptor fictici ni una exclusió comercial aprovada; seguiment #778/#679.

## Matriu d'acceptació pendent de proves reals

| Variant / prova | Resultat exigible | Estat d'aquest increment |
| --- | --- | --- |
| PACK/GRUP primera fracció 60€ de 80€ | 1 CHARGE 60, F1 nova 60 si descobert, 20 pendent; preu brut i descompte separats | Política/codi preparats; MySQL i Redsys pendents |
| Segona/tercera fracció 20€ després 60€ | nou DS_ORDER/CHARGE sense duplicar primera F1; assignació per matrícula | Prova E2E pendent |
| F1 prèvia 80€, 20€ ja cobrats | següent 60€ íntegre a F1 prèvia, cap F1 nova | Prova E2E pendent |
| F1 50€, 20€ ja cobrats; cobrament nou 50€ | **30€ a F1 anterior + 20€ de F1 nova**, únic CHARGE, lots quadrats | Proves MySQL/E2E pendents |
| Repartiment mixt entre matrícules, 0,01€ i descomptes | cents exactes; cobertura de línies i ordre real consistent | Proves parcials pures, E2E pendent |
| Receptor fiscal diferent, o múltiples receptors | rebutjar abans Redsys fins a connector fiscal autoritzat; conservar motiu REVIEW | Connector multi-factura absent |
| Identitat/amount/scope/token/nonce/CSRF alterats o caducats | no intenció no CHARGE, sense filtració d'informació | Proves negatives/HTTP pendents |
| Dos workers, doble callback, replay o caiguda postcommit | un CHARGE; mateixa família F1/allocations/lots, outbox/retry idempotent | **MySQL 2 sessions i Redsys pendent** |
| Revocació o links alterats, callback signat tardà | sense primer CHARGE nou si REVIEW/REVOKED, conservar conciliació de càrrec real | E2E pendent |
| Projecció WEB `fact_rels` i factures múltiples | només després de commit SIF, no perdre vincle fiscal granular; reconciliar duplicats i dades | Diagnòstic de BD pendent |
| PDF/QR/AEAT i custòdia privada | efectes només de F1 realment emeses, integritat i traça | Pendent validació fiscal i d'entorn |

**Regla GO/NO-GO:** mera fusió de codi sota flags OFF no és desplegament, validació fiscal ni autorització per activar el circuit. Per GO cal integració PHP, MySQL8 amb dues connexions, sandbox Redsys, HTTP callback, comprovacions de BD WEB/SIF, outbox/projecció i PDF/QR/AEAT, a banda de revisar i aprovar els casos fiscals especials.
