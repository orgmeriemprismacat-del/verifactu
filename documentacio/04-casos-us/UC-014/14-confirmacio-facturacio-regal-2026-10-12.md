# UC-017 / UC-014 — Confirmació fiscal del regal abans de Redsys

**Data:** 12/10/2026.  
**Decisió funcional aprovada:** `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`.  
**Font de veritat:** `00-control/01-governanca/registre-decisions.md` a `main`; decisió inicial a #713.  
**Dependència d'implementació:** PR #743 (validador canònic i sessió fiscal del CURS).  
**Estat:** Codi preparat en branca de REGAL, **NO-GO**, sense fusió, proves reals ni desplegament. No considerar completada tota la decisió.

## Comportament preparat sota el flag de tall REGAL SIF

1. `web/PagamentRegalAutomatic.php`, només quan `SIF_REDSYS_GIFT_CUTOVER_ENABLED=1`, exigeix `SIF_GIFT_CHECKOUT_URL` exacte `https://pay-{entorn}.prisma.cat/confirmarFacturacioRegal/`; no redirigeix l'usuari al handler d'intents legacy.
2. `GiftCheckoutToken.php` és el token HMAC de l'ID del regal. WEB i PAY han de tenir **el mateix secret per entorn** `SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET`; es preserva el nom antic `UC017_GIFT_CHECKOUT_HMAC_SECRET` com a fallback de compatibilitat. No publicar secrets.
3. `pagina_confirmar_facturacio_regal.php` carrega ID, import, codi, nom, NIF, adreça i correu a `regal` via `GiftBillingScopeReader` (servidor): mostra una pàgina per revisar i **editar** el destinatari fiscal. El codi del regal no surt al HTML; s'enllaça amb `code_sha256`.
4. `GiftBillingConfirmation` manté pagador declarat i destinatari fiscal **separats**, amb sessió HttpOnly+Secure+SameSite Strict, CSRF, nonce, TTL i identitat gift ID + import + fingerprint del codi. Confirmar no cobra ni crea factura ni intenció.
5. `pagina_efectuar_pagament_regal_sif.php` requereix nonce de confirmació i rellegeix `regal` abans de demanar intenció a SIF. El `SifRedsysGiftIntentClient` envia POST intern signat HMAC amb `billing_confirmation`.
6. `sif/public/api/redsys/gift-intent.php` **rebutja peticions sense confirmació**; `GiftBillingConfirmationPolicy` compara la identitat de regal, import i codi amb el snapshot de BD autoritatiu.
7. `RedsysGiftPaymentIntentService` congela `confirmed_billing`, `declared_payer`, `billing_confirmed_at` i `confirmed_gift_scope`. Reintents només si tot coincideix amb el snapshot anterior; preserva el timestamp original del primer intent.
8. `GiftPurchaseCommercialStager` utilitza el pagador declarat a PAY quan hi ha confirmació i conserva l'origen en la part econòmica, amb verificació d'identitat, import i procedència en els replays. **No** identifica això com una verificació bancària del titular real.
9. `LegacyGiftInvoicePayloadBuilder` factura sobre `confirmed_billing` quan existeix, sense reescriure el comprador comercial ni el destinatari del regal. Per la via antiga sense aquest camp manté el comportament legacy.
10. Per al nou intent, PAY genera el formulari Redsys V2 `HMAC_SHA512_V2` amb el `DS_ORDER` i import **retornats pel SIF**, MerchantURL canònica `/api/redsys/callback.php` i destinació Redsys en allowlist. La pàgina de retorn no valida el cobrament.
11. Sota tall SIF, `pagina_efectuar_pagament_regal_automatic.php` retorna **410**, impedint que un POST directe generi un segon pagament legacy. El handler de callbacks antics es conserva per a conciliació de pagaments V1 en trànsit.

## Proves, release i configuració

