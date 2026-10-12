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

## Font Awesome 7 al frontend canonic (12/10/2026)

La portada web/index.php i les set pagines web/pagina_*.php preparen un sol Kit oficial extern Font Awesome amb defer. La portada deixa de carregar font-awesome-prisma.min.css; jquery 3.5.1, Bootstrap 4.5.0 i TouchSwipe es conserven per compatibilitat amb el codi existent.

Inventari de classes i pseudoelements: node web/tests/www_fontawesome_inventory.cjs --json. Test de contracte: node web/tests/www_fontawesome_contract_test.cjs. Cal validar que el Kit serveix realment Font Awesome 7.3.1, que permet els dominis WEB/PAY, i que cap icona dels fragments AJAX desapareix. Les fonts legacy de codi-drive segueixen sense alterar i la nova WEB no esta preparada per a un desplegament complet. Detall de la decisio a documentacio/FRONTEND-FONTAWESOME-7-WEB-PAY-2026-10-12.md.
