# UC-015 — Confirmació editable de facturació PACK, fase full-payment

Data: 12/10/2026. Decisió vigent DEC-PAY-BILLING-CONFIRM-2026-10-12-01 (#713). Desenvolupament independent de REGAL #777. **NO-GO**.

## Implementació preparada
1. `PagamentGrupAutomatic` (TIPUS_INSC=P) envia, només quan `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1`, un token HMAC `p1` de 30 minuts a `/confirmarFacturacioPack/`; no afecta GRUP.
2. `PackPaymentGate::assertCanPrepare()` reconstrueix el checkout de `inscripcions` i `info_pack`. Encara exigeix 2 o més línies, import exacte sense cobrament anterior, i billing inicial coherent. No s'ha retirat cap bloqueig de fraccionament o canvi de destinatari.
3. `PackBillingScope::fromApproved()` vincula pack, IDPAG, import, inscripcions i hash SHA256 de l'snapshot original. L'usuari pot corregir el destinatari fiscal a PAY; les dades de pagador declarades són independents i provinents del formulari del canal.
4. `PackBillingConfirmation` exigeix CSRF, nonce i sessió HttpOnly/Secure/SameSite Strict; el checkout es reconstrueix a cada POST, incloent el tercer POST cap a `/efectPagGrupsAuto/`. Un canvi d'import, membres, títol o dades originals invalida la confirmació.
5. `SifPaymentIntentClient` envia `billing_confirmation` per API signada. `RedsysPackPaymentIntentService`, si el mateix flag està ON al SIF, valida el scope i congela `confirmed_billing`, `declared_payer`, `billing_confirmed_at` i `confirmed_pack_scope` al `SNAPSHOT_JSON`; replays han de tenir mateix scope/receptor/pagador i conserven el timestamp de la primera confirmació.
6. `LegacyPackInvoicePayloadBuilder` segueix verificant que els items originals tinguin receptor coherent; per intents nous amb confirmació validada fa servir el receptor congelat. Els snapshots legacy sense confirmació es mantenen compatibles durant drenatge.
7. Ruta PAY, manifest FTP i dependències afegits. Exemples de DEV/TEST/PRE/PROD porten flag OFF i secret fictici diferent per entorn; WEB i PAY han de compartir el real dins de l'entorn, però mai publicar-lo.

## Límits explícits
- **Només cas ja admès per main:** PACK 2+ línies, cap cobrament previ, un únic destinatari fiscal base; el flux existent requereix que el document declarat al checkout coincideixi amb l'original, i no cobreix tots els casos de pagador alternatiu.
- PACK amb múltiples destinataris fiscals, amb saldo fraccionat/cobraments previs, amb F1 ja emeses o rectificatives encara està PENDENT; s'ha de dissenyar el repartiment/confirmació per receptor i la ruta fiscal correcta, no inventar un receptor únic. Seguiment #778 i #679/#702.
- `PackPaymentCommercialStager` registra el PAYER declarat a PAY quan hi ha confirmació SIF, amb origen `pay_checkout_declared` i `bank_holder_verified=false`, i preserva la clau històrica per als cobraments sense confirmació. La declaració no acredita propietat bancària i el guard d'entrada encara exigeix el document de la inscripció original; els pagadors realment diferents i el canvi a escola continuen pendents.
- SIF comprova l'scope sobre l'snapshot signat reconstruït a PAY; això **no equival a rellegir les files originals WEB dins del SIF**. Cal completar verificació contra la font d'autoritat i bloquejos de revocació/canvi de pagador #741 abans del GO.
- La validació actual de NIF/CIF/estranger és estructural, no la comprovació legal/fiscal definitiva. Factures prèvies han d'utilitzar el seu circuit fiscal i no reemetre F1.

## Proves definides i no acreditades
- `php web/tests/uc015_pack_billing_confirmation_test.php` — token, sessió, CSRF, modificació de cobertura i nonce.
- `node web/tests/uc015_pack_billing_wiring_test.cjs` — connexió de formulari, manifest, policies i factories.
- `php sif/tests/run-pay-domain-tests.php` — incorpora `Unit/PackBillingConfirmationPolicyTest.php`; controls de 2 inscripcions, import, IDPAG i replay.
- Encara falten php -l, runners PHP/Node executats, MySQL8 amb dues sessions, idempotència `DS_ORDER`, Redsys sandbox, callback/worker, cobrament/assignacions, factura/PDF/QR/AEAT, navegador WEB→PAY i desplegament FTP.
- Els entorns del hosting són accessibles per FTP, no per shell remot; les proves PHP/Node s'han d'executar en CI o local i contrastar després al navegador/BD d'entorn.

**NO activar** `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED` a DEV/TEST sense comprovació conjunta de WEB/PAY/SIF, ni a PRE/PROD sense el gate separat. Aquesta PR no completa els PACK multi-receptor ni la facturació general de tots els canals.

Relacionats: #743, #777, #778, #779, #780, #713, #741, #702.

## Enduriment posterior de la branca (12/10/2026)
- SIF rebutja confirmacions PAY quan el flag de confirmació està OFF o quan es presenten camps fiscals congelats sense verificació SIF.
- `RedsysPackPaymentIntentService` i `PackPaymentCommercialStager` comparen replays amb decimals exactes, sense convertir a `float` ni arrodonir.
- `LegacyPackInvoicePayloadBuilder` suma i concilia totes les línies en cèntims enters; valors amb més de dos decimals, notació exponencial o tipus `float` són rebutjats.
- Proves pures noves: `sif/tests/Unit/PackMoneyExactnessTest.php`; preparades, **no executades**. Branca fusionada tècnicament amb la base més recent de main per preservar TALLER #753 i validació monetària general #783, però PR continua DRAFT / NO-GO.