- `sif/tests/Unit/GiftBillingConfirmationPolicyTest.php`: regal incorrecte, import o code hash alterat, pagador separat i replay fiscal.
- `sif/tests/Integration/RedsysGiftPaymentIntentServiceTest.php`: snapshot confirmat, part econòmica del pagador, idempotència, canvi de factura i ordre.
- `sif/tests/Integration/LegacyGiftInvoicePayloadBuilderTest.php`: receptor fiscal diferent del comprador antic.
- `web/tests/uc017_gift_billing_confirmation_test.php`: token, CSRF, import, nonce, pagador separat.
- `web/tests/uc017_gift_billing_wiring_test.cjs`: rutes, PAY, client, API, SIF, factura i manifest.
- `sif/tests/run-pay-domain-tests.php`: afegeix prova pura de política fiscal.
- `sif/config/pay-domain-deployment.json` i `sif/config/pay-web-dependencies.json` inclouen les noves fonts per FTP.
- Plantilles `sif/config/environments/*runtime-secrets.example.ini`: ruta de confirmació, clau privada única per entorn i flag de tall desactivat per defecte.
- **Revisió estàtica sobre fonts del repositori: 34/34 comprovacions conformes.** No equival a executar les suites ni a validar que el desplegament conté els fitxers exactes.

## PENDENT de verificar i NO-GO

1. Executar `php -l` i les suites PHP/Node amb entorn local/CI que funcioni; provar SIF MySQL, intents, concurrència, replays, callback, worker, conciliació de pagament, PDF/QR i AEAT amb dades sintètiques.
2. Validar el cicle econòmic: factura del comprador, pagador declarat, propietari real dels fons, dret regal, emissió i ús posterior del regal. El camp de pagador declarat és **dada del formulari**, no titularitat bancària acreditada.
3. Confirmar fiscalment la possibilitat de canviar el destinatari en un regal ja registrat, factures vinculades prèvies i conservació de dades davant rectificatives.
4. Verificar la convivència entre callbacks legacy V1 en drenatge i nou callback SIF V2; mai substituir la liquidació pel retorn del navegador.
5. Comprovar `SIF_GIFT_CHECKOUT_URL`, HMAC compartit **WEB/PAY**, configuració PAY de merchant/terminal/secret, TLS, permisos i origen. Sense aquests elements, el nou flux s'ha de bloquejar.
6. Proves d'URLs/CSRF cross-subdomini WEB→PAY, cookies, POST directe, doble clic, expiració, token modificat, `REVIEW`, callback tardà, baixa/compensació i fallada entre preparació d'intent i Redsys.
7. **PACK, TALLER i el legacy 0/0 no queden resolts aquí.** La confirmació online no s'imposa a una transferència manual.

**Desplegament:** no fet. La responsable disposa d'accés **FTP**, sense Bash remot. WEB-DEV/PAY-DEV/`sif_dev` no acrediten encara les dades ni la release necessàries per fer E2E. No activar cap tall en PRE/PROD.

**Estats diferenciats:** DECISIÓ APROVADA I DOCUMENTADA A MAIN / CODI EN BRANCA / SUITES ESCRITES / PROVES REALS NO ACREDITADES / NO FUSIONAT / NO DESPLEGAT / NO-GO.

## Consolidació #761 + #767 sobre main (12/10/2026)

- Implementació principal recuperada de #761: confirmació editable, HMAC PAY/SIF, pagador declarat, scope amb hash de codi, integracions, proves i plantilla TEST.
- Proteccions incorporades des de #767: exigir SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1 juntament amb el tall SIF abans d'obrir/confirmar el circuit o crear l'intent; rebutjar secrets d'exemple. Un FACT_REL no buit (diferent de 0) impedeix crear un altre checkout.
- Manifest reconciliat amb main: les dues pàgines públiques pertanyen a webFiles; els helpers i client a webRuntimeFiles. Fonts principals de main preservades sense fusió a cegues.
- Branca actual: feat/uc014-billing-gift-consolidated-20261012. Encara NO-GO: proves PHP/Node/MySQL/Redsys/PDF/AEAT i desplegament FTP no acreditats. Els pagadors declarats no són titulars bancaris verificats.
- #761 i #767 només es poden tancar com a substituïdes un cop integrada la PR consolidada i comprovada la traçabilitat.

