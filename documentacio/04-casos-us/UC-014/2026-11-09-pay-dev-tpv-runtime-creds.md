# UC-014 · PAY-DEV «El TPV de pagament no està configurat» (09/11/2026)

## Diagnòstic verificat al codi
La pàgina `/efectPagAuto/` és un POST a `sif/public/pay-web.php`, amb `sif/config/pay-web-routes.php` que dispatcha cap a `sif/private/checkout-release/pagina_efectuar_pagament_automatic.php`.

Quan el cutover CURS està activat i el drenatge legacy confirmat, el codi anterior reclamava `REDSYS_MERCHANT_CODE`, `REDSYS_MERCHANT_KEY` i `REDSYS_TERMINAL`. El carregador del runtime PAY (`sif/config/load-runtime-secrets.php`) només admet `SIF_*` des de l'INI privat. Per això una configuració SIF vàlida no podia arribar a les comprovacions del checkout.

La correcció tria `SIF_REDSYS_MERCHANT_CODE`, `SIF_REDSYS_MERCHANT_KEY` i `SIF_REDSYS_TERMINAL` **només en el mode CURS SIF**. El mode WEB legacy conserva les tres variables `REDSYS_*`. Els tres valors SIF es comproven abans de crear la intenció de cobrament per evitar deixar intencions pendents en cas de configuració incompleta.

## Operació de desplegament / comprovació
* Aplicar el checkout PAY privat generat amb el canvi de `web/public/pagina_efectuar_pagament_automatic.php` i el seu mirall a `sif/private/checkout-release/`; actualitzar codi i configuració de l'entorn coherentment.
* En el runtime privat de **PAY-DEV** (`htdocs/private/config/runtime-secrets.ini`, no exposat per HTTP), verificar sense publicar valors:
  * `SIF_ENV=development`;
  * `SIF_REDSYS_MERCHANT_CODE` = codi de comerç **de proves**;
  * `SIF_REDSYS_MERCHANT_KEY` = clau de signatura **de proves** que també valida el callback SIF;
  * `SIF_REDSYS_TERMINAL` = terminal de proves autoritzat (de 1 a 3 dígits; no assumir «1»).
* Comprovar que `SIF_REDSYS_CALLBACK_URL` segueix apuntant a `https://pay-dev.prisma.cat/api/redsys/callback.php`, que el gateway és el de proves i que les banderes del cutover segueixen la decisió operativa vigent. No s'ha de copiar cap clau de producció a DEV ni afegir `REDSYS_*` a l'INI SIF esperant que el loader la importi.
* Validar en DEV amb una nova sessió de pagament real de proves: confirma dades fiscals → `/efectPagAuto/` → form Redsys test, després verificació de callback, idempotència i estat al SIF. No equival a un GO del checkout fins verificar el recorregut complet.

## Proves disponibles
`node web/tests/uc014_course_redsys_runtime_alignment_no_db.cjs`: contracte estàtic sense BD, sense HTTP, sense signatures reals, i equivalència font WEB/mirall PAY. La PR no acredita execució real de PHP/MySQL8/Redsys ni desplegament; aquestes verificacions continuen pendents en entorn.
