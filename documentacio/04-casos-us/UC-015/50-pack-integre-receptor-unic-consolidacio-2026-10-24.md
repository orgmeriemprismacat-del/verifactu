# UC-015 · Consolidació selectiva del PACK íntegre amb un receptor fiscal (24/10/2026)

**Data de tall:** 24/10/2026. **Base exacta:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`.  
**Branca d'integració:** `integration/uc015-pack-full-single-recipient-20261024`.  
**Estat:** codi candidat publicat, **NO MERGED / NO DEPLOY / NO GO fiscal o E2E**. No s'ha executat FTP, SQL de migració, flags, Redsys, SMTP ni AEAT.

## 1. Decisions vigents i variant tancada al desenvolupament

S'han contrastat `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/config/ENVIRONMENTS.md`, `00-control/01-governanca/registre-decisions.md`, el protocol de decisions, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md`, i **`DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md`**.

**Subcas objectiu:** `IDPAG` PACK, 2..2000 inscripcions amb snapshot comercial consistent, un receptor fiscal autoritzat i confirmat al checkout, saldo anterior zero en el lector WEB, cobrament Redsys per l'import íntegre pendent, amb un únic `DS_ORDER` i `UUID_PAYMENT` de CHARGE. Les dades fiscals confirmades són una responsabilitat PAY/SIF, no un `$_POST` bancari lliure.

**SUPERADA PER** DEC-UC088 la interpretació antiga de múltiples receptors fiscals per un únic pagament. **SUPERADA PER** DEC-INT-PACK-GRUP la factura única universal sense mirar cobertures. En aquest lot es manté **explícitament el subcas legítim de receptor únic i import complet**, no es reactiva el circuit fiscal antic de pagament mixt ni es pretén habilitar-lo amb els flags actuals.

### No cobert per aquest lot

- PACK parcial, fraccions successives, cobrament mixt contra factures prèvies, comprovació fiscal de múltiples receptors, selecció per receptor i liquidació separada: propietat dels fronts #1006/#856/#1099 i UC-088. No portar cap executor N receptors / 1 CHARGE.
- Reutilització d'intents amb deute històric no acreditat, problemes de ledger/BD, restitucions i classificació de tercers: fail-closed i REVIEW fins a comprovació/validació fiscal.
- Activació de la confirmació fiscal o d'altres flags, missatgeria en entorn, PDF/QR i AEAT: validació posterior, no resultat d'aquest commit.

## 2. Recorregut canònic i recuperació

1. **WEB** `Pack.php`/`InscripcioPack.php` → POST `web/ajax/enviarInscripcioPack.php`. El writer manté el control de mateix origen i la reserva/lock d'`IDPAG`, fa prorrateig exacte mitjançant `PackEnrollmentMoneyAllocator`, empremta `RID/RH1` comuna a tot el lot amb `PackEnrollmentRequestFingerprint`, INSERT i COMMIT de matrícules, i postcommit de correus auxiliars amb `PackEnrollmentPostCommitMailer`. Una excepció o resultat de COMMIT desconegut no ha de convidar a repetir el PACK amb nou `IDPAG`; la recuperació és per identitat/idempotència.
2. **Accés PAY** `web/ajax/mostrar_pagina_pagament_grup_automatic.php` llegeix **una única clau activa** de `params` i rebutja absència o duplicat amb 503, abans de donar per vàlid un bearer gp2/V1. Els tokens històrics no es promouen a noves escriptures fiscals.
3. **Checkout** `PackPaymentGate::assertCanPrepare` rellegeix el conjunt sencer `inscripcions` + curs + PACK i rebutja files duplicades, cardinalitat >2000, metadades RID/RH1 contradictòries, imports no exactes, saldo anterior amb fraccions desactivades o receptors legacy discordants. `PACK_DISCOUNT_PCT` és descriptiu amb 2 decimals; `PACK_DISCOUNT` i `PACK_TOTAL` són els cèntims autoritatius. Cas de regressió: 1000+1000, descompte 0,02 i percentatge 0,00 → 1999,98, sense rebuig fals.
4. **Consentiment i intenció** `web/pagina_confirmar_facturacio_pack.php`, `web/pagina_efectuar_pagament_grup_automatic.php` i `web/inc/SifPaymentIntentClient.php` utilitzen les rutes canòniques existents a `main`. PAY no ha de construir un ordre Redsys fins que el SIF accepti la intenció congelada amb receptor fiscal concordant. Cap ampliació de selectors parcials.
5. **Callback SIF** signat → `redsys_callback_queue` → `sif/scripts/process-redsys-callback-queue.php` → `RedsysPackInvoiceService`. Per al camí històric íntegre, el servei ara rebutja imports amb subcèntims, exponent o `float` sense arrodonir-los. La ruta compartida i el worker conserven les seves guardes; no es modifica el settlement de les altres UC.
6. **Factura / CHARGE / relacions / fons / outbox** mantenen les fronteres transaccionals del SIF. `RedsysPackEvidenceVerifier` ja no arrodoneix imports en comparar evidències persistents; això només certifica la validació numèrica del verificador existent, **no** certifica fraccions, nova factura per romanent ni pagament real.
7. **Retorn del navegador** `web/respostaPagamentPack.php` i lector d'estat signat: consulta, no liquidació. Si el worker, sync legacy o correu fallen després del cobrament, mai crear un segon CHARGE o F1 a partir del GET.

