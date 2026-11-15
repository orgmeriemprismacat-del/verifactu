# PAY-DEV · PACK: confirmació i pagament fallen durant la presentació (15/11/2026)

**UC:** UC-015. **Àmbit:** lectura de les pantalles PACK, sense POST ni moviment econòmic.

## Incidència reproduïble per inspecció de codi

El consumidor de `/packs/confirmacio/v2.…` resol el token d'inscripció a l'IDPAG i crea `PagamentGrupAutomatic`. El consumidor de `/pagaments/<bearer>` també passa per `PagamentGrupAutomatic`. Per a `TIPUS_INSC='P'`, el constructor de la classe obre cada edició `EdicioPack` i invoca `setInfo()`, tot i disposar ja del `Curs` amb títol, URL i dates necessaris.

`EdicioPack::setInfo()` carrega `Info::__construct()`, que crida `mysqli_stmt::num_rows()` com a mètode (a PHP MySQLi és una propietat). Això pot produir un `Error` no recuperable en la lectura i explicar el fallback de les dues pantalles. L'error genèric de confirmació `PACK_CONFIRMATION_RENDER_UNAVAILABLE` i `PAY_GROUP_VIEW_1501 stage=ENROLLMENT_SCOPE class=Error` són compatibles amb aquest defecte, però no acrediten que sigui l'únic error del servidor sense el log efectiu de l'intent actual.

## Correcció acotada

- `web/app/PagamentGrupAutomatic.php`: evitar `setInfo()` en la preparació de les edicions de pagament PACK.
- `web/app/EdicioPack.php`: en `mostrarEdicioPagamentPack()`, obtenir el títol amb `obtenirCurs()->obtenirTitol()` en lloc de dependre d'`Info`. No es canvia `mostrarEdicioInscripcioPack()` ni cap ús editorial d'`Info`.
- Els mateixos dos fitxers en `sif/private/checkout-release/`, byte-idèntics a WEB, i només els dos SHA-256 corresponents al manifest.
- Regressió source-only `php sif/tests/run-pay-pack-info-render-no-db.php` per a dependència, miralls, signatures i validació d'import que continua present.

No s'alteren tokens, cookies, venciments, SQL d'identitat o matrícula, `IDPAG`, imports, flags, Redsys, intents/CHARGE, callbacks, factures, SIF, SMTP, AEAT ni la base de dades. La correcció NO autoritza repetir un cobrament si existeix una operació amb estat incert.

## Verificació i desplegament selectiu

1. En el repositori local, executar `php -l web/app/PagamentGrupAutomatic.php`, `php -l web/app/EdicioPack.php`, el lint de les còpies privades i `php sif/tests/run-pay-pack-info-render-no-db.php`. Contrast de diferències amb `main` i proves de GRUP.
2. Confirmar el `SIF_PAY_WEB_ROOT` real en la configuració de PAY-DEV: `sif/public/pay-web.php` resol les pàgines en el checkout privat, no sota `sif/public`. Fer backup i publicar selectivament els dos PHP al directori privat de PAY-DEV; sincronitzar les fonts WEB-DEV segons el seu deploy canònic i el manifest. No copiar el repositori complet.
3. Reobrir els enllaços existents amb una sessió DEV de prova, **només GET**, confirmar que la confirmació i la consulta del pagament renderitzen el PACK correcte i el pendent esperat. La confirmació V2 expira a 24 h; un token caducat no és un error de PHP.
4. Si persisteix l'error, correlacionar al log privat `PAY_PACK_CONFIRMATION_FAILURE` i `PAY_GROUP_VIEW_1501 trace=… stage=… reason=… site=… line=… class=…`. La PR #1794 (encara no integrada a main) afegeix diagnòstic de fase per a la confirmació; reconciliar-la abans d'unificar els errors, en comptes de copiar-la sense revisar.
5. Abans de qualsevol nou pagament, verificar read-only a WEB/SIF/Redsys l'estat d'`IDPAG`, intents i notificacions signades, i les opcions explícitament aprovades de PACK (`SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED`). Validar un pagament únicament amb el TPV de proves i la cadena signada completa; no deduir èxit de la pàgina de retorn.

**Estats en redactar aquest document:** codi modificat en branca candidata; comprovació estàtica de miralls/manifests PASS; no executats PHP natiu ni MySQL/HTTP/TPV/FTP; hosting no verificat; no desplegat; no integrada a `main`. PRE/PROD: NO-GO.
