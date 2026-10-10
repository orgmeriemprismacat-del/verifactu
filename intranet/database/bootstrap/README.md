# INTRANET bootstrap (14 taules)

**Atenció:** aquests scripts reprodueixen la baseline MyISAM legacy. Per al model nou recomanat, usar [`intranet/database/schema-next/`](../schema-next/) (17 taules InnoDB). **No barrejar-los** en una mateixa BD.


- `intra_dev_2026-10-10.sql`: destinat exclusivament a la BD **buida** `intra_dev`.
- `intra_pre_2026-10-10.sql`: destinat exclusivament a la BD **buida** `intra_pre`.

Font: dump `intranet_prisma (2).sql` del 10/10/2026, estructura sense dades (MySQL 8.0.40). Les 14 taules originals són MyISAM i barregen `latin1` i `utf8mb4`. Els fitxers fan `USE` exclusiu del destí, creen només l'estructura i no copien usuaris ni dades.

[Guia de verificació i importació](../../../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). **No executat als servidors.**
