# UC-014 · TALLER Redsys V1 — custòdia privada i conciliació obligatòria

**Data:** 12/10/2026. **Estat:** PR #797 fusionada a `main` (`cebfe694928306e80957100afa3798f912840606`), però **NO-GO de publicació i cobrament** fins a validar custòdia i circuit fiscal al servidor. Relacionats: #753 (enduriment preliminar fusionat), #779 (migració fiscal SIF encara pendent).

## Motiu i política

El callback històric `web/realitzaPagamentTallerAutomatic.php` prenia `IDPAG` d'una query de `DS_MERCHANT_MERCHANTURL` que NO queda protegida per la signatura de Redsys. Ni signatura V1 correcta ni comparació d'import demostren que aquell `IDPAG` sigui el titular/inscripció original. Per això **no es pot executar automàticament cap `INSERT INTO factures`, `UPDATE inscripcions` ni correu d'inscripció a partir de la notificació V1**.

Nou comportament preparat:
1. Només POST. Verificar HMAC_SHA256_V1 amb secret de procés `REDSYS_MERCHANT_KEY` i els camps signats d'ordre, import, resposta, codi de comerç, terminal i moneda EUR (978).
2. Arxivar l'evidència mínima en fitxer JSON privat, mode 0600, sense dades personals, sense `Ds_MerchantParameters` cru ni clau Redsys. Les diferents notificacions signades d'un mateix `DS_ORDER` es custodien separadament; la repetició exacta és idempotent.
3. El `IDPAG` de l'URL només s'hi guarda com `untrusted_query_idpag_claim`. `status=REVIEW_REQUIRED`, `auto_ledger_write=false` són obligatoris. No s'emet F1, CHARGE, assentament WEB ni confirmació d'alumne.
4. HTTP 200 només quan s'ha desat o ja hi ha la mateixa evidència. Si no es pot guardar amb garanties, HTTP 503 perquè Redsys pugui reintentar; signatures o identitats incorrectes: HTTP 403. No es pot afirmar que Redsys reintentarà indefinidament.
5. El callback SIF V2 `/api/redsys/callback.php` continua separat i és l'únic candidat a liquidació automàtica després d'intenció SIF vinculada a la font.

## Abans de desplegar ni un fitxer per FTP

**Requisit obligatori:** crear i configurar `SIF_TALLER_LEGACY_REVIEW_DIR` absolut a la carpeta privada de PAY, **fora de `/htdocs/public` i de qualsevol DocumentRoot**; propietari PHP, permisos 0700; assegurar que la variable és visible via `getenv()` al procés web. No col·locar evidències ni credencials a GitHub/Trello/correu públic.

Verificar en DEV/TEST:
- La pantalla de pagament TALLER manté el gate exclusiu de Redsys TEST (fora del sandbox, 503); no s'activen intents nous.
- Callback invàlid o alterat → 403, cap fitxer ni escrit de BD.
- Callback V1 vàlid → 200 + un JSON privat revisable per FTP, sense PII, amb IDPAG marcat **no fiable**; cap factura, pagament, correu o inscripció modificada.
- Mateix callback repetit → 200, una sola evidència; nova resposta signada amb mateix `DS_ORDER` → registre diferent, no assentament automàtic.
- Directori no configurat/no accessible → 503 i alerta operativa; verificar reintents a Redsys TEST. **No aplicar en PRE/PROD sense custòdia verificada i procediment per no perdre liquidacions antigues**.
- Confirmar amb banca/Redsys l'interval de notificacions històriques en trànsit; obtenir llistat de `DS_ORDER` de l'extracte per comparar amb fitxers de custòdia.
- Executar al PC/CI: `php -l web/realitzaPagamentTallerAutomatic.php`, `php -l web/inc/TallerLegacyReviewInbox.php`, `php web/tests/uc014_taller_security_contract_test.php` i `node web/tests/uc014_taller_legacy_hardening_test.cjs`. No assumir execució Bash al hosting, on l'accés és FTP/navegador/phpMyAdmin.

## Conciliació autoritzada (manual fins a #779)

1. Secretaria revisa la relació de Redsys (ordre, import, resposta, data) en la passarel·la i la compara amb la custòdia. Si manca un callback, iniciar incidència i recuperar informació bancària: NO donar el cobrament per inexistent.
2. Identificar la inscripció i els imports des de WEB i SIF sota controls de pagador, factura original, cobertures i baixa/canvi. **Mai atribuir per la query `idPag` sola**.
3. Si no hi ha correspondència única o existeix un intent ambigu, registrar REVIEW_REQUIRED i no crear F1/CHARGE automàtic.
4. Només el servei autoritzat del SIF, amb transacció, locks, deduplicació i procediment de factura prèvia/rectificativa, pot liquidar després d'identitat acreditada. La custòdia no fa aquesta conciliació per ella mateixa.

## Pendents tècnics per completar UC-014

`#779`: lector TALLER específic (info_taller, inscripcions), comprovació de deute/cobertura a SIF, HMAC i autorització del checkout, pantalla **editable** de facturació, snapshot fiscal immutabilitzat, DS_ORDER únic vinculat a IDPAG i inscripció, worker de CHARGE/F1 amb factura ja emesa/fraccionament, idempotència, compensacions i E2E PDF/QR/AEAT. La implementació CURS no és reutilitzable sense adaptar-ne repositori i règim fiscal TALLER.

**La fusió del codi a GitHub, si es fa, NO activa TALLER, NO significa rotació de la clau Redsys, NO configura el servidor i NO acredita tests PHP/MySQL/Redsys reals.**

## Verificació després de fusionar

El tree de `main` conté el nou callback exclusivament de revisió, els verificadors, la carpeta configurada per entorn i els manifests FTP actualitzats. 8/8 invariants finals comprovats per lectura directa del codi. **No hi ha desplegament, prova real de Redsys, test de PHP executat ni rotació de secrets acreditada.** Abans de fer FTP cal preparar primer `SIF_TALLER_LEGACY_REVIEW_DIR` (mode 0700) i identificar cobraments anteriors pendents. Si no es prepara, cada callback V1 vàlid rebrà 503, cosa que pot provocar la pèrdua de notificacions quan acabi la política de reintents del banc.
