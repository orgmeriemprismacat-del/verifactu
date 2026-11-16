# PAY-DEV · 16/11/2026 · CURS 500 INIT_COURSE_SERVICE i asset privat 503

## Evidència observada (no confondre els dos errors)

- 17:29:20 CET: `PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=js1619773569/mostrarPagamentAutomatic.min.js`. La responsable confirma que **havia oblidat pujar el JS**. La manca del fitxer a Comvive causava 503 al router PAY; l'asset existeix en les fonts WEB i mirall PAY. No cal canviar les rutes.
- 17:42:32 CET: `UC014_SIF_COURSE_CHECKOUT_FAILED trace=3b32df333c49d1fa phase=CREATE_SIF_INTENT reason=SIF_API_REJECTED`. Correlació exacta `request_id=41d6e705-4c77-40ca-8e06-00cdf70874e7`, HTTP 500. SIF: `UC014_SIF_COURSE_INTENT_FAILED phase=INIT_COURSE_SERVICE reason=PHP_CLASS_UNAVAILABLE class=Error status=500 source_file=course-intent.php source_line=114`.
- A **la línia 114**, `sif/public/api/redsys/course-intent.php` construeix `new RedsysCoursePaymentIntentService(...)`. Amb l'error de classe no trobada originat aquí, la causa és que el runtime desplegat **no pot carregar** `Prisma\Sif\Service\RedsysCoursePaymentIntentService` (fitxer absent, inaccessible o càrrega/versió incoherent). El fitxer **sí és al repositori** i a `sif/config/pay-domain-deployment.json` (`sifFiles`).
- Separadament, 17:19:45 CET: `INTRA_DOCUMENTARY_FAILURE ... UPSTREAM_HTTP_409` correspon a **UC-116 Intranet** i no explica aquests dos errors de CURS.
- La PR #1848 va fer útil el diagnòstic de fases, però **no va executar cap FTP**. Un merge de GitHub no desplega el `/htdocs/src` de Comvive.

## Correcció física necessària a PAY-DEV (no executada des de GitHub)

1. Seleccionar la **mateixa revisió completa de `main`** per a SIF i el checkout privat. Publicar el paquet SIF coherent generat amb `sif/scripts/build-web-pay-ftp.cjs`, no només la pantalla. No sobreescriure `private/config/runtime-secrets.ini` amb exemples.
2. Comprovar físicament a PAY-DEV (arrel del desplegament SIF `/htdocs`) **`src/Service/RedsysCoursePaymentIntentService.php`**, `src/autoload.php`, `src/Repository/LegacyCourseSnapshotRepository.php`, la resta de classes que declara el manifest SIF i `public/api/redsys/course-intent.php`. L'autoloader fa `Prisma\Sif\Service\RedsysCoursePaymentIntentService` → `/htdocs/src/Service/RedsysCoursePaymentIntentService.php`. El directori exacte de l'arrel pot variar; respectar l'estructura SIF `src/`, `config/`, `public/`.
3. Per al navegador PAY, revisar `SIF_PAY_WEB_ROOT` (apunta al checkout privat, **no** a `public/`) i pujar-hi **tot** `sif/private/checkout-release/`, inclosos `js1619773569/mostrarPagamentAutomatic.min.js`, els JS de confirmació, PHP/plantilles i `release-manifest.json`. L'asset que faltava s'ha identificat perquè `pay-web.php` aplica `realpath($runtime . '/' . $route['file'])` i denega qualsevol fitxer absent amb 503.
4. Comprovar les entrades de `sif/config/pay-web-routes.php` però **no** moure el JavaScript de CURS a `public/` ni habilitar accessos arbitraris al sistema de fitxers. Els JS de PAY continuen en el checkout privat i el router els serveix exclusivament per l'allowlist.

## Preflight no destructiu reforçat

La PR correctiva amplia el preflight autoritzat `POST /api/dev-course-preflight.php` (token privat `SIF_DEV_PREFLIGHT_TOKEN`; no enviar per GET ni al xat). Després del FTP, revisar el JSON:

- `course_intent_runtime_classes_loadable = true`; `course_intent_missing_runtime_classes = []`.
- `course_intent_legacy_factory_available = true` i `course_intent_named_constructor_compatible = true`: condicions addicionals de `GO_INTERNAL_SIF_SMOKE_DEV`.
- `pay_checkout_private_release.manifest = "OK"`, i `pay_checkout_private_release.flows.CURS.ready = true`. Si hi ha problemes, `faults` indica rutes **relatives allowlisted** amb `FILE_NOT_READY`, `MANIFEST_NOT_READY` o `VERSION_MISMATCH`, sense exposar rutes absolutes ni secrets.
- `GO_PAY_COURSE_BROWSER_READY_DEV = true` només amb JS/PHP checkout, manifest, servei SIF i connexió WEB comprovats.
- `pay_checkout_private_release.flows.PACK_GRUP.ready` verifica separadament assets de PACK/GRUP: un CURS correcte **no** implica automàticament que PACK/GRUP també ho sigui.
- Tots aquests flags són **comprovacions de preparació**, no prova de pagament TPV ni de correcta conciliació, fiscalització, correu o AEAT.

### Manifest privat

A `main` anterior, el manifest privat versionat tenia l'entrada de `js1619773569/pay-billing-confirmation-shell.js` absent i hashes antics de part del checkout, encara que alguns fitxers físics del repositori estaven correctes. La PR sincronitza el subconjunt CURS/PACK/GRUP seleccionat i prepara un test offline de paritat JS/manifest. El paquet generat de FTP crea el manifest de tots els fitxers; no substituir per una còpia antiga.

## Proves funcionals postpublicació (NO executades)

1. Obrir la vista CURS en DEV sense cap pagament; comprovar GET `/js1619773569/mostrarPagamentAutomatic.min.js` → HTTP 200, `Content-Type: application/javascript`, i GET AJAX de resum → HTML sense 1501.
2. Si OTP activat, fer únicament la verificació a la bústia QA aprovada. No deixar credencials ni tokens als logs. Comprovar que la confirmació fiscal no s'obre sense prova d'accés.
3. Preflight SIF anterior abans de sol·licitar un intent: el servei de CURS i dependències han de ser carregables. Si apareix un altre 500, correlacionar `UC014_SIF_INTENT_HTTP_REJECTED request_id` amb `UC014_SIF_COURSE_INTENT_FAILED request_id` i mirar `phase/reason/source_file/source_line` segurs.
4. Després de conciliar qualsevol intent pendent, fer **una única prova autoritzada** a Redsys sandbox, amb callback, worker, saldo, assignació i factura auditats. No provar càrrecs LIVE per descobrir un error de desplegament.
5. No fer `DELETE/UPDATE` a `redsys_payment_intent`, `redsys_notifications`, `payment_transaction` ni factures per reobrir un pagament. No desactivar OTP/HMAC o facturació per forçar el TPV.

## Estat

**Diagnòstic 500:** acreditat amb els logs del 16/11. **Correcció de codi preventiva:** preflight/manifests/tests en PR. **Servei reparat físicament a Comvive, HTTP/E2E verificat:** pendent de FTP i proves reals. **No afecta el 409 de l'UC-116**, que exigeix una diagnosi independent.
