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

## Seguiment 16/11/2026 · nou error 1501 durant `VIEW_RENDER`

La nova traça d'Apache registra:
`PAY_GROUP_VIEW_1501 stage=VIEW_RENDER reason=UNCLASSIFIED site=EdicioPack.php line=121 class=Error`.
És **un error de presentació diferent** de l'anterior
`MYSQLI_STMT_ALREADY_CLOSED stage=ENROLLMENT_SCOPE`; el GET no és un
intent Redsys ni demostra cap cobrament.

A `EdicioPack::obtenirTitol()` la línia 121 desreferenciava
`$this->info->obtenirTitol()` sense comprovar si `Info` estava inicialitzat.
La PR #1810 va eliminar intencionadament `setInfo()` del checkout PACK per
evitar el problema legacy de `mysqli_stmt::num_rows()`. Ara es conserva
la signatura de l'accessor, però **si `Info` és nul** s'obté el títol amb
`$this->obtenirCurs()->obtenirTitol()`, reutilitzant el `Curs` ja
construït; si `Info` existeix, el comportament editorial antic no canvia.

La funció `mostrarEdicioPagamentPack()` de `main` ja emprava `Curs`,
mentre que la versió original invocava el getter problemàtic.
Això és compatible amb un **desplegament mixt WEB/PAY, un PHP antic o
OPcache desfasat**, però *sense inspeccionar el FTP i la còpia efectiva
del runtime no es pot afirmar quin dels tres és la causa real*.

### Fitxers exactes i verificacions

- Sincronitzar `web/app/EdicioPack.php` (WEB-DEV) amb
  `sif/private/checkout-release/EdicioPack.php` (fitxer privat de
  PAY-DEV resolt pel `SIF_PAY_WEB_ROOT` real) i actualitzar el SHA-256
  de `EdicioPack.php` al manifest privat.
- Garantir que `PagamentGrupAutomatic.php` desplegat a WEB/PAY és
  el de `main` posterior a la PR #1845, que no crida `setInfo()`.
  No copiar `original/` o un arbre complet, ni barrejar les versions.
- Executar `php -l` dels dos `EdicioPack.php` i
  `php sif/tests/run-pay-pack-info-render-no-db.php`.
  La prova usa Reflection sense BD per reproduir `Info === null`,
  comprovar que es recupera el títol de `Curs`, preservar `Info`
  editorial i rebutjar `Curs` absent amb l'excepció 2810.
- Confirmar només un **GET** amb un enllaç vàlid i una sessió nova
  després del desplegament; acceptació = **HTTP 200**, resum i concepte
  correctes, cap nova fallada `EdicioPack.php:121`. Si el servei segueix
  carregant el fitxer antic, revisar OPcache al hosting.
- No iniciar cap càrrec ni repetir cap intent pendent/ambigu per
  comprovar la presentació: els intents es concilien primer a SIF.

**Estat:** defecte de desreferència confirmat en el codi; el fitxer
efectivament carregat al hosting i la resolució HTTP segueixen sense
verificació FTP/Apache des d'aquest repositori.