### Errors esperats

- POST/origen o identitat no autoritzats: 403/409; mètode incorrecte: 405.
- Clau PAY absent, amb valor buit o duplicada: 503. Token invàlid: 400.
- Snapshot truncat, ordinals o RID/RH1 discrepants, import de subcèntims, receptor incompatible, pagament previ sense cobertura autoritzada: **rebuig abans de crear un nou intent**.
- Callback signat duplicat o retardat: conciliació idempotent/revisió; no nou moviment automàtic.
- Correu postcommit fallit, COMMIT incert o resultat fiscal no concordant: REVIEW/recuperació per identitat persistent, no repetició manual cega.

## 3. Promoció i procedència, per SHA / owner

| Fitxer o família | Procedència exacta en branca propietària | Acció d'aquesta candidata |
| --- | --- | --- |
| `web/ajax/enviarInscripcioPack.php`, tres helpers `web/inc/PackEnrollment*`, sis regressions WEB | #1138 `166fe25e6c3c5e9bda888002553b96e7af04bca3`; mateixos blobs ja continguts a #1099 | **Promoció byte-idèntica** des de #1138; sense segon writer |
| `sif/src/Service/RedsysPackInvoiceService.php`, `PackMoneyExactnessTest.php` | #1154 `c2e5204de01de91436bd62b1c931853ae68db204`; mateixos blobs a #1099 | **Promoció byte-idèntica**; no canviar `SharedReceiptWorkerBridge` |
| `web/ajax/mostrar_pagina_pagament_grup_automatic.php`, regressió de la clau | #1161 `1825945aa18d1f6738a190527510fd39c65caba9`; mateixos blobs a #1099 | **Promoció byte-idèntica** i cap reactivació de V1 |
| `sif/src/Service/RedsysPackEvidenceVerifier.php`, regressió decimal | #1286 `a74b4c8908ea50d30f07c229c671f934663a97c9` | **Promoció byte-idèntica** de correcció aïllada |
| `web/inc/PackPaymentGate.php`, tests de fraccions i cardinalitat | #1099 `f05287b257afea0bb4854f8f66803c8380446d44` | **Promoció byte-idèntica**: evita 0,02 € falsos i truncaments, manté els flags OFF |
| `sif/config/pay-domain-deployment.json` | `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` | **Adaptat additivament**: exactament 3 noves dependències WEB-runtime, sense copiar el manifest expansiu #1099 |
| `web/tests/uc015_pack_full_single_recipient_no_db.php` | Nou, basat en l'API canònica de `PackPaymentGate` | Regressió acotada al PACK íntegre, receptor únic i negatives |

