# UC-014 / GRUP — Confirmació de dades de facturació abans de Redsys

**Data:** 12/10/2026  
**Decisió aprovada:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01.  
**Decisió vinculada:** DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01.  
**Dependència tècnica:** PR #743 (checkout CURS/SIF i validador fiscal de la confirmació).  
**Estat:** IMPLEMENTAT EN BRANCA (GRUP amb `SIF_REDSYS_GROUP_CUTOVER_ENABLED=1`), **NO-GO** fins a proves PHP/MySQL/E2E i configuració privada. PACK, REGAL, TALLER i legacy 0/0 encara pendents.

## Flux preparat

1. `web/PagamentGrupAutomatic.php` emet un token HMAC de grup i deriva el formulari a `/confirmarFacturacioGrup/` quan està activat el tall SIF de grup.
2. `web/pagina_confirmar_facturacio_grup.php` reobre les dades autoritatives de `inscripcions` i `respGrups` via `GroupBillingScopeReader`: IDPAG, tota la llista d'inscripcions, import pendent i destinatari fiscal inicial.
3. La persona revisa i corregeix els camps fiscals. `GroupBillingConfirmation` conserva a la sessió PAY el pagador declarat **separat** del destinatari fiscal, amb CSRF, TTL i nonce vinculat a tota la cobertura. La confirmació no emet cap factura, intent o cobrament.
4. La segona pàgina envia `group_checkout_token` + `group_billing_nonce` a `/efectPagGrupsAuto/`. Aquest endpoint **verifica la sessió i rellegeix la cobertura** abans de cridar `SifRedsysGroupIntentClient`. Un POST directe no pot crear intenció GRUP.
5. El POST intern HMAC a `/api/redsys/group-intent.php` inclou `billing_confirmation`. L'API en mode grup **rebutja les peticions sense confirmació** i `GroupBillingConfirmationPolicy` comprova tots els identificadors d'inscripció (ordenats) i l'import contra el snapshot autoritatiu del SIF.
6. SIF persisteix `confirmed_billing`, `declared_payer`, `billing_confirmed_at`, `confirmed_group_scope` al snapshot immutable de la intenció. Un reintent només pot reutilitzar el `DS_ORDER` si el destinatari, el pagador i la cobertura coincideixen; no es torna a congelar l'hora en un replay compatible.
7. `LegacyGroupInvoicePayloadBuilder` utilitza el destinatari fiscal confirmat. `GroupInvoiceCommercialStager` preserva la identitat original de `respGrups` com a responsable operatiu i no la reescriu amb el nou destinatari fiscal.

## Dependències i seguretat

- S'utilitza `SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET`, amb una clau diferent de com a mínim 32 caràcters per entorn, via `private/config/runtime-secrets.ini`. Només plantilles sense secrets a Git.
- Amb el tall de grup desactivat es conserva el comportament anterior: **això NO significa que el legacy 0/0 compleixi la decisió**, només preserva el drenatge.
- La sessió PAY és Secure + HttpOnly + SameSite=Strict. No incloure tokens al query string, analítica, correus, logs ni URL de retorn.
- La credencial del token i la configuració PAY han d'existir a la runtime privada del mateix entorn. El manifest de release inclou els fitxers nous, però no es desplega per haver-los afegit.
- Confirmar un destinatari diferent del responsable pot tenir implicacions fiscals; **PENDENT VALIDACIÓ FISCAL** de qui és el destinatari correcte, NIF/CIF estranger i coherència amb contractes i factures prèvies.

## Punts que encara no s'han de donar per resolts

1. L'atribució econòmica de fons en `commercial_operation_party`, `payment_transaction` i lots ha de distingir definitivament responsable operatiu, pagador declarat, titular dels fons i destinatari fiscal. El camp `declared_payer` és evidència de dades declarades a PAY, **no verificació bancària**.
2. Comprovar que els workers GRUP, el fraccionament i les factures prèvies mantenen l'ordre d'inscripció aprovat i no redistribueixen en replays. Aquesta PR no implementa un nou repartidor econòmic.
3. Provar GRUP amb canvi del destinatari, identitat empresa, totes les inscripcions, import modificat, callback tardà, revisió `REVIEW`, caducitat, dues pestanyes, dobles clics i `DS_ORDER` duplicat.
4. Verificar `GroupBillingScopeReader` amb esquemes WEB-DEV reals, inclosos valors `NULL`, saldos històrics, regles de fraccionament i diferències respecte a les cobertures SIF. La comprovació WEB és preliminar: **l'autoritat fiscal i econòmica definitiva continua al SIF**.
5. Validar factura PDF/QR/AEAT amb exactament el mateix destinatari immutable i sense filtrar dades del pagador en recursos o URL.
6. Comparar el tall `SIF_REDSYS_GROUP_CUTOVER_ENABLED` i el drenatge legacy per prevenir convivència insegura de callbacks/ordres. No activar cap flag fins completar aquesta verificació.
7. Completar PACK, REGAL i TALLER amb els seus fluxos propis; no reutilitzar automàticament el contracte de GRUP per a diferents destinataris fiscals.

## Verificació disponible

- `sif/tests/Unit/GroupBillingConfirmationPolicyTest.php`: cobertura exacta de membres/IDPAG, ordre, import, pagador separat i replay.
- `sif/tests/run-pay-domain-tests.php`: la política pura s'incorpora al runner.
- `web/tests/uc014_group_billing_confirmation_test.php`: token, CSRF, canvi d'import o cobertura i invalidació de nonce.
- `web/tests/uc014_group_billing_wiring_test.cjs`: rutes, camps, guard pre-intent, API, factura i manifest.
- **Revisió estàtica directa sobre fonts GitHub: 27/27 comprovacions de presència i ordre conformes.** Aquest resultat NO acredita `php -l`, execució real de cap suite, SQL ni E2E.
- **PENDENT:** proves PHP/Node reals, MySQL 8, Apache/PAY en DEV, Redsys sandbox, PDF/QR, AEAT i evidències d'entorn; sense desplegament.

**Topologia operativa:** la responsable disposa d'accés per FTP, no shell/Bash al hosting. `sif_dev`/WEB-DEV encara requereixen release completa i configuració/dades per E2E. El paquet només es promocionarà quan sigui possible verificar-lo, sense impactar PRE/PROD.

**Estats separats:** DOCUMENTAT (main: decisions; branca: aquest procediment); IMPLEMENTAT (branca); PROVAT (no); EVIDENCIAT EN HOSTING (no); FUSIONAT (no); DESPLEGAT (no).  
