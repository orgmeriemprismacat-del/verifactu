# UC-017 · Auditoria selectiva compra REGAL, main 15/10/2026

**Tall congelat:** main 6f72def5b5b638e0582733a174190da7717bd9c6; AGENTS.md blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3. **Recorregut:** R01 compra REGAL. UC-018, UC-003 i UC-019 només en les dependències de consum, callback i notificació. **Resultat:** parcial, NO-GO, sense deploy, flags, dades ni merge.

## Decisions, propietat i compatibilitat

- DEC-PAY-BILLING-CONFIRM-2026-10-12-01, acordada: confirmació fiscal editable abans del pagament i diferenciació entre destinatari fiscal i pagador declarat. La declaració no acredita la titularitat bancària.
- Regla històrica 02/06/2026: factura de la compra, origen REGAL/regal.ID, dret de bescanvi, cap factura nova en consumir el dret. Validació fiscal concreta de GIFT pendent; no crear una nova aprovació.
- #161 fusionada el 05/10; #837 oberta DRAFT/APARCAT, HEAD 38702e7f6657b93ccf4a1f5ab1c8a218c9794f5f, propietària de les correccions de precisió/identitat/relació i històric; #859 oberta, HEAD 5cec76b1c3f47d84cee51096d5b63077aa62437d, propietària de dossiers UC-017/018; #902 oberta DRAFT, HEAD 7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1, propietària de l'SMTP GIFT_PAYMENT_CONFIRMED. No duplicar aquests fronts.
- #837 és 328 commits per darrere del main revisat, #859 és 319 per darrere. No copiar fitxers a cegues.

## Recorrregut verificat per lectura del codi main

1. WEB: web/PagamentRegalAutomatic.php (blob b26cc6c77ef84b84237143b37962cd4a69404e9b) llegeix regal i només obre el nou checkout sota SIF_REDSYS_GIFT_CUTOVER_ENABLED i SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED.
2. WEB→PAY: GiftCheckoutToken.php signa la identitat. /confirmarFacturacioRegal/ → web/pagina_confirmar_facturacio_regal.php (f11c76eda84f99280d23d7f2e61cd37e2d4dc355) exigeix HMAC, scope BD, CSRF i confirmació. /regal/efectuarPagamentSif/ → web/pagina_efectuar_pagament_regal_sif.php (a130dc5de243357f3973ebb6339227a6f95812d0) exigeix nonce i relectura.
3. PAY→SIF: /api/redsys/gift-intent.php (eb6b80e1accffde023d928d39747cf749ee8107c) exigeix signatura i rol PAYMENT_CHANNEL. RedsysGiftPaymentIntentService (92e5db79379bc1079f06e434621b00c24b7ae73e) verifica el regal, import, FACT_REL, intenció pendent, DS_ORDER i immutable confirmed_billing/declared_payer.
4. Callback: /api/redsys/callback.php (15bf0259ffab16f13c4c5ee31626a3db17a25e14) valida Redsys, conserva evidència signada i envia incoherències a REVIEW; scripts/process-redsys-callback-queue.php (a0f2101ac95b373853a44537ad1767923b3b91b1) despatxa REGAL a RedsysGiftInvoiceService.
5. Efecte fiscal/econòmic: RedsysGiftInvoiceService (5d0fa6645c9d2cd3361ead2e799cb64d0b0c2fca) crida issueInvoice, GiftEntitlementIssuerService (8d8fc353af6fb03258af77d32f2c23b5388caf03) i GiftPaymentNotificationService (081002e4883f1e1be9c66d413757737388a542c6) per encolar GIFT_PAYMENT_CONFIRMED. Una factura i CHARGE per compra; dret inicial no consumit; NO es crea una inscripció fictícia. L'ordre de crides no prova que els efectes siguin una única transacció.
6. Retorn: respostaOkPagamentRegal.php i respostaKoPagamentRegal.php mostren pending, no acrediten el cobrament. gift-status.php (55decc744c0d9929cc449b95a22c0bbe0d6cc755) consulta SIF i només exposa CONFIRMED amb job PROCESSED i UUID de factura/pagament, mitjançant canal intern autenticat.
7. Dependència UC-018: després, inscripció real compromesa, consum del dret, moviment COMPENSATION_ALLOCATION del CHARGE original i conciliació regal.USAT; cap segon CHARGE ni factura.

## Errors/recovery que necessiten evidències

| Cas | Prova exigida |
|---|---|
| Token, nonce o dades congelades incoherents; FACT_REL ja ocupat | Rebuig abans de Redsys; sense segona intenció/càrrec |
| DS_ORDER pendent/caducat, doble callback, callback tardà o V1 en drenatge | Reutilització/conciliació; REVIEW en resultat ambigu, mai pagament nou a cegues |
| Caiguda després de commit fiscal, abans del dret o abans de crear outbox | Replay idempotent i lliurament posterior; #902 ja registra la finestra issueInvoice→enqueue, fitxer RedsysGiftInvoiceService ja propietat #837 |
| SMTP falla o resultat SENDING ambigu | No reenviar automàticament; consumidor/recuperació #902 |
| WEB.fact_rels vs SIF.fact_rels | Origen REGAL i UUID correlacionat, sense INSCRIPCIO fictícia; verificació en entorn. El dump històric poblat no resol el writer de noves dades |
| Bescanvi expirat o dues inscripcions competint | UC-018, regulat en #837 i proves MySQL pendents |

