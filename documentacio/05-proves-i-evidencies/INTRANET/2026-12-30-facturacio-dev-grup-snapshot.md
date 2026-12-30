# 30/12/2026 · Reprova DEV FAC-036, WEB i PAY

Encàrrec de Meriem: revisar el desplegament i corregir incidències pendents amb els flags actuals, en transitori. Aplicació de [DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01](../../../00-control/01-governanca/DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01.md), [DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01](../../../00-control/01-governanca/DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01.md) i el precedent [DEC-UC091-TRANSACCIO-CONTEXT-WEB-2026-11-16-01](../../../00-control/01-governanca/DEC-UC091-TRANSACCIO-CONTEXT-WEB-2026-11-16-01.md). No és una nova regla de negoci ni una autorització d'emissió.

## Verificació al hosting abans de la correcció

- FAC-036: GET correcte, una cerca amb tres filtres. IDPAG de prova 3000049 apareix a pendents i cobraments existents (56 EUR, 10 cobrats, 46 pendents); 3000045 apareix a totes les inscripcions i queda exclosa del filtre de cobraments (0 compres). PACK 3000041 surt a totes.
- GRUP 3000045: tres participants de 117 EUR, total 351 EUR, cap cobrament, província Girona. A la proposta els preus i IVA continuen «Per validar» i la previsualització retorna HTTP 503; refs PAY 0703d758f3ed2c9b i INTRA 0c879c8a0902e5af. Correlació del log PHP sol·licitada, no aportada encara. No s'ha emès ni intentat repetir cap emissió.
- PACK 3000041: previsualització SIF real correcta, Girona, dos conceptes de 90 EUR, descompte de −45 EUR, base/total 135 EUR, IVA 0, regim EXEMPT E1. Resum i PDF de mostra preparats pel SIF; sense emissió ni QR/número fiscal. Mateix shell i pas de revisió.
- WEB DEV: GET del formulari CURS Microhabilitats Comunicatives correcte (anterior 503 ja no reproduït). Selecció d'edició febrer 2027, base 70 EUR amb descompte pendent de verificar; CP 17486 habilita població. Catàleg i formulari PACK Activitats Competencials/Microhabilitats correctes, 140 EUR → 105 EUR. No es va enviar el formulari ni crear inscripció; alta, confirmació fiscal i callback Redsys no acreditats. Accés públic a GRUP no localitzat en la pàgina informativa de descomptes.
- PAY DEV: navegador no pot obrir directament el recurs comú /js1619773569/prisma-fiscal-province.js (ERR_BLOCKED_BY_CLIENT / política del navegador); no és una prova de 404 ni de l'estat del servidor i no s'ha intentat eludir el bloqueig. En main, miralls JS WEB/PAY/INTRA idèntics, template GRUP i JS GRUP WEB/PAY idèntics; SHA-256 dels tres assets coincideixen amb manifest privat i allowlist vigent. No hi ha enllaç de pagament QA actiu verificat en aquesta prova.

## Defecte de codi i correcció

`ManualInvoiceOriginalPricingReader` iniciava una transacció PDO ordinària per GRUP i cridava `Uc091FrozenGroupQuoteReader::readCommercial()`. Aquest lector requereix `performance_schema.events_transactions_current` i SELECT FOR SHARE, que poden ser denegats en una connexió de lectura dedicada. El mateix problema de permisos ja va motivar el context gestionat UC091 i existeix un propietari RR READ ONLY en el lector per UC004 DEV.

Reutilitzar aquest propietari en les dues entrades de lectura de preu original GRUP DEV, amb la mateixa connexió autenticada, identitat de sessió, InnoDB, RR READ ONLY, rollback i verificació de l'oferta acceptada. Es mantenen la rerelectura de membres, la prova de família/operació canònica, hash de l'oferta, descomptes i conciliació de cèntims; el circuit de cobrament/ALTA, la resta d'entorns i PACK/CURS no es modifiquen. No afegir privilegis, no consultar preus actuals com a fallback, no capturar una denegació com a evidència vàlida, no afegir gates.

## Proves locals

- PHP WASM + PDO fixture: nou cas simula MySQL 1142 sobre performance_schema; codi previ 46 PASS / 7 FAIL, corregit 53 PASS / 0 FAIL. Exercita el lector original real (preview i lectura sota transacció SIF), tres membres, brut 120, descompte 20 i net 100 per membre, no autoritat econòmica, rollback WEB i transacció SIF intacta. Rebutja oferta absent, motor no InnoDB, altra BD, connexió persistent i divergència de preu; PRE manté frontera anterior.
- Projecció de preu original i descomptes PASS; PHP lint 3 fitxers PASS. Node: 52 prefixos i nou assets comprovats en còpia de la revisió anterior, tres filtres, paritat FAC036, revisió final, canvi de pagador/invalidació, UC014 i UC088 (34/34) PASS. Els tres miralls/manifest/allowlist es contrasten amb main actual.
- No MySQL real ni SMTP/AEAT, emissió definitiva, cobrament o callback durant aquesta revisió. No phpMyAdmin ni SQL executat al hosting, cap flag activat, cap DDL. El defecte es demostra al codi i la regressió local; no es declara resolta la incidència concreta de DEV fins a contrastar el log i reprovar després de FTP.

## Desplegament i següent prova

PAY DEV, sota el directori privat `htdocs/src/Repository/` (segons DocumentRoot htdocs/public): pujar `sif/src/Repository/ManualInvoiceOriginalPricingReader.php` i `sif/src/Repository/Uc091FrozenGroupQuoteReader.php` (segon només aclariment de contracte). No penjar les proves al servidor. Mantenir els flags i el mode transitori; tornar a consultar la mateixa inscripció GRUP i previsualitzar-la. Si encara retorna 503, correlacionar el log PAY amb la nova referència per aïllar el següent bloqueig. No reemetre factures ja creades. Prova real WEB/PAY de confirmació requereix recorregut QA actiu i verificació de resultat del SIF.

**Estats:** codi i proves preparats per integrar; verificació hosting parcial anterior a la correcció; fitxers nous pendents de FTP. NO GO E2E/producció.
