# WEB bootstrap (80 taules)

**Atenció:** els scripts d'aquest directori són baseline MyISAM **legacy**; per al model nou recomanat veure [`web/database/schema-next/`](../schema-next/) (82 taules InnoDB). **No s'han d'importar totes dues versions** al mateix destí.


- `web_dev_2026-10-10.sql`: destinat exclusivament a la BD **buida** `web_dev`.
- `web_pre_2026-10-10.sql`: destinat exclusivament a la BD **buida** `web_pre`.

Font: dump `gestio (1).sql` del 10/10/2026, estructura sense dades (MySQL 8.0.40). Els noms de destí es fixen amb `USE`; cap fitxer executa `DROP`, `INSERT` o `CREATE DATABASE`. Les 80 taules són MyISAM. `facts_rels` no té PK; `festius_dates.DATAF` presenta un default de data zero. És important reproduir primer la baseline, i després revisar aquestes divergències en migracions específiques.

[Guia de verificació i importació](../../../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). **No executat als servidors.**