## Addenda 12/10/2026 — guàrdies de cobrament i precisió

Després de consolidar #761/#767 a #777 i incorporar `main` amb la PR #783, es mantenen les proteccions de confirmació fiscal REGAL i s'afegeixen correccions explícites:

1. **Import canònic del regal:** `LegacyGiftSnapshotRepository` i `GiftPurchaseCommercialStager` utilitzen `DecimalAmount` (cèntims enters), rebutgen subcèntims, notació científica, comes, imports negatius/zero i tipus `float` que no acrediten la precisió d'origen. No arrodonir per intentar autoritzar el cobrament.
2. **Guàrdia de factura existent:** `RedsysGiftPaymentIntentService` impedeix crear un nou intent quan `regal.FACT_REL` és qualsevol valor no buit diferent del literal `0`, incloent valors negatius i no numèrics. La situació requereix conciliació manual, no una segona factura/càrrec.
3. **Proves de regressió:** `sif/tests/Unit/GiftSourceBoundaryTest.php` (sense MySQL) s'ha incorporat a `sif/tests/run-pay-domain-tests.php`; `sif/tests/Integration/RedsysGiftPaymentIntentServiceTest.php` prova els rebuigs de `FACT_REL` i la precisió monetària. Els tests han estat **afegits, no acreditats com a PASS**.
4. **CI:** els checks de GitHub Actions del head anterior mostraven fallada immediata, sense passos retornats en consultes de jobs; no atribuir-ho al codi sense logs. Diagnòstic de runner/infraestructura i proves executables pendents.
5. **Integració:** reconciliada la branca #777 amb `main` després de #783 sense sobreescriure els seus canvis monetaris; sense desplegament ni flags activats.
6. **GO:** continuen pendents la validació fiscal real del destinatari de REGAL, el pagador declarat versus titularitat dels fons, les dades reals WEB/PAY/SIF, proves PHP, MySQL, Redsys V1/V2, doble clic/replay, callback, PDF/QR i AEAT. Tota l'activació PRE/PROD continua **NO-GO**.

La confirmació editable només pot validar una **intenció futura**. No reescriu una factura ja emesa, no prova la titularitat de la targeta i no autoritza per ella sola una segona liquidació.


## Addenda de tancament de frontera REGAL — 12/10/2026

Aquesta addenda continua la correcció de la PR **#777** sobre `main` després de les integracions #783 (precisió fiscal) i el nou enduriment TALLER. **No és un GO ni un desplegament.**

