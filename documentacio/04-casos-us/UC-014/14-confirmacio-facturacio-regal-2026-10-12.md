# UC-014 / UC-017 — Confirmació fiscal del REGAL abans de Redsys

**Data:** 12/10/2026. **Decisió aprovada:** `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` (font canònica `00-control/01-governanca/registre-decisions.md` de main). **Dependència:** #743 (normalització de dades, separació pagador/destinatari fiscal). **Estat:** IMPLEMENTACIÓ EN BRANCA / PROVES REALS PENDENTS / NO-GO / SENSE DESPLEGAMENT.

## Contracte incorporat

- Si `SIF_REDSYS_GIFT_CUTOVER_ENABLED=1` i `SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1`, `web/PagamentRegalAutomatic.php` envia el navegador a la nova ruta PAY POST `/regal/confirmarFacturacio/`. No depèn del destí `SIF_GIFT_CHECKOUT_URL` configurat arbitràriament.
- El formulari PAY carrega el regal des de `regal` pel seu ID obtingut del token HMAC de 30 minuts; mai no accepta l'import del navegador com a autoritat. Si existeix `FACT_REL` facturat, falla. Mostra les dades fiscals inicials del comprador, però són editables abans de confirmar.
- La confirmació és una operació separada del cobrament: `GiftBillingConfirmation` manté sessió HttpOnly/Secure/SameSite=Strict, CSRF, TTL, dades del pagador declarat i nonce del destinatari fiscal. El vincle inclou el token, ID, import i hash del codi de regal; una revisió del codi o import invalida la confirmació.
- `/regal/efectuarPagamentSif/` torna a carregar el regal del servidor i exigeix el nonce coherent **abans** de cridar l'API SIF per intenció. La versió fiscal s'envia per canal intern HMAC, no per paràmetres fiscals modificables del POST. L'URL Redsys queda en allowlist i s'usa HMAC-SHA512-V2.
- `sif/public/api/redsys/gift-intent.php` no autoritza la creació d'intenció sense confirmació o amb tall/drenatge incomplets. `GiftBillingConfirmationPolicy` valida destinatari, pagador declarat, hora, ID del regal i import contra el snapshot autoritatiu de SIF.
- `RedsysGiftPaymentIntentService` congela `confirmed_billing`, `declared_payer`, `billing_confirmed_at` i `confirmed_gift_scope`. Reintents pendents exigeixen exactament els mateixos valors i conserven la marca temporal inicial.
- `LegacyGiftInvoicePayloadBuilder` consumeix el destinatari fiscal del snapshot confirmat al circuit SIF de REGAL. No altera ni força que la persona beneficiària (`DESTI`) sigui el destinatari fiscal.
- En activar el tall SIF, `/regal/efectuarPagament/` (pantalla legacy) retorna 410 i no genera una segona intenció. **La conservació de callbacks legacy per drenatge s'ha de verificar a banda.**

## Configuració privada i FTP

- `GiftCheckoutToken` accepta `UC017_GIFT_CHECKOUT_HMAC_SECRET` (WEB històric) o `SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET` (carregat pel lector INI privat PAY): l'emissor WEB i el verificador PAY **han de compartir la mateixa clau dins de l'entorn**, amb secrets independents a DEV/TEST/PRE/PROD i longitud mínima de 32 caràcters.
- Exemples de configuració de DEV, PRE, PROD actualitzats amb placeholders. **TEST**: actualització de la plantilla no acreditada per bloqueig de l'eina en aquesta sessió; revisar explícitament.
- El manifest `sif/config/pay-domain-deployment.json` i `pay-web-dependencies.json` inclou pàgines PAY, helpers privats i política SIF. Les declaracions no impliquen que estiguin pujats al hosting.
- Accés operatiu al hosting només per FTP; no requerir Bash del servidor.

## Riscos/validacions pendents de GO

1. **Concordança fiscal:** confirmar qui és legalment el destinatari de la factura en compra de regal i els casos CIF/estranger, amb canvi de comprador, escola o empresa, i eventual factura prèvia. Només dades aprovades del comprador fiscal, no de la persona destinatària del regal.
2. **Titularitat dels fons:** `GiftPurchaseCommercialStager` encara utilitza la identitat del comprador històric com a `PAYER` comercial. `declared_payer` arriba al snapshot SIF, però cal validar si el contracte de propietari dels fons/atribució en tots els workers la consumeix correctament. **NO està acreditat**.
3. **E2E:** seqüència web → PAY → SIF → Redsys → callback signat → worker → factura/PDF/QR → AEAT, amb doble clic, replay, expiració, `REVIEW`, reintents, identitats canviades, caiguda i tornada tardana. Cap suite PHP, Node, MySQL ni Redsys real executada en aquesta revisió.
4. **Legacy:** comprovar que la ruta antiga no es pot saltar la confirmació si el tall és actiu i que no es bloqueja la conciliació dels callbacks pendents. No confondre flag OFF amb compliment de la decisió.
5. **WEB/PAY:** provar transferència d'usuari des del formulari WEB (subdomini diferent però mateix site), política `Origin`/`Sec-Fetch-Site`, cookies de sessió i absència de tercers, tokens a URLs o `Referer`.
6. **SIF factura immutabilitat:** mateix destinatari del snapshot en PDF/QR i enviament AEAT. La factura emesa no pot reescriure's després del cobrament.
7. **Compatibilitat d'entorns:** `sif_dev`, WEB-DEV i PAY-DEV no tenen encara evidència d'E2E complet; DEV/TEST/PRE/PROD no s'han desplegat amb aquesta release.
8. PACK i TALLER encara pendents d'implementació transversal; les transferències manuals no han de passar per un formulari checkout.

## Proves i evidència

- `sif/tests/Unit/GiftBillingConfirmationPolicyTest.php` — contracte pur dels controls SIF; afegit a `sif/tests/run-pay-domain-tests.php`.
- `web/tests/uc014_gift_billing_confirmation_test.php` — token, CSRF, separació pagador/destinatari i mutació de dades.
- `web/tests/uc014_gift_billing_wiring_test.cjs` — connexió estàtica formulari→pàgina→intent→SIF→factura i llistes FTP.
- **31/31 verificacions de presència i ordre revisades programàticament sobre els fitxers retornats per GitHub**. No són els tests PHP o Node executats; ni un resultat d'E2E.
- Pendent `php -l`, suites de contractes, tests MySQL 8, navegador PAY, Redsys sandbox, PDFs/QR i AEAT amb captures d'evidència. En CI, diferenciar fallades de configuració d'una suite efectivament executada.

**Estats:** decisió DOCUMENTADA a main; REGAL IMPLEMENTAT només en branca; VALIDACIÓ fiscal, econòmica i de servidor NO ACREDITADA; PR NO fusionada; NO DESPLEGAT. No activar flags ni PROMO a PRE/PROD.