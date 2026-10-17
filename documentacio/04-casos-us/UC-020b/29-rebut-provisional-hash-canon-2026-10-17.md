# UC-020b — Contracte SHA de rebut provisional abans de SIF

**Data:** 17/10/2026. **PR:** #973 DRAFT. **Main revisat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

El servei pur `SensitiveDiscountPendingReceiptIntegrity::assertMatches` recull en un únic contracte la serialització de `Uc107EnrollmentMutex::lockName` (acadèmic WEB) i la de `UC020bPendingEnrollmentWriter` (SHA256 de la cotització). `SensitiveDiscountPendingCommercialStager` invoca aquest servei després de confirmar els imports decimals WEB i **abans** de la seva transacció INSERT de `commercial_operation` i beneficiari.

Verifica request hash, DNI/curs/any/edició/tipus, forma decimal exacta, `ACADEMIC_KEY` i `QUOTE_FINGERPRINT` amb `hash_equals`. Rebutja claus formalment vàlides però diferents, categoria alterada, dades acadèmiques amb collation ambigua, imports modificats, precisió canviada i absència de claus. Només torna els dos hashes esperats; mai inclou DNI, nom, correu ni categoria pública al resultat.

**Proves realment executades en PHP 8.4.24:** `sif/tests/run-uc020b-pending-receipt-integrity-pure.php`, **33 PASS / 0 FAIL**, `php -l` de classe i runner **2 PASS / 0 FAIL**. Hash Git del servei `8e3db172b29df698c08ef600939259bc2997d59b` i runner `79c0bc1792536557648c5f618016bf6529173bb0`: coincidents amb els fitxers executats. El runner calcula independentment les dues canonitzacions WEB, comprova els quatre tipus i les alteracions adversàries.

**No executat ni inferit:** tota la suite FakePDO del SIF, MySQL/InnoDB, HMAC real, permisos, HTTP, formulari en navegador, Redsys, AEAT i DDL. El servei només verifica integritat; **no** autentica un usuari, no aprova el descompte ni habilita pagaments. També es mantenen les negatives de classificació facturable al mateix stager.

**Estat:** codi nou en branca, parcial/NO-GO del recorregut integral UC-020b fins a la integració segura dels fronts #958/#972/#996 i decisions pendents.