## Comparació codi canònic / codi-drive / original

Es comparen identitats exactes de blobs Git; una diferència no és evidència de regressió.

| Fitxer o grup | Classificació |
|---|---|
| web/BescanviaRegal.php, GiftLegacyLinkToken.php, ajax/enviarInscripcioRegal.php, inc/SifGiftRedemptionClient.php i inc/SifGiftReservationNotificationClient.php | JA CONSOLIDAT: mateix SHA que codi-drive/web-actual. Dependències UC-018 |
| web/inc/apiRedsys.php | JA CONSOLIDAT: mateix SHA que les dues còpies codi-drive, diferent de original, sense restauració |
| web/RegalCurs.php, PagamentRegalAutomatic.php, GiftCheckoutToken.php, pàgines de checkout i scripts JS | ADAPTAT en main: SHA diferents de les còpies antigues, prevalen controls PAY/HMAC, privacitat i seguretat, no es promocionen versions anteriors |
| web/pagina_confirmar_facturacio_regal.php, pagina_efectuar_pagament_regal_sif.php, inc/GiftBillingConfirmation.php i inc/GiftBillingScopeReader.php | JA INTEGRAT a main, implementació canònica nova sense equivalent directe en origen |
| codi-drive/pay-prisma-cat-canvis-verifactu/GiftPaymentReturnStatus.php i SifRedsysGiftStatusClient.php | PENDENT DE DETERMINAR: no promocionar sense política de lectura, privacitat i correlació de l'ordre. Main conserva retorn neutral i API interna |
| codi-drive/web-actual/ajax/efectuarPagamentRegalAutomatic.php | SUBSTITUÏT/RETIRAT per circuit SIF nou, no reactivar |
| codi-drive/web-actual/preflight-uc017-gift-web.php | PENDENT DE DETERMINAR: conciliar amb preflight SIF i superfície PAY abans de promoció |
| RedsysGiftInvoiceService, GiftPurchaseCommercialStager, LegacyGiftInvoicePayloadBuilder i proves de regressió #837 | PENDENT DE CONSOLIDACIÓ, COBERT PER ALTRE FRONT: no editar ni duplicar |

## Documentació i SUPERADA PER

Existeixen fitxes, UML, seqüències, activitats i auditories UC-017 en documentacio-pendent-validacio/06-fitxes-funcionals i 07-uml-integrat: és documentació dispersa, no absent. Les fotografies anteriors que indiquen que tota confirmació fiscal és només branca queden **SUPERADES PER** la consolidació #777 a main i la matriu P1 del 14/10, en el seu abast, sense reescriure els antecedents. El dossier canònic UC-017 segueix en preparació a #859. No es promociona un document històric sense revalidació.

## Test i estats de validació

**Afegit aquí:** sif/tests/Contract/uc017-gift-purchase-boundary.test.cjs. Executar, des de l'arrel del repositori complet: node sif/tests/Contract/uc017-gift-purchase-boundary.test.cjs. És un contracte estructural sense side effects que comprova rutes, guards, HMAC, estats, callback, emissió i outbox; NO certifica cap factura o correu real.

**Revisió estàtica:** realitzada sobre SHA indicats. **Suite real contra repositori complet:** NO EXECUTADA al tall, cal executar i conservar stdout/exit code. **MySQL/concurrència, PHP integral, navegador, HTTP, Redsys test, SMTP, PDF/QR, AEAT i hosting:** NO EXECUTATS. **CI #837:** workflows en failure sense passos suficients per atribuir el resultat a la regressió.

**Estat independent:** documentat parcialment; codi productiu d'UC-017 preexistent a main; correccions de #837 i transport #902 només en branca; provat funcionalment NO; verificat DEV/PRE NO; desplegat en aquest lot NO; GO NO.

**Acceptació posterior:** reconciliar branches i decisions; executar unit i integració MySQL/HTTP/2 workers; confirmar fact_rels WEB/SIF i dades migrades; verificar titular fiscal i classificació GIFT; SMTP controlat; V1 drenatge; en últim terme autorització expressa separada per merge, FTP, flags, migracions i producció.

## Addenda de comprovació executada sobre blobs GitHub (15/10/2026)

Comprovades en una execució aïllada **7 assercions estàtiques sobre 16 fonts reals de main congelat**, amb el mateix contracte de rutes, guàrdies i propietat que el test CJS nou:

1. PAY routes i returns — PASS.
2. Cutover i legacy drain — PASS.
3. Confirmació de facturació prèvia a crear paràmetres Redsys — PASS.
4. Callback signat i retorn neutral — PASS.
5. Status SIF PROCESSED amb UUID factura i pagament — PASS.
6. Dispatch REGAL → emissió → entitlement — PASS.
7. Productor GIFT en outbox separat del consumer CURS — PASS.

**Resultat: 7 PASS / 0 FAIL per a aquesta comprovació de fonts.** No s'ha executat el fitxer CJS nou amb Node en un checkout integral, ni les suites PHP/MySQL. Per això no atribuir aquestes set comprovacions a una execució de GitHub Actions ni convertir-les en prova funcional. Quan s'executi el CJS publicat, adjuntar exit code/stdout i SHA efectiu. En detectar divergència entre fonts, repetir les set assercions.

**Lliurament:** PR #934 en DRAFT, independent de #837, #859 i #902; cap fusió ni activació.
