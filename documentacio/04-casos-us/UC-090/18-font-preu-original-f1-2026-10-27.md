# UC-090 — Font del preu original F1 per a una factura simple

**27/10/2026 · PR #1295 DRAFT / NO-GO.** Continua la decisió DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.

## Increment implementat

Nou servei de només lectura: sif/src/Service/LateDiscountPostpaymentOriginalInvoiceQuoteReader.php.

Revalida, amb una transacció SIF, el snapshot de la sol·licitud i les seves relacions amb una factura **original F1 emesa, sèrie A**, una única línia fiscal INSCRIPCIO i una única relació ORIGIN. Compara UUID de factura, ID de línia, inscripció d'origen, factura.TOTAL i factura_linia.TOTAL en cèntims exactes (DecimalAmount), sense floats ni preus del catàleg WEB actual. Consulta factura_rectificacio per no partir silenciosament d'una factura ja corregida.

El resultat conté BEFORE_NET_CENTS i ORIGINAL_QUOTE_HASH vinculats a l'expedient, a la factura i a la línia. Manté AFTER_NET_CENTS=null, eligible_discount_verified=false, fiscal_effect_authorized=false, financial_effect_authorized=false. **Aquesta lectura no aprova cap descompte nou ni calcula el saldo liquidable.**

Diverses fraccions del mateix F1 i línia no dupliquen el preu. Davant altres factures, línies de descompte, factures compartides, factures F2, correccions prèvies, relacions absent/alienes o imports poc fiables, el lector exigeix tractament N:M i classificació fiscal; no inventa cap percentatge o net nou.

## Proves locals

PHP CLI 8.4.24 + fake PDO: sif/tests/Unit/LateDiscountPostpaymentOriginalInvoiceQuoteFakePdoTest.php **21 PASS / 0 FAIL**. Cas positiu 100,00 EUR facturats amb fracció de 40 EUR; segona fracció no duplica; hash i fonts, línies estranyes, F2, import amb 3 decimals, factura no emesa, falta de relacions, rectificativa i control de transacció. Dos lints PHP: PASS.

Fonts exactes de GitHub:
- Reader blob: ec5826ef8b3e1e9666f9e1185023b705f49a1e8e
- Test blob: 24b22487c64590394883553bd167b096e63684f2
- Dependència DecimalAmount: 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9

**Fora de prova:** MySQL real, concurrència, permís HTTP, factura amb descomptes previs o N:M, classificació fiscal UC074/005, tarifa retroactiva final, prova privada i diners. Sense merge a main, desplegament, FTP, SQL aplicat, flags, AEAT, correus, banc o crèdits.

## Mancances UC-090

P0-A encara parcial: tenim norma + permís per expedient del dossier 17 i font del preu original F1 simple d'aquest dossier. Falta calcular/confirmar el preu després de la reducció amb una font històrica aprovada, enllaçar la prova privada i exposar l'acció de concessió autenticada. P0-B/C/D/E continuen pendents de guards comercials complets, conciliació liquidable multipagador, fiscalitat i elecció/execució i outbox.