**Ja consolidats / preservats:** `web/inc/PackConfirmationToken.php` i `web/templates/inscripcions/enviamentPack.php` coincideixen en bytes amb `codi-drive` al tall auditat, i es mantenen les versions de `main`. `original/` immutable, `codi-drive/` només comparació: cap còpia massiva. La resta del catàleg i les funcions compartides de #1006/#1099 no es declaren reaudidades globalment.

### Matriu de propietaris i no competència

Aquesta branca és una **composició d'integració** (blobs de propietaris), no una nova implementació funcional competidora. No fusionar indiscriminadament #1138/#1154/#1161/#1286 ni #1099 després d'integrar aquesta selecció: comparar i descomptar les rutes ja promocionades. #1006 conserva el retorn i fraccionament pendents; #856 conserva F-01; #1099 conserva el connector compartit i UC-088. Abans de merge comprovar les divergències des del nou HEAD de `main`.

## 4. Proves, fonts i estat

| Tipus | Comprovació | Estat real del lot |
| --- | --- | --- |
| Git / estàtica | Comparar els blobs publicats amb els SHA dels propietaris i `main`; comptar i comparar el manifest | **PASS estàtic de procedència**: 19/19 fitxers importats amb blob exactament igual a l'owner, 0 fitxers canònics compartits substituïts i 0 baixes de les llistes del manifest main. Verificat via arbres GitHub, no execució nativa |
| Estàtica | Comprovar que el writer carrega tres helpers, el gate valida cèntims i la ruta SIF invoca el validador exacte | **PASS estàtic 17/17** comprovacions selectives de contracte, sense execució de PHP |
| Unitari sense BD | `php web/tests/uc015_pack_full_single_recipient_no_db.php` | **NO EXECUTAT al checkout** (repositori privat no clonable al runtime d'aquesta conversa) |
| Altres regressions | `web/tests/uc015_pack_enrollment_money_no_db.php`, `uc015_pack_request_fingerprint_no_db.php`, `uc015_pack_postcommit_mail_no_db.php`, `uc015_pack_fraction_checkout_test.php`, `sif/tests/run-uc015-pack-evidence-decimals-no-db.php`, i test PAY gp2 | **NO EXECUTAT en aquest HEAD** |
| PHP lint / MySQL / SIF | `php -l`, `sif/tests/run-uc015-tests.php`, concurrència, doble callback, full receipt/PDF/QR i worker | **NO EXECUTAT** |
| E2E entorn | WEB-DEV → PAY-DEV → SIF-DEV, Redsys test, SMTP simulat, retorn i reconciliació ledger | **NO EXECUTAT**; no fer sense aprovació operativa |

### Runners locals preparats (NO EXECUTATS)

- Windows: `powershell -ExecutionPolicy Bypass -File scripts/test-uc015-full-single-recipient-no-db.ps1`.
- Unix: `bash scripts/test-uc015-full-single-recipient-no-db.sh`.
- Ambdós revisen la sintaxi dels 8 PHP crítics i executen regressions sense BD; **no són substitut de les proves MySQL, HTTP, callbacks o AEAT**.

### Gates per a una futura acceptació

- Intenció signada, únic receptor confirmat, total en cèntims, signatura i callbacks reals; un i només un CHARGE, factura/factures compatibles, relacions per les N inscripcions, assignacions/fons i un outbox idempotent.
- Repetició del POST, doble callback, fallo entre commit i SMTP, recuperació de COMMIT desconegut, error de DB i d'outbox; ni doble IDPAG, ni pagament, ni F1.
- Verificar dependències i manifest als entorns i assegurar fitxes/permís fiscal; **no** declarar DESPLEGAT per la mera existència de codi Git.

**Estat exacte:** DOCUMENTAT i CODI COMPOST EN BRANCA, no integrat a `main`, **sense proves natives d'aquest HEAD**, no verificat al hosting i no desplegat. Els checks fiscalment delicats segueixen en NO-GO fins a les validacions pertinents.
