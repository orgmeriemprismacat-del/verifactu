# UC-020a — POST Alumne PrisMa amb pricing OFF: comprovació SQL fail-closed

**Data:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **`main` llegit:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Front propietari del POST i PriceGuard:** [PR #1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052), DRAFT i sense merge. **Cap decisió fiscal o comercial nova.**

## Forat de la ruta alternativa AP

`web/ajax/enviarInscripcio.php` conserva expressament la revalidació Alumne PrisMa **encara que** `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED` estigui a OFF: el dret AP no es pot concedir per una flag de navegador ni per valors de `preuDescompte` del client. Aquesta ruta posterior al guard general torna a llegir **3 fonts WEB**: historial d'inscripcions (criteri `ALUMNE_PRISMA_WEB_LEGACY_V2`), tarifa base vigent i tarifa AP TIPUS=1. Només després autoritza el registre UC-107, `reserveIdPag()`, correu de recuperació i escriptura de matrícula.

El fitxer propietari anterior `web/ajax/enviarInscripcio.php@ad64e51478abe087ea059290b22b1ec0bce85697` feia `prepare/bind_param/execute/store_result/fetch` **sense comprovar-ne els retorns**, de manera que una fallada de mysqli silenciosa podia semblar una matrícula no elegible (409), una tarifa absent (409) o un resultat parcial. La correcció anterior de `CourseRegistrationPriceGuard` per si sola no cobreix aquest camí amb pricing OFF.

## Correcció publicada només al propietari

**Nou blob del POST:** `e9979d1d2a72be9b90e34d7598bff615912cedbd`. Les mateixes tres consultes SQL, criteris, imports i `UC107Scope` es conserven, però totes les operacions mysqli crítiques exigeixen resultat vàlid. Davant `false` o excepció, un `catch(Throwable)` emet **503 genèric**, allibera el mutex acadèmic UC-107, desconnecta WEB i **retorna abans d'IDPAG, SMTP i qualsevol INSERT**. L'error SQL no es tracta com a denegació comercial. Les respostes `409` per inelegibilitat real, tarifa absent/ambigua i preu del navegador obsolet no canvien.

**Fonts d'altres fronts intocades:** [#1156](https://github.com/orgmeriemprismacat-del/verifactu/pull/1156) té els lectors del preview WEB, [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) el preview HTTP 503, [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973) el writer documental sensible. L'enduriment de `CourseRegistrationPriceGuard.php` a #1052 es manté. No s'importa `original/` ni `codi-drive/` sencer ni es reobre el codi de promocions #1097 ja integrat.

## Prova local amb fragment exacte del POST

**Runner en la PR:** `web/tests/uc020_ap_post_sql_failclosed_offline.php`, SHA **`d423dcc321ef68e41b2335243060630417245bcf`**. Llegeix el fitxer executable del POST, n'extreu per marcadors la ruta AP independent i l'executa amb `eval` en un context CLI de dobles WEB mysqli. L'extracte del blob de producció té **4461 bytes** i checksum polinòmic 131 **`82f53888`**, comprovats byte a byte amb GitHub. No és una simulació escrita a part de la lògica de preu; és el codi executable extret, però **no** l'endpoint HTTP complet.

**PHP CLI 8.4.24, sense BD ni secrets, prova executada localment:** **39 PASS / 0 FAIL**, exit 0; `php -l` del runner PASS i del fragment de codi PHP PASS. Inclou: 1 cas reeixit, 32 errors injectats a les tres fonts (`prepare, bind, execute, store, bind_result, fetch`, falsos i excepcions), i 6 conflictes comercials 409 legítims. Les proves exigeixen que un error tècnic generi 503, una sola alliberació de mutex, tancament de connexió i missatge sense `PRIVATE_SQL`. El runner inicial sense `ob_start()` global fallava artificialment en CLI perquè els PASS impresos enviaven capçaleres abans dels altres `http_response_code`; s'ha corregit **només el runner**, s'ha tornat a executar **39/39 PASS** i el SHA final versionat coincideix amb el fitxer testat.

```sh
php -l web/ajax/enviarInscripcio.php
php -l web/tests/uc020_ap_post_sql_failclosed_offline.php
php web/tests/uc020_ap_post_sql_failclosed_offline.php
```

**Límits expressos:** el fitxer POST complet de 51 KB no s'ha executat localment en aquesta passada; `php -l` del fitxer complet i l'E2E resten pendents de CI o checkout amb totes les dependències. La prova de fragment no cobreix el servei de reserves UC107 real ni la fiscalitat SIF, però sí verifica l'absència de crides a `reserveIdPag` dins de la ruta simulada. La prova de dues connexions MySQL, HTTP/HMAC/CSRF, SOAP CJ, Redsys, SMTP, SIF factura/PDF/QR/AEAT, DEV/PRE/PROD, GRANT/DDL i deploy queden **NO EXECUTATS**.

**Estat UC-020:** pas parcial executable corregit i provat en branca, pendent de reconciliació selectiva amb `main`; UC-020 global continua **PARCIAL/NO-GO**. No merge, flags, migració, dades reals, FTP ni deploy.
