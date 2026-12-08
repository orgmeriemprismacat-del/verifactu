# UC-017 / #2137 — Pagament fresh amb comprador fiscal

Candidata en branca, no merge ni desplegament. Es manté #2015/#2019 i els flags actuals. Captura inicial de província i classificació fiscal explícita del mateix document; dades de domicili llegides de WEB; migració JSON additiva sense backfill. DNI/NIE espanyol és NIF; IDOtro no s'infereix ni s'activa. Un comprador sense classificació fiscal queda exclòs del circuit automàtic, sense crear intent; la recuperació segueix el circuit OTP. El router comprova la sessió fresh abans de la ruta SIF; el receptor surt de la fila regal i es verifica contra el comprador autenticat. El contracte signat i la congelació SIF es mantenen. L'OTP manté la confirmació manual. No es canvien flags, secrets, DDL efectiu, FTP o PROD.

Pendent abans d'integrar: revisar UX i classificació estrangera amb #2134, compatibilitat de formularis antics, proves PHP i contractes existents, verificar migració WEB en DEV/PRE i acceptació HTTP amb sessió nova/caducada, URL directa/copied, POST manipulat, OTP, pagat, pendent/incert, reintents, callback independent de sessió i SMTP/Redsys TEST. No declarar GO.

## Continuació
- Reutilització del validador fiscal i de pagador de CURS abans de l'INSERT de noves reserves elegibles; no es relaxa IDOtro. Si no està classificat o el gate retorna revisió requerida, no hi ha emissió fresh; la reserva comercial continua i l'error de PAY indica recuperació OTP/contacte, sense crear intent.
- Origen null només amb Fetch Metadata same-origin/navigate/document, com CURS. Lectura mysqli amb comprovació explícita de resultats i tancament segur.
- Replay històric sense enriquir metadades ni emetre ticket; rebuig de POST antic si intentava ometre metadades ja desades. No es canvien claus UC107, ni els consumidors de #2134.
- Preflight WEB només lectura, sense PII. Migració no executada. Tests de contracte preparats; no es pressuposa execució nativa ni acceptació d'entorn.

## Evidència executada en aquesta continuació

HEAD de codi: `8f8417ad0c296d358e0352569d4ed7940604d1b8`. PHP 8.4.24 CLI: **24/24** assercions del runner aïllat `web/tests/uc017_gift_fresh_buyer_no_db.php`, blob Git `45364a87912af9dce792661f72505b4bb9200179`, idèntic al repositori. Mètodes de producció extrets literalment, verificats SHA-256: GiftBillingScopeReader (buyerFiscalMetadata + validateReservationBilling) `302cdad18aa2c0ee8c7a29414d5425970292fc55eba26d5341deebca13a4f830`; GiftBillingConfirmation (forFreshBuyer + assertGift) `d51fa34bf6e9f871316388cf8f2f65f1e7d725b7a61d9d99958d3f4992cf9a86`. Lint PHP dels dos fragments i runner PASS. Token i normalització fiscal simulats. **6/6** comprovacions natives del helper real d'Origin de CURS (fragment SHA-256 `f8e6e5145f41e48ad9d2e3d5dc221d36810e27768ac55f0f5bf2f3f76143e00e`). Parseig JS i 20/20/20 placeholders/tipus/valors INSERT PASS. Nou parells WEB/PAY amb blob idèntic; 8 hashes de fitxers modificats verificats contra manifest. No es declara execució del checkout complet, ni prova del validador fiscal real, ni prova HTTP. La xifra anterior de 20/20 es reemplaça per aquesta evidència verificable.

PR mergeable a main d64f092a, encara draft, sense estats CI retornats. Pendent: execució completa de les suites existents; migració i proves reals en WEB DEV/PRE; no activar IDOtro ni els flags, no GO ni merge.

## Revisió de continuació — elegibilitat del ticket fresh

La reserva nova sense classificació fiscal o amb IDOtro bloquejat podia emetre igualment un ticket fresh i acabar en 409 quan es premia pagar. Es conserva la reserva però ara només s'emet el ticket si el validador fiscal real retorna elegibilitat positiva; la resta conserva la recuperació amb OTP. WEB i PAY actualitzats amb el mateix contingut i manifest. Afegit runner `web/tests/uc017_gift_fresh_buyer_real_validators_no_db.php` amb token i validadors de producció, sense base de dades; execució pendent. Les 14 execucions de GitHub Actions del HEAD 49d1831 consten com a fallides; els logs consultats no estan disponibles (404). No s'assumeix la causa ni es declara GO. Preflight/migracions i proves integrals pendents; no canvis a flags ni desplegament.
