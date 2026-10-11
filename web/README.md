# WEB/ecommerce — esquema legacy i bootstrap DEV/PRE

**Ordre acordat de promoció:** quan `web_pre` estigui validada, copiar **només la seva estructura** a la futura BD `web`, sense dades de prova. Les dades necessàries es migraran després des de `gestio`, separadament i amb reconciliació. [Procediment](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Cap BD nova creada ni import executat.


**Model recomanat per WEB nou (10/10/2026):** [81 taules greenfield en InnoDB i utf8mb4 per a `web_dev`/`web_pre`](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Aquesta és l'opció per al codi nou; els SQL de `web/database/bootstrap/` continuen disponibles com a reproducció estricta legacy (80 taules MyISAM). **No importeu les dues variants a la mateixa BD**. Producció actual `gestio` continua intacta; la responsable ha decidit que la **futura BD productiva serà `web`**, encara no creada. [Runbook de transició i còpia de PRE](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


`gestio` és la base física WEB de producció i es manté **sense canvis**.

Per als entorns buits `web_dev` i `web_pre` hi ha dos SQL de creació fidel de **80 taules legacy** a [`web/database/bootstrap/`](database/bootstrap/). Cada fitxer porta `USE` fix al seu destí, només conté DDL i es pot importar per phpMyAdmin.

**Abans d'importar:** consulta [procediment i preflight](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Sense cap còpia de dades, paràmetres, alumnes ni credencials. No migrar la fiscalitat del SIF replicant les seves taules aquí. Els canvis de bridge dependran de l'auditoria de codi PHP/JS.


## Canvis de separació WWW → PAY (11/10/2026)

A partir del commit de promoció, els productors WEB que estaven modificats
a `codi-drive/web-actual` tenen font canònica a `web/`:
classes d'inscripció/descomptes/regal, quatre endpoints
`ajax/enviarInscripcio*.php`, pàgines d'inscripció, els bundles
JavaScript públics i `web/inc/PrismaPayUrls.php`.

`web/js1619773569/prisma-pay.js` és el helper JS compartit amb PAY;
el desplegament del runtime privat PAY en distribueix una còpia, però
només es manté aquest original al repositori.

Les confirmacions, pàgines de pagament, AJAX transaccionals i
callbacks en drenatge no s'instal·len en WWW: vegeu
[`sif/checkout-legacy/`](../sif/checkout-legacy/README.md).
El PHP i JS històric de `codi-drive/` no és un segon lloc editable.

La carpeta `web/` encara no conté totes les dependències del runtime
WEB legacy original. **No substitueix el DocumentRoot complet ni autoritza
desplegament automàtic.** Cal preparar una release amb la base
vigent verificada, les dependències, `SIF_ENV` i els deltes canònics.
El fragment `web/pay-redirects.htaccess` **no s'activa** fins que
PAY respongui i superi les proves E2E.
