# Recuperació controlada de les rutes PHP WEB — 12/10/2026

**Estat:** inventari de codi i font; cap pàgina legacy recuperada ni activada; WWW completa **NO-GO**. Baseline inspeccionat: `main@1dce18264c187c16906b7350b5152b97a39b9e59`.

## Motivació

Després de les PR #661 (codi WEB/PAY, fusionada) i #689 (cobertura estàtica de `.htaccess`, fusionada), la release declarada inclou **699 fitxers SIF, 80 WEB/PAY i 592 fitxers de runtime WEB** en aquest baseline. Aquests comptatges reflecteixen el manifest **declarat**, no una construcció FTP verificada.

L'auditoria de `web/.htaccess` ha identificat 55 destinacions PHP diferents, 26 cobertes i **29 absents a `web/`**.

## Fonts i riscos comprovats

- **27 dels 29** fitxers existeixen a `codi-drive/web-actual/` i `original/web/`. El Git blob de cada parella és idèntic; això verifica l'origen, **no** la correcció funcional.
- **2 sense cap font** a les arrels revisades: `pagina_autor.php` i `pagina_tallers.php`. No inventar una pàgina ni donar-la per coberta.
- Els 27 fitxers revisats contenen referències literals a `https://www.prisma.cat` i scripts externs (com Google Tag Manager i altres CDN). Copiar-los literalment a WEB-DEV faria que algunes peticions anessin a producció; el comportament de privacitat i el resultat HTML no estan validats.
- **Tres rutes històriques especialment sensibles**: `pagina_confirmacio_inscripcio.php`, `pagina_pagament.php` i `pagina_efectuar_pagament.php`. La darrera prepara directament `RedsysAPI` i envia un formulari a `sis.redsys.es`; **no traspassar-la** com si fos l'actual checkout SIF.
- La resta de fitxers poden contenir crides AJAX, formularis, dades de BD i dependències transitives: la lectura estàtica de la capçalera PHP no els eximeix d'una auditoria del cos, els scripts carregats i els permisos.

## Eina reproduïble

```sh
node web/tests/web_release_route_coverage.cjs
node web/tests/web_legacy_page_safety_audit.cjs
node web/tests/web_legacy_page_safety_audit_test.cjs
node web/tests/web_legacy_page_safety_audit.cjs --require-full-web-ready
```

L'auditoria és **només de lectura**. Inspecciona fonts de referència sense executar PHP, fer peticions, connectar-se a BD ni copiar fitxers. Informa hashes SHA-256 de les fonts, discrepàncies entre referències, scripts externs, URLs productives, imports PHP, recursos versionats i indicadors de Redsys. `safeToPromoteAutomatically=false` per a **tots** els candidats; el mode `--require-full-web-ready` retorna codi 1 fins que hi hagi una certificació posterior i explícita.

El test amb fixtures sintètiques no substitueix lint PHP, proves HTTP ni E2E real; no marcar **PASS** sense executar-lo. GitHub Actions segueix pendent de diagnòstic d'infraestructura.

## Pla d'implementació sense regressions

1. **Rutes informatives:** per cada fitxer, enumerar dependències reals de PHP/JS/CSS/imatges, garantir `WEB_DB_NAME=web_dev` a DEV, substituir URL/host hardcoded pel helper canònic WEB segons `SIF_ENV`, i revisar consentiment/tercers abans de publicar.
2. **Rutes històriques de pagament:** decidir contracte de compatibilitat i drenatge; preservar només tokens verificats i callbacks vigents. Cap nou iniciador Redsys legacy, `DS_ORDER` duplicat, segon cobrament o emissió fiscal.
3. **Rutes sense font:** decidir explícitament si són 404/410, redirecció segura de GET/HEAD o pàgina nova amb una especificació real. No convertir POST en GET.
4. **Inventari FTP:** actualitzar `sif/config/pay-domain-deployment.json` **només** amb les dependències aprovades; recompilar sobre SHA de release revisat amb `--require-complete`, comprobar SHA-256 dels bytes copiats i confirmar `public/` / `private/` a PAY-DEV.
5. **Proves DEV:** PHP lint, navegació HTTP, CSS/JS i AJAX, origen WEB-DEV/PAY-DEV, privacitat, permisos, dades sintètiques, Redsys sandbox i workers. No tocar `gestio` ni el servidor productiu.

**Fonts de veritat:** [issue #688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688), PR #661, PR #689 i la decisió `DEC-REL-WEBPAY-MERGE-2026-10-12-02`. Cap fusió de codi implica GO d'FTP, PRE o PROD.
