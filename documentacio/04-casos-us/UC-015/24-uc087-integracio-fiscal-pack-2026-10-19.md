# UC-015 / UC-087 — consolidació fiscal PACK del 19/10/2026

**Estat: IMPLEMENTAT EN BRANCA #1006 / NO INTEGRAT A MAIN / NO PROVAT NATIVAMENT / NO DESPLEGAT.** Base principal contrastada: main 2e896a69ed75921cf65d157b1264f8590341eec5. Font propietària de pantalla #945, HEAD 23902df5ad53ba7a24cdbb60f2a638305459caaf, blob daa7bdfb8f7c3777da582cc6c270361de382e48f. Branca PACK #1006 iniciada per aquesta conciliació a 28e236bfa70359691fd664d2da8196ad9a838f68.

## Decisió i abast

DEC-UC087-DADES-FACTURACIO-2026-10-16-01, DEC-UC128-MINIM-2026-10-16-01 i DEC-PAY-BILLING-CONFIRM-2026-10-12-01. El país postal ES és editable i independent del tipus de document; el pagador declarat no és el receptor fiscal. IDOtro continua OFF; no s'han aprovat tipus internacionals ni multireceptor. La longitud de NombreRazon fiscal AEAT és de 120 caràcters Unicode, separada dels 150 del nom del pagador declarat.

## Promoció selectiva executable a la branca propietària

- web/pagina_confirmar_facturacio_pack.php: del candidat #945, ara blob 7509c012d0391acb295c96a947b8bbd811f8158d, amb POST tipat id_type/id_country, resum i selector escapats, recuperació editable 422, declaració explícita del helper i maxlength 120 per al nom fiscal.
- web/inc/PackBillingConfirmation.php: blob 7ae552373cf04f981f6d4a3782d21846d178e9d5; conserva el guard CSRF/scope per IDPAG i la revocació del nonce prèvia a normalitzar, afegeix la validació server-side de 120 Unicode després del CSRF.
- web/inc/CourseBillingConfirmation.php: actualitzat byte-a-byte des del main post #1160, blob 536cd1d63a32a5682fde8887bd900735866190a7.
- web/inc/FiscalRecipientIdentification.php i tres còpies WEB de UC087 (FiscalRecipientIdentificationBoundary, AeatRecipientCountryCatalog, SifException): copiats exactament del main, blobs 2e052b4e5317d9d677f5b82fa99720d3ed908dc0, 18baaabd999c65a31ad5f10d9cb248bd982a3b3b, 9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180 i 666b776e462322f5112b52908a178e9a026cc979.
- sif/src/Service/CourseBillingConfirmationPolicy.php: revalidació signada normalitzadora de main byte-a-byte, blob e648ec6c54c94e5810fbf4bb643f94fb985dd0b9, utilitzada per PackBillingConfirmationPolicy.
- sif/config/pay-domain-deployment.json i sif/config/pay-web-dependencies.json: quatre helpers UC087 nous inclosos selectivament, respectant les entrades PACK antigues. Blobs 98caac68a1eb3a649fa3cabed8da844379144e67 i 710cbd52c4cb274d137d7850b7d6404d41512142.
- Proves noves/ampliades: web/tests/uc015_pack_billing_confirmation_test.php amb 120/121 Unicode, NIF espanyol de domicili FR, IDOtro OFF i invalidació de nonce (blob 905c4954eccba45fcc733ea8a0901c0535639b7e); nou web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs amb 8 contractes estàtics (blob 9b5a63267b2cb0aa29a39f64c1bae58b0ba36451).

## Segon guard: recepció signada SIF del PACK

S'ha reforçat la mateixa PR propietària en sif/src/Service/PackBillingConfirmationPolicy.php, blob 6855ab924046afc4534f1f8bbf8898989e210b9a: després de normalitzar la confirmació signada amb CourseBillingConfirmationPolicy, compta el nom del receptor fiscal en Unicode i rebutja més de 120 (422) **abans de validar/completar el snapshot PACK**, independentment de la pantalla PAY. No restringeix el nom del pagador declarat i no activa IDOtro.

Runner pur nou sif/tests/run-uc087-pack-signed-boundary-no-db.php, blob 52cd0284e1c5a2f8f7d9f059decb87d8604f69f2: dos valors vàlids de 120 (ASCII i Unicode), dos rebutjos de 121, NIF espanyol amb domicili FR, i IDOtro OFF que ha de produir 409. Aquestes 6 assercions estan **PREPARADES, NO EXECUTADES**; el test simula el flag OFF amb restauració de l'entorn del procés només per a la fixture. S'han contrastat estàticament 14 condicions addicionals, 14/14 PASS ESTÀTICS. No confondre-les amb proves natives.

## Resultats i NO-GO

Inspecció de continguts i ordre de codi feta: **19/19 controls ESTÀTICS PASS**. Cap PHP, Node, MySQL, Redsys, AEAT, HTTP, navegador ni E2E executat. Els 19 controls NO demostren un checkout funcional.

El diff de GitHub entre #1006 i main és DIVERGENT: **27 commits ahead / 302 commits behind**, i GitHub informa **mergeable=false** al tall revisat. La branca #1006 és anterior a main i el seu manifest SIF conserva 956 fitxers contra 964 a main. NO copiar main en bloc ni declarar la release actualitzada; cal reconciliar els deltes i repetir la inspecció de dependències. Les proves de dos IDPAG i revocació de nonce, les validacions fiscals signades, el cobrament Redsys i la custòdia continuen pendents. El cas de diversos receptors amb un càrrec correspon a #856 i decisió fiscal pendent.

La PR #1179 manté independent la implementació de guards centrals UC087; no s'ha duplicat el runtime fiscal. Cap merge, desplegament, DDL, FTP, secret o activació de flag. Seguiment d'entorn a issue #1150.
