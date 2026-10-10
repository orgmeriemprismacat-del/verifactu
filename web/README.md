# WEB/ecommerce — esquema legacy i bootstrap DEV/PRE

**Ordre acordat de promoció:** quan `web_pre` estigui validada, copiar **només la seva estructura** a la futura BD `web`, sense dades de prova. Les dades necessàries es migraran després des de `gestio`, separadament i amb reconciliació. [Procediment](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Cap BD nova creada ni import executat.


**Model recomanat per WEB nou (10/10/2026):** [82 taules greenfield en InnoDB i utf8mb4 per a `web_dev`/`web_pre`](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Aquesta és l'opció per al codi nou; els SQL de `web/database/bootstrap/` continuen disponibles com a reproducció estricta legacy (80 taules MyISAM). **No importeu les dues variants a la mateixa BD**. Producció actual `gestio` continua intacta; la responsable ha decidit que la **futura BD productiva serà `web`**, encara no creada. [Runbook de transició i còpia de PRE](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


`gestio` és la base física WEB de producció i es manté **sense canvis**.

Per als entorns buits `web_dev` i `web_pre` hi ha dos SQL de creació fidel de **80 taules legacy** a [`web/database/bootstrap/`](database/bootstrap/). Cada fitxer porta `USE` fix al seu destí, només conté DDL i es pot importar per phpMyAdmin.

**Abans d'importar:** consulta [procediment i preflight](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Sense cap còpia de dades, paràmetres, alumnes ni credencials. No migrar la fiscalitat del SIF replicant les seves taules aquí. Els canvis de bridge dependran de l'auditoria de codi PHP/JS.