- **Confirmació immutable al navegador:** `GiftBillingConfirmation::confirm()` consumeix el CSRF després de validar-lo amb sessió tancada de forma segura; el mateix POST no pot reescriure `billing`, `payer`, `confirmed_at` ni el nonce. Un nou inici de checkout encara és possible, però el SIF rebutja canvis de snapshot quan ja hi ha un `DS_ORDER` pendent.
- **Cèntims exactes WEB/PAY/SIF:** `GiftBillingScopeReader::canonicalAmount()` no transforma comes a punts ni accepta `float`, notació científica, valors amb més de dos decimals o zero. Canonitza zeros inicials i decimals vàlids de la mateixa manera que `DecimalAmount` al SIF. `LegacyGiftInvoicePayloadBuilder::money()` tampoc arrodoneix.
- **Fail-closed intern:** `RedsysGiftPaymentIntentService::create()` rebutja una intenció sense `billing_confirmation` si `SIF_REDSYS_GIFT_CUTOVER_ENABLED=1`, fins i tot quan s'invoca directament fora de `gift-intent.php`. Quan el tall és `0`, no s'alteren les vies de compatibilitat històrica; cap activació automàtica.
- **Regressions afegides:** `web/tests/uc017_gift_billing_confirmation_test.php` comprova reús de CSRF, recipient immutable i imports PAY exactes; `sif/tests/Unit/GiftSourceBoundaryTest.php` comprova import fiscal en builder i source; `sif/tests/Integration/RedsysGiftPaymentIntentServiceTest.php` comprova que el servei exigeix confirmació sota cutover.
- **Evidència actual:** comprovacions estructurals del codi conformes. **No** declarar `php -l`, suites PHP/Node/MySQL, navegador, Redsys, PDF/QR o AEAT com a PASS fins que s'executin i s'obtinguin els resultats. Incidència CI [#793](https://github.com/orgmeriemprismacat-del/verifactu/issues/793).
- **Criteri de fusió/activació:** mantenir #777 en DRAFT i flags a `0` fins resoldre la CI, validar el criteri fiscal comprador/recipient, configurar secrets per entorn i provar WEB→PAY→SIF→Redsys V2/callback/worker/factura amb reintents i drenatge V1.

No confondre `mergeable=true` amb codi provat ni amb autorització per cobrar. La confirmació del destinatari fiscal no acredita la titularitat real de la targeta.


## Política de fases d'integració i comprovacions — 12/10/2026

Decisió operativa expressa de la responsable del projecte:

- **Fase 1, ara:** completar i integrar el codi de la confirmació fiscal REGAL a `main` amb el nou circuit desactivat, rutes i dependències preservades, sense desplegar ni iniciar cobraments SIF de REGAL. La impossibilitat de fer proves d'entorn abans de pujar el codi no bloqueja per si mateixa la fusió del codi preparatori.
- **Fase 2, després de pujar la release via FTP:** comprovacions de configuració privada (HMAC compartit WEB/PAY, API interna, callback, Redsys, extensió PHP, permisos, BD), rutes PAY i formulari editable amb navegador, bloqueig del salt directe i de la ruta legacy, CSRF, sessió, expiració i dos navegadors/pestanyes.
- **Fase 3, proves funcionals reals:** WEB→PAY→SIF→Redsys sandbox→callback signat→worker→registre de pagament i factura→PDF/QR→AEAT test; idempotència, replays, notificació duplicada, factura prèvia, titular fiscal diferent de qui paga, retorn d'error, REVIEWS, callbacks V1 pendents i conciliació.
- **Fase 4, GO operatiu:** revisar resultats i documentar evidències abans de canviar explícitament les claus `SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED` i `SIF_REDSYS_GIFT_CUTOVER_ENABLED`; cap flag pot activar-se com a conseqüència d'una fusió.
- **Distinció d'estats:** `INTEGRAT A MAIN` no significa `PROVAT` ni `DESPLEGAT`. Els errors de GitHub Actions consten a #793 com a incidència transversal independent; no declarar PASS ni falsejar evidències.

Els apartats històrics d'aquest document marcats `NO-GO` fan referència al desplegament/activació i a la manca de proves executades; aquesta addenda estableix la nova seqüència d'integració de codi abans del FTP.


## Addenda d'auditoria de preparació FTP (12/10/2026)

Després del merge de #777 s'han identificat i corregit, abans del FTP, dues plantilles antigues de PAY que encara indicaven `SIF_GIFT_CHECKOUT_URL` cap a l'endpoint de pagament legacy. Els exemples DEV/PRE ara apunten a `/confirmarFacturacioRegal/` i mantenen `SIF_REDSYS_GIFT_CUTOVER_ENABLED=0` i `SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=0`. La clau de checkout WEB/PAY només és un placeholder i s'ha de configurar a les variables privades reals de cada entorn. **No copiar sobre l'INI privat existent sense conciliació.**

El client PAY→SIF deixa de convertir imports amb coma en imports amb punt. La pantalla de pagament torna a validar la quantitat signada i la seva igualtat exacta amb l'import autoritatiu abans de construir els paràmetres Redsys. S'afegeix regressió estàtica per evitar reintroduir les URL legacy o activar accidentalment flags d'exemple.

Estat: **codi preparatori**, sense pujada FTP, sense comprovació de navegador, MySQL, callback Redsys, PDF/QR ni AEAT. L'activació es decidirà amb proves reals posteriors al FTP.
